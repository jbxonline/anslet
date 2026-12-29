<?php

namespace Anslet\TicketEmail;

use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Support\MessageMarkdown;
use Anslet\Support\Profile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use League\CommonMark\Exception\CommonMarkException;

final class SendTicketEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(
        public Notice $notice,
        public int $ticketId,
        public int $messageId,
        public ?string $agentId,
    ) {}

    /** @throws CommonMarkException */
    public function handle(): void
    {
        $ticket = Ticket::query()->find($this->ticketId);
        $section = $ticket ? Section::query()->find($ticket->section_id) : null;
        if (! $section || ! ($email = TicketEmail::customer($section, $ticket))) {
            return;
        }

        $assignment = in_array($this->notice, [Notice::Assigned, Notice::Reassigned], true);
        if ($assignment && ($ticket->closed_at || $this->agentId !== $ticket->assignee_id)) {
            return;
        }
        if ($this->notice === Notice::Warning && ($ticket->closed_at || ! $ticket->warned_at || $ticket->last_message_id !== $this->messageId)) {
            return;
        }

        $body = null;
        if ($this->notice === Notice::Received) {
            $body = $section->ticketSettings->sla_message;
        } elseif ($this->notice === Notice::Reply || $this->notice === Notice::Warning) {
            $body = $ticket->messages()->whereKey($this->messageId)->value('body');
            if ($body === null) {
                return;
            }
        }

        /** @var Profile|null $profile */
        $profile = $this->agentId === null ? null : Profile::participants(collect([$this->agentId]), null)->get($this->agentId);
        $agent = $profile?->label() ?? 'A support agent';
        $heading = match ($this->notice) {
            Notice::Received => 'We received your support request.',
            Notice::Assigned => "$agent has been assigned to your ticket.",
            Notice::Reassigned => "Your ticket has been reassigned to $agent.",
            Notice::Reply => "$agent replied to your ticket.",
            Notice::Warning => 'Your ticket is due to close.',
        };
        $subject = "[Ticket #$ticket->id] $ticket->title";
        $data = [
            'marker' => TicketEmail::MARKER, 'heading' => $heading, 'title' => $ticket->title,
            'body' => $body, 'html' => $body !== null ? (new MessageMarkdown)->render($body) : null,
            'url' => route('anslet.tickets.show', [$section, $ticket]),
        ];

        Mail::mailer(config('anslet.ticket_email.mailer'))->send([
            'html' => 'anslet::tickets.mail.html', 'text' => 'anslet::tickets.mail.text',
        ], $data, function (Message $mail) use ($ticket, $email, $subject) {
            if ($from = config('anslet.ticket_email.from')) {
                $mail->from($from, config('mail.from.name'));
            }
            $mail->to($email)->subject($subject);
            // Replace any global Reply-To to keep the conversation private.
            $mail->getSymfonyMessage()->replyTo(TicketEmail::replyAddress($ticket, $email));
            $mail->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
        });
    }
}
