<?php

use Anslet\Facades\AnsletRoles;
use Anslet\Tests\Fixtures\WithTicketMail;
use Anslet\TicketEmail\ReceiveTicketReply;
use Anslet\TicketEmail\SendTicketEmail;
use Illuminate\Foundation\Auth\User;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

pest()->use(WithTicketMail::class);

beforeEach(/** @throws Throwable */ function () {
    $this->loadLaravelMigrations();
    $this->secret = str_repeat('a', 64);
    config([
        'auth.providers.users.model' => User::class,
        'anslet.admins.emails' => ['admin@example.test'],
        'mail.mailers.support' => ['transport' => 'array'],
        'mail.from.address' => 'default@example.test',
        'anslet.ticket_email.enabled' => true,
        'anslet.ticket_email.mailer' => 'support',
        'anslet.ticket_email.from' => 'help@example.test',
        'anslet.ticket_email.reply_to' => 'support@replies.example.test',
        'anslet.ticket_email.webhook_secret' => $this->secret,
    ]);
    /** @var ArrayTransport $transport */
    $transport = Mail::mailer('support')->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(ArrayTransport::class);
    $this->sent = $transport->messages();
    foreach (['admin', 'poster', 'alex', 'sam'] as $name) {
        $this->$name = User::query()->forceCreate(['name' => ucfirst($name), 'email' => "$name@example.test", 'password' => 'unused']);
    }
    $this->posting = AnsletRoles::create(['display_name' => 'Customers']);
    $this->agents = AnsletRoles::create(['display_name' => 'Team']);
    AnsletRoles::assign($this->poster, $this->posting);
    AnsletRoles::assignMany([$this->alex, $this->sam], $this->agents);
    $this->settings = [
        'type' => 'support_tickets', 'name' => 'Help', 'slug' => 'helpdesk',
        'tickets' => [
            'posting_roles' => [$this->posting->key()], 'agent_roles' => [$this->agents->key()],
            'inactivity_days' => 3, 'email_enabled' => '1', 'sla_message' => 'Expect a reply in **two days**.',
        ],
    ];
    $this->actingAs($this->admin);
    $this->webhook = '/customer/help/api/tickets/inbound';
});

it('gates the section control and prevents a crafted opt-in while infrastructure is off', function () {
    config(['anslet.ticket_email.enabled' => false]);
    $this->get(route('anslet.dashboard'))->assertOk()->assertDontSee('name="tickets[email_enabled]"', false);
    $this->post(route('anslet.sections.store'), $this->settings)->assertSessionHasErrors('tickets');
    unset($this->settings['tickets']['email_enabled'], $this->settings['tickets']['sla_message']);
    $this->createMailTicket();
    expect($this->section->ticketSettings->email_enabled)->toBeFalse();
    config(['anslet.ticket_email.enabled' => true]);
    $this->actingAs($this->alex)->patch($this->url, ['action' => 'assign'])->assertRedirect();
    expect($this->sent)->toBeEmpty();
    $this->actingAs($this->admin)->get(route('anslet.sections.edit', $this->section))
        ->assertOk()->assertSee('name="tickets[sla_message]"', false)->assertSee('data-toolbar="fixed"', false);
    $this->settings['tickets']['email_enabled'] = '1';
    $this->put(route('anslet.sections.update', $this->section), $this->settings)->assertSessionHasErrors('tickets.sla_message');
    $this->settings['tickets']['sla_message'] = '---';
    $this->put(route('anslet.sections.update', $this->section), $this->settings)->assertSessionHasErrors('tickets.sla_message');
    $this->settings['tickets']['sla_message'] = 'One business day';
    $this->put(route('anslet.sections.update', $this->section), $this->settings)->assertSessionMissing('errors');
    expect($this->section->refresh()->ticketSettings->email_enabled)->toBeTrue();
    $this->settings['tickets']['email_enabled'] = '0';
    unset($this->settings['tickets']['sla_message']);
    $this->put(route('anslet.sections.update', $this->section), $this->settings)->assertSessionMissing('errors');
    expect($this->section->refresh()->ticketSettings->email_enabled)->toBeFalse()
        ->and($this->section->ticketSettings->sla_message)->toBe('One business day');
});

it('delivers the receipt, assignment, reassignment, agent response and warning to the poster only', function () {
    config(['anslet.profile.driver' => 'host']);
    $this->createMailTicket();
    expect($this->sent)->toHaveCount(1);
    $receipt = $this->sentEmail(0);
    expect($receipt->getHtmlBody())->toContain('We received', '<strong>two days</strong>', 'Billing &lt;help&gt;', $this->url)
        ->and($receipt->getTextBody())->toContain('Reply above this line', 'two days')
        ->and($receipt->getReplyTo()[0]->getAddress())->toMatch('/^support\+\d+-[a-f0-9]{32}@replies\.example\.test$/');

    $this->actingAs($this->alex)->patch($this->url, ['action' => 'assign'])->assertRedirect();
    expect($this->sentEmail()->getTextBody())->toContain('Alex has been assigned');
    $this->actingAs($this->admin)->patch($this->url, ['action' => 'reassign', 'assignee_id' => $this->sam->id])->assertRedirect();
    expect($this->sentEmail()->getTextBody())->toContain('reassigned to Sam');
    $this->actingAs($this->sam)->post($this->url.'/messages', ['message' => '**Here** <script>window.injected = true</script>'])->assertRedirect();
    $reply = $this->sentEmail();
    expect($reply->getHtmlBody())->toContain('Reply above this line', 'Sam replied', '<strong>Here</strong>')->not->toContain('<script>')
        ->and($reply->getTextBody())->toContain('Here');
    $this->actingAs($this->poster)->post($this->url.'/messages', ['message' => 'Thanks'])->assertRedirect();
    $this->actingAs($this->admin)->patch($this->url, ['action' => 'unassign'])->assertRedirect();
    $this->travel(2)->days();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    expect($this->sent)->toHaveCount(5)
        ->and($this->sentEmail()->getTextBody())->toContain('in 1 day');
    foreach ($this->sent->keys() as $index) {
        $email = $this->sentEmail($index);
        expect($email->getFrom()[0]->getAddress())->toBe('help@example.test')
            ->and($email->getTo())->toHaveCount(1)
            ->and($email->getTo()[0]->getAddress())->toBe('poster@example.test')
            ->and($email->getReplyTo())->toHaveCount(1)
            ->and($email->getCc())->toBeEmpty()->and($email->getBcc())->toBeEmpty();
    }
});

it('accepts signed deliveries once, resets inactivity and reopens to the shared inbox only for a new reply', /** @throws Throwable */ function () {
    $ticket = $this->createMailTicket();
    $this->actingAs($this->alex)->patch($this->url, ['action' => 'assign'])->assertRedirect();
    $this->travel(2)->days();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    $this->get($this->url)->assertOk();
    expect($ticket->refresh()->warned_at)->not->toBeNull();
    $mail = $this->ticketDelivery();
    $this->actingAsGuest();
    $this->signedDelivery($mail)->assertNoContent();
    expect($ticket->refresh()->warned_at)->toBeNull()
        ->and($ticket->last_activity_at->equalTo(now()->startOfSecond()))->toBeTrue()
        ->and($ticket->messages()->latest('id')->first()->body)->toBe('Thank you!')
        ->and($ticket->messages()->latest('id')->first()->user_id)->toBe((string) $this->poster->id);
    $this->actingAs($this->alex)->get(route('anslet.sections.show', $this->section).'?box=mine')->assertSeeText('Unread');
    $this->patch($this->url, ['action' => 'close'])->assertRedirect();
    $this->signedDelivery($mail)->assertNoContent();
    expect($ticket->refresh()->closed_at)->not->toBeNull();
    $mail = $this->ticketDelivery(['message_id' => 'new-id', 'text' => "One more question.\n--- Reply above this line ---\nHistory"]);
    $this->signedDelivery($mail)->assertNoContent();
    expect($ticket->refresh()->closed_at)->toBeNull()->and($ticket->assignee_id)->toBeNull()
        ->and($ticket->messages()->count())->toBe(5)
        ->and($ticket->messages()->latest('id')->first()->body)->toBe('One more question.')
        ->and($this->sent)->toHaveCount(3);
    $this->actingAs($this->sam)->get($this->url)->assertOk()->assertSeeText('One more question.');
});

it('supports a trusted PHP adapter without a webhook secret and converts HTML to safe reply text', /** @throws Throwable */ function () {
    $ticket = $this->createMailTicket();
    config(['anslet.ticket_email.webhook_secret' => null]);
    $mail = $this->ticketDelivery(['text' => null, 'html' => '<p>Gracias, José!</p><script>alert(1)</script><blockquote>History</blockquote>']);
    $this->signedDelivery($mail)->assertNotFound();
    $receiver = app(ReceiveTicketReply::class);
    expect($receiver->handle($mail))->toBeTrue()->and($receiver->handle($mail))->toBeTrue()
        ->and($ticket->messages()->count())->toBe(2)
        ->and($ticket->messages()->latest('id')->first()->body)->toBe('Gracias, José!');
});

it('fails closed for invalid authentication, unsafe payloads, disabled sections and lost access', /** @throws Throwable */ function () {
    $ticket = $this->createMailTicket();
    $mail = $this->ticketDelivery();
    $this->postJson($this->webhook, $mail)->assertUnauthorized();
    $this->signedDelivery($mail, -301)->assertUnauthorized();
    $this->signedDelivery($mail, 301)->assertUnauthorized();
    $this->signedDelivery($mail, 0, 'bad')->assertUnauthorized();
    foreach ([
        ['from' => 'alex@example.test'], ['sender_verified' => false], ['automated' => true],
        ['message_id' => ''], ['subject' => 'Automatic reply: Away'], ['text' => '> History'],
        ['text' => str_repeat('x', 5001)], ['text' => '--- Reply above this line ---'],
        ['to' => 'support@replies.example.test'], ['to' => str_replace('replies.', 'other.', $mail['to'])],
        ['to' => 'support+'.$ticket->id.'-'.str_repeat('a', 32).'@replies.example.test'],
    ] as $invalid) {
        $this->signedDelivery($invalid + $mail)->assertUnprocessable();
    }
    config(['anslet.ticket_email.enabled' => false]);
    $this->signedDelivery($mail)->assertNotFound();
    config(['anslet.ticket_email.enabled' => true]);
    $this->section->ticketSettings->update(['email_enabled' => false]);
    $this->signedDelivery($mail)->assertUnprocessable();
    $this->section->ticketSettings->update(['email_enabled' => true]);
    AnsletRoles::assign($this->poster, $this->agents);
    $this->signedDelivery($mail)->assertUnprocessable();
    AnsletRoles::remove($this->poster, $this->agents);
    Gate::define('anslet.view-section', fn () => false);
    $this->signedDelivery($mail)->assertUnprocessable();
    expect($ticket->messages()->count())->toBe(1);
});

it('queues only identifiers after commit and rechecks customer eligibility at delivery', /** @throws Throwable */ function () {
    Queue::fake();
    DB::beginTransaction();
    $this->createMailTicket();
    Queue::assertNothingPushed();
    DB::commit();
    Queue::assertPushed(SendTicketEmail::class, /** @throws Throwable */ function (SendTicketEmail $job) {
        expect(serialize($job))->not->toContain('invoice', 'example.test', 'two days');
        AnsletRoles::assign($this->poster, $this->agents);
        $job->handle();

        return true;
    });
    expect($this->sent)->toBeEmpty();
});

it('reports synchronous delivery failures without losing a committed ticket', function () {
    Exceptions::fake();
    config(['anslet.ticket_email.mailer' => 'unavailable']);
    $ticket = $this->createMailTicket();
    expect($ticket->messages()->count())->toBe(1);
    Exceptions::assertReported(InvalidArgumentException::class);
});

it('respects verified customer addresses and invalidates the old reply tag after a change', /** @throws Throwable */ function () {
    $ticket = $this->createMailTicket();
    $mail = $this->ticketDelivery();
    config(['auth.providers.users.model' => Anslet\Tests\Fixtures\User::class]);
    $this->signedDelivery($mail)->assertUnprocessable();
    $this->poster->forceFill(['email_verified_at' => now()])->save();
    $this->signedDelivery($mail)->assertNoContent();
    $this->poster->forceFill(['email' => 'replacement@example.test'])->save();
    $mail['message_id'] = 'another-message';
    $this->signedDelivery($mail)->assertUnprocessable();
    $this->signedDelivery(['from' => 'replacement@example.test'] + $mail)->assertUnprocessable();
    expect($ticket->messages()->count())->toBe(2);
});

it('uses the default Laravel mailer and replaces global reply addresses', function () {
    config([
        'mail.default' => 'support',
        'anslet.ticket_email.mailer' => null,
        'anslet.ticket_email.from' => null,
    ]);
    Mail::mailer('support')->alwaysReplyTo('global@example.test');
    $this->createMailTicket();
    expect($this->sent)->toHaveCount(1);
    $receipt = $this->sentEmail();
    expect($receipt->getFrom()[0]->getAddress())->toBe('default@example.test')
        ->and($receipt->getReplyTo())->toHaveCount(1)
        ->and($receipt->getReplyTo()[0]->getAddress())->toStartWith('support+');
});

it('suppresses obsolete queue work when a ticket changes or the section disables mail', /** @throws Throwable */ function () {
    $this->createMailTicket();
    Queue::fake();
    $this->patch($this->url, ['action' => 'close'])->assertRedirect();
    $this->patch($this->url, ['action' => 'reopen'])->assertRedirect();
    $this->actingAs($this->admin)->patch($this->url, ['action' => 'reassign', 'assignee_id' => $this->alex->id])->assertRedirect();
    $this->patch($this->url, ['action' => 'unassign'])->assertRedirect();
    $this->travel(2)->days();
    $this->artisan('anslet:tickets:close-inactive')->assertSuccessful();
    $this->actingAs($this->poster)->post($this->url.'/messages', ['message' => 'Any updates?'])->assertRedirect();
    Queue::assertPushed(SendTicketEmail::class, 2);
    foreach (Queue::pushed(SendTicketEmail::class) as $job) {
        $job->handle();
    }
    expect($this->sent)->toHaveCount(1);
    $this->actingAs($this->alex)->patch($this->url, ['action' => 'assign'])->assertRedirect();
    $this->section->ticketSettings->update(['email_enabled' => false]);
    /** @var SendTicketEmail $last */
    $last = Queue::pushed(SendTicketEmail::class)->last();
    $last->handle();
    expect($this->sent)->toHaveCount(1);
});
