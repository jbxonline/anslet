<?php

namespace Anslet\Mcp\Tools;

use Anslet\Enums\TicketRole;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Mcp\Permission;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Support\ConversationContext;

abstract class TicketTool extends SectionTool
{
    protected Permission $permission = Permission::ReadTickets;

    protected function role(Section $section): TicketRole
    {
        $role = EnsureCanViewSection::ticketRole($section);
        abort_unless(EnsureCanViewSection::allowed($section) && in_array($role, [TicketRole::Agent, TicketRole::Admin], true), 403);

        return $role;
    }

    protected function revision(Section $section, Ticket $ticket): string
    {
        $audience = ConversationContext::fingerprint(request(), $section, $ticket->id);

        return hash('sha256', $audience.':'.$ticket->last_message_id);
    }
}
