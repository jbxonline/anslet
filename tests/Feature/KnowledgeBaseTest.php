<?php

use Anslet\AnsletServiceProvider;
use Anslet\Enums\SectionType;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\CollectionEngine;
use Laravel\Scout\Engines\DatabaseEngine;
use Laravel\Scout\Engines\Engine;
use Laravel\Scout\Jobs\MakeSearchable;
use Laravel\Scout\Jobs\RemoveFromSearch;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->section = Section::add('Getting started', SectionType::KnowledgeBase);
    $this->index = '/ops/support/sections/'.$this->section->id.'/knowledge-base';
    $this->base = 'storage/framework/testing/kb-'.Str::random(10);
    $this->path = $this->base.'/{slug}';
    $this->root = base_path($this->base);
    $this->folder = $this->root.'/getting-started';
    File::ensureDirectoryExists($this->folder);
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('shows the repository folder and indexing instructions for an empty section', function () {
    expect((new KnowledgeBaseArticle)->searchableUsing())->toBeInstanceOf(DatabaseEngine::class);
    $this->actingAsAdmin()->get('/ops/support')->assertSee(url($this->index));
    $this->get($this->index)->assertOk()
        ->assertSee('No articles indexed yet')
        ->assertSee('/docs/knowledgebase/getting-started/')
        ->assertSee('php artisan anslet:knowledge-base:index');
});

it('reads a literal path directly without appending the section slug', function () {
    $path = '/'.$this->base.'/blah';
    config(['anslet.knowledge_base.path' => $path]);
    File::makeDirectory($this->root.'/blah');
    File::put($this->root.'/blah/intro.md', "# Welcome\n\nDirect folder");
    File::put($this->folder.'/ignored.md', '# Wrong folder');

    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    expect(KnowledgeBaseArticle::query()->sole()->path)->toBe('intro.md');
    $this->actingAsAdmin()->get($this->index)->assertOk()
        ->assertSee($path.'/')->assertDontSee($path.'/getting-started/')->assertSee('Welcome');
    $this->get($this->index.'/intro.md')->assertOk()->assertSee('Direct folder');
});

it('allows individual sections to override the path independently of the default folder', function () {
    $staff = Section::add('Staff', SectionType::KnowledgeBase);
    config([
        'anslet.knowledge_base.path' => $this->path,
        'anslet.knowledge_base.section_paths' => ['staff' => '/'.$this->base.'/internal/handbook'],
    ]);
    File::ensureDirectoryExists($this->root.'/internal/handbook');
    File::put($this->root.'/internal/handbook/intro.md', '# Staff guide');
    File::put($this->folder.'/intro.md', '# Welcome');

    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index)->assertSee('Welcome')->assertDontSee('Staff guide');
    $this->get(route('anslet.knowledge-base.index', $staff))->assertOk()
        ->assertSee('/internal/handbook/')->assertSee('Staff guide')->assertDontSee('Welcome');

    config(['anslet.knowledge_base.section_paths.staff' => '/'.$this->base.'/getting-started']);
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    $this->assertDatabaseHas('anslet_knowledge_base_articles', ['section_id' => $staff->id, 'title' => 'Staff guide']);
});

it('indexes nested Markdown under section slugs and renders the indexed version safely', function () {
    config(['anslet.knowledge_base.path' => '/'.$this->path.'/']);
    File::makeDirectory($this->folder.'/account');
    $path = $this->folder.'/account/first steps.MD';
    File::put($path, <<<'MD'
    # Your **first** login & setup

    Choose a **passphrase** and read [the guide](../more-help.markdown).

    <script>alert(1)</script>

    [bad](javascript:alert(2))
    MD);
    File::put($this->folder.'/more-help.markdown', "See the help desk.\n");
    File::put($this->folder.'/.secret.md', 'Hidden');
    File::put($this->folder.'/notes.txt', 'Wrong extension');
    File::put($this->root.'/loose.md', 'Outside the section');
    symlink($this->root.'/loose.md', $this->folder.'/link.md');
    Section::add('Billing', SectionType::Faq);
    File::makeDirectory($this->root.'/billing');
    File::put($this->root.'/billing/faq.md', 'Wrong type');

    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 2);
    $this->assertDatabaseHas('anslet_knowledge_base_articles', [
        'title' => 'Your first login & setup',
        'path' => 'account/first steps.MD',
        'body' => "Choose a passphrase and read the guide.\nbad",
    ]);
    File::delete($path);
    $this->actingAsAdmin()->get($this->index)->assertOk()
        ->assertSee('More Help')->assertSee('Your first login & setup')
        ->assertSee(url($this->index.'/account/first%20steps.MD'));
    $this->get($this->index.'/account/first%20steps.MD')->assertOk()
        ->assertSee('<h1>Your first login &amp; setup</h1>', false)
        ->assertSee('<strong>passphrase</strong>', false)
        ->assertSee('href="../more-help.markdown"', false)
        ->assertDontSee('<script>', false)->assertDontSee('javascript:', false);
    $this->get($this->index.'/link.md')->assertNotFound();
});

it('handles route placeholders and reserved characters in documentation filenames', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/user {id} #1.md', '# Look up a user');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();

    $url = $this->index.'/user%20%7Bid%7D%20%231.md';
    $this->actingAsAdmin()->get($this->index)->assertOk()->assertSee(url($url));
    $this->get($url)->assertOk()->assertSee('Look up a user');
});

it('updates, renames and prunes articles on a repeatable rebuild', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/intro.md', '# Welcome');
    File::put($this->folder.'/old.md', '# Move me');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $id = KnowledgeBaseArticle::query()->where('title', 'Welcome')->sole()->id;

    File::put($this->folder.'/intro.md', "# Updated\n\nNew content");
    File::move($this->folder.'/old.md', $this->folder.'/new.md');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 2);
    $this->assertDatabaseHas('anslet_knowledge_base_articles', ['id' => $id, 'title' => 'Updated', 'body' => 'New content']);
    $this->actingAsAdmin()->get($this->index.'/old.md')->assertNotFound();
    $this->get($this->index.'/new.md')->assertOk();

    File::deleteDirectory($this->folder);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
});

it('preserves the previous index on a configuration error', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/intro.md', '# Keep me');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    File::delete($this->folder.'/intro.md');

    config(['anslet.knowledge_base.scout.driver' => 'unknown']);
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    config(['anslet.knowledge_base.scout.driver' => 'database']);
    foreach (['', '../', $this->path.'/missing'] as $path) {
        config(['anslet.knowledge_base.path' => $path]);
        $this->artisan('anslet:knowledge-base:index')->assertFailed();
    }
    $this->assertDatabaseHas('anslet_knowledge_base_articles', ['title' => 'Keep me']);
});

it('can follow the host Scout engine or override it for knowledge base articles only', function () {
    config(['scout.driver' => 'collection', 'anslet.knowledge_base.scout.driver' => null]);
    $article = new KnowledgeBaseArticle;
    expect($article->searchableUsing())->toBeInstanceOf(CollectionEngine::class);

    config(['anslet.knowledge_base.scout.driver' => 'database']);
    expect($article->searchableUsing())->toBeInstanceOf(DatabaseEngine::class)
        ->and(app(EngineManager::class)->engine())->toBeInstanceOf(CollectionEngine::class);
});

it('provides the selected article index settings without publishing Scout config', function (string $driver, array $filter) {
    config(['anslet.knowledge_base.scout.driver' => $driver, 'scout.driver' => 'database']);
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
        'scout.prefix' => 'host_',
        'anslet.knowledge_base.scout.driver' => null,
        'scout.algolia.index-settings' => ['other' => ['custom' => true], $key => $host],
    ]);
    $this->app->register(AnsletServiceProvider::class, force: true);

    expect(config('scout.algolia.index-settings'))->toBe([
        'other' => ['custom' => true],
        $key => $host + ['attributesForFaceting' => ['filterOnly(section_id)']],
    ])->and(config('scout.meilisearch.index-settings'))->toBe([]);
})->with([KnowledgeBaseArticle::class, 'anslet_knowledge_base_articles', 'host_anslet_knowledge_base_articles']);

it('limits browsing, search and direct links to the selected section', function (string $driver) {
    config([
        'anslet.knowledge_base.path' => $this->path,
        'anslet.knowledge_base.scout.driver' => $driver,
        'scout.driver' => 'null',
    ]);
    Section::add('Staff', SectionType::KnowledgeBase);
    File::makeDirectory($this->root.'/staff');
    File::put($this->root.'/staff/intro.md', "# Internal\n\nPassword");
    File::put($this->root.'/staff/private.md', '# Private');
    File::put($this->folder.'/intro.md', "# Welcome\n\nReset your **password**.");
    File::put($this->folder.'/access.md', '# Sign in');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index)->assertOk()
        ->assertSee('Welcome')->assertSee('Sign in')->assertDontSee('Internal')->assertDontSee('Private');
    $this->get($this->index.'?query=PaSsWoRd')->assertOk()
        ->assertSee('Welcome')->assertDontSee('Internal')->assertDontSee('Sign in');
    $this->get($this->index.'?query=access')->assertSee('Sign in')->assertDontSee('Welcome');
    $this->get($this->index.'?query=Private')->assertSee('No matching articles');
    $this->get($this->index.'?query='.$this->section->id)->assertSee('No matching articles');
    $this->get($this->index.'/intro.md')->assertOk()->assertSee('Welcome')->assertDontSee('Internal');
    $this->get($this->index.'/private.md')->assertNotFound();

    File::delete($this->folder.'/intro.md');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->get($this->index.'?query=Password')->assertSee('No matching articles');
})->with(['database', 'collection']);

it('populates Scout on a driver switch and removes inactive sections from both indexes', function () {
    config(['anslet.knowledge_base.path' => $this->path, 'scout.prefix' => 'host_']);
    File::put($this->folder.'/start.md', "# Welcome\n\n**Hello**");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $id = KnowledgeBaseArticle::query()->sole()->id;

    $engine = $this->mock(Engine::class);
    app(EngineManager::class)->extend('test', fn () => $engine);
    config(['anslet.knowledge_base.scout.driver' => 'test']);
    $engine->shouldReceive('update')->once()->withArgs(function ($articles) {
        $article = $articles->sole();
        expect($article)->toBeInstanceOf(KnowledgeBaseArticle::class)
            ->and($article->searchableAs())->toBe('host_anslet_knowledge_base_articles')
            ->and($article->toSearchableArray())->toBe([
                'title' => 'Welcome', 'path' => 'start.md', 'body' => 'Hello',
                'category' => null, 'tags' => [], 'intro' => 'Hello',
            ])
            ->and($article->scoutMetadata())->toBe(['section_id' => $this->section->id, 'published' => true, 'publish_date' => null]);

        return true;
    });
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();

    $engine->shouldReceive('delete')->once()->withArgs(fn ($articles) => $articles->sole()->id === $id);
    $this->section->forceFill(['is_active' => false])->save();
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
});

it('honours the host queue for external Scout updates and deletions', function () {
    Queue::fake();
    config(['anslet.knowledge_base.path' => $this->path, 'scout.queue' => true]);
    File::put($this->folder.'/start.md', '# Welcome');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Queue::assertNothingPushed();

    $engine = $this->mock(Engine::class);
    app(EngineManager::class)->extend('test', fn () => $engine);
    config(['anslet.knowledge_base.scout.driver' => 'test']);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Queue::assertPushed(MakeSearchable::class, 1);

    File::delete($this->folder.'/start.md');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Queue::assertPushed(RemoveFromSearch::class, 1);
});

it('searches titles, paths and body text through the default Scout engine', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/intro.md', "# Account\n\nGet a 30% discount!");
    File::put($this->folder.'/sales.md', "# Discounts\n\nCheck promotion_code");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index.'?query=discount')->assertSee('Discounts')->assertSee('Account');
    $this->get($this->index.'?query=account')->assertSee('Account')->assertDontSee('Discounts');
    $this->get($this->index.'?query=get+a+30')->assertSee('Account')->assertDontSee('Discounts');
    $this->get($this->index.'?query=sales')->assertSee('Discounts')->assertDontSee('Account');
    $this->getJson($this->index.'?query[]=abc')->assertUnprocessable();
});

it('keeps the search query across pages and indexes multiple batches', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    foreach (range(10, 60) as $number) {
        File::put($this->folder."/guide-$number.md", "# Guide $number");
    }
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index.'?query=guide')->assertOk()
        ->assertSee('Page 1 of 4')->assertSee('query=guide&page=2')
        ->assertViewHas('articles', fn ($articles) => $articles->total() === 51 && $articles->count() === 15);
    $this->get($this->index.'?query=guide&page=4')->assertOk()->assertSee('Page 4 of 4')
        ->assertViewHas('articles', fn ($articles) => $articles->count() === 6);
});

it('rolls back earlier batches if another section points at a symlink', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/original.md', '# Original');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Section::add('Other', SectionType::KnowledgeBase);
    symlink($this->folder, $this->root.'/other');
    foreach (range(1, 50) as $number) {
        File::put($this->folder."/new-$number.md", '# New');
    }

    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    expect(KnowledgeBaseArticle::query()->sole()->title)->toBe('Original');
});

it('protects search and article requests after access is revoked and rejects other section types', function () {
    $other = Section::add('FAQ', SectionType::Faq);
    $otherUrl = route('anslet.knowledge-base.index', $other);
    $this->get($this->index)->assertRedirect('/sign-in');
    $this->get($this->index.'/intro.md')->assertRedirect('/sign-in');
    $this->actingAsAdmin()->get($otherUrl)->assertNotFound();
    $this->get($otherUrl.'/intro.md')->assertNotFound();
    $this->section->forceFill(['is_active' => false])->save();
    $this->get($this->index)->assertNotFound();
    $this->get($this->index.'/intro.md')->assertNotFound();
    config(['anslet.admins.emails' => []]);
    $this->get($this->index.'?query=help')->assertForbidden();
    $this->get($this->index.'/intro.md')->assertForbidden();
});
