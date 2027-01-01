<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\Permission;
use Anslet\Mcp\SectionAccess;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Models\TicketMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Throwable;

final class ReplyToTicket extends TicketTool
{
    protected Permission $permission = Permission::RespondToTickets;

    protected string $description = 'Send a customer-visible reply to an open ticket assigned to you. May send email. Confirm with the user first and use the latest get-ticket revision.';

    public function schema(JsonSchema $schema): array
    {
        return parent::schema($schema) + [
            'ticket_id' => $schema->integer()->min(1)->required(),
            'revision' => $schema->string()->required(),
            'message' => $schema->string()->max(TicketMessage::MAX_LENGTH)->required(),
        ];
    }

    /** @throws Throwable */
    protected function run(Request $request, SectionAccess $access): array
    {
        $input = $request->validate([
            'ticket_id' => ['required', 'integer:strict', 'min:1'],
            'revision' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ]);

        return DB::transaction(function () use ($access, $request, $input) {
            $section = Section::query()->lockForUpdate()->findOrFail($access->section->id);
            $role = $this->role($section);
            $userId = (string) $request->user()->getAuthIdentifier();
            $ticket = Ticket::visibleTo($section, $role, $userId)->lockForUpdate()->findOrFail($input['ticket_id']);
            abort_unless($this->revision($section, $ticket) === $input['revision'], 409);
            $ticket->reply($section, $role, $userId, $request->get('message'));

            return ['ticket_id' => $ticket->id, 'message_id' => $ticket->last_message_id];
        }, 5);
    }
}
