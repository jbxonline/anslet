<?php

namespace Anslet\Support;

use Anslet\Enums\SectionType;
use Anslet\Models\Section;
use Illuminate\Http\Request;

final class ConversationContext
{
    public static function fingerprint(Request $request, Section $section, int|string|null $thread = null): string
    {
        return hash('sha256', serialize([
            $section->id, $section->type, $thread, $request->user()?->getAuthIdentifier(),
            $section->visibility, $section->type === SectionType::SupportTickets ? $section->ticketSettings?->agent_roles : $section->roles,
        ]));
    }

    public static function check(Request $request, Section $section, int|string|null $thread = null): void
    {
        // A draft opened before an audience change must not silently reach new readers.
        abort_if($request->has('context') && $request->input('context') !== self::fingerprint($request, $section, $thread), 409);
    }
}
