<?php

namespace Anslet\Enums;

enum SectionType: string
{
    case Faq = 'faq';
    case KnowledgeBase = 'knowledge_base';
    case Forum = 'forum';
    case Chat = 'chat';
    case SystemFeed = 'system_feed';

    public function label(): string
    {
        return match ($this) {
            self::Faq => 'FAQ',
            self::KnowledgeBase => 'Knowledge base',
            self::Forum => 'Forum',
            self::Chat => 'Chat',
            self::SystemFeed => 'System feed',
        };
    }
}
