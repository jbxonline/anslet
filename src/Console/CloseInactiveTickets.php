<?php

namespace Anslet\Console;

use Anslet\Models\Ticket;
use Anslet\Models\TicketSettings;
use Anslet\Support\TicketAssignments;
use Anslet\TicketEmail\Notice;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

class CloseInactiveTickets extends Command
{
    protected $signature = 'anslet:tickets:close-inactive';

    protected $description = 'Return tickets without an eligible agent, warn about inactivity and close inactive tickets';

    /** @throws Throwable */
    public function handle(): int
    {
        TicketAssignments::returnUnavailable();

        foreach (TicketSettings::query()->lazyById(column: 'section_id') as $settings) {
            $this->due($settings)->select('id')->eachById(function (Ticket $candidate) use ($settings) {
                DB::transaction(function () use ($candidate, $settings) {
                    // Recheck settings and activity under lock in case a reply or another worker won the race.
                    $current = TicketSettings::query()->sharedLock()->find($settings->section_id);
                    /** @var Ticket|null $ticket */
                    $ticket = $current ? $this->due($current)->lockForUpdate()->find($candidate->id) : null;
                    if (! $ticket) {
                        return;
                    }

                    if ($ticket->warned_at === null) {
                        $ticket->warned_at = now();
                        $ticket->appendMessage('This ticket will close automatically in 1 day if there is no further activity.');
                        Notice::Warning->queue($ticket, $current);
                    } else {
                        $ticket->closed_at = now();
                        $ticket->save();
                    }
                }, 5);
            });
        }

        return self::SUCCESS;
    }

    /** @return Builder<Ticket> */
    private function due(TicketSettings $settings): Builder
    {
        $deadline = now()->subDays($settings->inactivity_days);

        // Even if the scheduler was offline, leave a full day to respond to the warning.
        return Ticket::query()->where('section_id', $settings->section_id)->whereNull('closed_at')
            ->where('last_activity_at', '<=', $deadline->copy()->addDay())
            ->where(fn ($query) => $query->whereNull('warned_at')
                ->orWhere(fn ($warned) => $warned->where('last_activity_at', '<=', $deadline)
                    ->where('warned_at', '<=', now()->subDay())));
    }
}
