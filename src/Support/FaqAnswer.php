<?php

namespace Anslet\Support;

use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class FaqAnswer
{
    public const int MAX_LENGTH = 50000;

    private const array TAGS = [
        'p', 'br', 'strong', 'em', 'del', 'pre', 'code', 'blockquote', 'ul', 'ol', 'li', 'a',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
    ];

    public static function render(string $markdown): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
            'max_delimiters_per_line' => 1000,
        ]);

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
