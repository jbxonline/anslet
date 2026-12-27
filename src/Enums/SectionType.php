<?php

namespace Anslet\Enums;

enum SectionType: string
{
    case SupportHome = 'support_home';
    case Faq = 'faq';
    case KnowledgeBase = 'knowledge_base';
    case Forum = 'forum';
    case Chat = 'chat';
    case SystemFeed = 'system_feed';

    public function isInteractive(): bool
    {
        return $this === self::Forum || $this === self::Chat;
    }

    public function audienceKey(): ?string
    {
        return match ($this) {
            self::Forum, self::Chat => $this->value,
            self::SystemFeed => 'feed',
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SupportHome => 'Support Home',
            self::Faq => 'FAQ',
            self::KnowledgeBase => 'Knowledge base',
            self::Forum => 'Forum',
            self::Chat => 'Chat',
            self::SystemFeed => 'System feed',
        };
    }
}
