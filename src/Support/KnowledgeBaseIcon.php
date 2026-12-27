<?php

namespace Anslet\Support;

use Illuminate\Support\HtmlString;

final class KnowledgeBaseIcon
{
    public static function svg(?string $name, bool $folder, ?string $color = null): HtmlString
    {
        return FontAwesome::svg($name, $folder ? 'folder' : 'file-text', $color);
    }
}
