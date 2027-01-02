<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\Anslet;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\ChatReader;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    Schema::table('users', fn (Blueprint $table) => $table->string('handle')->nullable());
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    $this->admin = User::query()->forceCreate(['name' => 'Alex', 'handle' => 'alex', 'email' => 'admin@example.test', 'password' => 'unused']);
    $this->reader = User::query()->forceCreate(['name' => 'Sam', 'handle' => 'sam', 'email' => 'sam@example.test', 'password' => 'unused']);
    $this->actingAs($this->admin);
    $this->details = ['name' => 'Releases', 'slug' => 'news', 'type' => 'channel', 'visibility' => 'registered'];
    $this->mixed = ['posting' => 'readers', 'allow_system' => true, 'publishing_key' => 'release-bot', 'allow_replies' => true, 'allow_reactions' => true];
    $this->url = '/anslet/news';
});

it('groups visible channels, adds from the header and shows only readable unread counts', /** @throws Throwable */ function () {
    Section::add('Help', SectionType::Faq, visibility: SectionVisibility::Public);
    $this->get('/anslet/help')->assertDontSee('id="channel-list"', false);
    $this->get('/anslet/dashboard?add=channel')->assertSee('value="channel" checked', false)
        ->assertSeeTextInOrder(['Chat', 'Announcements', 'System feed', 'Mixed'])
        ->assertDontSee('value="chat" ', false)->assertDontSee('value="system_feed" ', false);
    $this->post(route('anslet.sections.store'), $this->details + ['channel' => $this->mixed])->assertSessionMissing('errors');
    Section::add('Staff', SectionType::Channel, visibility: SectionVisibility::Private);
    $this->get('/anslet/help')->assertSee('aria-label="Add channel"', false)->assertSee('aria-label="Private channel"', false);
    $this->postJson('/anslet/staff/messages', ['message' => 'Private'])->assertNoContent();
    $this->postJson($this->url.'/messages', ['message' => 'Everyone'])->assertNoContent();
    Anslet::alert('release-bot', 'Everyone too');
    $html = $this->actingAs($this->reader)->get('/anslet/help')->assertOk()->getContent();
    $menu = Str::betweenFirst($html, 'aria-label="Sections">', '</nav>');
    expect($menu)->toContain('Channels', 'data-icon="hashtag"', 'Releases', '2 unread across channels', '2 unread messages')
        ->not->toContain('Staff', 'Add channel', 'Private channel');
    $this->actingAsGuest()->get('/anslet/help')->assertDontSee('id="channel-list"', false);
});

it('combines posts in insertion order and keeps updates, mentions, threads and read positions independent', /** @throws Throwable */ function () {
    $this->freezeTime();
    $this->post(route('anslet.sections.store'), $this->details + ['channel' => $this->mixed])->assertSessionMissing('errors');
    $channel = Section::query()->sole();
    Section::add('Help', SectionType::Faq, visibility: SectionVisibility::Registered);
    $update = Anslet::alert('release-bot', 'First release', 'alpha');
    $this->postJson($this->url.'/messages', ['message' => 'Hi @sam'])->assertNoContent();
    $messageId = $channel->chatMessages()->soleValue('id');
    $humanPostId = $channel->posts()->whereNotNull('chat_message_id')->soleValue('id');
    Anslet::alert('release-bot', 'Second release');
    Anslet::alert('release-bot', 'Duplicate', 'alpha');
    $this->actingAs($this->reader)->get('/anslet/help')->assertSee('aria-label="3 unread messages"', false);
    $this->get($this->url.'?updates=1')->assertOk()->assertSeeTextInOrder(['First release', 'Second release'])
        ->assertDontSeeText('Hi @sam')->assertDontSee('id="reply"', false)->assertSeeText('All messages');
    $this->get('/anslet/help')->assertSee('aria-label="1 unread message"', false);
    $this->getJson($this->url.'/messages?updates=1&after='.$update->id)->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Second release') && ! str_contains($html, 'Hi '));
    $this->get($this->url.'?message='.$messageId)->assertOk()->assertSeeText('Updates only')
        ->assertSeeTextInOrder(['First release', 'Hi @sam', 'Second release'])->assertDontSeeText('Duplicate')
        ->assertSee('id="message-'.$messageId.'"', false);
    $this->get('/anslet/help')->assertDontSee('title="Unread messages"', false);
    $this->getJson($this->url.'/messages?after='.$update->id)->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Hi ') && str_contains($html, 'Second release') && ! str_contains($html, 'First release'));
    $thread = $this->url.'/updates/'.$humanPostId;
    $this->postJson($thread.'/replies', ['message' => 'In a thread'])->assertNoContent();
    $this->postJson($thread.'/reactions', ['reaction' => 'Like'])->assertOk();
    $this->get($thread)->assertOk()->assertSeeInOrder([
        'id="timeline-messages"', 'aria-current="true"', 'role="separator"', 'aria-orientation="vertical"',
        'id="thread"', 'aria-label="Close thread"', 'In a thread',
    ], false)->assertSeeText('Hi @sam');
    $this->get($this->url)->assertSeeText('1 reply')->assertDontSeeText('In a thread')->assertDontSee('role="separator"', false);
    $this->get($thread.'?updates=1')->assertNotFound();
    $this->get($this->url.'/updates/'.$update->id)->assertDontSeeText('In a thread');
    $this->getJson('/anslet/account/notifications')->assertJsonPath('unread', 1);
});

it('requires both viewing and posting access and immediately revokes posting without losing reading or replies', /** @throws Throwable */ function () {
    $viewer = AnsletRoles::create(['display_name' => 'Beta']);
    $poster = AnsletRoles::create(['display_name' => 'Staff']);
    $this->post(route('anslet.sections.store'), [
        'visibility' => 'private', 'roles' => [$viewer->key()],
        'channel' => ['posting' => 'roles', 'posting_roles' => [$poster->key()]] + $this->mixed,
    ] + $this->details)->assertSessionMissing('errors');
    $update = Anslet::alert('release-bot', 'Ready');
    $thread = $this->url.'/updates/'.$update->id;
    AnsletRoles::assign($this->reader, $poster);
    $this->actingAs($this->reader)->get($this->url)->assertForbidden();
    $this->postJson($this->url.'/messages', ['message' => 'No'])->assertForbidden();
    AnsletRoles::assign($this->reader, $viewer);
    $context = $this->get($this->url)->assertOk()->assertSee('id="reply"', false)->viewData('context');
    $this->postJson($this->url.'/messages', ['message' => 'Welcome'])->assertNoContent();
    AnsletRoles::remove($this->reader, $poster);
    $this->get($this->url)->assertOk()->assertSeeText('Welcome')->assertDontSee('id="reply"', false);
    $this->getJson($this->url.'/messages?after=0')->assertOk()->assertJsonPath('canPost', false);
    $this->getJson($this->url.'/mentions')->assertForbidden();
    $this->postJson($this->url.'/messages', ['message' => 'Stale', 'context' => $context])->assertForbidden();
    $this->postJson($thread.'/replies', ['message' => 'Still allowed'])->assertNoContent();
    $this->postJson($thread.'/reactions', ['reaction' => 'Love'])->assertOk();
    $this->assertDatabaseCount('anslet_chat_messages', 1);
});

it('can switch between posting modes without changing the publishing key, audience, or history', /** @throws Throwable */ function () {
    $this->post(route('anslet.sections.store'), $this->details + ['channel' => ['posting' => 'admins'] + $this->mixed])->assertSessionMissing('errors');
    $channel = Section::query()->sole();
    $this->postJson($this->url.'/messages', ['message' => 'Staff notice'])->assertNoContent();
    $this->actingAs($this->reader)->postJson($this->url.'/messages', ['message' => 'Denied'])->assertForbidden();
    $edit = route('anslet.sections.update', $channel);
    $this->actingAs($this->admin)->put($edit, [
        'name' => 'New name', 'channel' => ['posting' => 'nobody', 'allow_system' => 0, 'publishing_key' => null],
    ] + $this->details)->assertSessionMissing('errors');
    $this->postJson($this->url.'/messages', ['message' => 'Even admins'])->assertForbidden();
    expect($channel->refresh()->channelSettings->publishing_key)->toBe('release-bot')
        ->and(fn () => Anslet::alert('release-bot', 'Disabled'))->toThrow(ModelNotFoundException::class);
    $this->put($edit, ['channel' => $this->mixed, 'name' => 'New name'] + $this->details)->assertSessionMissing('errors');
    Anslet::alert('release-bot', 'Back online');
    $this->actingAs($this->reader)->postJson($this->url.'/messages', ['message' => 'Great'])->assertNoContent();
    $this->get($this->url)->assertSeeTextInOrder(['Staff notice', 'Back online', 'Great']);
    $migration = require __DIR__.'/../../database/migrations/2026_12_27_000017_unify_channels.php';
    expect(fn () => $migration->down())->toThrow(RuntimeException::class)
        ->and($channel->posts()->count())->toBe(3);
});

it('rejects invalid posting permissions and obsolete types', function () {
    $this->post(route('anslet.sections.store'), ['name' => '###'] + $this->details)->assertSessionHasErrors('name');
    foreach (['chat', 'system_feed'] as $type) {
        $this->post(route('anslet.sections.store'), compact('type') + $this->details)->assertSessionHasErrors('type');
    }
    foreach ([
        ['posting' => 'roles'], ['posting' => 'roles', 'posting_roles' => ['custom-999']],
        ['posting' => 'anyone'], ['posting' => 'readers', 'allow_system' => 1],
    ] as $settings) {
        $this->post(route('anslet.sections.store'), ['channel' => $settings] + $this->details)->assertSessionHasErrors();
    }
    $this->assertDatabaseCount('anslet_sections', 0);
});

it('upgrades populated channels without changing links, mentions, retry IDs, replies, reactions or read positions', /** @throws Throwable */ function () {
    $migration = require __DIR__.'/../../database/migrations/2026_12_27_000017_unify_channels.php';
    $migration->down();
    $chat = DB::table('anslet_sections')->insertGetId(['name' => 'Lounge', 'slug' => 'lounge', 'type' => 'chat', 'visibility' => 'registered', 'position' => 7]);
    $feed = DB::table('anslet_sections')->insertGetId(['name' => 'News', 'slug' => 'news', 'type' => 'system_feed', 'visibility' => 'public']);
    $placeholder = DB::table('anslet_sections')->insertGetId(['name' => 'Old', 'slug' => 'old', 'type' => 'system_feed']);
    DB::table('anslet_feed_settings')->insert(['section_id' => $feed, 'channel' => 'old-key', 'allow_reactions' => true, 'allow_replies' => true]);
    $entry = DB::table('anslet_feed_entries')->insertGetId(['section_id' => $feed, 'event_id' => 'first', 'message' => 'Published', 'created_at' => now()]);
    DB::table('anslet_feed_replies')->insert(['entry_id' => $entry, 'user_id' => '1', 'body' => 'Old reply', 'created_at' => now()]);
    DB::table('anslet_feed_reactions')->insert(['entry_id' => $entry, 'user_id' => '1', 'reaction' => 'Love']);
    $first = DB::table('anslet_chat_messages')->insertGetId(['section_id' => $chat, 'user_id' => '1', 'body' => 'Hello @sam', 'created_at' => now()]);
    DB::table('anslet_chat_messages')->insert(['section_id' => $chat, 'user_id' => '1', 'body' => 'Unread', 'created_at' => now()]);
    DB::table('anslet_chat_readers')->insert(['section_id' => $chat, 'user_id' => '2', 'last_read_message_id' => $first]);
    $mention = DB::table('anslet_mentions')->insertGetId(['user_id' => '2', 'chat_message_id' => $first, 'created_at' => now()]);
    $migration->up();

    expect(Section::query()->find($chat)->position)->toBe(7)
        ->and(Section::query()->find($placeholder)->visibility)->toBe(SectionVisibility::Hidden)
        ->and(ChatReader::alerts([$chat], '2')->get($chat))->toBe(1)
        ->and(Anslet::alert('old-key', 'Retry', 'first')->id)->toBe($entry);
    $this->actingAs($this->reader)->get($this->url.'/updates/'.$entry)->assertOk()->assertSeeText('Published')->assertSeeText('Old reply')->assertSeeText('❤️');
    $this->postJson($this->url.'/messages', ['message' => 'No'])->assertForbidden();
    $this->post('/anslet/account/notifications/'.$mention)->assertRedirect('/anslet/lounge?message='.$first.'#message-'.$first);
    $this->get('/anslet/lounge?message='.$first)->assertOk()->assertSeeTextInOrder(['Hello @sam', 'Unread']);
    $this->postJson('/anslet/lounge/messages', ['message' => 'Welcome'])->assertNoContent();
    $this->get('/anslet/old')->assertForbidden();

    $migration->down();
    $this->assertDatabaseHas('anslet_sections', ['id' => $chat, 'type' => 'chat']);
    $this->assertDatabaseHas('anslet_sections', ['id' => $feed, 'type' => 'system_feed']);
    $this->assertDatabaseHas('anslet_feed_settings', ['section_id' => $feed, 'channel' => 'old-key']);
    $this->assertDatabaseCount('anslet_feed_entries', 1);
    $this->assertDatabaseCount('anslet_feed_replies', 1);
    $this->assertDatabaseCount('anslet_feed_reactions', 1);
    $this->assertDatabaseCount('anslet_chat_messages', 3);
    $migration->up();
    $this->get($this->url.'/updates/'.$entry)->assertSeeText('Old reply');
});

it('keeps filtered pagination and thread links on updates even with interleaved posts', /** @throws Throwable */ function () {
    $this->post(route('anslet.sections.store'), $this->details + ['channel' => $this->mixed])->assertSessionMissing('errors');
    $old = Anslet::alert('release-bot', 'Oldest update');
    $this->postJson($this->url.'/messages', ['message' => 'Member post'])->assertNoContent();
    foreach (range(1, 50) as $i) {
        Anslet::alert('release-bot', "Release $i");
    }
    $page = $this->actingAs($this->reader)->get($this->url.'?updates=1')->assertOk()
        ->assertDontSeeText('Oldest update')->assertDontSeeText('Member post')->viewData('page');
    $next = $page->nextPageUrl();
    expect($next)->toContain('updates=1');
    $this->get($next)->assertOk()->assertSeeText('Oldest update')->assertDontSeeText('Member post')
        ->assertSee('/updates/'.$old->id.'?cursor=', false)->assertSee('updates=1#thread', false);
    $this->get($this->url.'/updates/'.$old->id.'?updates=1')->assertOk()->assertDontSeeText('Member post')
        ->assertSeeInOrder(['id="timeline-messages"', 'Oldest update', 'id="thread"', 'updates=1#update-'.$old->id, 'Oldest update'], false);
    $this->get($this->url)->assertOk()->assertDontSee('title="Unread messages"', false);
});

it('rechecks Spatie posting roles independently of the signed-in audience', function () {
    config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $role = Role::create(['name' => 'support']);
    $this->post(route('anslet.sections.store'), ['channel' => [
        'posting' => 'roles', 'posting_roles' => ['spatie-'.$role->id],
    ]] + $this->details)->assertSessionMissing('errors');
    $reader = SpatieUser::query()->findOrFail($this->reader->getKey());
    $this->actingAs($reader)->postJson($this->url.'/messages', ['message' => 'Before'])->assertForbidden();
    $reader->assignRole($role);
    $this->postJson($this->url.'/messages', ['message' => 'During'])->assertNoContent();
    $reader->removeRole($role);
    $this->postJson($this->url.'/messages', ['message' => 'After'])->assertForbidden();
    $this->get($this->url)->assertSeeText('During')->assertDontSee('id="reply"', false);
});
