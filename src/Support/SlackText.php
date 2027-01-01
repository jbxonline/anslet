<?php

namespace Anslet\Support;

/** Translate Slack's mrkdwn syntax before the usual safe Markdown renderer runs. */
final class SlackText
{
    public static function format(mixed $text, mixed $mrkdwn = true): string
    {
        if (! is_string($text)) {
            return '';
        }

        $text = trim(str_replace(["\r\n", "\r", "\x1a"], ["\n", "\n", ''], $text));
        if ($mrkdwn === false) {
            return self::literal(self::decode($text));
        }

        // Formatting must not change code samples, link destinations or Slack IDs.
        $tokens = [];
        $text = preg_replace_callback('/`{3}(.*?)`{3}|`([^`\n]+)`|<([^<>\n]+)>/s', function ($match) use (&$tokens) {
            $key = "\x1a".count($tokens)."\x1a";
            $tokens[$key] = match (true) {
                isset($match[3]) => self::reference($match[3]),
                isset($match[2]) => '`'.self::decode($match[2]).'`',
                default => self::codeBlock(self::decode($match[1])),
            };

            return $key;
        }, $text) ?? $text;

        $text = preg_replace([
            '/(?<![\w*])\*(?![\s*])([^*\n]+?)(?<!\s)\*(?![\w*])/u',
            '/(?<![\w~])~(?![\s~])([^~\n]+?)(?<!\s)~(?![\w~])/u',
        ], ['**$1**', '~~$1~~'], self::decode($text)) ?? $text;

        return trim(strtr($text, $tokens));
    }

    public static function codeBlock(string $code): string
    {
        return "\n\n```\n".trim($code, "\n")."\n```\n\n";
    }

    // Keep spaces between adjacent text and link elements outside the markup.
    public static function styled(mixed $text, mixed $style): string
    {
        if (! is_string($text)) {
            return '';
        }
        $content = trim($text);
        if ($content === '') {
            return $text;
        }
        $result = self::literal($content);
        $flags = (array) $style;
        foreach (['bold' => '**', 'italic' => '_', 'strike' => '~~'] as $name => $marker) {
            if (($flags[$name] ?? false) === true) {
                $result = $marker.$result.$marker;
            }
        }
        if (($flags['code'] ?? false) === true) {
            $result = '`'.$content.'`';
        }

        return str_replace($content, $result, $text);
    }

    private static function reference(string $reference): string
    {
        [$target, $label] = array_pad(explode('|', $reference, 2), 2, null);
        if (str_starts_with($target, '!date^') && $label !== null) {
            return self::literal(self::decode($label));
        }
        if (str_starts_with($target, '#')) {
            return '#'.self::literal($label ?? substr($target, 1));
        }
        if (str_starts_with($target, '@') || str_starts_with($target, '!')) {
            return '@'.self::literal($label ?? substr($target, 1));
        }
        if (preg_match('~^(https?://|mailto:)~i', $target)) {
            return self::link($label ?? $target, $target);
        }

        return self::literal('<'.$reference.'>');
    }

    public static function link(mixed $label, mixed $url): string
    {
        $label = self::format($label, false);
        $url = is_string($url) ? self::decode($url) : '';
        if (! preg_match('~^(https?://|mailto:)~i', $url) || preg_match('/[<>\s\\\\]/', $url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return $label;
        }

        return '['.($label !== '' ? $label : self::literal($url)).'](<'.$url.'>)';
    }

    private static function literal(string $text): string
    {
        return addcslashes($text, '\\`*_~[]<>#!|');
    }

    private static function decode(string $text): string
    {
        return strtr($text, ['&lt;' => '<', '&gt;' => '>', '&amp;' => '&']);
    }
}
