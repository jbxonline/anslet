<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\Anslet;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\FeedEntry;
use Anslet\Models\FeedReply;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

pest()->use(WithCustomPath::class);

const TEST_FEED_DETAILS = ['name' => 'Release notes', 'slug' => 'news', 'type' => 'channel'];

const TEST_FEED_SETTINGS = ['posting' => 'nobody', 'allow_system' => 1, 'publishing_key' => 'product-updates', 'allow_reactions' => 1, 'allow_replies' => 1];

beforeEach(function () {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    Schema::table('users', fn (Blueprint $table) => $table->string('handle')->nullable());
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    $this->admin = User::query()->forceCreate([
        'name' => 'Alex Admin', 'handle' => 'alex', 'email' => 'admin@example.test', 'password' => 'unused',
    ]);
    $this->reader = User::query()->forceCreate([
        'name' => 'Lee <Tester>', 'handle' => 'lee', 'email' => 'member@example.test', 'password' => 'unused',
    ]);
    $this->actingAs($this->admin);
    $this->feed = '/customer/help/news';
});

function addSystemFeed(array $settings = [], array $details = []): Section
{
    $details += TEST_FEED_DETAILS;
    $access = ['visibility' => $settings['visibility'] ?? 'public', 'roles' => $settings['roles'] ?? []];
    unset($settings['visibility'], $settings['roles']);
    test()->post(route('anslet.sections.store'), $details + $access + ['channel' => $settings + TEST_FEED_SETTINGS])
        ->assertSessionMissing('errors')->assertRedirect(route('anslet.dashboard'));

    return Section::query()->where('slug', $details['slug'])->sole();
}

it('upgrades the original reply column without losing messages or changing current installations', /** @throws Throwable */ function () {
    addSystemFeed();
    $entry = Anslet::alert('product-updates', 'Backup failed');
    $entry->replies()->save(new FeedReply(['user_id' => $this->admin->getKey(), 'body' => 'Existing reply']));
    Schema::table('anslet_feed_replies', fn (Blueprint $table) => $table->renameColumn('body', 'message'));
    $migration = require __DIR__.'/../../database/migrations/2026_12_27_000011_normalize_anslet_feed_reply_body.php';
    $migration->up();
    $migration->up();
    expect($entry->replies()->soleValue('body'))->toBe('Existing reply');

    $url = $this->feed.'/updates/'.$entry->id;
    $context = $this->get($url)->assertOk()->viewData('context');
    $this->postJson($url.'/replies', ['context' => $context, 'message' => 'New reply'])->assertNoContent();
    $this->get($url)->assertOk()->assertSeeTextInOrder(['Existing reply', 'New reply']);
});

it('renders Markdown in the feed and thread, including live alerts and replies', /** @throws Throwable */ function () {
    addSystemFeed();
    $entry = Anslet::alert('product-updates', "## Backup failed\n\n**Retry** the job.\nCheck the [logs](https://example.test/logs).");
    $url = $this->feed.'/updates/'.$entry->id;
    $heading = '<h2>Backup failed</h2>';
    $this->get($this->feed)->assertOk()->assertSee($heading, false)
        ->assertSee('<strong>Retry</strong> the job.<br>', false)->assertSee('href="https://example.test/logs"', false);
    $this->getJson($this->feed.'/updates?after=0')->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, $heading));
    $thread = $this->get($url)->assertOk()->assertSeeText('Reply in thread')
        ->assertSee('data-toolbar="floating"', false)->assertDontSee('data-mode=', false);
    expect(substr_count($thread->getContent(), $heading))->toBe(2);

    $reply = 'Does this support _markdown_?';
    $this->postJson($url.'/replies', ['message' => $reply, 'context' => $thread->viewData('context')])->assertNoContent();
    expect($entry->replies()->soleValue('body'))->toBe($reply);
    $formatted = 'Does this support <em>markdown</em>?';
    $this->getJson($url.'/replies?after=0')->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, $formatted));
    $this->get($url)->assertOk()->assertSee($formatted, false);
});

it('escapes HTML, blocks unsafe links and avoids loading remote images in feed Markdown', /** @throws Throwable */ function () {
    addSystemFeed();
    $source = "Text <img alt='Test' src='https://example.test/test' onmouseover='alert(1)'>\n\n[unsafe](javascript:alert(1)) ![diagram](https://example.test/pixel)";
    $entry = Anslet::alert('product-updates', $source);
    $url = $this->feed.'/updates/'.$entry->id;
    $this->postJson($url.'/replies', ['message' => $source])->assertNoContent();
    foreach ([$this->feed.'/updates', $url.'/replies'] as $endpoint) {
        $html = $this->getJson($endpoint.'?after=0')->assertOk()->json('html');
        expect($html)->toContain('&lt;img', 'unsafe', 'diagram')
            ->not->toContain('<img', 'javascript:', 'https://example.test/pixel');
    }
});

it('configures an independent channel, audience and switches from the dashboard', /** @throws Throwable */ function () {
    $this->get(route('anslet.dashboard'))->assertOk()->assertSeeText('Publishing key')
        ->assertSeeText('Allow reactions')->assertSeeText('Allow threaded replies');
    $this->post(route('anslet.sections.store'), TEST_FEED_DETAILS)->assertSessionMissing('errors');
    $section = Section::query()->sole();
    expect($section->channelSettings->publishing_key)->toBeNull()
        ->and($section->visibility->value)->toBe('hidden')
        ->and($section->channelSettings->allow_reactions)->toBeFalse()
        ->and($section->channelSettings->allow_replies)->toBeFalse();

    $url = route('anslet.sections.update', $section);
    $this->put($url, TEST_FEED_DETAILS + ['visibility' => 'public', 'channel' => TEST_FEED_SETTINGS])->assertSessionMissing('errors');
    $this->get(route('anslet.sections.edit', $section))->assertOk()->assertSee('value="product-updates"', false)
        ->assertSee('name="channel[allow_reactions]" value="1" checked', false)
        ->assertSee('name="channel[allow_replies]" value="1" checked', false);
    $this->put($url, ['type' => 'forum'] + TEST_FEED_DETAILS)->assertSessionMissing('errors');
    $this->assertDatabaseCount('anslet_channel_settings', 0);
    $this->put($url, TEST_FEED_DETAILS + ['visibility' => 'public', 'channel' => TEST_FEED_SETTINGS])->assertSessionMissing('errors');
    $this->assertDatabaseCount('anslet_forum_settings', 0);
    Anslet::alert('product-updates', 'Shipped');
    $this->put($url, ['type' => 'forum'] + TEST_FEED_DETAILS)->assertSessionHasErrors('type');
    $this->put($url, ['slug' => 'announcements'] + TEST_FEED_DETAILS)->assertSessionMissing('errors');
    Anslet::alert('product-updates', 'Published');
    $this->get('/customer/help/announcements')->assertOk()->assertSeeInOrder(['Shipped', 'Published']);
});

it('rejects malformed, duplicate and unavailable settings atomically', function () {
    $store = route('anslet.sections.store');
    foreach (['', 'UPPER', 'two words', 'v2', '-start', 'end-', 'two--words', 'with_under', 'hello!', 'café', str_repeat('a', 256)] as $name) {
        $this->post($store, TEST_FEED_DETAILS + ['channel' => ['publishing_key' => $name] + TEST_FEED_SETTINGS])
            ->assertSessionHasErrors('channel.publishing_key');
    }
    $this->post($store, TEST_FEED_DETAILS + ['visibility' => 'host', 'channel' => [
        'posting' => 'nobody', 'allow_system' => 1, 'allow_reactions' => 'yes', 'allow_replies' => 'bad',
    ]])->assertSessionHasErrors(['channel.publishing_key', 'visibility', 'channel.allow_reactions', 'channel.allow_replies']);
    $this->assertDatabaseCount('anslet_sections', 0);

    $first = addSystemFeed();
    $other = addSystemFeed(['publishing_key' => 'deploys'], ['slug' => 'other']);
    $url = route('anslet.sections.update', $first);
    $this->put($url, ['name' => 'Changed', 'channel' => ['publishing_key' => 'deploys'] + TEST_FEED_SETTINGS] + TEST_FEED_DETAILS)
        ->assertSessionHasErrors('channel.publishing_key');
    $this->put($url, TEST_FEED_DETAILS + ['visibility' => 'private', 'roles' => ['custom-404'], 'channel' => TEST_FEED_SETTINGS])
        ->assertSessionHasErrors('roles');
    expect($first->refresh()->name)->toBe('Release notes')->and($first->channelSettings->publishing_key)->toBe('product-updates')
        ->and($other->channelSettings->publishing_key)->toBe('deploys');
});

it('keeps existing placeholders private until configured and moves the publishing address without losing history', /** @throws Throwable */ function () {
    $section = Section::add('Release notes', SectionType::Channel, 'news', SectionVisibility::Hidden);
    $section->channelSettings->update(['posting' => 'nobody']);
    $url = route('anslet.sections.update', $section);
    Gate::define('anslet.view-section', fn () => true);
    $this->actingAs($this->reader)->get($this->feed)->assertForbidden();
    $this->actingAs($this->admin)->get($this->feed)->assertSeeText('No updates yet');
    $this->put($url, TEST_FEED_DETAILS + ['visibility' => 'private', 'channel' => ['posting' => 'nobody', 'allow_system' => true, 'publishing_key' => 'old-name']])
        ->assertSessionMissing('errors');
    $first = Anslet::alert('old-name', 'First update', eventId: 'first');
    $this->actingAs($this->reader)->get($this->feed)->assertForbidden();

    $this->actingAs($this->admin)->put($url, TEST_FEED_DETAILS + ['visibility' => 'public', 'channel' => TEST_FEED_SETTINGS])->assertSessionMissing('errors');
    expect(fn () => Anslet::alert('old-name', 'Unroutable'))->toThrow(ModelNotFoundException::class)
        ->and(Anslet::alert('product-updates', 'Repeat', eventId: 'first')->is($first))->toBeTrue();
    $this->actingAs($this->reader)->get($this->feed)->assertOk()->assertSeeText('First update')->assertDontSeeText('Repeat');
});

it('publishes only through the host to the exact active channel, with optional per-feed retry keys', /** @throws Throwable */ function () {
    $section = addSystemFeed();
    addSystemFeed(['publishing_key' => 'deploys'], ['slug' => 'other']);
    $this->actingAsGuest();
    $message = '<script>alert(1)</script>';
    $first = Anslet::alert('product-updates', $message, 'release-1');
    $retry = Anslet::alert('product-updates', 'Retry', 'release-1');
    Anslet::alert('deploys', 'Different feed', 'release-1');
    Anslet::alert('product-updates', 'Repeated');
    $last = Anslet::alert('product-updates', 'Repeated');
    expect($first->is($retry))->toBeTrue()->and(FeedEntry::query()->count())->toBe(4)
        ->and(fn () => Anslet::alert('missing', 'Hello'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => Anslet::alert('Product-Updates', 'Hello'))->toThrow(ValidationException::class)
        ->and(fn () => Anslet::alert('product-updates', 'Hello', ''))->toThrow(ValidationException::class);
    foreach (["\u{200B}", '   ', str_repeat('x', 5001)] as $invalid) {
        expect(fn () => Anslet::alert('product-updates', $invalid))->toThrow(ValidationException::class);
    }

    $this->get($this->feed)->assertOk()->assertDontSee('name="reaction"', false);
    $this->getJson($this->feed.'/updates?after=0')->assertOk();
    $this->actingAs($this->reader)->get('/customer/help')->assertRedirect($this->feed);
    $this->get($this->feed)->assertOk()->assertSeeText('Public channel')->assertSeeText('Release notes')
        ->assertSeeInOrder([$message, 'Repeated', 'Repeated'])
        ->assertDontSee($message, false)->assertDontSee('Retry')->assertDontSee('Different feed');
    $this->post($this->feed.'/updates', ['message' => 'Forged'])->assertStatus(405);
    $this->getJson($this->feed.'/updates?after=0')->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, e($message)));
    $this->getJson($this->feed.'/updates?after='.$last->id)->assertOk()->assertJsonPath('html', '');
    $section->update(['visibility' => 'hidden']);
    Anslet::alert('product-updates', 'Admin preview');
    $this->get($this->feed)->assertForbidden();
    $this->post($this->feed.'/updates/'.$first->id.'/replies', ['message' => 'Closed'])->assertForbidden();
    $this->actingAs($this->admin)->get($this->feed)->assertOk()->assertSeeText('Admin preview');
});

it('checks current roles and host permission for the menu, home, thread, updates and writes', /** @throws Throwable */ function () {
    $role = AnsletRoles::create(['display_name' => 'Beta testers']);
    $section = addSystemFeed(['visibility' => 'private', 'roles' => [$role->key()]]);
    $this->get(route('anslet.sections.edit', $section))->assertSee('value="'.$role->key().'" checked', false);
    Section::add('Welcome', SectionType::SupportHome);
    addSystemFeed(['publishing_key' => 'public'], ['slug' => 'other', 'name' => 'Community']);
    $entry = Anslet::alert('product-updates', 'Private preview');
    $url = $this->feed.'/updates/'.$entry->id;
    Gate::define('anslet.view-section', fn () => true);
    $this->actingAs($this->reader)->get($this->feed)->assertForbidden();
    $this->get('/customer/help/welcome')->assertOk()->assertDontSeeText('Release notes');
    AnsletRoles::assign($this->reader, $role);
    $this->get('/customer/help/welcome')->assertSeeText('Release notes');
    $this->get($url)->assertOk()->assertSeeText('Private channel')->assertSeeText('Private preview');
    $this->get(route('anslet.sections.edit', $section))->assertForbidden();
    AnsletRoles::remove($this->reader, $role);
    $this->get($url)->assertForbidden()->assertDontSee('Private preview');
    $this->getJson($url.'/replies?after=0')->assertForbidden();
    $this->getJson($this->feed.'/updates?after=0')->assertForbidden();
    $this->post($url.'/replies', ['message' => 'Denied'])->assertForbidden();
    $this->postJson($url.'/reactions', ['reaction' => 'Love'])->assertForbidden();
    AnsletRoles::assign($this->reader, $role);
    Gate::define('anslet.view-section', fn () => false);
    $this->get($url)->assertForbidden();
    $this->post($url.'/replies', ['message' => 'Denied'])->assertForbidden();
    $this->actingAs($this->admin)->get($url)->assertOk();
    $this->assertDatabaseCount('anslet_feed_replies', 0);
    $this->assertDatabaseCount('anslet_feed_reactions', 0);
});

it('resolves private feeds by Spatie role ID after renames and revocations', function () {
    config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $role = Role::create(['name' => 'testers']);
    addSystemFeed(['visibility' => 'private', 'roles' => ['spatie-'.$role->id]]);
    $user = SpatieUser::query()->findOrFail($this->reader->getKey());
    $this->actingAs($user)->get($this->feed)->assertForbidden();
    $user->assignRole($role);
    $role->update(['name' => 'renamed']);
    $this->get($this->feed)->assertOk();
    $user->removeRole($role);
    $this->get($this->feed)->assertForbidden();
});

it('keeps chronological replies on one update and reactions unique per user and emoji', /** @throws Throwable */ function () {
    addSystemFeed();
    $first = Anslet::alert('product-updates', 'First');
    $second = Anslet::alert('product-updates', 'Second');
    $url = $this->feed.'/updates/'.$first->id;
    $this->actingAs($this->reader)->post($url.'/replies', [
        'message' => 'A <b>reply</b>', 'entry_id' => $second->id, 'user_id' => $this->admin->getKey(),
    ])->assertRedirect($url.'#reply');
    $this->postJson($url.'/replies', ['message' => " \u{200B} "])->assertUnprocessable();
    $this->postJson($url.'/reactions', ['reaction' => 'anything'])->assertUnprocessable();
    $this->postJson($url.'/reactions', ['reaction' => 'Like', 'user_id' => $this->admin->getKey()])
        ->assertOk()->assertJsonPath('Like.total', 1)->assertJsonPath('Like.mine', 1);
    $this->post($url.'/reactions', ['reaction' => 'Celebrate'])->assertRedirect($this->feed.'#update-'.$first->id);
    $this->actingAs($this->admin)->postJson($url.'/replies', ['message' => 'Another reply'])->assertNoContent();
    $this->getJson($url.'/replies?after='.$first->replies()->min('id'))->assertOk()->assertJsonPath('open', true)
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Another reply') && ! str_contains($html, '@lee'));
    $this->postJson($url.'/reactions', ['reaction' => 'Like'])
        ->assertOk()->assertJsonPath('Like.total', 2)->assertJsonPath('Celebrate.mine', 0);
    $this->get($this->feed)->assertOk()->assertSeeInOrder(['First', '2 replies', 'Second'])
        ->assertDontSeeText('Another reply')->assertSee('title="Like" aria-pressed="true"', false);
    $this->get($url)->assertOk()->assertSeeTextInOrder(['Lee <Tester>', '@lee', 'A <b>reply</b>', 'Alex Admin', 'Another reply'])
        ->assertDontSee('<b>reply</b>', false)->assertDontSee($this->reader->email);
    $this->get($this->feed.'/updates/'.$second->id)->assertOk()->assertDontSeeText('Another reply');
    $this->postJson($url.'/reactions', ['reaction' => 'Like'])
        ->assertJsonPath('Like.total', 1)->assertJsonPath('Like.mine', 0);
    $this->assertDatabaseCount('anslet_feed_reactions', 2);
    expect($second->replies()->count())->toBe(0);
});

it('enforces each switch independently even on stale forms and keeps the history readable', /** @throws Throwable */ function () {
    $section = addSystemFeed();
    $url = $this->feed.'/updates/'.Anslet::alert('product-updates', 'Read me')->id;
    $save = function (bool $reactions, bool $replies) use ($section) {
        $this->put(route('anslet.sections.update', $section), TEST_FEED_DETAILS + [
            'channel' => ['allow_reactions' => $reactions, 'allow_replies' => $replies] + TEST_FEED_SETTINGS,
        ])->assertSessionMissing('errors');
    };
    $save(false, true);
    $this->get($this->feed)->assertDontSee('name="reaction"', false)->assertSeeText('Reply in thread');
    $this->post($url.'/reactions', ['reaction' => 'Like'])->assertForbidden();
    $this->post($url.'/replies', ['message' => 'Earlier reply'])->assertRedirect();
    $save(true, false);
    $this->getJson($url.'/replies?after=0')->assertOk()->assertJsonPath('open', false);
    $this->post($url.'/replies', ['message' => 'Too late'])->assertForbidden();
    $this->post($url.'/reactions', ['reaction' => 'Like'])->assertRedirect();
    $save(false, false);
    $this->get($url)->assertOk()->assertSeeText('Earlier reply')->assertSeeText('Replies are closed')
        ->assertSeeText('👍')->assertDontSee('name="message"', false)->assertDontSee('name="reaction"', false);
    $this->assertDatabaseCount('anslet_feed_replies', 1);
});

it('stops a private draft when the feed audience changes', /** @throws Throwable */ function () {
    $section = addSystemFeed(['visibility' => 'private']);
    $url = $this->feed.'/updates/'.Anslet::alert('product-updates', 'Private update')->id;
    $context = $this->get($url)->assertOk()->viewData('context');
    $this->getJson($url.'/replies?after=0&context='.$context)->assertOk();
    $this->put(route('anslet.sections.update', $section), TEST_FEED_DETAILS + ['visibility' => 'public', 'channel' => TEST_FEED_SETTINGS])->assertSessionMissing('errors');
    $this->getJson($url.'/replies?after=0&context='.$context)->assertConflict();
    $this->postJson($url.'/replies', ['context' => $context, 'message' => 'Private draft'])->assertConflict();
    $this->assertDatabaseCount('anslet_feed_replies', 0);
});

it('never accepts a thread, reaction or reply under another section', /** @throws Throwable */ function () {
    addSystemFeed();
    addSystemFeed(['publishing_key' => 'private', 'visibility' => 'private'], ['slug' => 'other']);
    Section::add('Help', SectionType::Faq);
    $entry = Anslet::alert('private', 'Confidential');
    foreach ([$this->feed, '/customer/help/help'] as $prefix) {
        $url = $prefix.'/updates/'.$entry->id;
        $this->get($url)->assertNotFound()->assertDontSee('Confidential');
        $this->getJson($url.'/replies?after=0')->assertNotFound();
        $this->post($url.'/replies', ['message' => 'Wrong'])->assertNotFound();
        $this->post($url.'/reactions', ['reaction' => 'Like'])->assertNotFound();
    }
    $this->actingAs($this->reader)->get($this->feed.'/updates/'.$entry->id)->assertNotFound();
    $this->get('/customer/help/other')->assertForbidden();
    $this->assertDatabaseCount('anslet_feed_replies', 0);
    $this->assertDatabaseCount('anslet_feed_reactions', 0);
});

it('allows reading with a missing profile and enforces the configured profile requirement for replies', /** @throws Throwable */ function () {
    addSystemFeed();
    $url = $this->feed.'/updates/'.Anslet::alert('product-updates', 'Welcome')->id;
    config(['anslet.profile.driver' => 'anslet']);
    $this->actingAs($this->reader)->get($url)->assertOk()->assertSeeText('Welcome')->assertSeeText('Complete your profile')
        ->assertDontSee('name="message"', false);
    $this->post($url.'/replies', ['message' => 'Blocked'])->assertForbidden();
    config(['anslet.profile.required' => false]);
    $this->post($url.'/replies', ['message' => 'Allowed'])->assertRedirect();
    $this->get($url)->assertOk()->assertSeeText('Allowed');
});

it('pages channel history and reply history independently', /** @throws Throwable */ function () {
    addSystemFeed();
    $first = Anslet::alert('product-updates', 'Original update');
    foreach (range(1, 50) as $index) {
        Anslet::alert('product-updates', "New update $index");
    }
    foreach (range(1, 51) as $index) {
        $first->replies()->save(new FeedReply(['user_id' => $this->admin->getKey(), 'body' => "Comment #$index."]));
    }

    $next = $this->get($this->feed)->assertOk()->assertDontSeeText('Original update')
        ->assertSeeText('Older messages')->viewData('page')->nextPageUrl();
    $this->get($next)->assertOk()->assertSeeText('Original update')->assertSeeText('51 replies')->assertSeeText('Newer messages');
    $older = $this->get($this->feed.'/updates/'.$first->id)->assertOk()->assertSeeText('Original update')
        ->assertSeeTextInOrder(['Comment #2.', 'Comment #51.'])->assertDontSeeText('Comment #1.')
        ->viewData('replies')->nextPageUrl();
    $this->get($older)->assertOk()->assertSeeText('Comment #1.')->assertDontSeeText('Comment #51.')->assertSeeText('Newer replies');
});
