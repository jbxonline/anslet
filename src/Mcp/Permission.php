<?php

namespace Anslet\Mcp;

enum Permission: string
{
    case ReadArticles = 'articles.read';
    case WriteArticles = 'articles.write';
    case ReadFaqs = 'faqs.read';
    case ReadTickets = 'tickets.read';
    case RespondToTickets = 'tickets.reply';

    public function label(): string
    {
        return match ($this) {
            self::WriteArticles => 'Write articles',
            self::RespondToTickets => 'Respond to tickets',
            default => 'Read only',
        };
    }

    /** @return list<self> */
    public function options(): array
    {
        return match ($this) {
            self::WriteArticles => [self::ReadArticles, $this],
            self::RespondToTickets => [self::ReadTickets, $this],
            default => [$this],
        };
    }

    public function allows(self $permission): bool
    {
        return in_array($permission, $this->options(), true);
    }
}
