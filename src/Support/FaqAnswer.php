<?php

namespace Anslet\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class FaqAnswer
{
    public const int MAX_LENGTH = 50000;

    public const array TAGS = ['p', 'br', 'div', 'b', 'strong', 'i', 'em', 'u', 's', 'sub', 'sup', 'blockquote', 'ul', 'ol', 'li', 'a'];

    public static function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(self::MAX_LENGTH * 4)
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->blockElement('span');

        foreach (self::TAGS as $tag) {
            $config = $config->allowElement($tag, $tag === 'a' ? ['href'] : []);
        }

        return (new HtmlSanitizer($config))->sanitize($html);
    }
}
