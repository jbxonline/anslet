<?php

namespace Anslet\Enums;

enum SectionNavigation: string
{
    case Full = 'full';
    case Collapsed = 'collapsed';
    case Hidden = 'hidden';

    public static function forType(SectionType $type): self
    {
        return $type === SectionType::Documentation ? self::Collapsed : self::Full;
    }
}
