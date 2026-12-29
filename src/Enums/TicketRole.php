<?php

namespace Anslet\Enums;

enum TicketRole
{
    case Poster;
    case Agent;
    case Admin;

    public function boxes(): array
    {
        $boxes = $this === self::Poster ? [] : ['inbox' => 'Inbox'];
        $boxes['mine'] = 'My tickets';
        if ($this === self::Admin) {
            $boxes['assigned'] = 'Assigned tickets';
        }
        $boxes['closed'] = 'Closed tickets';

        return $boxes;
    }
}
