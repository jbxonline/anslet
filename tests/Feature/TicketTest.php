<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithTickets;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

pest()->use(WithTickets::class);

beforeEach(/** @throws Throwable */ function () {
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    foreach (['admin', 'poster', 'customer', 'alex', 'sam', 'visitor'] as $name) {
        $this->$name = User::query()->forceCreate(['name' => ucfirst($name), 'email' => "$name@example.test", 'password' => 'unused']);
    }
    $this->posting = AnsletRoles::create(['display_name' => 'Customers']);
    $this->agents = AnsletRoles::create(['display_name' => 'Support team']);
    AnsletRoles::assignMany([$this->poster, $this->customer], $this->posting);
    AnsletRoles::assignMany([$this->alex, $this->sam], $this->agents);
    $this->details = [
        'type' => 'support_tickets', 'name' => 'Support tickets', 'slug' => 'support',
        'tickets' => ['posting_roles' => [$this->posting->key()], 'agent_roles' => [$this->agents->key()], 'inactivity_days' => 3],
    ];
    $this->url = '/customer/help/support';
    $this->store = $this->url.'/tickets';
    $this->opening = ['title' => 'Missing invoice', 'message' => 'Please check **December**.'];
    $this->actingAs($this->admin);
});

it('keeps ticket lists and direct ticket links usable without a sidebar entry', function () {
    $this->details += ['show_in_navigation' => 0, 'navigation' => 'collapsed', 'prefix' => ''];
    $section = $this->addTicketSection();
    $this->store = '/support/tickets';
    $url = $this->submitTicket();
    $this->get('/support')->assertOk()->assertDontSee('class="ticket-boxes"', false)
        ->assertSee('aria-label="Ticket lists"', false)->assertSee('href="'.url($url).'"', false);
    $this->actingAs($this->visitor)->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('anslet.sections.edit', $section))->assertOk()
        ->assertSee('value="collapsed" selected', false)->assertSee('name="show_in_navigation"', false);
    $this->put(route('anslet.sections.update', $section), ['navigation' => 'hidden'] + $this->details)
        ->assertSessionMissing('errors');
    $this->get($url)->assertOk()->assertDontSee('aria-label="Sections"', false)->assertSeeText('Missing invoice');
    $this->get('/support')->assertOk()->assertSee('aria-label="Ticket lists"', false);
});

it('configures private role lists and inactivity, validates edits and protects existing tickets', function () {
    $this->get(route('anslet.dashboard'))->assertOk()->assertSeeText('Support tickets')
        ->assertSeeText('Posting roles')->assertSeeText('Agent roles')->assertSeeText('Customers');
    $store = route('anslet.sections.store');
    $this->post($store, ['type' => 'support_tickets', 'name' => 'Help'])
        ->assertSessionHasErrors(['tickets.posting_roles', 'tickets.agent_roles', 'tickets.inactivity_days']);
    $this->post($store, ['tickets' => ['posting_roles' => ['custom-999'], 'inactivity_days' => 1] + $this->details['tickets']] + $this->details)
        ->assertSessionHasErrors('tickets.inactivity_days');
    $this->post($store, ['tickets' => ['agent_roles' => [$this->posting->key()]] + $this->details['tickets']] + $this->details)
        ->assertSessionHasErrors('tickets.agent_roles');
    $this->post($store, ['tickets' => ['posting_roles' => ['custom-999']] + $this->details['tickets']] + $this->details)
        ->assertSessionHasErrors('tickets.posting_roles');
    $this->assertDatabaseCount('anslet_sections', 0);
    $this->details['visibility'] = 'public';
    $section = $this->addTicketSection();
    expect($section->visibility)->toBe(SectionVisibility::Private)
        ->and($section->ticketSettings->agent_roles)->toBe([$this->agents->key()]);
    $url = route('anslet.sections.update', $section);
    $this->get($url.'/edit')->assertOk()->assertSee('value="'.$this->agents->key().'" checked', false);
    $this->details['tickets']['inactivity_days'] = 9;
    $this->put($url, $this->details)->assertSessionMissing('errors');
    expect($section->refresh()->ticketSettings->inactivity_days)->toBe(9);
    $this->submitTicket();
    $this->actingAs($this->admin)->put($url, ['type' => 'faq'] + $this->details)->assertSessionHasErrors('type');
    $this->get($url.'/edit')->assertOk()->assertSeeText('Agent roles')->assertDontSeeText('Who can view this section?');
    $this->put($url, ['name' => 'Help', 'slug' => 'support', 'tickets' => $this->details['tickets']])->assertSessionMissing('errors');
});

it('uses current roles for the menu, direct links and creation with agents taking precedence', /** @throws Throwable */ function () {
    $section = $this->addTicketSection();
    $this->actingAsGuest()->get($this->url)->assertRedirect('/sign-in');
    $this->postJson($this->store, $this->opening)->assertUnauthorized();
    $this->actingAs($this->visitor)->get($this->url)->assertForbidden();
    $this->get('/customer/help')->assertForbidden();
    $this->post($this->store, $this->opening)->assertForbidden();
    $this->actingAs($this->poster)->get('/customer/help')->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSeeText('New ticket')->assertDontSeeText('Inbox');
    $this->get($this->store.'/create')->assertOk()->assertSee('data-toolbar="fixed"', false)
        ->assertSee('name="message"', false)->assertDontSee('data-mode=', false);
    $this->post($this->store, ['title' => '', 'message' => '---'])->assertSessionHasErrors(['title', 'message']);
    $this->get($this->url.'?box=inbox')->assertNotFound();
    $this->get($this->url.'/mentions')->assertNotFound();
    foreach ([$this->alex, $this->admin] as $agent) {
        AnsletRoles::assign($agent, $this->posting);
        $this->actingAs($agent)->get($this->url)->assertOk()->assertSeeText('Inbox')->assertDontSeeText('New ticket');
        $this->get($this->store.'/create')->assertForbidden();
        $this->post($this->store, $this->opening)->assertForbidden();
    }
    $this->assertDatabaseCount('anslet_tickets', 0);
    $this->actingAs($this->poster);
    $context = $this->get($this->store.'/create')->viewData('context');
    $section->ticketSettings->update(['agent_roles' => [$this->agents->key(), 'custom-33']]);
    $this->post($this->store, ['context' => $context] + $this->opening)->assertConflict();
    Gate::define('anslet.view-section', fn () => false);
    $this->post($this->store, $this->opening)->assertForbidden();
    $this->get($this->url)->assertForbidden();
});

it('tracks unread tickets independently and limits access to the poster and claiming agent', /** @throws Throwable */ function () {
    $this->addTicketSection();
    $ticket = $this->submitTicket();
    $this->get($ticket)->assertOk()->assertSee('<strong>December</strong>', false)->assertSeeText('Close ticket');
    $this->patch($ticket, ['action' => 'assign'])->assertForbidden();
    $this->actingAs($this->customer)->get($this->url)->assertOk()->assertDontSeeText('Missing invoice')->assertDontSee('1 unread ticket');
    $this->get($ticket)->assertNotFound();
    $this->post($ticket.'/messages', ['message' => 'Private'])->assertNotFound();
    $this->patch($ticket, ['action' => 'close'])->assertNotFound();

    foreach ([$this->sam, $this->alex] as $agent) {
        $this->actingAs($agent)->get($this->url)->assertOk()->assertSeeText('Missing invoice')->assertSeeText('Unread')
            ->assertSee('1 unread across sections')->assertSee('1 unread ticket')->assertDontSeeText('Assigned tickets');
        $this->get($ticket)->assertOk()->assertSeeText('Assign to me')->assertDontSeeText('Send reply');
        $this->get($this->url)->assertDontSeeText('Unread')->assertDontSee('1 unread ticket')->assertDontSee('unread across sections');
    }
    $this->get($this->url.'?box=assigned')->assertNotFound();
    $this->get($this->url.'?box=closed&agent=1')->assertForbidden();
    $this->post($ticket.'/messages', ['message' => 'Too soon'])->assertForbidden();
    $this->patch($ticket, ['action' => 'close'])->assertForbidden();
    $this->patch($ticket, ['action' => 'assign', 'assignee_id' => $this->sam->id])->assertRedirect($ticket);
    $this->get($this->url)->assertDontSeeText('Missing invoice');
    $this->get($this->url.'?box=mine')->assertSeeText('Missing invoice');
    $this->get($ticket)->assertSeeText('Send reply')->assertDontSeeText('Assign to me');
    $this->actingAs($this->sam)->get($this->url)->assertDontSeeText('Missing invoice');
    $this->get($ticket)->assertNotFound();
    $this->patch($ticket, ['action' => 'assign'])->assertNotFound();
    $this->post($ticket.'/messages', ['message' => 'Too late'])->assertNotFound();
    $this->actingAs($this->alex)->post($ticket.'/messages', ['message' => '**Found it** <script>window.injected = true</script>'])->assertRedirect($ticket);
    $this->actingAs($this->poster)->get($this->url)->assertSeeText('Unread');
    $this->get($ticket)->assertSee('<strong>Found it</strong>', false)->assertDontSee('<script>window.injected = true</script>', false);
    $this->post($ticket.'/messages', ['message' => 'Thank you'])->assertRedirect($ticket);
    $this->actingAs($this->alex)->get($this->url.'?box=mine')->assertSeeText('Unread');
    AnsletRoles::remove($this->alex, $this->agents);
    $this->get($ticket)->assertForbidden();
    $this->post($ticket.'/messages', ['message' => 'Revoked'])->assertForbidden();
    $this->patch($ticket, ['action' => 'close'])->assertForbidden();
    $this->assertDatabaseCount('anslet_ticket_messages', 3);
});

it('keeps closed history private and sends only poster-reopened tickets back to every inbox', function (string $closer) {
    $this->addTicketSection();
    $ticket = $this->submitTicket();
    $this->actingAs($this->alex)->patch($ticket, ['action' => 'assign'])->assertRedirect($ticket);
    $this->actingAs($this->$closer)->patch($ticket, ['action' => 'close'])->assertRedirect($ticket);
    $this->actingAs($this->sam)->get($this->url.'?box=closed')->assertDontSeeText('Missing invoice');
    $this->get($ticket)->assertNotFound();
    $this->actingAs($this->alex)->get($this->url.'?box=mine')->assertDontSeeText('Missing invoice');
    $this->get($this->url.'?box=closed')->assertSeeText('Missing invoice');
    $this->get($ticket)->assertSeeText('December')->assertDontSeeText('Reopen ticket')->assertDontSeeText('Send reply');
    $this->post($ticket.'/messages', ['message' => 'Closed'])->assertConflict();
    $this->patch($ticket, ['action' => 'reopen'])->assertForbidden();
    $this->actingAs($this->admin)->patch($ticket, ['action' => 'reopen'])->assertForbidden();
    $this->actingAs($this->customer)->patch($ticket, ['action' => 'reopen'])->assertNotFound();
    $this->actingAs($this->poster)->get($this->url.'?box=closed')->assertSeeText('Missing invoice');
    $this->get($ticket)->assertSeeText('Reopen ticket');
    $this->post($ticket.'/messages', ['message' => 'Closed'])->assertConflict();
    $this->patch($ticket, ['action' => 'reopen'])->assertRedirect($ticket);
    $this->patch($ticket, ['action' => 'reopen'])->assertConflict();
    foreach ([$this->alex, $this->sam, $this->admin] as $user) {
        $this->actingAs($user)->get($this->url)->assertSeeText('Missing invoice')->assertSeeText('Unread');
        $this->get($ticket)->assertSeeText('Assign to me')->assertSeeText('December');
    }
    $this->actingAs($this->sam)->patch($ticket, ['action' => 'assign'])->assertRedirect($ticket);
    $this->actingAs($this->alex)->get($ticket)->assertNotFound();
})->with(['poster', 'alex']);

it('gives admins their own inbox and assignments plus read-only access and agent filters across both team lists', function () {
    $this->addTicketSection();
    $alex = $this->submitTicket();
    $sam = $this->submitTicket('Wrong receipt');
    $own = $this->submitTicket('Change address');
    $this->actingAs($this->alex)->patch($alex, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->sam)->patch($sam, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->admin)->get($this->url)->assertSeeText('Change address')
        ->assertSeeTextInOrder(['Inbox', 'My tickets', 'Assigned tickets', 'Closed tickets'])->assertDontSeeText('Wrong receipt');
    $this->patch($own, ['action' => 'assign'])->assertRedirect();
    $this->get($this->url.'?box=mine')->assertSeeText('Change address')->assertDontSeeText('Wrong receipt');
    $this->get($alex)->assertOk()->assertSeeText('December')->assertDontSeeText('Send reply')->assertDontSeeText('Close ticket');
    $this->post($alex.'/messages', ['message' => 'Oops'])->assertForbidden();
    $this->patch($alex, ['action' => 'close'])->assertForbidden();
    $this->patch($alex, ['action' => 'assign'])->assertConflict();
    foreach (['assigned', 'closed'] as $box) {
        $url = $this->url.'?box='.$box;
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSeeText('All agents')
            ->assertSeeText('Missing invoice')->assertSeeText('Wrong receipt')->assertSeeText('Change address');
        $this->get($url.'&agent='.$this->alex->id)->assertSeeText('Missing invoice')
            ->assertDontSeeText('Wrong receipt')->assertDontSeeText('Change address');
        $this->get($url.'&agent='.$this->sam->id)->assertSeeText('Wrong receipt')->assertDontSeeText('Missing invoice');
        if ($box === 'assigned') {
            $this->patch($own, ['action' => 'close'])->assertRedirect();
            $this->actingAs($this->poster)->patch($alex, ['action' => 'close'])->assertRedirect();
            $this->patch($sam, ['action' => 'close'])->assertRedirect();
        }
    }
    $this->get($this->url.'?box=assigned')->assertDontSeeText('Missing invoice');
});

it('scopes routes and settings to their section and removes settings when converting an empty section', function () {
    $this->addTicketSection();
    $ticket = $this->submitTicket();
    $id = Ticket::query()->sole()->id;
    $this->actingAs($this->admin);
    $this->post(route('anslet.sections.store'), ['slug' => 'other'] + $this->details)->assertSessionMissing('errors');
    $other = Section::query()->where('slug', 'other')->sole();
    $path = route('anslet.tickets.show', [$other, $id]);
    $this->get($path)->assertNotFound();
    $this->patch($path, ['action' => 'assign'])->assertNotFound();
    $this->get(route('anslet.sections.show', [$other, 'box' => 'assigned']))->assertDontSeeText('Missing invoice');
    $this->put(route('anslet.sections.update', $other), ['type' => 'faq', 'name' => 'Other', 'slug' => 'other'])
        ->assertSessionMissing('errors');
    expect($other->refresh()->ticketSettings)->toBeNull();
    $this->get($path)->assertNotFound();
    $this->get('/customer/help/other/tickets/create')->assertNotFound();
    $this->actingAs($this->poster)->patch($ticket, ['action' => 'close'])->assertRedirect();
    $this->actingAs($this->alex)->get($ticket)->assertNotFound();
    $this->actingAs($this->admin)->get($this->url.'?box=closed')->assertSeeText('Missing invoice')->assertSeeText('Unassigned');
});

it('lets admins transfer open tickets to eligible agents and put them back into every inbox', function () {
    $this->addTicketSection();
    $url = $this->submitTicket();
    $ticket = Ticket::query()->sole();
    $transfer = ['action' => 'reassign', 'assignee_id' => (string) $this->sam->id];
    $release = ['action' => 'unassign'];
    $this->get($url.'?reassign=1')->assertDontSeeText('Save assignment')->assertDontSeeText('Return to Inbox');
    $this->patch($url, $transfer)->assertForbidden();
    $this->patch($url, $release)->assertForbidden();
    $this->actingAs($this->sam)->get($url)->assertOk();
    $this->actingAs($this->alex)->patch($url, ['action' => 'assign'])->assertRedirect($url);
    $this->get($url.'?reassign=1')->assertDontSeeText('Save assignment')->assertDontSeeText('Return to Inbox');
    $this->patch($url, $transfer)->assertForbidden();
    $this->patch($url, $release)->assertForbidden();

    $this->actingAs($this->admin)->get($url)->assertSeeText('Reassign')->assertSeeText('Return to Inbox');
    $picker = $this->get($url.'?reassign=1')->assertOk()->assertSeeText('Save assignment');
    $choices = $picker->viewData('agentOptions');
    expect($choices->keys()->sort()->values()->all())->toBe([$this->admin->id, $this->sam->id]);
    $guard = ['context' => $picker->viewData('context'), 'previous_assignee' => (string) $this->alex->id];
    $this->patch($url, $transfer + $guard)->assertRedirect($url);
    expect($ticket->refresh()->assignee_id)->toBe((string) $this->sam->id);
    $this->patch($url, $release + $guard)->assertConflict();
    $this->actingAs($this->alex)->get($url)->assertNotFound();
    $this->post($url.'/messages', ['message' => 'Stale form'])->assertNotFound();
    $this->actingAs($this->sam)->get($this->url.'?box=mine')->assertSeeText('Missing invoice')->assertSeeText('Unread');
    $this->get($url)->assertSeeText('Send reply');
    $this->post($url.'/messages', ['message' => 'I can help'])->assertRedirect();
    $this->actingAs($this->admin)->patch($url, $release + ['previous_assignee' => (string) $this->sam->id])->assertRedirect($url);
    expect($ticket->refresh()->assignee_id)->toBeNull()->and($ticket->closed_at)->toBeNull();
    $this->get($this->url.'?box=assigned')->assertDontSeeText('Missing invoice');
    foreach ([$this->alex, $this->sam] as $agent) {
        $this->actingAs($agent)->get($this->url)->assertSeeText('Missing invoice')->assertSeeText('Unread');
        $this->get($url)->assertSeeText('I can help')->assertSeeText('Assign to me');
    }
    $this->actingAs($this->admin)->patch($url, $transfer + ['previous_assignee' => ''])->assertRedirect($url);
    $this->actingAs($this->poster)->patch($url, ['action' => 'close'])->assertRedirect();
    $this->actingAs($this->admin)->get($url.'?reassign=1')->assertDontSeeText('Save assignment')->assertDontSeeText('Return to Inbox');
    $this->patch($url, $release)->assertConflict();
    $this->patch($url, ['action' => 'reassign', 'assignee_id' => $this->admin->id])->assertConflict();
    expect($ticket->refresh()->assignee_id)->toBe((string) $this->sam->id);
});

it('checks assignment eligibility again on submission and permits transfers to other admins', function () {
    $this->addTicketSection();
    $url = $this->submitTicket();
    $this->actingAs($this->alex)->patch($url, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->admin)->get($url.'?reassign=1')->assertOk();
    Gate::define('anslet.view-section', fn ($user) => ! $user->is($this->sam));
    foreach ([$this->alex->id, $this->poster->id, $this->visitor->id, $this->sam->id, 999, null, []] as $id) {
        $this->patchJson($url, ['action' => 'reassign', 'assignee_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('assignee_id');
    }
    expect(Ticket::query()->sole()->assignee_id)->toBe((string) $this->alex->id);
    config(['anslet.admins.emails' => [$this->admin->email, $this->visitor->email]]);
    $this->patch($url, ['action' => 'reassign', 'assignee_id' => $this->visitor->id])->assertRedirect($url);
    $this->actingAs($this->visitor)->get($this->url.'?box=mine')->assertSeeText('Missing invoice');
    $this->get($url)->assertSeeText('Send reply');
    $this->patch($url, ['action' => 'unassign'])->assertRedirect();
    $this->patch($url, ['action' => 'unassign'])->assertConflict();
});

it('immediately returns all open tickets after the last agent role is removed and preserves closed history', /** @throws Throwable */ function () {
    $this->addTicketSection();
    $first = $this->submitTicket('First');
    $second = $this->submitTicket('Second');
    $closed = $this->submitTicket('Closed history');
    $other = $this->submitTicket('Other owner');
    $this->actingAs($this->sam)->get($first)->assertOk();
    $this->patch($other, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->alex);
    foreach ([$first, $second, $closed] as $url) {
        $this->patch($url, ['action' => 'assign'])->assertRedirect();
    }
    $this->patch($closed, ['action' => 'close'])->assertRedirect();
    AnsletRoles::assign($this->alex, $this->posting);
    AnsletRoles::remove($this->alex, $this->agents);
    expect(Ticket::whereNull('assignee_id')->orderBy('id')->pluck('title')->all())->toBe(['First', 'Second'])
        ->and(Ticket::whereNotNull('closed_at')->sole()->assignee_id)->toBe((string) $this->alex->id)
        ->and(Ticket::query()->where('title', 'Other owner')->sole()->assignee_id)->toBe((string) $this->sam->id);
    $this->get($first)->assertNotFound();
    $this->actingAs($this->sam)->get($this->url)->assertSeeText('First')->assertSeeText('Second')->assertSee('2 unread tickets');
    $this->patch($first, ['action' => 'assign'])->assertRedirect();
});

it('keeps a valid second grant and releases lost assignments after section changes or role deletion', /** @throws Throwable */ function () {
    $second = AnsletRoles::create(['display_name' => 'Backup']);
    AnsletRoles::assignMany([$this->alex, $this->sam], $second);
    $this->details['tickets']['agent_roles'][] = $second->key();
    $section = $this->addTicketSection();
    $first = $this->submitTicket('First');
    $other = $this->submitTicket('Other');
    $admin = $this->submitTicket('Admin assignment');
    $this->actingAs($this->alex)->patch($first, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->sam)->patch($other, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->admin)->patch($admin, ['action' => 'assign'])->assertRedirect();
    AnsletRoles::remove($this->alex, $this->agents);
    expect(Ticket::whereNull('assignee_id')->count())->toBe(0);
    $this->details['tickets']['agent_roles'] = [$this->agents->key()];
    $this->put(route('anslet.sections.update', $section), $this->details)->assertSessionMissing('errors');
    expect(Ticket::whereNull('assignee_id')->sole()->title)->toBe('First');
    AnsletRoles::delete($this->agents);
    expect(Ticket::whereNotNull('assignee_id')->sole()->title)->toBe('Admin assignment');
});

it('detects access changes outside Anslet on inbox visits and during scheduled maintenance', function () {
    $this->addTicketSection();
    $first = $this->submitTicket('Account deleted');
    $second = $this->submitTicket('Gate denied');
    $third = $this->submitTicket('Admin demoted');
    $this->actingAs($this->alex)->patch($first, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->sam)->patch($second, ['action' => 'assign'])->assertRedirect();
    $this->actingAs($this->admin)->patch($third, ['action' => 'assign'])->assertRedirect();
    $this->alex->delete();
    Gate::define('anslet.view-section', fn ($user) => ! $user->is($this->sam));
    $this->get($this->url)->assertSeeText('Account deleted')->assertSeeText('Gate denied')->assertDontSeeText('Admin demoted');
    config(['anslet.admins.emails' => []]);
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect(Ticket::whereNotNull('assignee_id')->count())->toBe(0);
});

it('schedules one system warning per idle period, restarts for human activity and closes without counting reads', function () {
    $this->freezeSecond();
    $section = $this->addTicketSection();
    $path = $this->submitTicket();
    /** @var Ticket $ticket */
    $ticket = $section->tickets()->sole();
    $command = 'anslet:tickets:close-inactive';
    $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command, $command));
    expect($events->sole()->expression)->toBe('*/5 * * * *');
    $this->travel(47)->hours();
    $this->artisan($command)->assertSuccessful();
    expect($ticket->messages()->count())->toBe(1);
    $this->travel(1)->hour();
    $this->artisan($command)->assertSuccessful();
    $this->artisan($command)->assertSuccessful();
    expect($ticket->messages()->whereNull('user_id')->count())->toBe(1)
        ->and($ticket->refresh()->last_activity_at->equalTo(now()->subDays(2)))->toBeTrue();
    $this->get($path)->assertSeeText('System')->assertSeeText('close automatically in 1 day');
    $this->travel(12)->hours();
    $this->post($path.'/messages', ['message' => 'Still waiting'])->assertRedirect();
    expect($ticket->refresh()->warned_at)->toBeNull();
    $this->travel(12)->hours();
    $this->artisan($command)->assertSuccessful();
    expect($ticket->refresh()->closed_at)->toBeNull();
    $this->actingAs($this->alex)->patch($path, ['action' => 'assign'])->assertRedirect();
    $this->travel(2)->days();
    $this->artisan($command)->assertSuccessful();
    expect($ticket->messages()->whereNull('user_id')->count())->toBe(2);
    $this->travel(23)->hours();
    $this->get($path)->assertOk();
    $this->artisan($command)->assertSuccessful();
    expect($ticket->refresh()->closed_at)->toBeNull();
    $this->travel(1)->hour();
    $this->artisan($command)->assertSuccessful();
    expect($ticket->refresh()->closed_at->equalTo(now()))->toBeTrue();
    $this->get($this->url.'?box=closed')->assertSeeText('Missing invoice');
    $this->actingAs($this->poster)->patch($path, ['action' => 'reopen'])->assertRedirect();
    $this->artisan($command)->assertSuccessful();
    expect($ticket->refresh()->closed_at)->toBeNull()->and($ticket->warned_at)->toBeNull()
        ->and($ticket->last_activity_at->equalTo(now()))->toBeTrue();
});

it('allows a full day to act after a late warning and evaluates each section separately', function () {
    $this->freezeSecond();
    $section = $this->addTicketSection();
    $this->details['slug'] = 'long';
    $this->details['tickets']['inactivity_days'] = 14;
    $this->post(route('anslet.sections.store'), $this->details)->assertSessionMissing('errors');
    $this->submitTicket();
    $this->post('/customer/help/long/tickets', $this->opening)->assertSessionMissing('errors');
    $this->travel(5)->days();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect(Ticket::whereNotNull('closed_at')->count())->toBe(0)
        ->and(Ticket::whereNotNull('warned_at')->sole()->section_id)->toBe($section->id);
    $this->travel(1)->day();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect(Ticket::whereNotNull('closed_at')->sole()->section_id)->toBe($section->id);
});

it('warns again at the new deadline after an admin extends the inactivity period', function () {
    $this->freezeSecond();
    $section = $this->addTicketSection();
    $this->submitTicket();
    /** @var Ticket $ticket */
    $ticket = $section->tickets()->sole();
    $this->travel(2)->days();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect($ticket->refresh()->warned_at)->not->toBeNull();
    $this->details['tickets']['inactivity_days'] = 5;
    $this->actingAs($this->admin)->put(route('anslet.sections.update', $section), $this->details)->assertSessionMissing('errors');
    expect($ticket->refresh()->warned_at)->toBeNull();
    $this->travel(2)->days();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect($ticket->refresh()->closed_at)->toBeNull()->and($ticket->messages()->whereNull('user_id')->count())->toBe(2);
    $this->travel(1)->day();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect($ticket->refresh()->closed_at)->not->toBeNull();
});

it('keeps read positions monotonic when opening older ticket history', function () {
    $this->addTicketSection();
    $url = $this->submitTicket();
    $ticket = Ticket::query()->sole();
    $first = $ticket->last_message_id;
    for ($i = 1; $i <= 50; $i++) {
        $ticket->appendMessage("Follow-up $i", $ticket->poster_id);
    }
    $this->actingAs($this->alex)->get($url.'?message='.$first)->assertOk()->assertSeeText('December')->assertDontSeeText('Follow-up 50');
    $this->get($this->url)->assertSeeText('Unread');
    $this->get($url)->assertSeeText('Older messages')->assertSeeText('Follow-up 50')->assertDontSeeText('December');
    $this->get($url.'?message='.$first)->assertOk();
    $this->get($this->url)->assertDontSeeText('Unread');
});

it('keeps hidden ticket sections and their conversations out of navigation and Support Home', /** @throws Throwable */ function () {
    $section = $this->addTicketSection();
    $home = Section::add('Home', SectionType::SupportHome, visibility: SectionVisibility::Public);
    $url = route('anslet.sections.show', $home);
    $ticket = $this->submitTicket();
    $this->get($url)->assertSeeText('Support tickets')->assertDontSeeText('Missing invoice');
    $this->actingAs($this->visitor)->get($url)->assertDontSeeText('Support tickets');
    $this->details['tickets']['hidden'] = true;
    $this->actingAs($this->admin)->put(route('anslet.sections.update', $section), $this->details)->assertSessionMissing('errors');
    $this->get($url)->assertDontSeeText('Support tickets');
    $this->get($ticket)->assertOk();
    $this->actingAs($this->alex)->get($url)->assertDontSeeText('Support tickets');
    $this->patch($ticket, ['action' => 'assign'])->assertForbidden();
    $this->actingAs($this->poster)->get($ticket)->assertForbidden();
    $this->post($ticket.'/messages', ['message' => 'No access'])->assertForbidden();
});

it('honours Spatie role changes and never treats a matching custom ID as a grant', function () {
    config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $poster = Role::create(['name' => 'customers']);
    $agent = Role::create(['name' => 'agents']);
    $this->details['tickets']['posting_roles'] = ['spatie-'.$poster->id];
    $this->details['tickets']['agent_roles'] = ['spatie-'.$agent->id];
    $this->addTicketSection();
    $user = SpatieUser::query()->findOrFail($this->poster->id);
    $this->actingAs($user)->get($this->url)->assertForbidden();
    $user->assignRole($poster);
    $this->get($this->store.'/create')->assertOk();
    $user->assignRole($agent);
    $this->post($this->store, $this->opening)->assertForbidden();
    $this->get($this->url)->assertSeeText('Inbox');
    $user->removeRole($agent);
    $this->post($this->store, $this->opening)->assertRedirect();
    config(['anslet.roles.driver' => 'custom']);
    $this->get($this->url)->assertForbidden();
});

it('returns tickets after Spatie membership removal through either the host or Anslet', /** @throws Throwable */ function () {
    config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $posting = Role::create(['name' => 'customers']);
    $agents = Role::create(['name' => 'agents']);
    $this->details['tickets']['posting_roles'] = ['spatie-'.$posting->id];
    $this->details['tickets']['agent_roles'] = ['spatie-'.$agents->id];
    $this->addTicketSection();
    $this->poster = SpatieUser::query()->findOrFail($this->poster->id);
    $this->poster->assignRole($posting);
    $alexId = $this->alex->id;
    $alex = SpatieUser::query()->findOrFail($alexId);
    $alex->assignRole($agents);
    $sam = SpatieUser::query()->findOrFail($this->sam->id);
    $sam->assignRole($agents);
    $url = $this->submitTicket();
    $this->actingAs($this->admin)->patch($url, ['action' => 'reassign', 'assignee_id' => $alexId])->assertRedirect();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect(Ticket::query()->sole()->assignee_id)->toBe((string) $alexId);
    $alex->removeRole($agents);
    $this->actingAs($sam)->get($this->url)->assertSeeText('Missing invoice');
    $this->patch($url, ['action' => 'assign'])->assertRedirect();
    AnsletRoles::remove($sam, AnsletRoles::find($agents->id));
    expect(Ticket::query()->sole()->assignee_id)->toBeNull();
});
