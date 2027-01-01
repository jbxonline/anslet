<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\Permission;
use Anslet\Mcp\SectionAccess;
use Anslet\Models\Ticket;
use Anslet\Models\TicketMessage;
use Anslet\Support\MessageMarkdown;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use League\CommonMark\Exception\CommonMarkException;

#[IsReadOnly]
final class GetTicket extends TicketTool
{
    protected string $description = 'Read the latest 20 messages without marking them read. Pass next_before_id as before_id for older history. Only the latest page can provide a reply revision.';

    public function schema(JsonSchema $schema): array
    {
        return parent::schema($schema) + [
            'ticket_id' => $schema->integer()->min(1)->required(),
            'before_id' => $schema->integer()->min(1),
        ];
    }

    protected function run(Request $request, SectionAccess $access): array
    {
        $input = $request->validate([
            'ticket_id' => ['required', 'integer:strict', 'min:1'],
            'before_id' => ['filled', 'integer:strict', 'min:1'],
        ]);
        $role = $this->role($access->section);
        $userId = (string) $request->user()->getAuthIdentifier();
        $ticket = Ticket::visibleTo($access->section, $role, $userId)->findOrFail($input['ticket_id']);
        // Never include messages sent after another agent claimed an inbox ticket.
        $query = $ticket->messages()->where('id', '<=', $ticket->last_message_id);
        if (isset($input['before_id'])) {
            $query->where('id', '<', $input['before_id']);
        }
        $messages = $query->latest('id')->limit(21)->get();
        /** @var Collection<int, TicketMessage> $page */
        $page = $messages->take(20)->reverse()->values();
        $markdown = new MessageMarkdown;
        $canReply = $access->permission === Permission::RespondToTickets && ! $ticket->closed_at && $ticket->canParticipate($role, $userId);

        return [
            'ticket_id' => $ticket->id,
            'title' => $ticket->title,
            'box' => $ticket->boxFor($role, $userId),
            'url' => route('anslet.tickets.show', [$access->section, $ticket]),
            'revision' => $canReply && ! isset($input['before_id']) ? $this->revision($access->section, $ticket) : null,
            'messages' => $page->map(/** @throws CommonMarkException */ fn (TicketMessage $message) => [
                'from' => match ($message->user_id) {
                    null => 'system', $ticket->poster_id => 'poster', $userId => 'you', default => 'agent',
                },
                'message' => $markdown->plainText($message->body),
                'sent_at' => $message->created_at->toIso8601String(),
            ])->all(),
            'next_before_id' => $messages->count() > 20 ? $page->first()->id : null,
        ];
    }
}
