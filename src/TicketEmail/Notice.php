<?php

namespace Anslet\TicketEmail;

use Anslet\Models\Ticket;
use Anslet\Models\TicketSettings;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

enum Notice
{
    case Received;
    case Assigned;
    case Reassigned;
    case Reply;
    case Warning;

    public function queue(Ticket $ticket, TicketSettings $settings): void
    {
        if ($settings->email_enabled && TicketEmail::available()) {
            $job = new SendTicketEmail($this, $ticket->id, $ticket->last_message_id, $ticket->assignee_id);
            // Report broker or synchronous mail failures without prompting a duplicate submission.
            DB::afterCommit(static fn () => rescue(static fn () => Bus::dispatch($job)));
        }
    }
}
