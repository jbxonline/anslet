<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\Anslet;
use Anslet\Models\Section;
use Anslet\Support\Realtime;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Pusher\Pusher;

beforeEach(/** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'host']);
    config([
        'broadcasting.default' => 'cloud',
        'broadcasting.connections.cloud' => [
            'driver' => 'reverb',
            'key' => 'public-key',
            'app_id' => '12345',
            'secret' => 'private-secret',
            'options' => ['host' => 'ws-test-reverb.laravel.cloud', 'port' => '443', 'scheme' => 'https'],
        ],
    ]);
    $this->reader = (new User)->forceFill(['id' => 12, 'name' => 'Lee <Tester>', 'email' => 'private@example.test', 'handle' => 'lee']);
    $this->actingAs($this->reader);
    $this->channel = Section::add('General', SectionType::Channel, visibility: SectionVisibility::Public);
    $this->channel->channelSettings()->update([
        'posting' => 'readers', 'allow_reactions' => true, 'allow_replies' => true,
        'publishing_key' => 'general', 'allow_system' => true,
    ]);
    $this->authUrl = route('anslet.realtime.auth');
    $this->subscription = ['socket_id' => '123.456', 'channel_name' => 'private-anslet.channel.'.$this->channel->id];
});

it('keeps polling by default and when the configured connection cannot carry live events', function () {
    expect(config('anslet.realtime'))->toBe(['enabled' => false, 'typing' => true, 'presence' => false]);
    $this->postJson($this->authUrl, $this->subscription)->assertNotFound();
    $this->get('/anslet/general')->assertOk()->assertSee('data-poll=', false)
        ->assertDontSee('assets/realtime.js')->assertDontSee('class="typing"', false);
    config(['anslet.realtime.enabled' => true, 'broadcasting.connections.cloud.secret' => null]);
    expect(Realtime::options())->toBeNull();
    config(['broadcasting.default' => 'log']);
    $this->postJson('/anslet/general/messages', ['message' => 'Still works'])->assertNoContent();
    $this->get('/anslet/general')->assertSee('Still works')->assertDontSee('assets/realtime.js');
    $this->getJson('/anslet/general/messages?after=0')->assertJsonPath('more', false);
});

it('ships the client with runtime Cloud settings and respects each opt-in independently', function () {
    config(['anslet.realtime.enabled' => true]);
    expect(Realtime::options())->toBe([
        'broadcaster' => 'reverb', 'key' => 'public-key',
        'wsHost' => 'ws-test-reverb.laravel.cloud', 'wsPort' => 443, 'wssPort' => 443, 'forceTLS' => true,
    ]);
    $page = $this->get('/anslet/general')->assertOk()->assertSee('assets/realtime.js?v=')
        ->assertSee('ws-test-reverb.laravel.cloud')->assertSee('public-key')->assertDontSee('private-secret')
        ->assertSee('class="typing"', false)->assertDontSee('class="presence"', false);
    // The desktop layout offsets the content using the .section-menu + main selector.
    expect($page->getContent())->toMatch('~</nav>\s*<main~');
    $this->get(route('anslet.realtime.script'))->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=UTF-8');
    $this->get('/anslet/general?updates=1')->assertDontSee('class="typing"', false);
    config(['anslet.realtime.presence' => true, 'anslet.realtime.typing' => false]);
    $this->get('/anslet/general')->assertSee('class="presence"', false)->assertDontSee('class="typing"', false);
    $this->actingAsGuest()->get('/anslet/general')->assertSee('data-poll=', false)
        ->assertDontSee('assets/realtime.js')->assertDontSee('class="presence"', false);
    $this->postJson($this->authUrl, $this->subscription)->assertUnauthorized();
    $this->getJson(route('anslet.realtime.unread'))->assertUnauthorized();
});

it('signs only the configured channel types for authorised readers with a valid profile', /** @throws Throwable */ function () {
    config(['anslet.realtime.enabled' => true]);
    $this->channel->channelSettings()->update(['posting' => 'admins']);
    $this->postJson($this->authUrl, $this->subscription)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('auth', fn ($value) => str_starts_with($value, 'public-key:'))
        ->assertJsonMissingPath('channel_data');
    $this->postJson($this->authUrl, ['socket_id' => 'invalid'] + $this->subscription)->assertUnprocessable();
    $id = $this->channel->id;
    $presence = ['channel_name' => "presence-anslet.channel.$id"] + $this->subscription;
    $this->postJson($this->authUrl, $presence)->assertForbidden();
    config(['anslet.realtime.presence' => true]);
    $result = $this->postJson($this->authUrl, $presence)->assertOk()->assertDontSee('private@example.test');
    $data = json_decode($result->json('channel_data'), true);
    expect($data['user_info']['name'])->toBe('Lee <Tester>')
        ->and($data['user_id'])->toBe($data['user_info']['id'])->not->toBe('12');
    foreach (['private-host.1', "presence-anslet.unread.$id", "anslet.channel.$id", "private-anslet.channel.$id.extra"] as $name) {
        $this->postJson($this->authUrl, ['channel_name' => $name] + $this->subscription)->assertForbidden();
    }
    $this->postJson($this->authUrl, ['channel_name' => "private-anslet.unread.$id"] + $this->subscription)->assertOk();
    $forum = Section::add('Other', SectionType::Forum, visibility: SectionVisibility::Registered);
    $this->postJson($this->authUrl, ['channel_name' => "private-anslet.channel.$forum->id"] + $this->subscription)->assertNotFound();
    $this->channel->update(['visibility' => SectionVisibility::Private]);
    $this->postJson($this->authUrl, $this->subscription)->assertForbidden();
    $this->channel->update(['visibility' => SectionVisibility::Registered]);
    config(['anslet.profile.driver' => 'anslet']);
    $this->postJson($this->authUrl, $presence)->assertForbidden();
    config(['anslet.profile.driver' => 'host']);
    Gate::define('anslet.view-section', fn () => false);
    $this->postJson($this->authUrl, $this->subscription)->assertForbidden();
});

it('lets administrators preview a hidden channel without listing it in the sidebar', function () {
    config(['anslet.realtime.enabled' => true, 'anslet.admins.emails' => [$this->reader->email]]);
    $this->channel->update(['visibility' => SectionVisibility::Hidden]);
    $this->get('/anslet/general')->assertOk()->assertDontSee('id="channel-list"', false)
        ->assertSee('assets/realtime.js')->assertSee('data-live-channel=', false);
    $this->postJson($this->authUrl, $this->subscription)->assertOk();
});

it('retains live delivery on a directly linked channel without a section menu', function () {
    config(['anslet.realtime.enabled' => true]);
    $this->channel->update(['navigation' => 'hidden', 'show_in_navigation' => false, 'prefix' => '']);
    $this->get('/general')->assertOk()->assertDontSee('aria-label="Sections"', false)
        ->assertSee('assets/realtime.js')->assertSee('data-live-channel=', false)
        ->assertSee('data-poll="'.url('/general/messages').'"', false);
    $this->postJson('/general/messages', ['message' => 'New message'])->assertNoContent();
    $this->getJson('/general/messages?after=0')->assertOk()->assertSee('New message');
});

it('signals committed posts once and sends scoped reply and reaction changes without message content', /** @throws Throwable */ function () {
    config(['anslet.realtime.enabled' => true]);
    $calls = [];
    $pusher = Mockery::mock(Pusher::class);
    $pusher->shouldReceive('trigger')->andReturnUsing(function ($channels, $name, $payload) use (&$calls) {
        $calls[] = [$channels, $name, $payload];
    });
    /** @var PusherBroadcaster $connection */
    $connection = Broadcast::connection();
    $connection->setPusher($pusher);
    DB::beginTransaction();
    Anslet::alert('general', 'Rolled back');
    DB::rollBack();
    DB::transaction(/** @throws Throwable */ function () use (&$calls) {
        Anslet::alert('general', 'A private update', 'retry');
        expect($calls)->toBeEmpty();
    });
    $post = Anslet::alert('general', 'Duplicate', 'retry');
    $this->postJson('/anslet/general/messages', ['message' => 'Private chat'])->assertNoContent();
    $thread = '/anslet/general/updates/'.$post->id;
    $this->get($thread)->assertOk()->assertSee('data-thread="'.$post->id.'"', false)->assertSee('class="typing"', false);
    $this->postJson($thread.'/replies', ['message' => 'Private reply'])->assertNoContent();
    $this->postJson($thread.'/reactions', ['reaction' => 'Like'])->assertOk();
    $room = 'private-anslet.channel.'.$this->channel->id;
    $menu = 'private-anslet.unread.'.$this->channel->id;
    expect($calls)->toBe([
        [[$room, $menu], 'anslet.changed', ['kind' => 'post', 'entry' => null]],
        [[$room, $menu], 'anslet.changed', ['kind' => 'post', 'entry' => null]],
        [[$room], 'anslet.changed', ['kind' => 'reply', 'entry' => $post->id]],
        [[$room], 'anslet.changed', ['kind' => 'reaction', 'entry' => $post->id]],
    ]);
});

it('keeps a saved message when the broadcast provider fails', /** @throws Throwable */ function () {
    config(['anslet.realtime.enabled' => true]);
    Exceptions::fake();
    $pusher = Mockery::mock(Pusher::class);
    $pusher->shouldReceive('trigger')->once()->andThrow(new RuntimeException('Service unavailable'));
    /** @var PusherBroadcaster $connection */
    $connection = Broadcast::connection();
    $connection->setPusher($pusher);
    $this->postJson('/anslet/general/messages', ['message' => 'Saved once'])->assertNoContent();
    Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'Service unavailable');
    $this->assertDatabaseCount('anslet_feed_entries', 1);
    $this->getJson('/anslet/general/messages?after=0')->assertSee('Saved once');
});

it('scopes catch-up activity and unread counts to the current audience and filtered timeline', /** @throws Throwable */ function () {
    $other = Section::add('Hidden', SectionType::Channel, visibility: SectionVisibility::Hidden);
    $other->channelSettings()->update(['allow_system' => true, 'publishing_key' => 'hidden']);
    $secret = Anslet::alert('hidden', 'Secret');
    $update = Anslet::alert('general', 'Release');
    $this->postJson('/anslet/general/messages', ['message' => 'My message'])->assertNoContent();
    $chat = $this->channel->posts()->latest('id')->first();
    $thread = '/anslet/general/updates/'.$update->id;
    $this->postJson($thread.'/reactions', ['reaction' => 'Like'])->assertOk();
    $this->postJson($thread.'/replies', ['message' => 'A reply'])->assertNoContent();
    config(['anslet.realtime.enabled' => true]);
    $this->getJson(route('anslet.realtime.unread'))->assertExactJson([$this->channel->id => 1]);
    $entries = implode(',', [$update->id, $chat->id, $secret->id]);
    $this->getJson("/anslet/general/messages?updates=1&after=0&entries=$entries")->assertOk()
        ->assertJsonPath("activity.replies.$update->id", 1)
        ->assertJsonPath("activity.reactions.$update->id.Like.mine", 1)
        ->assertJsonMissingPath("activity.replies.$chat->id")->assertJsonMissingPath("activity.replies.$secret->id");
    $this->getJson($thread."/replies?after=0&entries=$entries")->assertOk()
        ->assertJsonPath("activity.replies.$chat->id", 0)->assertJsonMissingPath("activity.replies.$secret->id");
    $this->getJson(route('anslet.realtime.unread'))->assertExactJson([]);
    $this->getJson('/anslet/general/messages?after=0&entries=1,foo')->assertUnprocessable();
});
