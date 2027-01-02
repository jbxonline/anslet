<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\Branding;
use Anslet\Models\ChatMessage;
use Anslet\Models\DesktopDevice;
use Anslet\Models\DirectMessage;
use Anslet\Models\FeedEntry;
use Anslet\Models\ForumMessage;
use Anslet\Models\ForumReader;
use Anslet\Models\ForumTopic;
use Anslet\Models\Mention;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class, 'anslet.desktop.enabled' => true]);
    $this->reader = User::query()->forceCreate(['name' => 'Reader', 'email' => 'reader@example.test', 'password' => 'test']);
    $this->other = User::query()->forceCreate(['name' => 'Other', 'email' => 'other@example.test', 'password' => 'test']);
    $this->manualSection = Section::add('Manual', SectionType::Faq, visibility: SectionVisibility::Registered, prefix: 'guides');
    Route::middleware(['web', 'auth'])->get('host-only', fn () => 'Host');
});

function desktopQuery(): array
{
    return [
        'state' => str_repeat('c', 64),
        'code_challenge_method' => 'S256',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
        'port' => 49001,
    ];
}

function desktopCode(User $reader, string $decision = 'allow'): array
{
    $nonce = test()->actingAs($reader)->get(route('anslet.desktop.authorize', desktopQuery()))
        ->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertSee('reader@example.test')->viewData('nonce');
    $response = test()->post(route('anslet.desktop.decide'), compact('nonce', 'decision'))
        ->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
    $location = $response->headers->get('Location');
    expect($location)->toStartWith('http://127.0.0.1:49001/anslet/callback?');
    parse_str(parse_url($location, PHP_URL_QUERY), $query);
    expect($query['iss'])->toBe(route('anslet.desktop.authorize'));
    auth()->forgetGuards();
    test()->flushSession();

    return $query + ['code_verifier' => str_repeat('v', 64), 'port' => 49001];
}

function connectDesktop(User $reader): string
{
    $response = test()->postJson(route('anslet.desktop.exchange'), desktopCode($reader))->assertOk()->assertExactJson(['connected' => true]);
    $cookie = $response->getCookie(DesktopDevice::cookie());
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getDomain())->toBeNull()->and($cookie->getPath())->toBe('/')
        ->and($cookie->getExpiresTime())->toBe(0);

    return $cookie->getValue();
}

it('reports the title and logo before sign-in and tracks branding changes in the desktop notification poll', function () {
    config(['app.name' => 'Host']);
    $session = route('anslet.desktop.session');
    $poll = route('anslet.notifications.index');
    $this->getJson($session)->assertJsonStructure(['logo_id'])->assertJsonPath('logo_id', null)
        ->assertJsonPath('app_title', 'Anslet');

    $logo = (string) Str::uuid();
    Branding::query()->whereKey(1)->update(['logo_id' => $logo, 'app_title' => 'Help & Support']);
    $this->getJson($session)->assertJsonPath('authenticated', false)->assertJsonPath('logo_id', $logo)
        ->assertJsonPath('app_title', 'Help & Support');
    $this->actingAs($this->reader)->getJson($poll)->assertJsonMissingPath('logo_id')->assertJsonMissingPath('app_title');

    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader));
    $this->get($session)->assertJsonPath('logo_id', $logo)->assertJsonPath('app_title', 'Help & Support');
    $next = (string) Str::uuid();
    Branding::query()->whereKey(1)->update(['logo_id' => $next, 'app_title' => 'New title']);
    $this->get($poll)->assertJsonPath('unread', 0)->assertJsonPath('logo_id', $next)->assertJsonPath('app_title', 'New title');
    Branding::query()->whereKey(1)->update(['logo_id' => null, 'app_title' => '  ']);
    $this->get($poll)->assertJsonStructure(['logo_id'])->assertJsonPath('logo_id', null)->assertJsonPath('app_title', 'Host');
    $this->get($session)->assertJsonPath('app_title', 'Host');
});

it('returns guests to approval through the host login and requires an enabled canonical installation', function () {
    $query = desktopQuery();
    ksort($query);
    $path = route('anslet.desktop.authorize', $query);
    $this->get($path)->assertRedirect(route('login'))->assertSessionHas('url.intended', $path);
    $this->get('https://other.example/customer/help/account/desktop/session')->assertNotFound();
    config(['anslet.desktop.enabled' => false]);
    $this->get(route('anslet.desktop.session'))->assertNotFound();
});

it('rejects unsafe callback ports, missing PKCE, denial and switched accounts', function () {
    $this->actingAs($this->reader);
    foreach (['port' => '49121@example.org', 'code_challenge_method' => 'plain', 'state' => 'bad'] as $key => $value) {
        $this->get(route('anslet.desktop.authorize', [$key => $value] + desktopQuery()))->assertBadRequest();
    }
    $nonce = $this->get(route('anslet.desktop.authorize', desktopQuery()))->viewData('nonce');
    $this->actingAs($this->other)->post(route('anslet.desktop.decide'), ['nonce' => $nonce, 'decision' => 'allow'])->assertStatus(419);
    expect(desktopCode($this->reader, 'deny'))->toHaveKey('error', 'access_denied')->not->toHaveKey('code')
        ->and(DesktopDevice::query()->exists())->toBeFalse();
});

it('binds the exchange to the verifier, state and port, expiring and consuming the code', function () {
    $code = desktopCode($this->reader);
    $exchange = route('anslet.desktop.exchange');
    foreach (['code_verifier' => str_repeat('x', 64), 'state' => str_repeat('a', 64), 'port' => 49002] as $key => $value) {
        $this->postJson($exchange, [$key => $value] + $code)->assertForbidden();
    }
    $this->postJson($exchange, $code)->assertOk();
    $this->postJson($exchange, $code)->assertForbidden();
    $code = desktopCode($this->reader);
    $this->travel(61)->seconds();
    $this->postJson($exchange, $code)->assertForbidden();
});

it('keeps the web header and moves account controls into the sidebar only on desktop', function () {
    config(['anslet.profile.driver' => 'host']);
    $desktopRoot = '/<html\b[^>]*\sclass="desktop"/';
    $browser = $this->actingAs($this->reader)->get('/guides/manual')->assertOk()->assertSee('Connected devices')
        ->assertSeeInOrder([
            '<header class="bar">', 'id="notification-bell"', 'popovertarget="account-menu"', '</header>', 'id="section-menu"',
        ], false)
        ->assertDontSee('class="desktop-sidebar"', false)->assertDontSee('class="account-name"', false);
    expect($browser->getContent())->not->toMatch($desktopRoot)
        ->and(Str::betweenFirst($browser->getContent(), '<div class="brand">', '</div>'))
        ->toContain('<svg', '<span>Anslet</span>');

    $token = connectDesktop($this->reader);
    $desktop = $this->withCookie(DesktopDevice::cookie(), $token)->get('/guides/manual')
        ->assertOk()->assertDontSee('Connected devices')
        ->assertDontSee('<header class="bar">', false)->assertDontSee('<div class="brand">', false)
        ->assertSeeInOrder([
            '<aside class="desktop-sidebar">', 'id="section-menu-toggle"', 'id="section-menu"', '</nav>',
            '<footer class="desktop-account">', 'id="notification-bell"', 'id="notifications"',
            'popovertarget="account-menu"', '<span class="account-name">Reader</span>', 'id="account-menu"',
            '</footer>', '</aside>', '<main id="content"',
        ], false);
    expect($desktop->getContent())->toMatch($desktopRoot);
});

it('keeps the dashboard in the desktop account menu and leaves the host link and sidebar shortcut on the web', function () {
    config(['app.name' => 'Example', 'anslet.header.back_url' => '/workspace', 'anslet.admins.emails' => [$this->reader->email]]);
    $dashboard = 'href="'.route('anslet.dashboard').'"';
    $back = 'href="'.url('/workspace').'"';

    $this->actingAs($this->reader)->get('/guides/manual')->assertOk()->assertSeeInOrder([
        'id="account-menu"', $dashboard, $back, 'Back to Example', 'id="section-menu"', $dashboard, 'title="Dashboard"',
    ], false);

    $desktop = $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader))->get('/guides/manual')->assertOk()
        ->assertDontSee($back, false)->assertDontSeeText('Back to Example')
        ->assertSeeInOrder(['id="account-menu"', $dashboard, 'Anslet Dashboard', '</nav>'], false);
    expect(Str::betweenFirst($desktop->getContent(), 'id="section-menu"', '</nav>'))->not->toContain($dashboard, '<hr>');
});

it('shares a personal theme between the browser and a connected desktop for the same account', function () {
    $url = route('anslet.personal.edit');
    $this->actingAs($this->reader)->put($url, ['theme' => 'ocean'])->assertSessionMissing('errors');

    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader));
    $this->get('/guides/manual')->assertOk()->assertSee('data-theme="ocean"', false);
    $this->put($url, ['theme' => 'lilac'])->assertSessionMissing('errors');

    $this->actingAs($this->other)->get('/guides/manual')->assertOk()->assertSee('data-theme="default"', false);
    $this->actingAs($this->reader)->get('/guides/manual')->assertOk()->assertSee('data-theme="lilac"', false);
});

it('keeps the previous menu listings while the desktop navigation migration is pending', /** @throws Throwable */ function () {
    Section::add('Unlisted', SectionType::Channel, visibility: SectionVisibility::Registered, showInNavigation: false);
    $migration = require __DIR__.'/../../database/migrations/2027_01_01_000004_add_section_desktop_navigation.php';
    $migration->down();

    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader));
    $page = $this->get('/guides/manual')->assertOk();
    expect(Str::betweenFirst($page->getContent(), 'aria-label="Sections">', '</nav>'))
        ->toContain('Manual')->not->toContain('Unlisted', 'No sections available');

    $migration->up();
});

it('uses desktop listings for sections and channels while preserving access and direct links', /** @throws Throwable */ function () {
    $this->manualSection->update(['show_in_navigation' => false, 'navigation' => 'hidden']);
    Section::add('Updates', SectionType::Channel, visibility: SectionVisibility::Registered, showInNavigation: false);
    Section::add('Website', SectionType::Faq, visibility: SectionVisibility::Public, showOnDesktop: false);
    Section::add('News', SectionType::Channel, visibility: SectionVisibility::Registered, showOnDesktop: false);
    Section::add('Retired', SectionType::Faq, visibility: SectionVisibility::Hidden);
    Section::add('Staff', SectionType::Faq, visibility: SectionVisibility::Private);

    $browser = $this->actingAs($this->reader)->get('/customer/help/website')->assertOk()
        ->assertDontSee('id="section-menu-toggle"', false);
    expect(Str::betweenFirst($browser->getContent(), 'aria-label="Sections">', '</nav>'))
        ->toContain('Website', 'News')->not->toContain('Manual', 'Updates', 'Retired', 'Staff');
    $this->get('/guides/manual')->assertOk()->assertSee('data-navigation="hidden"', false);

    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader));
    $this->get('/customer/help/staff')->assertForbidden();
    $this->get('/customer/help/website')->assertOk();
    foreach ([false, true] as $admin) {
        config(['anslet.admins.emails' => $admin ? [$this->reader->email] : []]);
        $page = $this->get('/guides/manual')->assertOk()->assertSee('data-navigation="full"', false)
            ->assertSee('aria-controls="section-menu" aria-expanded="true"', false);
        $menu = Str::betweenFirst($page->getContent(), 'aria-label="Sections">', '</nav>');
        expect($menu)->toContain('title="Manual"', 'Updates')->not->toContain('Website', 'News', 'Retired', 'class="unlisted"');
        if (! $admin) {
            expect($menu)->not->toContain('Staff');
        }
    }
});

it('starts desktop with a full sidebar even for a collapsed web menu or host layout', /** @throws Throwable */ function () {
    View::addLocation(__DIR__.'/../Fixtures/views');
    config(['anslet.layouts.website' => ['name' => 'Main website', 'component' => 'layouts.website']]);
    $this->manualSection->update(['layout' => 'website']);
    Section::add('Docs', SectionType::Documentation, visibility: SectionVisibility::Public);
    $this->actingAs($this->reader)->get('/guides/manual')->assertOk()->assertSeeText('Acme website');
    $this->get('/customer/help/docs')->assertOk()->assertSee('data-navigation="collapsed"', false);

    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader));
    foreach (['/guides/manual', '/customer/help/docs'] as $url) {
        $this->get($url)->assertOk()->assertDontSeeText('Acme website')->assertSee('data-navigation="full"', false)
            ->assertSee('id="section-menu-toggle"', false)->assertSee('id="section-menu"', false);
    }
});

it('restores a scoped principal for Anslet only and rechecks section access and revocation', function () {
    $token = connectDesktop($this->reader);
    $this->withCookie(DesktopDevice::cookie(), $token);
    $this->get('/customer/help/account/desktop/session')->assertJsonPath('authenticated', true);
    $this->get('/customer/help')->assertRedirect('/guides/manual');
    $this->get('/guides/manual')->assertOk()->assertDontSee('Connected devices');
    $this->get('/customer/help/account/notifications')->assertOk();
    $this->get('/ops/support')->assertForbidden();
    $this->get('/host-only')->assertRedirect(route('login'));
    $this->get(route('anslet.desktop.devices'))->assertRedirect(route('login'));
    $this->manualSection->update(['visibility' => SectionVisibility::Hidden]);
    $this->get('/guides/manual')->assertForbidden();
    $this->get('/customer/help')->assertOk()->assertSee('No sections available')->assertDontSee('Manual');

    $device = DesktopDevice::query()->sole();
    $this->actingAs($this->other)->delete(route('anslet.desktop.revoke', $device))->assertNotFound();
    $this->actingAs($this->reader)->get(route('anslet.desktop.devices'))->assertSee('Revoke access');
    $this->delete(route('anslet.desktop.revoke', $device))->assertRedirect();
    auth()->forgetGuards();
    $this->get(route('anslet.desktop.session'))->assertJsonPath('authenticated', false);
});

it('shows a connected desktop on an empty installation and still protects the dashboard', function () {
    $this->manualSection->delete();
    $token = connectDesktop($this->reader);
    $this->actingAs($this->reader)->get('/customer/help')->assertForbidden();
    auth()->forgetGuards();
    $this->withCookie(DesktopDevice::cookie(), $token);
    $this->get('/customer/help')->assertOk()->assertSee('Connected to')->assertSee('Check again')
        ->assertSee('data-navigation="hidden"', false)->assertDontSee('class="section-menu"', false)
        ->assertDontSee('id="section-menu-toggle"', false)
        ->assertSee('id="notification-bell"', false)->assertSee('id="account-menu"', false);
    $this->get('/ops/support')->assertForbidden();
    config(['anslet.admins.emails' => [$this->reader->email]]);
    $this->get('/customer/help')->assertRedirect(route('anslet.dashboard'));
});

it('checks the host security version and access gate and never grants recent authentication', function () {
    config(['anslet.desktop.session_versions' => ['security.version' => 'name']]);
    $this->withSession(['security.version' => 'Reader']);
    $token = connectDesktop($this->reader);
    $this->withCookie(DesktopDevice::cookie(), $token);
    $this->get(route('anslet.desktop.session'))->assertJsonPath('authenticated', true)
        ->assertSessionHas('security.version', 'Reader')->assertSessionMissing('security.confirmed');
    $this->reader->forceFill(['name' => 'Reset'])->save();
    $this->get(route('anslet.desktop.session'))->assertJsonPath('authenticated', false);
    $this->reader->forceFill(['name' => 'Reader'])->save();
    Gate::define('anslet.connect-desktop', fn () => false);
    $this->get(route('anslet.desktop.session'))->assertJsonPath('authenticated', false);
});

it('keeps approvals across years and revokes just the current connection on disconnect', function () {
    app('cookie')->setDefaultPathAndDomain('/', '.example.test', true);
    $this->delete(route('anslet.desktop.session'))->assertForbidden();
    $first = connectDesktop($this->reader);
    $second = connectDesktop($this->reader);
    $this->travel(31)->days();
    $this->withCookie(DesktopDevice::cookie(), $first)->get(route('anslet.desktop.session'))->assertJsonPath('authenticated', true);
    $this->travel(5)->years();
    $this->withCookie(DesktopDevice::cookie(), $first)->delete(route('anslet.desktop.session'))->assertOk();
    $this->get(route('anslet.desktop.session'))->assertJsonPath('authenticated', false);
    $this->withCookie(DesktopDevice::cookie(), $second)->get(route('anslet.desktop.session'))->assertJsonPath('authenticated', true);
    $this->get('/customer/help')->assertRedirect('/guides/manual');
});

it('preserves only still valid devices when removing the old time limit', function () {
    $expired = connectDesktop($this->reader);
    $current = connectDesktop($this->reader);
    $migration = require __DIR__.'/../../database/migrations/2027_01_01_000003_remove_desktop_device_expiry.php';
    $migration->down();
    DesktopDevice::query()->where('token_hash', hash('sha256', $expired))->update(['expires_at' => now()]);
    $migration->up();
    $this->travel(2)->years();
    expect(DesktopDevice::active($expired))->toBeNull()
        ->and(DesktopDevice::active($current))->not->toBeNull();
});

it('delivers new alerts in order, with one cursor per device, and rechecks read status and access', /** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'anslet']);
    foreach ([$this->reader, $this->other] as $member) {
        ProfileRecord::query()->create(['user_id' => $member->id, 'display_name' => $member->name, 'handle' => strtolower($member->name)]);
    }
    $dm = Section::add('Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $channel = Section::add('News', SectionType::Channel, visibility: SectionVisibility::Registered);
    $forum = Section::add('Ideas', SectionType::Forum, visibility: SectionVisibility::Registered);
    $topic = $forum->topics()->save(new ForumTopic(['title' => 'Ideas']));
    $reader = $topic->readers()->save(new ForumReader(['user_id' => $this->reader->getKey(), 'is_subscribed' => true]));
    $poll = route('anslet.notifications.index', ['desktop' => 1]);
    $this->actingAs($this->reader)->getJson($poll)->assertJsonMissingPath('desktop');
    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader))->withCredentials();
    $this->getJson($poll)->assertJsonPath('desktop.cursor', 'start')->assertJsonPath('desktop.items', []);

    $channel->posts()->save(new FeedEntry(['message' => 'Announcement']));
    $parent = $dm->directMessages()->save(new DirectMessage(['user_id' => $this->reader->getKey(), 'recipient_id' => $this->other->getKey(), 'body' => 'Hello']));
    $reply = $dm->directMessages()->save(new DirectMessage(['user_id' => $this->other->getKey(), 'recipient_id' => $this->reader->getKey(), 'body' => 'Private **reply**', 'parent_id' => $parent->id]));
    $this->actingAs($this->other);
    $post = $topic->messages()->save(new ForumMessage(['user_id' => $this->other->getKey(), 'body' => 'A reply']));
    Mention::record($forum, $post);
    $tag = $topic->messages()->save(new ForumMessage(['user_id' => $this->other->getKey(), 'body' => 'Hi @reader']));
    Mention::record($forum, $tag);
    auth()->forgetGuards();
    $this->flushSession();
    $this->getJson($poll)->assertJsonPath('desktop.items', []);
    $feed = $this->getJson($poll.'&after=start')->assertOk()->assertJsonPath('desktop.live', null)
        ->assertDontSee('Private')->json('desktop');
    expect(array_column($feed['items'], 'kind'))->toBe(['announcement', 'direct', 'following', 'mention'])
        ->and($feed['items'][1]['url'])->toContain('thread='.$parent->id)->toEndWith('#message-'.$reply->id);
    $this->getJson($poll.'&after='.$feed['cursor'])->assertJsonPath('desktop.items', []);
    $this->getJson($poll.'&after=start&previews=1')->assertJsonPath('desktop.items.1.preview', 'Private reply');
    $this->postJson(route('anslet.notifications.open', $feed['items'][3]['mention']))
        ->assertJsonPath('url', $feed['items'][3]['url']);
    $reply->forceFill(['read_at' => now()])->save();
    $channel->update(['visibility' => SectionVisibility::Hidden]);
    $reader->update(['is_subscribed' => false]);
    $this->getJson($poll.'&after=start')->assertJsonPath('desktop.items', []);
});

it('distinguishes chat mentions from system posts and expires old references', /** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'anslet']);
    foreach ([$this->reader, $this->other] as $member) {
        ProfileRecord::query()->create(['user_id' => $member->id, 'display_name' => $member->name, 'handle' => strtolower($member->name)]);
    }
    $channel = Section::add('News', SectionType::Channel, visibility: SectionVisibility::Registered);
    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader))->withCredentials();
    $poll = route('anslet.notifications.index', ['desktop' => 1, 'after' => 'start']);
    $this->actingAs($this->other);
    $chat = $channel->chatMessages()->save(new ChatMessage(['user_id' => $this->other->getKey(), 'body' => 'Hi @reader']));
    Mention::record($channel, $chat);
    auth()->forgetGuards();
    $this->flushSession();
    $feed = $this->getJson($poll)->assertOk()->assertJsonCount(1, 'desktop.items')
        ->assertJsonMissingPath('desktop.items.0.title')->assertJsonMissingPath('desktop.items.0.preview')
        ->assertJsonPath('desktop.items.0.kind', 'mention')->json('desktop');
    expect($feed['items'][0]['url'])->toEndWith('#message-'.$chat->id);
    $this->getJson($poll.'&previews=1')->assertJsonPath('desktop.items.0.title', 'Other mentioned you in News');
    $this->travel(50)->minutes();
    $channel->posts()->save(new FeedEntry(['message' => 'New update']));
    $this->travel(11)->minutes();
    $items = $this->getJson($poll)->assertJsonCount(1, 'desktop.items')
        ->assertJsonPath('desktop.items.0.kind', 'announcement')->json('desktop.items');
    $this->get($items[0]['url'])->assertOk()->assertSee('New update');
});

it('delivers agent replies to the poster and skips the initial post and system messages', /** @throws Throwable */ function () {
    $customers = AnsletRoles::create(['display_name' => 'Customers']);
    AnsletRoles::assignMany([$this->reader], $customers);
    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader))->withCredentials();
    $section = Section::add('Support', SectionType::SupportTickets, visibility: SectionVisibility::Private);
    $section->ticketSettings()->create(['posting_roles' => [$customers->key()], 'agent_roles' => [], 'inactivity_days' => 3]);
    $ticket = $section->tickets()->save(new Ticket(['title' => 'Billing', 'poster_id' => $this->reader->getKey(), 'last_activity_at' => now()]));
    $ticket->appendMessage('Initial post', $this->reader->getKey());
    $ticket->transferTo((string) $this->other->getKey());
    $ticket->appendMessage('System update');
    $ticket->appendMessage('Our response', $this->other->getKey());
    $poll = route('anslet.notifications.index', ['desktop' => 1, 'after' => 'start', 'previews' => 1]);
    $this->getJson($poll)->assertOk()->assertJsonCount(1, 'desktop.items')
        ->assertJsonPath('desktop.items.0.kind', 'reply')->assertJsonPath('desktop.items.0.preview', 'Our response');
});

it('delivers ticket assignments and replies only to current participants', /** @throws Throwable */ function () {
    config(['anslet.admins.emails' => [$this->reader->email]]);
    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader))->withCredentials();
    $section = Section::add('Support', SectionType::SupportTickets, visibility: SectionVisibility::Private);
    $section->ticketSettings()->create(['posting_roles' => [], 'agent_roles' => [], 'inactivity_days' => 3]);
    $ticket = $section->tickets()->save(new Ticket(['title' => 'Billing', 'poster_id' => $this->other->getKey(), 'last_activity_at' => now()]));
    $ticket->appendMessage('Hello', $this->other->getKey());
    $ticket->appendMessage('Unassigned reply', $this->other->getKey());
    $poll = route('anslet.notifications.index', ['desktop' => 1, 'after' => 'start']);
    $shared = $this->getJson($poll)->assertJsonCount(1, 'desktop.items')
        ->assertJsonPath('desktop.items.0.kind', 'reply')->json('desktop');
    $ticket->transferTo((string) $this->reader->getKey());
    $ticket->appendMessage('New reply', $this->other->getKey());
    $poll = route('anslet.notifications.index', ['desktop' => 1, 'after' => $shared['cursor']]);
    $feed = $this->getJson($poll)->assertOk()->json('desktop');
    expect(array_column($feed['items'], 'kind'))->toBe(['assignment', 'reply']);
    $this->get($feed['items'][1]['url'])->assertOk();
    $this->getJson($poll)->assertJsonPath('desktop.items', []);
    $ticket->transferTo((string) $this->other->getKey());
    $ticket->appendMessage('Reassigned', $this->other->getKey());
    $this->getJson($poll)->assertJsonPath('desktop.items', []);
});

it('authorizes only the current device account and signals after commit without broadcasting message data', /** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'host', 'anslet.profile.required' => false, 'anslet.realtime.enabled' => true, 'broadcasting.default' => 'test',
        'broadcasting.connections.test' => ['driver' => 'reverb', 'key' => 'public', 'secret' => 'secret', 'app_id' => '42',
            'options' => ['host' => 'socket.example.test', 'scheme' => 'https', 'port' => 443]]]);
    $this->withCookie(DesktopDevice::cookie(), connectDesktop($this->reader))->withCredentials();
    $poll = route('anslet.notifications.index', ['desktop' => 1, 'after' => 'start']);
    $live = $this->getJson($poll)->assertOk()->assertDontSee('secret')->json('desktop.live');
    $auth = route('anslet.realtime.auth');
    $this->postJson($auth, ['channel_name' => $live['channel'].'a', 'socket_id' => '123.456'])->assertForbidden();
    $this->postJson($auth, ['channel_name' => $live['channel'], 'socket_id' => '123.456'])->assertOk()->assertJsonStructure(['auth']);
    $pusher = Mockery::mock(Pusher\Pusher::class);
    $pusher->shouldReceive('trigger')->once()->with([$live['channel']], 'anslet.changed', ['kind' => 'desktop'], []);
    /** @var PusherBroadcaster $connection */
    $connection = Broadcast::connection();
    $connection->setPusher($pusher);
    $section = Section::add('Messages', SectionType::DirectMessages, visibility: SectionVisibility::Registered);
    $data = ['user_id' => $this->other->getKey(), 'recipient_id' => $this->reader->getKey(), 'body' => 'Private'];
    DB::beginTransaction();
    $section->directMessages()->save(new DirectMessage($data));
    DB::rollBack();
    $this->getJson($poll)->assertJsonPath('desktop.items', []);
    $section->directMessages()->save(new DirectMessage($data));
    $this->getJson($poll)->assertJsonCount(1, 'desktop.items');
    $this->actingAs($this->reader)->postJson($auth, ['channel_name' => $live['channel'], 'socket_id' => '123.456'])->assertForbidden();
});
