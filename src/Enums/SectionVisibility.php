<?php

namespace Anslet\Enums;

enum SectionVisibility: string
{
    case Public = 'public';
    case Registered = 'registered';
    case Private = 'private';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public',
            self::Registered => 'Registered users',
            self::Private => 'Private',
            self::Hidden => 'Hidden',
        };
    }
}
