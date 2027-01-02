<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Models\DirectMessage;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Anslet\Support\Realtime;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Pusher\Pusher;

beforeEach(function () {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    Schema::table('users', function (Blueprint $table) {
        $table->string('handle')->nullable();
        $table->string('avatar_url')->nullable();
    });
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    foreach (['admin' => 'Admin', 'lee' => 'Lee Smith', 'sam' => 'Sam <Jones>', 'jo' => 'Jo Gray'] as $handle => $name) {
        $this->$handle = User::query()->forceCreate([
            'name' => $name, 'handle' => $handle, 'avatar_url' => "/avatars/$handle.jpg",
            'email' => "$handle@example.test", 'password' => 'unused',
        ]);
    }
    $this->actingAs($this->admin);
    $this->details = [
        'type' => 'direct_messages', 'name' => 'Direct Messages', 'visibility' => 'registered',
        'direct_messages' => ['recent_days' => 7],
    ];
    $this->url = '/anslet/direct-messages';
    $this->samUrl = $this->url.'/direct/'.$this->sam->id;
    $this->leeUrl = $this->url.'/direct/'.$this->lee->id;
});

it('configures a separate DM group below channels and keeps private conversations behind sign-in', /** @throws Throwable */ function () {
    Section::add('Help', SectionType::Faq, visibility: SectionVisibility::Public);
    Section::add('News', SectionType::Channel, visibility: SectionVisibility::Public);
    $this->get(route('anslet.dashboard'))->assertOk()->assertSee('value="direct_messages"', false)
        ->assertSee('name="direct_messages[recent_days]"', false);
    $store = route('anslet.sections.store');
    $this->post($store, ['visibility' => 'public'] + $this->details)->assertSessionHasErrors('visibility');
    foreach ([0, 3651, 1.5, null] as $days) {
        $this->post($store, ['direct_messages' => ['recent_days' => $days]] + $this->details)->assertSessionHasErrors('direct_messages.recent_days');
    }
    $this->post($store, $this->details)->assertSessionMissing('errors');
    $dm = Section::query()->where('type', SectionType::DirectMessages)->sole();
    expect($dm->directMessageSettings->recent_days)->toBe(7);
    $this->get(route('anslet.sections.edit', $dm))->assertOk()->assertSee('value="7"', false);
    $this->actingAs($this->lee)->get('/anslet/help')->assertOk()->assertSeeInOrder([
        'id="section-list"', 'Help', '</details>', 'id="channel-list"', 'News', '</details>',
        'id="direct-list-'.$dm->id.'"', 'Direct Messages', 'type="search"', 'No recent conversations', '</details>',
    ], false);
    $this->actingAsGuest()->get('/anslet/help')->assertDontSeeText('Direct Messages');
    $this->get($this->url)->assertRedirect('/sign-in');
    $this->getJson($this->url.'/direct?query=sam')->assertUnauthorized();
    $this->postJson($this->samUrl.'/messages', ['message' => 'No'])->assertUnauthorized();
});

it('searches accessible profiles by name or handle, excluding the viewer and restricted accounts', /** @throws Throwable */ function () {
    Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $this->actingAs($this->lee);
    $this->get($this->url.'?query=jo')->assertOk()->assertSee('Sam &lt;Jones&gt;', false)->assertSeeText('Jo Gray');
    $contacts = $this->url.'/direct';
    $this->getJson($contacts.'?query=@SAM')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('html', fn ($html) => str_contains($html, $this->samUrl) && str_contains($html, '/avatars/sam.jpg')
            && ! str_contains($html, 'example.test') && ! str_contains($html, 'Jo Gray'));
    $this->getJson($contacts.'?query=lee')->assertJsonPath('html', fn ($html) => str_contains($html, 'No matching people'));
    $this->getJson($contacts.'?query[]=bad')->assertUnprocessable();
    $this->get($this->leeUrl)->assertNotFound();
    $this->get($this->url.'/direct/999')->assertNotFound();
    $this->get($this->samUrl)->assertOk()->assertSeeText('Start a conversation')
        ->assertSee('placeholder="Search people"', false)->assertDontSee('>New message</a>', false);
    $this->getJson($contacts)->assertJsonPath('html', fn ($html) => ! str_contains($html, 'Sam'));
    Gate::define('anslet.view-section', fn ($user) => $user->id !== $this->sam->id);
    $this->getJson($contacts.'?query=jo')->assertJsonPath('html', fn ($html) => ! str_contains($html, 'Sam') && str_contains($html, 'Jo Gray'));
    $this->get($this->samUrl)->assertNotFound();
    $this->postJson($this->samUrl.'/messages', ['message' => 'Denied'])->assertNotFound();
    $this->actingAs($this->sam)->getJson($contacts)->assertForbidden();
    $this->assertDatabaseCount('anslet_direct_messages', 0);
});

it('keeps sends, history, polls and unread counts between the two participants even for an administrator', /** @throws Throwable */ function () {
    $dm = Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $this->actingAs($this->lee);
    $page = $this->get($this->samUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $context = $page->viewData('context');
    $this->postJson($this->samUrl.'/messages', ['message' => ' '])->assertUnprocessable();
    $this->postJson($this->samUrl.'/messages', ['message' => '**Private** <script></script> @jo', 'user_id' => $this->jo->id, 'context' => $context])->assertNoContent();
    $this->postJson($this->url.'/direct/'.$this->jo->id.'/messages', ['message' => 'Wrong person', 'context' => $context])->assertConflict();
    $this->assertDatabaseCount('anslet_mentions', 0);
    $this->assertDatabaseCount('anslet_feed_entries', 0);
    /** @var DirectMessage $message */
    $message = $dm->directMessages()->sole();
    expect($message->user_id)->toBe((string) $this->lee->id)->and($message->recipient_id)->toBe((string) $this->sam->id);
    $this->getJson($this->url.'/direct')->assertJsonPath('unread', 0);
    foreach ([$this->jo, $this->admin] as $other) {
        $this->actingAs($other)->get($this->samUrl)->assertOk()->assertDontSee('Private');
        $this->get($this->leeUrl.'?message='.$message->id)->assertNotFound();
        $this->getJson($this->samUrl.'/messages?after=0')->assertJsonPath('html', '');
        $this->getJson($this->url.'/direct')->assertJsonPath('unread', 0);
    }
    $this->actingAs($this->sam)->get($this->url)->assertOk()->assertSee('1 unread across direct messages')
        ->assertSee('src="/avatars/lee.jpg"', false)->assertSeeText('Lee Smith');
    $this->getJson($this->leeUrl.'/messages?after=0')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('html', fn ($html) => str_contains($html, '<strong>Private</strong> &lt;script&gt;'));
    $this->getJson($this->url.'/direct')->assertJsonPath('unread', 0);
    $this->post($this->leeUrl.'/messages', ['message' => 'Thanks!'])->assertRedirect($this->leeUrl);
    $this->actingAs($this->lee)->get($this->samUrl)->assertOk()->assertSeeInOrder(['Private', 'Thanks!']);
    $this->getJson($this->samUrl.'/messages?after='.$message->id)->assertJsonPath('html', fn ($html) => str_contains($html, 'Thanks!') && ! str_contains($html, 'Private'));
    $this->actingAs($this->admin)->put(route('anslet.sections.update', $dm), ['slug' => 'messages', 'type' => 'faq'] + $this->details)
        ->assertSessionHasErrors('type');
});

it('orders by the last message in either direction, expires names only and applies changes immediately', function () {
    $this->freezeTime();
    $this->post(route('anslet.sections.store'), $this->details)->assertSessionMissing('errors');
    $dm = Section::query()->sole();
    $this->actingAs($this->lee)->postJson($this->samUrl.'/messages', ['message' => 'First'])->assertNoContent();
    $this->travel(2)->days();
    $this->postJson($this->url.'/direct/'.$this->jo->id.'/messages', ['message' => 'Hello Jo'])->assertNoContent();
    $this->actingAs($this->sam)->postJson($this->leeUrl.'/messages', ['message' => 'Reply'])->assertNoContent();
    $this->actingAs($this->lee);
    $recent = fn () => $this->getJson($this->url.'/direct')->assertOk()->json('html');
    expect($recent())->toContain('Jo Gray')->and(Str::before($recent(), 'Jo Gray'))->toContain('Sam');
    $this->travel(7)->days();
    expect($recent())->toContain('Sam');
    $this->get($this->samUrl)->assertSeeText('First');
    $this->travel(1)->second();
    expect($recent())->not->toContain('Sam', 'Jo Gray');
    $this->get($this->url.'?query=sam')->assertSee('Sam &lt;Jones&gt;', false);
    $this->get($this->samUrl)->assertSeeTextInOrder(['First', 'Reply']);
    expect($recent())->not->toContain('Sam');
    $this->actingAs($this->admin)->put(route('anslet.sections.update', $dm), [
        'slug' => 'direct-messages', 'direct_messages' => ['recent_days' => 10],
    ] + $this->details)->assertSessionMissing('errors');
    $this->actingAs($this->lee);
    expect($recent())->toContain('Sam', 'Jo Gray');
});

it('uses eligible Anslet profiles and checks both users again before serving an avatar or message', /** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'anslet']);
    Storage::fake('local')->put('anslet/avatars/sam.png', 'example');
    Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $this->actingAs($this->lee)->get($this->url)->assertSeeText('Complete your profile');
    $this->getJson($this->url.'/direct?query=sam')->assertForbidden();
    foreach (['lee', 'sam'] as $handle) {
        ProfileRecord::query()->forceCreate([
            'user_id' => $this->$handle->id, 'display_name' => 'Support '.ucfirst($handle), 'handle' => $handle,
            'avatar_path' => "anslet/avatars/$handle.png",
        ]);
    }
    $this->get($this->url.'?query=Support')->assertSeeText('Support Sam')->assertDontSeeText('Jones')
        ->assertSee($this->samUrl.'/avatar')->assertDontSee('anslet/avatars/');
    $this->get($this->samUrl.'/avatar')->assertOk()->assertStreamedContent('example');
    $this->postJson($this->samUrl.'/messages', ['message' => 'Hi'])->assertNoContent();
    ProfileRecord::whereKey($this->sam->id)->update(['handle' => null]);
    $this->getJson($this->samUrl.'/messages?after=0')->assertNotFound();
    $this->get($this->samUrl.'/avatar')->assertNotFound();
    $this->get($this->url)->assertDontSeeText('Support Sam');
});

it('isolates message history, unread state and polling by section and by contact across pages', /** @throws Throwable */ function () {
    $dm = Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    Section::add('Team', SectionType::DirectMessages, visibility: SectionVisibility::Registered, prefix: '/accounts');
    Section::add('Lobby', SectionType::Channel, visibility: SectionVisibility::Registered);
    $this->actingAs($this->lee);
    $team = '/accounts/team/direct/'.$this->sam->id;
    $this->postJson($team.'/messages', ['message' => 'Other group'])->assertNoContent();
    $this->postJson($this->url.'/direct/'.$this->jo->id.'/messages', ['message' => 'Other member'])->assertNoContent();
    $this->postJson('/anslet/lobby/direct/'.$this->sam->id.'/messages', ['message' => 'Wrong type'])->assertNotFound();
    $this->getJson($this->url.'/mentions')->assertNotFound();
    $this->getJson($this->url.'/messages?after=0')->assertNotFound();
    foreach (range(1, 51) as $number) {
        $dm->directMessages()->save(new DirectMessage(['user_id' => $this->sam->id, 'recipient_id' => $this->lee->id, 'body' => "Message [$number]"]));
    }
    $poll = $this->getJson($this->samUrl.'/messages?after=0')->assertOk()->assertJsonPath('more', true);
    expect($poll->json('html'))->toContain('Message [1]', 'Message [50]')->not->toContain('Message [51]', 'Other group', 'Other member');
    $this->getJson($this->url.'/direct')->assertJsonPath('unread', 1);
    $page = $this->get($this->samUrl)->assertOk()->assertSeeText('Older messages')->assertSeeText('Message [51]')
        ->assertDontSeeText('Message [1]')->assertDontSeeText('Other group')->assertDontSeeText('Other member');
    $this->get($page->viewData('page')->nextPageUrl())->assertOk()->assertSeeText('Message [1]')->assertDontSeeText('Other member');
    $this->getJson($this->url.'/direct')->assertJsonPath('unread', 0);
    $this->get($team)->assertOk()->assertSeeText('Other group')->assertDontSeeText('Message [51]');
});

it('supports partial named profiles and keeps unnamed accounts out of DMs when profiles are optional', /** @throws Throwable */ function () {
    config(['anslet.profile.required' => false]);
    Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $this->sam->forceFill(['handle' => null])->save();
    $this->lee->forceFill(['name' => '', 'handle' => null])->save();
    $this->actingAs($this->lee)->get($this->url)->assertSeeText('Add a display name or a handle');
    $this->postJson($this->samUrl.'/messages', ['message' => 'Hi'])->assertForbidden();
    $this->actingAs($this->jo)->get($this->url.'?query=Jones')->assertOk()->assertSeeText('Sam <Jones>');
    $this->postJson($this->samUrl.'/messages', ['message' => 'Hi'])->assertNoContent();
    $this->actingAs($this->sam)->get($this->url)->assertSeeText('Jo Gray');
});

it('keeps thread replies out of the main timeline and unread until the recipient opens that thread', /** @throws Throwable */ function () {
    $dm = Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $this->actingAs($this->lee)->postJson($this->samUrl.'/messages', ['message' => 'Original'])->assertNoContent();
    $id = $dm->directMessages()->soleValue('id');
    $this->actingAs($this->sam)->get($this->leeUrl)->assertOk()->assertSee('Reply in thread');
    $main = $this->get($this->leeUrl)->viewData('context');
    $thread = $this->leeUrl.'/messages?thread='.$id;
    $this->postJson($thread, ['message' => 'Stale', 'context' => $main])->assertConflict();
    $this->postJson($thread, ['message' => 'Inside reply'])->assertNoContent();
    $reply = $dm->directMessages()->whereNotNull('parent_id')->soleValue('id');
    $this->postJson($this->leeUrl.'/messages?thread='.$reply, ['message' => 'Nested'])->assertNotFound();
    $this->actingAs($this->lee)->getJson($this->samUrl."/messages?after=$id&entries=$id")
        ->assertJsonPath('html', '')->assertJsonPath("activity.replies.$id", 1)
        ->assertJsonPath("activity.unread.$id", 1)->assertJsonPath('activity.unreadThread', $id);
    $this->get($this->samUrl)->assertSeeText('Unread replies')->assertSeeText('1 reply')->assertDontSeeText('Inside reply');
    $this->getJson($this->url.'/direct')->assertJsonPath('unread', 1);
    $this->get($this->samUrl.'?thread='.$id)->assertOk()->assertSeeInOrder([
        'id="timeline-messages"', 'aria-current="true"', 'Original', 'role="separator"', 'id="thread"', 'aria-label="Close thread"',
        'Original', 'Inside reply',
    ], false)
        ->assertSee('placeholder="Reply in thread"', false)->assertDontSee('class="reply-count"', false);
    $this->getJson($this->url.'/direct')->assertJsonPath('unread', 0);
    $this->actingAs($this->jo)->get($this->samUrl.'?thread='.$id)->assertNotFound();
    $this->postJson($thread, ['message' => 'No access'])->assertNotFound();
    $this->getJson($this->samUrl."/messages?after=0&entries=$id")->assertJsonMissingPath("activity.replies.$id");
});

it('keeps the selected direct message in view independently of reply history and read positions', /** @throws Throwable */ function () {
    $dm = Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $this->actingAs($this->lee);
    $pair = ['user_id' => $this->sam->id, 'recipient_id' => $this->lee->id];
    $dm->directMessages()->save(new DirectMessage($pair + ['body' => 'Earlier message']));
    $parent = $dm->directMessages()->save(new DirectMessage($pair + ['body' => 'Discussion starter']));
    foreach (range(1, 51) as $index) {
        $dm->directMessages()->save(new DirectMessage($pair + ['body' => "Later message $index."]));
        $dm->directMessages()->save(new DirectMessage($pair + ['body' => "Thread reply $index.", 'parent_id' => $parent->id]));
    }
    $dm->directMessages()->save(new DirectMessage(['user_id' => $this->jo->id, 'recipient_id' => $this->lee->id, 'body' => 'Other contact']));
    $page = $this->get($this->samUrl.'?thread='.$parent->id)->assertOk()
        ->assertSeeTextInOrder(['Earlier message', 'Discussion starter', 'Hide thread', 'Discussion starter', 'Thread reply 51.'])
        ->assertDontSeeText('Other contact')->assertDontSeeText('Thread reply 1.');
    $main = $page->viewData('mainChat');
    expect($main['context'])->not->toBe($page->viewData('context'))
        ->and($dm->directMessages()->whereNull('parent_id')->whereNull('read_at')->count())->toBe(54);

    $this->get($page->viewData('page')->nextPageUrl())->assertOk()
        ->assertSeeTextInOrder(['Earlier message', 'Discussion starter', 'Thread reply 1.'])->assertDontSeeText('Thread reply 51.');
    $this->get($main['page']->previousPageUrl())->assertOk()->assertSeeText('Later message 1.')
        ->assertDontSee('role="separator"', false)->assertDontSeeText('Thread reply 1.');
});

it('toggles full emoji sequences on messages and replies and respects independent section settings', /** @throws Throwable */ function () {
    $dm = Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $this->actingAs($this->lee)->postJson($this->samUrl.'/messages', ['message' => 'Hello'])->assertNoContent();
    $id = $dm->directMessages()->soleValue('id');
    $this->postJson($this->samUrl.'/messages?thread='.$id, ['message' => 'A reply'])->assertNoContent();
    $reply = $dm->directMessages()->whereNotNull('parent_id')->soleValue('id');
    $react = $this->samUrl."/messages/$id/reactions";
    $this->get(route('anslet.direct.emoji'))->assertOk()->assertHeader('Content-Type', 'application/json');
    $this->postJson($react, ['reaction' => 'Hello'])->assertUnprocessable();
    foreach (['👍🏽', '🧑‍🚀', '❤️', '🇯🇵'] as $emoji) {
        $this->postJson($react, ['reaction' => $emoji])->assertOk()->assertJsonPath("$emoji.total", 1)->assertJsonPath("$emoji.mine", true);
    }
    $this->postJson($this->samUrl."/messages/$reply/reactions", ['reaction' => '👋'])->assertOk();
    $this->actingAs($this->sam)->postJson($this->leeUrl."/messages/$id/reactions", ['reaction' => '👍🏽'])
        ->assertJsonPath('👍🏽.total', 2);
    $this->getJson($this->leeUrl."/messages?after=0&entries=$id")->assertJsonPath("activity.reactions.$id.🇯🇵.mine", false);
    $this->actingAs($this->jo)->postJson($react, ['reaction' => '👍🏽'])->assertNotFound();
    $this->getJson($this->samUrl."/messages?after=0&entries=$id")->assertJsonMissingPath("activity.reactions.$id");
    $this->actingAs($this->admin)->put(route('anslet.sections.update', $dm), [
        'slug' => 'direct-messages', 'direct_messages' => ['allow_replies' => 0, 'allow_reactions' => 1],
    ] + $this->details)->assertSessionMissing('errors');
    $this->actingAs($this->lee)->postJson($react, ['reaction' => '👍🏽'])
        ->assertJsonPath('👍🏽.total', 1)->assertJsonPath('👍🏽.mine', false);
    $this->postJson($this->samUrl.'/messages?thread='.$id, ['message' => 'Closed'])->assertForbidden();
    $this->get($this->samUrl.'?thread='.$id)->assertSeeText('A reply')->assertSeeText('Replies are closed.')->assertSee('👋');
    $this->getJson($this->samUrl."/messages?after=$reply&thread=$id&entries=$reply")
        ->assertJsonPath('canPost', false)->assertJsonPath('activity.canReact', true)
        ->assertJsonPath("activity.reactions.$reply.👋.total", 1);
    $dm->directMessageSettings()->update(['allow_reactions' => false]);
    $this->postJson($react, ['reaction' => '❤️'])->assertForbidden();
    $this->get($this->samUrl)->assertSee('❤️')->assertSeeText('1 reply');
});

describe('live direct messages', function () {
    beforeEach(/** @throws Throwable */ function () {
        config([
            'anslet.realtime.enabled' => true,
            'anslet.realtime.presence' => true,
            'broadcasting.default' => 'cloud',
            'broadcasting.connections.cloud' => [
                'driver' => 'reverb', 'key' => 'public-key', 'secret' => 'private-secret', 'app_id' => '12345',
                'options' => ['host' => 'ws.example.test', 'port' => 443, 'scheme' => 'https'],
            ],
        ]);
        $this->dm = Section::add('Direct Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
        $this->actingAs($this->lee);
        $this->room = Realtime::direct($this->dm->id, (string) $this->lee->id, (string) $this->sam->id);
        $this->inbox = Realtime::direct($this->dm->id, (string) $this->lee->id);
    });

    it('authorizes only the owner of an inbox and eligible participants of an exact DM pair', function () {
        $auth = route('anslet.realtime.auth');
        $payload = ['socket_id' => '123.456', 'channel_name' => 'private-'.$this->room, 'member' => (string) $this->sam->id];
        $inbox = ['channel_name' => 'private-'.$this->inbox] + $payload;
        $this->postJson($auth, $inbox)->assertOk();
        $this->postJson($auth, $payload)->assertOk()->assertJsonMissingPath('channel_data');
        $this->postJson($auth, ['channel_name' => 'presence-'.$this->room] + $payload)->assertForbidden();
        $this->postJson($auth, ['member' => (string) $this->jo->id] + $payload)->assertForbidden();
        $this->actingAs($this->sam)->postJson($auth, ['member' => (string) $this->lee->id] + $payload)->assertOk();
        $this->postJson($auth, $inbox)->assertForbidden();
        foreach ([$this->jo, $this->admin] as $other) {
            $this->actingAs($other)->postJson($auth, $payload)->assertForbidden();
            $this->postJson($auth, $inbox)->assertForbidden();
        }
        $this->actingAs($this->lee);
        $this->get($this->samUrl)->assertOk()->assertSee('data-live-direct="'.$this->room.'"', false)
            ->assertSee('class="typing"', false)->assertDontSee('class="presence"', false)->assertDontSee('private-secret');
        $this->get($this->url)->assertSee('data-inbox="'.$this->inbox.'"', false)->assertSee('assets/realtime.js');
        $this->dm->update(['navigation' => 'hidden']);
        config(['anslet.realtime.typing' => false]);
        $this->get($this->samUrl)->assertSee('assets/realtime.js')->assertDontSee('class="typing"', false);
        Gate::define('anslet.view-section', fn ($user) => $user->id !== $this->sam->id);
        $this->postJson($auth, $payload)->assertForbidden();
        $this->actingAs($this->sam)->postJson($auth, ['member' => (string) $this->lee->id] + $payload)->assertForbidden();
    });

    it('sends content-free changes after commit and updates only the reader’s own inbox on read', /** @throws Throwable */ function () {
        $calls = [];
        $pusher = Mockery::mock(Pusher::class);
        $pusher->shouldReceive('trigger')->andReturnUsing(function ($channels, $name, $payload) use (&$calls) {
            $calls[] = [$channels, $name, $payload];
        });
        /** @var PusherBroadcaster $connection */
        $connection = Broadcast::connection();
        $connection->setPusher($pusher);
        DB::beginTransaction();
        $this->postJson($this->samUrl.'/messages', ['message' => 'Rolled back'])->assertNoContent();
        DB::rollBack();
        expect($calls)->toBeEmpty();
        $this->postJson($this->samUrl.'/messages', ['message' => 'Personal'])->assertNoContent();
        $id = $this->dm->directMessages()->soleValue('id');
        $this->postJson($this->samUrl."/messages/$id/reactions", ['reaction' => '👀'])->assertOk();
        $this->postJson($this->samUrl.'/messages?thread='.$id, ['message' => 'Reply'])->assertNoContent();
        $this->actingAs($this->sam)->get($this->leeUrl)->assertOk();
        $this->get($this->leeUrl.'?thread='.$id)->assertOk();
        $room = 'private-'.$this->room;
        $sender = 'private-'.$this->inbox;
        $recipient = 'private-'.Realtime::direct($this->dm->id, (string) $this->sam->id);
        expect($calls)->toBe([
            [[$room, $sender, $recipient], 'anslet.changed', ['kind' => 'post', 'entry' => null]],
            [[$room], 'anslet.changed', ['kind' => 'reaction', 'entry' => $id]],
            [[$room, $sender, $recipient], 'anslet.changed', ['kind' => 'reply', 'entry' => $id]],
            [[$recipient], 'anslet.changed', ['kind' => 'read', 'entry' => null]],
            [[$recipient], 'anslet.changed', ['kind' => 'read', 'entry' => $id]],
        ]);
    });
});
