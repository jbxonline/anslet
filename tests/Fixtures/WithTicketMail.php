<?php

namespace Anslet\Tests\Fixtures;

use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use JsonException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use UnexpectedValueException;

/** @mixin TestCase */
trait WithTicketMail
{
    use WithCustomPath;

    protected User $poster;

    protected array $settings;

    protected Section $section;

    protected string $url;

    protected string $webhook;

    protected string $secret;

    /** @var Collection<int, SentMessage> */
    protected Collection $sent;

    protected function createMailTicket(): Ticket
    {
        $this->post(route('anslet.sections.store'), $this->settings)->assertSessionMissing('errors');
        $this->section = Section::query()->where('slug', 'helpdesk')->sole();
        $this->actingAs($this->poster)->post(route('anslet.tickets.store', $this->section), [
            'title' => 'Billing <help>', 'message' => 'Can I have my invoice?',
        ])->assertSessionMissing('errors');
        $ticket = Ticket::query()->sole();
        $this->url = route('anslet.tickets.show', [$this->section, $ticket]);

        return $ticket;
    }

    protected function ticketDelivery(array $overrides = []): array
    {
        return $overrides + [
            'message_id' => '<reply123@example.test>',
            'from' => 'poster@example.test',
            'to' => $this->sentEmail(0)->getReplyTo()[0]->getAddress(),
            'sender_verified' => true, 'automated' => false,
            'text' => "Thank you!\r\n\r\nOn Friday, Support wrote:\r\n> --- Reply above this line ---\r\n> Old reply.",
        ];
    }

    /** @throws JsonException */
    protected function signedDelivery(array $mail, int $offset = 0, ?string $signature = null): TestResponse
    {
        $timestamp = (string) (now()->timestamp + $offset);
        $body = json_encode($mail, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return $this->call('POST', $this->webhook, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ANSLET_TIMESTAMP' => $timestamp,
            'HTTP_X_ANSLET_SIGNATURE' => $signature ?? hash_hmac('sha256', $timestamp.'.'.$body, $this->secret),
        ], $body);
    }

    protected function sentEmail(int $index = -1): Email
    {
        $message = $this->sent->get($index < 0 ? $this->sent->count() + $index : $index);
        $email = $message->getOriginalMessage();
        if (! $email instanceof Email) {
            throw new UnexpectedValueException('Expected an email message.');
        }

        return $email;
    }
}
