<?php

use Anslet\AnsletServiceProvider;
use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseImage;
use Anslet\Models\Section;
use Anslet\Support\KnowledgeBaseStorage;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\DatabaseEngine;
use Laravel\Scout\Engines\Engine;
use Laravel\Scout\Jobs\MakeSearchable;
use Laravel\Scout\Jobs\RemoveFromSearch;
use Mockery\MockInterface;
use Spatie\Permission\Models\Role;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    $this->knowledgeBase = Section::add('Getting started', SectionType::KnowledgeBase);
    $this->index = '/customer/help/getting-started';
    $this->manage = $this->index.'/articles';
    $this->guide = ['title' => 'Welcome', 'markdown' => 'Start **here** today.', 'published' => 1];
});

/** @throws Throwable */
function articleSearchEngine(): Engine&MockInterface
{
    config([
        'anslet.knowledge-base.storage.driver' => 'disk',
        'anslet.knowledge-base.storage.disk' => 'manuals',
        'filesystems.disks.manuals' => ['driver' => 'local'],
        'anslet.knowledge-base.scout.driver' => 'external',
    ]);
    Storage::fake('manuals');
    $engine = Mockery::mock(Engine::class);
    app(EngineManager::class)->extend('external', fn () => $engine);

    return $engine;
}

it('provides the selected article index settings without publishing Scout config', function (string $driver, array $filter) {
    config(['anslet.knowledge-base.storage.driver' => 'disk', 'anslet.knowledge-base.scout.driver' => $driver, 'scout.driver' => 'database']);
    $this->app->register(AnsletServiceProvider::class, force: true);

    expect(config("scout.$driver.index-settings"))->toBe([
        KnowledgeBaseArticle::class => ['searchableAttributes' => ['title', 'path', 'body', 'category', 'tags', 'intro']] + $filter,
    ])->and(config('scout.driver'))->toBe('database');
})->with([
    ['algolia', ['attributesForFaceting' => ['filterOnly(section_id)']]],
    ['meilisearch', ['filterableAttributes' => ['section_id']]],
]);

it('respects the host Scout settings and leaves unrelated indexes alone', function (string $key) {
    $host = ['searchableAttributes' => ['title'], 'ranking' => ['typo', 'words']];
    config([
        'scout.driver' => 'algolia',
        'anslet.knowledge-base.storage.driver' => 'disk',
        'scout.prefix' => 'host_',
        'anslet.knowledge-base.scout.driver' => null,
        'scout.algolia.index-settings' => ['other' => ['custom' => true], $key => $host],
    ]);
    $this->app->register(AnsletServiceProvider::class, force: true);

    expect(config('scout.algolia.index-settings'))->toBe([
        'other' => ['custom' => true],
        $key => $host + ['attributesForFaceting' => ['filterOnly(section_id)']],
    ])->and(config('scout.meilisearch.index-settings'))->toBe([]);
})->with([KnowledgeBaseArticle::class, 'anslet_knowledge_base_articles', 'host_anslet_knowledge_base_articles']);

it('protects search and article requests after access is revoked and rejects other section types', /** @throws Throwable */ function () {
    $other = Section::add('FAQ', SectionType::Faq);
    $otherUrl = route('anslet.knowledge-base.index', $other);
    $this->get($this->index)->assertRedirect('/sign-in');
    $this->get($this->index.'/intro.md')->assertRedirect('/sign-in');
    $this->get($this->index.'/browse/team')->assertRedirect('/sign-in');
    $this->get($this->index.'/read/intro')->assertRedirect('/sign-in');
    $this->actingAsAdmin()->get($otherUrl)->assertNotFound();
    $this->get($otherUrl.'/intro.md')->assertNotFound();
    $this->get(route('anslet.sections.show', $other).'/browse/team')->assertNotFound();
    $this->get(route('anslet.sections.show', $other).'/read/intro')->assertNotFound();
    $this->knowledgeBase->forceFill(['visibility' => 'hidden'])->save();
    $this->get($this->index)->assertOk();
    $this->get($this->index.'/intro.md')->assertNotFound();
    $this->get($this->index.'/browse/team')->assertNotFound();
    $this->get($this->index.'/read/intro')->assertNotFound();
    config(['anslet.admins.emails' => []]);
    $this->get($this->index.'?query=help')->assertForbidden();
    $this->get($this->index.'/intro.md')->assertForbidden();
    $this->get($this->index.'/browse/team')->assertForbidden();
    $this->get($this->index.'/read/intro')->assertForbidden();
});

it('creates and edits article sections in the dashboard with independent reader and author roles', /** @throws Throwable */ function (SectionType $type) {
    $writer = AnsletRoles::create(['display_name' => 'Writers']);
    $reader = AnsletRoles::create(['display_name' => 'Readers']);
    $details = ['name' => 'Help', 'slug' => 'help', 'type' => $type->value, 'visibility' => 'private', 'roles' => [$reader->key()]];
    $store = route('anslet.sections.store');
    $this->actingAsAdmin()->get('/ops/support')->assertOk()->assertSee($type->label().' authors')
        ->assertSee('name="knowledge_base[author_roles][]"', false)->assertDontSee('storage_disk');
    foreach ([['author_roles' => ['custom-1000']], ['author_roles' => [$writer->key(), $writer->key()]], ['disk' => 'local']] as $bad) {
        $this->post($store, $details + ['knowledge_base' => $bad])->assertSessionHasErrors();
    }
    $this->assertDatabaseCount('anslet_sections', 1);
    $this->post($store, $details + ['knowledge_base' => ['author_roles' => [$writer->key()]]])->assertSessionMissing('errors');
    $section = Section::query()->where('slug', 'help')->sole();
    $edit = route('anslet.sections.update', $section);
    expect($section->roles)->toBe([$reader->key()])->and($section->knowledgeBaseSettings->author_roles)->toBe([$writer->key()]);
    $this->get($edit.'/edit')->assertOk()->assertSee('value="'.$writer->key().'" checked', false)
        ->assertDontSee('source folder')->assertDontSee('reindex');
    $this->put($edit, $details)->assertSessionMissing('errors');
    expect($section->refresh()->knowledgeBaseSettings->author_roles)->toBe([]);
    $this->put($edit, ['type' => 'faq'] + $details)->assertSessionMissing('errors');
    $this->assertDatabaseCount('anslet_knowledge_base_settings', 0);
    $this->post('/customer/help/help/articles', $this->guide)->assertNotFound();
})->with([SectionType::KnowledgeBase, SectionType::Documentation]);

it('restricts authoring to readers with live author roles and to their own articles', /** @throws Throwable */ function (SectionType $type) {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    foreach (['admin', 'sam', 'jo'] as $name) {
        $users[$name] = User::query()->forceCreate(['name' => ucfirst($name), 'email' => $name.'@example.test', 'password' => 'unused']);
    }
    $writers = AnsletRoles::create(['display_name' => 'Writers']);
    $this->knowledgeBase->update(['type' => $type, 'visibility' => 'public']);
    $this->knowledgeBase->knowledgeBaseSettings()->create(['author_roles' => [$writers->key()]]);
    $this->get($this->index)->assertOk()->assertDontSee('New article');
    $this->get($this->manage)->assertRedirect('/sign-in');
    $this->postJson($this->manage, $this->guide)->assertUnauthorized();
    $this->actingAs($users['sam'])->get($this->manage.'/create')->assertForbidden();
    $this->post($this->manage, $this->guide)->assertForbidden();
    AnsletRoles::assign($users['sam'], $writers);
    AnsletRoles::assign($users['jo'], $writers);
    $this->get('/ops/support')->assertForbidden();
    $this->get($this->index)->assertSee('New article');
    $this->get($this->manage.'/create')->assertOk()->assertSee('Article body')->assertDontSee('name="overview"', false);
    $this->post($this->manage, ['overview' => 1] + $this->guide)->assertForbidden();
    $this->post($this->manage, ['published' => 0, 'created_by' => '1', 'author' => 'Forged', 'section_id' => 123] + $this->guide)
        ->assertRedirect($this->manage);
    $article = KnowledgeBaseArticle::query()->sole();
    $url = $this->manage.'/'.$article->id;
    expect($article->created_by)->toBe((string) $users['sam']->getKey())->and($article->author)->toBe($article->created_by);
    $this->get($this->manage)->assertSee('My articles')->assertSee('Welcome')->assertSee('Draft');
    $this->get($url.'/edit')->assertOk()->assertSee('Start **here** today.')->assertDontSee('Delete article')
        ->assertSee('data-toolbar="fixed" data-preset="article"', false)
        ->assertSeeInOrder(['Visual', 'Markdown'])
        ->assertSee('<textarea id="markdown" name="markdown" required', false);
    $this->get($this->index.'/read/welcome')->assertNotFound();
    $this->actingAs($users['jo'])->get($this->manage)->assertDontSee('Welcome');
    $this->get($url.'/edit')->assertNotFound();
    $this->put($url, $this->guide)->assertNotFound();
    $this->actingAs($users['sam'])->put($url, $this->guide)->assertRedirect($this->index.'/read/welcome');
    $this->get($this->index.'/read/welcome')->assertOk()->assertSee('By Sam')->assertSee('Edit article');
    $this->actingAs($users['jo'])->get($this->index.'/read/welcome')->assertOk()->assertDontSee('Edit article')->assertDontSee('sam@example.test');
    $this->actingAs($users['sam'])->delete($url)->assertForbidden();

    $this->knowledgeBase->update(['visibility' => 'private', 'roles' => []]);
    $this->put($url, $this->guide)->assertForbidden();
    $this->knowledgeBase->update(['roles' => [$writers->key()]]);
    $this->get($url.'/edit')->assertOk();
    Gate::define('anslet.read-section', fn () => false);
    $this->post($this->manage, $this->guide)->assertForbidden();
    Gate::define('anslet.read-section', fn () => true);
    $this->knowledgeBase->update(['visibility' => 'hidden']);
    $this->get($url.'/edit')->assertForbidden();
    $this->knowledgeBase->update(['visibility' => 'public']);
    AnsletRoles::remove($users['sam'], $writers);
    $this->put($url, $this->guide)->assertForbidden();
    $this->actingAs($users['admin'])->get($this->manage)->assertSee('All articles')->assertSee('Welcome');
    $this->get($url.'/edit')->assertSee('Delete article');
    $this->put($url, ['title' => 'Revised'] + $this->guide)->assertRedirect($this->index.'/read/welcome');
    expect($article->refresh()->created_by)->toBe((string) $users['sam']->getKey());
    $this->delete($url)->assertRedirect($this->manage);
    $this->get($this->index.'/read/welcome')->assertNotFound();
})->with([SectionType::KnowledgeBase, SectionType::Documentation]);

it('uses current Spatie membership and driver for author permissions', function () {
    $this->loadLaravelMigrations();
    config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $role = Role::create(['name' => 'writers']);
    $user = SpatieUser::query()->forceCreate(['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'unused']);
    $this->knowledgeBase->update(['visibility' => 'registered']);
    $this->knowledgeBase->knowledgeBaseSettings()->create(['author_roles' => ['spatie-'.$role->id]]);
    $user->assignRole($role);
    $this->actingAs($user)->post($this->manage, $this->guide)->assertSessionMissing('errors')->assertRedirect();
    $user->removeRole($role);
    $this->get($this->manage)->assertForbidden();
    $user->assignRole($role);
    config(['anslet.roles.driver' => 'custom']);
    $this->get($this->manage)->assertForbidden();
});

it('uses database storage and database Scout even when the host or package requests another engine', function () {
    config(['scout.driver' => 'collection', 'anslet.knowledge-base.scout.driver' => 'unavailable']);
    expect((new KnowledgeBaseArticle)->searchableUsing())->toBeInstanceOf(DatabaseEngine::class)
        ->and(config('scout.driver'))->toBe('collection');
    $this->actingAsAdmin()->post($this->manage, $this->guide + [
        'folder' => 'team/account', 'category' => 'learning', 'icon' => 'book-open', 'tags' => 'billing, pets, pets',
        'storage_path' => 'private.md', 'storage_disk' => 'unavailable',
    ])->assertSessionMissing('errors')->assertRedirect($this->index.'/read/team/account/welcome');
    $article = KnowledgeBaseArticle::query()->sole();
    expect($article->markdown)->toBe('Start **here** today.')->and($article->body)->toBe('Start here today.')
        ->and($article->storage_path)->toBeNull()->and($article->tags)->toBe(['billing', 'pets']);
    $this->get($this->index)->assertSee('/browse/team')->assertDontSeeText('Welcome');
    $this->get($this->index.'/browse/team')->assertSee('/browse/team/account');
    $this->get($this->index.'/browse/team/account')->assertSee('Welcome')->assertSee('Learning')->assertSee('data-icon="book-open"', false);
    foreach (['account', 'pets', 'learning', 'here', 'welcome'] as $query) {
        $this->get($this->index.'?query='.$query)->assertOk()->assertSeeText('Welcome');
    }
    $this->get($this->index.'/team/account/welcome.md')->assertRedirect($this->index.'/read/team/account/welcome');
    $this->get($this->index.'/read/team/account/welcome')->assertOk()->assertSee('<strong>here</strong>', false);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    expect($article->refresh()->markdown)->toBe($this->guide['markdown']);
});

it('keeps all article text on the private disk and sends only published content to the external engine', /** @throws Throwable */ function (SectionType $type) {
    $this->knowledgeBase->update(['type' => $type]);
    $engine = articleSearchEngine();
    $files = Storage::disk('manuals');
    $this->actingAsAdmin()->post($this->manage, ['published' => 0] + $this->guide)->assertSessionMissing('errors');
    $article = KnowledgeBaseArticle::query()->sole();
    $path = $article->storage_path;
    $url = $this->manage.'/'.$article->id;
    expect($article->storage_disk)->toBe('manuals')->and($path)->toStartWith('anslet/knowledge-base/')->toEndWith('.md')
        ->and($files->get($path))->toBe($this->guide['markdown'])->and($files->getVisibility($path))->toBe('private')
        ->and($article->toSearchableArray())->toBe([])->and($article->markdown)->toBe('')->and($article->body)->toBe('')
        ->and($article->intro)->toBeNull()->and($article->toArray())->not->toHaveKey('storage_path');
    $this->get($url.'/edit')->assertOk()->assertSee('Start **here** today.');
    $engine->shouldReceive('update')->once()->withArgs(function ($models) {
        $entry = $models->sole();
        expect($entry->toSearchableArray()['body'])->toBe('Start here today.')
            ->and($entry->toSearchableArray())->not->toHaveKeys(['author', 'storage_path', 'created_by', 'markdown'])
            ->and($entry->scoutMetadata()['section_id'])->toBe($this->knowledgeBase->id);

        return true;
    });
    $this->put($url, $this->guide)->assertRedirect($this->index.'/read/welcome');
    expect($files->exists($path))->toBeFalse();
    $this->get($this->index)->assertOk()->assertSeeText('Start here today.');
    $this->get($this->index.'/read/welcome')->assertOk()->assertSee('<strong>here</strong>', false);
    $this->knowledgeBase->update(['slug' => 'new-url']);
    $this->get('/customer/help/new-url/read/welcome')->assertOk()->assertSee('Start');
    $this->knowledgeBase->update(['slug' => 'getting-started']);
    $engine->shouldReceive('delete')->once()->withArgs(fn ($models) => $models->sole()->id === $article->id);
    $this->put($url, ['published' => 0, 'markdown' => 'Private revision'] + $this->guide)->assertRedirect($this->manage);
    $this->get($this->index.'/read/welcome')->assertNotFound();
    $this->get($this->index.'/welcome.md')->assertNotFound();
    $this->get($this->index)->assertDontSeeText('Welcome');
    expect($files->allFiles())->toBe([$article->refresh()->storage_path])
        ->and($files->get($article->storage_path))->toBe('Private revision');
    $row = DB::table('anslet_knowledge_base_articles')->first();
    expect(json_encode($row))->not->toContain('Private revision', 'Start here');
})->with([SectionType::KnowledgeBase, SectionType::Documentation]);

it('rejects local Scout engines for disk storage', function (string $driver) {
    config(['anslet.knowledge-base.storage.driver' => 'disk', 'anslet.knowledge-base.scout.driver' => $driver]);
    expect(fn () => (new KnowledgeBaseArticle)->searchableUsing())->toThrow(LogicException::class, 'external Scout driver');
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
})->with(['database', 'collection', 'null']);

it('rejects unknown storage and missing or public disks instead of falling back', function () {
    config(['anslet.knowledge-base.storage.driver' => 'other']);
    expect(fn () => KnowledgeBaseStorage::disk())->toThrow(LogicException::class, 'database or disk');
    config(['anslet.knowledge-base.storage.driver' => 'disk', 'anslet.knowledge-base.storage.disk' => 'missing']);
    expect(fn () => KnowledgeBaseStorage::disk())->toThrow(LogicException::class, 'private disk');
    config(['filesystems.disks.missing' => ['driver' => 'local', 'visibility' => 'public']]);
    expect(fn () => KnowledgeBaseStorage::disk())->toThrow(LogicException::class, 'private disk');
});

it('preserves the existing snapshot and IDs when moving storage in either direction', /** @throws Throwable */ function () {
    $this->actingAsAdmin()->post($this->manage, ['intro' => 'Start in seconds'] + $this->guide)->assertSessionMissing('errors');
    $article = KnowledgeBaseArticle::query()->sole();
    $engine = articleSearchEngine();
    $engine->shouldReceive('update')->twice()->withArgs(fn ($entries) => $entries->sole()->toSearchableArray()['body'] === 'Start here today.');
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    $this->artisan('anslet:knowledge-base:index --move')->assertSuccessful();
    $this->get($this->index.'/read/welcome')->assertOk()->assertSee('Start');
    expect($article->refresh()->markdown)->toBe('')->and($article->body)->toBe('')->and($article->intro)->toBeNull()
        ->and(KnowledgeBaseStorage::intro($article))->toBe('Start in seconds');
    $path = $article->storage_path;
    $this->artisan('anslet:knowledge-base:index --move')->assertSuccessful();
    expect($article->refresh()->storage_path)->toBe($path);
    config(['anslet.knowledge-base.storage.driver' => 'database']);
    $this->artisan('anslet:knowledge-base:index --move')->assertSuccessful();
    expect($article->refresh()->storage_path)->toBeNull()->and($article->markdown)->toBe($this->guide['markdown'])
        ->and($article->intro)->toBe('Start in seconds')->and($article->body)->toBe('Start here today.')->and(Storage::disk('manuals')->exists($path))->toBeFalse();
    $this->get($this->index.'?query=today')->assertSeeText('Welcome');
});

it('rolls back the new private file without losing the old publication', /** @throws Throwable */ function () {
    $engine = articleSearchEngine();
    $engine->shouldReceive('update')->once();
    $this->actingAsAdmin()->post($this->manage, $this->guide)->assertSessionMissing('errors');
    $article = KnowledgeBaseArticle::query()->sole();
    $path = $article->storage_path;
    DB::beginTransaction();
    try {
        KnowledgeBaseStorage::write($article, 'Should roll back', 'New summary');
        $article->saveQuietly();
    } finally {
        DB::rollBack();
    }
    expect($article->refresh()->storage_path)->toBe($path)
        ->and(Storage::disk('manuals')->allFiles())->toBe([$path])
        ->and(KnowledgeBaseStorage::read($article))->toBe($this->guide['markdown']);
});

it('honours the host queue and removes the disk file on administrator deletion', /** @throws Throwable */ function () {
    Queue::fake();
    config(['scout.queue' => true]);
    articleSearchEngine();
    $this->actingAsAdmin()->post($this->manage, $this->guide)->assertSessionMissing('errors');
    Queue::assertPushed(MakeSearchable::class, 1);
    $this->delete($this->manage.'/'.KnowledgeBaseArticle::query()->sole()->id)->assertRedirect($this->manage);
    Queue::assertPushed(RemoveFromSearch::class, 1);
    expect(Storage::disk('manuals')->allFiles())->toBe([]);
});

it('keeps drafts, future pages and inaccessible sections out of browsing, search, shortcuts and direct links', /** @throws Throwable */ function () {
    $this->knowledgeBase->update(['visibility' => 'public']);
    Section::add('Start', SectionType::SupportHome, visibility: SectionVisibility::Public);
    $other = Section::add('Staff', SectionType::KnowledgeBase, visibility: SectionVisibility::Hidden);
    $this->actingAsAdmin()->post($this->manage, ['published' => 0, 'folder' => 'secret'] + $this->guide)->assertSessionMissing('errors');
    $draft = KnowledgeBaseArticle::query()->sole();
    $this->post($this->manage, ['title' => 'Scheduled'] + $this->guide);
    KnowledgeBaseArticle::query()->where('slug', 'scheduled')->update(['publish_date' => '2999-01-01']);
    $this->post($this->manage, ['title' => 'Published'] + $this->guide);
    $this->post(route('anslet.articles.store', $other), ['title' => 'Staff guide'] + $this->guide);
    $url = route('anslet.articles.update', [$other, $draft]);
    $this->get($url.'/edit')->assertNotFound();
    $this->put($url, $this->guide)->assertNotFound();
    $this->delete($url)->assertNotFound();
    $this->actingAsGuest();
    foreach ([$this->index, $this->index.'?query=here', '/customer/help/start', '/customer/help/start?query=here'] as $path) {
        $this->get($path)->assertOk()->assertSeeText('Published')->assertDontSeeText('Welcome')
            ->assertDontSeeText('Scheduled')->assertDontSeeText('Staff guide')->assertDontSee('/browse/secret');
    }
    foreach (['browse/secret', 'read/secret/welcome', 'secret/welcome.md', 'read/scheduled'] as $path) {
        $this->get($this->index.'/'.$path)->assertNotFound();
    }
    $engine = articleSearchEngine();
    $hits = KnowledgeBaseArticle::query()->pluck('id')->all();
    $engine->shouldReceive('paginate')->once()->withArgs(fn ($builder) => $builder->wheres[0]['value'] === $this->knowledgeBase->id)->andReturn($hits);
    $engine->shouldReceive('map')->once()->andReturnUsing(fn ($builder, $ids, $model) => $model->getScoutModelsByIds($builder, $ids));
    $engine->shouldReceive('getTotalCount')->andReturn(count($hits));
    $engine->shouldReceive('mapIdsFrom')->andReturn(collect($hits));
    $this->get($this->index.'?query=here')->assertOk()->assertSeeText('Published')->assertDontSeeText('Welcome')
        ->assertDontSeeText('Scheduled')->assertDontSeeText('Staff guide');
});

it('renders an overview, nested links and safe Markdown without exposing draft overviews', function () {
    $this->knowledgeBase->update(['visibility' => 'public']);
    $this->actingAsAdmin()->post($this->manage, ['folder' => 'team'] + $this->guide);
    $this->post($this->manage, ['folder' => 'team', 'overview' => 1, 'title' => 'Team basics',
        'markdown' => '[Start now](welcome.md#start) <script>alert(1)</script> [Bad](javascript:alert(1))',
    ] + $this->guide)->assertRedirect($this->index.'/browse/team');
    $overview = KnowledgeBaseArticle::query()->whereNull('slug')->sole();
    $this->get($this->index)->assertSee('Team basics');
    $this->get($this->index.'/browse/team')->assertSee('Team basics')->assertSee('/read/team/welcome#start')
        ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('javascript:alert(1)', false);
    $this->put($this->manage.'/'.$overview->id, ['published' => 0, 'title' => 'Confidential'] + $this->guide)->assertRedirect($this->manage);
    $this->actingAsGuest()->get($this->index)->assertDontSeeText('Confidential');
    $this->get($this->index.'/browse/team')->assertDontSeeText('Confidential')->assertSeeText('Welcome');
});

it('rejects bad submissions and prevents duplicate URLs and type changes even for drafts', function () {
    $this->actingAsAdmin()->post($this->manage, ['folder' => '../secret', 'published' => 'yes', 'icon' => '../file'])
        ->assertSessionHasErrors(['title', 'markdown', 'folder', 'published', 'icon']);
    $this->post($this->manage, ['published' => 0] + $this->guide)->assertSessionMissing('errors');
    $this->post($this->manage, $this->guide)->assertSessionHasErrors('title');
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 1);
    $this->put(route('anslet.sections.update', $this->knowledgeBase), ['type' => 'faq', 'name' => 'Guides', 'slug' => 'guides'])
        ->assertSessionHasErrors('type');
});

it('paginates matching articles and preserves the search query', function () {
    $this->actingAsAdmin();
    foreach (range(1, 16) as $i) {
        $this->post($this->manage, ['title' => "Account $i"] + $this->guide)->assertSessionMissing('errors');
    }
    $this->get($this->index.'?query=account')->assertOk()->assertSee('Page 1 of 2')->assertSee('query=account');
    $this->get($this->index.'?query=account&page=2')->assertOk()->assertSee('Page 2 of 2');
    $this->get($this->index.'?query[]=invalid')->assertSessionHasErrors('query');
});

it('preserves a legacy snapshot on upgrade without trusting its byline for ownership', /** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class]);
    $user = User::query()->forceCreate(['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'unused']);
    $writers = AnsletRoles::create(['display_name' => 'Writers']);
    AnsletRoles::assign($user, $writers);
    $this->knowledgeBase->update(['visibility' => 'public']);
    $migration = require __DIR__.'/../../database/migrations/2026_12_27_000014_manage_knowledge_base_content.php';
    $migration->down();
    $sectionId = $this->knowledgeBase->id;
    $folderId = KnowledgeBaseArticle::documentId($sectionId, '');
    $id = KnowledgeBaseArticle::documentId($sectionId, 'Before.markdown');
    $image = KnowledgeBaseArticle::documentId($sectionId, 'img/summary.png');
    DB::table('anslet_knowledge_base_folders')->insert(['id' => $folderId, 'section_id' => $sectionId, 'path' => '']);
    DB::table('anslet_knowledge_base_images')->insert([
        'id' => $image, 'section_id' => $sectionId, 'path' => 'img/summary.png', 'data_uri' => 'data:image/png;base64,dGVzdA==',
    ]);
    DB::table('anslet_knowledge_base_articles')->insert([
        'id' => $id, 'section_id' => $sectionId, 'folder_id' => $folderId,
        'path' => 'Before.markdown', 'slug' => 'before', 'title' => 'Before', 'intro' => 'Custom summary',
        'author' => (string) $user->getKey(), 'markdown' => '![Summary](img/summary.png) Earlier content', 'body' => 'Earlier content',
        'inline_images' => json_encode(['img/summary.png' => $image]),
    ]);
    $migration->up();
    $this->knowledgeBase->knowledgeBaseSettings()->create(['author_roles' => [$writers->key()]]);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->get($this->index)->assertOk()->assertSeeText('Custom summary');
    $this->get($this->index.'/Before.markdown')->assertRedirect($this->index.'/read/before');
    $this->get($this->index.'/read/before')->assertOk()->assertSeeText('Earlier content')->assertSeeText('By Sam')
        ->assertSee('data:image/png;base64,dGVzdA==', false);
    $this->actingAs($user)->get($this->manage.'/'.$id.'/edit')->assertNotFound();
    $this->put($this->manage.'/'.$id, $this->guide)->assertNotFound();
    $this->actingAsAdmin()->get($this->manage.'/'.$id.'/edit')->assertOk()->assertSee('Custom summary')->assertSee('Earlier content');
    $this->put($this->manage.'/'.$id, ['markdown' => '![Summary](img/summary.png#anslet-width=200)'] + $this->guide)
        ->assertSessionMissing('errors');
    $this->get($this->index.'/read/before')->assertSee('width="200" src="data:image/png;base64,dGVzdA=="', false);
});

it('does not import files placed on a disk and fails a move if a managed file is missing', /** @throws Throwable */ function () {
    $engine = articleSearchEngine();
    $engine->shouldReceive('update')->once();
    $files = Storage::disk('manuals');
    $files->put('anslet/knowledge-base/rogue.md', 'Unmanaged');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
    $this->actingAsAdmin()->post($this->manage, $this->guide)->assertSessionMissing('errors');
    $article = KnowledgeBaseArticle::query()->sole();
    $path = $article->storage_path;
    $files->delete($path);
    config(['anslet.knowledge-base.storage.driver' => 'database']);
    $this->artisan('anslet:knowledge-base:index --move')->assertFailed();
    expect($article->refresh()->storage_path)->toBe($path)->and($article->storage_disk)->toBe('manuals');
});

it('keeps rejected disk drafts on screen without flashing article text to a database-backed session', /** @throws Throwable */ function () {
    articleSearchEngine();
    $invalid = ['title' => '', 'intro' => 'Private summary', 'markdown' => 'Private <draft>', 'published' => 0];
    $this->actingAsAdmin()->post($this->manage, $invalid)->assertUnprocessable()
        ->assertSee('Private summary')->assertSee('Private <draft>')->assertDontSee('Private <draft>', false)
        ->assertSeeInOrder(['id="title"', 'aria-invalid="true"', 'aria-describedby="title-error"', 'role="alert"', 'id="title-error"', 'id="folder"'], false)
        ->assertSessionMissing('_old_input');
    $this->postJson($this->manage, $invalid)->assertUnprocessable()->assertJsonValidationErrors('title')
        ->assertSessionMissing('_old_input');
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
    expect(Storage::disk('manuals')->allFiles())->toBe([]);
});

function articleImageFile(): File
{
    return UploadedFile::fake()->createWithContent('screenshot.png', base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFAAH/VscvDQAAAABJRU5ErkJggg=='
    ));
}

it('serves uploaded images only to eligible readers and persists proportional widths', /** @throws Throwable */ function (SectionType $type) {
    $this->knowledgeBase->update(['type' => $type, 'visibility' => 'public']);
    $url = $this->manage.'/images';
    $this->postJson($url)->assertUnauthorized();
    $this->actingAsAdmin()->get($this->manage.'/create')->assertSee('data-upload-url=', false)->assertSee('image-file');
    $src = $this->postJson($url, ['image' => articleImageFile()])->assertCreated()->json('src');
    $file = KnowledgeBaseImage::query()->sole();
    expect($src)->toBe('anslet-image:'.$file->id)->and($file->article_id)->toBeNull();
    $path = $url.'/'.$file->id;
    $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent(articleImageFile()->get());
    $this->actingAsGuest()->get($path)->assertNotFound();
    $body = "![Details]($src#anslet-width=324) and ![Other](https://example.test/p.png#part&anslet-width=120)";
    $data = ['markdown' => $body] + $this->guide;
    $this->actingAsAdmin()->post($this->manage, ['published' => 0] + $data)->assertSessionMissing('errors');
    $article = KnowledgeBaseArticle::query()->sole();
    expect($article->markdown)->toBe($body)->and($file->refresh()->article_id)->toBe($article->id)
        ->and($file->expires_at)->toBeNull();
    $this->actingAsGuest()->get($path)->assertNotFound();
    $this->actingAsAdmin()->get($path)->assertOk();
    $this->postJson($this->manage, ['title' => 'Second'] + $data)->assertJsonValidationErrors('markdown');
    $this->put($this->manage.'/'.$article->id, $data)->assertSessionMissing('errors');
    $this->actingAsGuest()->get($path)->assertOk();
    $this->get($this->index.'/read/welcome')->assertOk()
        ->assertSee('width="324" src="'.url($path).'" alt="Details"', false)
        ->assertSee('width="120" src="https://example.test/p.png#part"', false)
        ->assertDontSee('anslet-image:');
    $article->forceFill(['publish_date' => today()->addDay()])->saveQuietly();
    $this->get($path)->assertNotFound();
    $this->actingAsAdmin()->put($this->manage.'/'.$article->id, ['markdown' => "`![sample]($src)`"] + $this->guide)
        ->assertSessionMissing('errors');
    $this->get($path)->assertNotFound();
    expect(KnowledgeBaseImage::query()->count())->toBe(0);
})->with([SectionType::KnowledgeBase, SectionType::Documentation]);

it('checks image type, size, dimensions and managed references on the server', /** @throws Throwable */ function () {
    $this->actingAsAdmin();
    foreach ([
        UploadedFile::fake()->createWithContent('bad.jpg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        articleImageFile()->size(1025),
        UploadedFile::fake()->createWithContent('wide.png', substr_replace(articleImageFile()->get(), pack('N', 2049), 16, 4)),
    ] as $invalid) {
        $this->postJson($this->manage.'/images', ['image' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('image');
    }
    expect(KnowledgeBaseImage::query()->count())->toBe(0);
    foreach (['blob:https://example.test/one', 'data:image/png;base64,aA==', 'anslet-image:invalid'] as $src) {
        $this->postJson($this->manage, ['markdown' => "![]($src)"] + $this->guide)->assertJsonValidationErrors('markdown');
    }
});

it('isolates pending files by author and section and expires abandoned uploads', /** @throws Throwable */ function () {
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class]);
    $this->knowledgeBase->update(['visibility' => 'public']);
    $other = Section::add('Other', SectionType::Documentation);
    $writer = User::query()->forceCreate(['id' => 2, 'name' => 'Jo', 'email' => 'jo@example.test', 'password' => 'unused']);
    $url = $this->manage.'/images';
    $this->actingAs($writer)->postJson($url, ['image' => articleImageFile()])->assertForbidden();
    $role = AnsletRoles::create(['display_name' => 'Writers']);
    $this->knowledgeBase->knowledgeBaseSettings()->create(['author_roles' => [$role->key()]]);
    AnsletRoles::assign($writer, $role);
    $src = $this->postJson($url, ['image' => articleImageFile()])->assertCreated()->json('src');
    $id = KnowledgeBaseImage::query()->sole()->id;
    $data = ['markdown' => "![]($src)"] + $this->guide;
    $this->actingAsAdmin()->get($url.'/'.$id)->assertNotFound();
    $this->postJson($this->manage, $data)->assertJsonValidationErrors('markdown');
    $this->get(route('anslet.articles.image', [$other, $id]))->assertNotFound();
    $this->postJson(route('anslet.articles.store', $other), $data)->assertJsonValidationErrors('markdown');
    $this->travel(25)->hours();
    $this->actingAs($writer)->get($url.'/'.$id)->assertNotFound();
    $this->postJson($this->manage, $data)->assertJsonValidationErrors('markdown');
    $this->postJson($url, ['image' => articleImageFile()])->assertCreated();
    expect(KnowledgeBaseImage::query()->find($id))->toBeNull();
});

it('moves uploaded images with article storage and removes private files on deletion', /** @throws Throwable */ function () {
    $this->actingAsAdmin();
    $src = $this->postJson($this->manage.'/images', ['image' => articleImageFile()])->assertCreated()->json('src');
    $this->post($this->manage, ['published' => 0, 'markdown' => "![]($src)"] + $this->guide)->assertSessionMissing('errors');
    $file = KnowledgeBaseImage::query()->sole();
    $engine = articleSearchEngine();
    $engine->shouldReceive('delete')->once();
    $this->artisan('anslet:knowledge-base:index --move')->assertSuccessful();
    expect($file->refresh()->data_uri)->toBe('')->and(Storage::disk('manuals')->get($file->path))->toBe(articleImageFile()->get());
    $this->get($this->manage.'/images/'.$file->id)->assertContent(articleImageFile()->get());
    $this->delete($this->manage.'/'.$file->article_id)->assertRedirect();
    Storage::disk('manuals')->assertMissing($file->path);
    expect(KnowledgeBaseImage::query()->count())->toBe(0);
});

it('keeps pending uploads on the private disk and preserves them when moving back to the database', /** @throws Throwable */ function () {
    articleSearchEngine();
    $this->actingAsAdmin();
    $url = $this->manage.'/images';
    $src = $this->postJson($url, ['image' => articleImageFile()])->assertCreated()->json('src');
    $file = KnowledgeBaseImage::query()->sole();
    $path = $file->path;
    expect($file->data_uri)->toBe('')->and(Storage::disk('manuals')->getVisibility($path))->toBe('private');
    config(['anslet.knowledge-base.storage.driver' => 'database']);
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    $this->artisan('anslet:knowledge-base:index --move')->assertSuccessful();
    Storage::disk('manuals')->assertMissing($path);
    $this->post($this->manage, ['markdown' => "![]($src)"] + $this->guide)->assertSessionMissing('errors');
    $this->get($url.'/'.$file->id)->assertContent(articleImageFile()->get());
    $this->knowledgeBase->update(['visibility' => 'hidden']);
    $this->actingAsGuest()->getJson($url.'/'.$file->id)->assertUnauthorized();
});
