<?php

namespace Anslet\Tests\Fixtures;

use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Tests\TestCase;
use Illuminate\Foundation\Auth\User;

/** @mixin TestCase */
trait WithTickets
{
    use WithCustomPath;

    protected User $poster;

    protected array $details;

    protected string $store;

    protected array $opening;

    protected function addTicketSection(): Section
    {
        $this->post(route('anslet.sections.store'), $this->details)->assertSessionMissing('errors');

        return Section::query()->where('slug', 'support')->sole();
    }

    protected function submitTicket(string $title = 'Missing invoice'): string
    {
        $this->actingAs($this->poster)->post($this->store, ['title' => $title] + $this->opening)->assertSessionMissing('errors');

        return $this->store.'/'.Ticket::query()->max('id');
    }
}
