<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\SectionAccess;
use Anslet\Models\Ticket;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListTickets extends TicketTool
{
    protected string $description = 'List visible tickets in your own open assignments (mine), the shared inbox, closed tickets, or all open assignments (assigned, admins only).';

    public function schema(JsonSchema $schema): array
    {
        return parent::schema($schema) + [
            'box' => $schema->string()->enum(['mine', 'inbox', 'closed', 'assigned'])->default('mine'),
            'page' => $schema->integer()->min(1)->default(1),
        ];
    }

    protected function run(Request $request, SectionAccess $access): array
    {
        $role = $this->role($access->section);
        $input = $request->validate([
            'box' => ['filled', 'string', Rule::in(array_keys($role->boxes()))],
            'page' => ['filled', 'integer:strict', 'between:1,1000000'],
        ]);
        $box = $input['box'] ?? 'mine';
        $page = Ticket::inBox($access->section, $role, (string) $request->user()->getAuthIdentifier(), $box)
            ->latest('updated_at')->latest('id')->simplePaginate(20, page: $input['page'] ?? 1);

        return [
            'box' => $box,
            'tickets' => $page->map(fn (Ticket $ticket) => [
                'ticket_id' => $ticket->id, 'title' => $ticket->title, 'last_activity_at' => $ticket->last_activity_at->toIso8601String(),
            ])->all(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ];
    }
}
