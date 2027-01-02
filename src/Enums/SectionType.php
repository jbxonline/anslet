<?php

namespace Anslet\Enums;

use Anslet\Support\FontAwesome;

enum SectionType: string
{
    case SupportHome = 'support_home';
    case Faq = 'faq';
    case KnowledgeBase = 'knowledge_base';
    case Documentation = 'documentation';
    case Forum = 'forum';
    case SupportTickets = 'support_tickets';
    case Channel = 'channel';
    case DirectMessages = 'direct_messages';

    public function isInteractive(): bool
    {
        return $this === self::Forum || $this === self::Channel || $this === self::DirectMessages;
    }

    public function usesArticles(): bool
    {
        return $this === self::KnowledgeBase || $this === self::Documentation;
    }

    public function supportsHostLayout(): bool
    {
        return $this->usesArticles() || $this === self::Faq;
    }

    /** @return array{icon: string, color: string} */
    public function appearance(): array
    {
        return match ($this) {
            self::SupportHome => ['icon' => 'house', 'color' => FontAwesome::COLORS['Indigo']],
            self::Faq => ['icon' => 'circle-question', 'color' => FontAwesome::COLORS['Pink']],
            self::KnowledgeBase => ['icon' => 'book-open', 'color' => FontAwesome::COLORS['Blue']],
            self::Documentation => ['icon' => 'file-lines', 'color' => FontAwesome::COLORS['Teal']],
            self::Forum => ['icon' => 'comments', 'color' => FontAwesome::COLORS['Orange']],
            self::SupportTickets => ['icon' => 'ticket', 'color' => FontAwesome::COLORS['Indigo']],
            self::Channel => ['icon' => 'hashtag', 'color' => FontAwesome::COLORS['Green']],
            self::DirectMessages => ['icon' => 'message', 'color' => FontAwesome::COLORS['Blue']],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SupportHome => 'Support Home',
            self::Faq => 'FAQ',
            self::KnowledgeBase => 'Knowledge base',
            self::Documentation => 'Documentation',
            self::Forum => 'Forum',
            self::SupportTickets => 'Support tickets',
            self::Channel => 'Channel',
            self::DirectMessages => 'Direct Messages',
        };
    }
}
