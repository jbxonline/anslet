<?php

namespace Anslet\Support;

use stdClass;

/** Reduce Slack layouts to the Markdown used by channel updates. */
final class SlackMessage
{
    public static function markdown(stdClass $payload): string
    {
        // With Block Kit, top-level text is the notification fallback.
        $blocks = self::blocks($payload->blocks ?? []);
        $parts = [$blocks !== '' ? $blocks : SlackText::format($payload->text ?? '', $payload->mrkdwn ?? true)];
        foreach (self::objects($payload->attachments ?? []) as $attachment) {
            $parts[] = self::attachment($attachment);
        }

        return self::join($parts, "\n\n");
    }

    private static function attachment(stdClass $attachment): string
    {
        $formatted = $attachment->mrkdwn_in ?? null;
        $usesMarkdown = fn (string $field) => ! is_array($formatted) || in_array($field, $formatted, true);
        $parts = [
            SlackText::format($attachment->pretext ?? '', $usesMarkdown('pretext')),
            SlackText::link($attachment->author_name ?? '', $attachment->author_link ?? ''),
            SlackText::link($attachment->title ?? '', $attachment->title_link ?? ''),
            SlackText::format($attachment->text ?? '', $usesMarkdown('text')),
        ];
        foreach (self::objects($attachment->fields ?? []) as $field) {
            $label = SlackText::format($field->title ?? '', false);
            $value = SlackText::format($field->value ?? '', $usesMarkdown('fields'));
            $parts[] = trim(($label !== '' ? "**$label** " : '').$value);
        }
        $parts[] = self::blocks($attachment->blocks ?? []);
        foreach (self::objects($attachment->actions ?? []) as $action) {
            $parts[] = self::button($action);
        }
        $parts[] = SlackText::format($attachment->footer ?? '', false);
        $body = self::join($parts);

        return $body !== '' ? $body : SlackText::format($attachment->fallback ?? '');
    }

    private static function blocks(mixed $blocks): string
    {
        $parts = [];
        foreach (self::objects($blocks) as $block) {
            $type = $block->type ?? null;
            if ($type === 'section' || $type === 'header') {
                $text = self::textObject($block->text ?? null);
                $parts[] = $type === 'header' && $text !== '' ? "### $text" : $text;
                foreach (self::objects($block->fields ?? []) as $field) {
                    $parts[] = self::textObject($field);
                }
                if (($block->accessory->type ?? null) === 'button') {
                    $parts[] = self::button($block->accessory);
                }
            } elseif ($type === 'context' || $type === 'actions') {
                $elements = [];
                foreach (self::objects($block->elements ?? []) as $element) {
                    $elements[] = $type === 'context' ? self::textObject($element) : self::button($element);
                }
                $parts[] = self::join($elements, ' · ');
            } elseif ($type === 'image') {
                $parts[] = SlackText::format($block->alt_text ?? '', false);
            } elseif ($type === 'markdown' && is_string($block->text ?? null)) {
                $parts[] = trim($block->text);
            } elseif ($type === 'rich_text') {
                $parts[] = self::richText($block);
            } elseif ($type === 'divider' && $parts && end($parts) !== '') {
                $parts[] = "\n---\n";
            }
        }

        return self::join($parts);
    }

    private static function richText(stdClass $block): string
    {
        $lines = [];
        foreach (self::objects($block->elements ?? []) as $group) {
            $type = $group->type ?? null;
            $elements = self::objects($group->elements ?? []);
            if ($type === 'rich_text_list') {
                $marker = ($group->style ?? null) === 'ordered' ? '1. ' : '- ';
                foreach ($elements as $item) {
                    $text = self::inline(self::objects($item->elements ?? []));
                    if ($text !== '') {
                        $lines[] = $marker.$text;
                    }
                }
            } elseif ($type === 'rich_text_preformatted') {
                $code = implode('', array_filter(array_column($elements, 'text'), 'is_string'));
                if (trim($code) !== '') {
                    $lines[] = SlackText::codeBlock($code);
                }
            } elseif (in_array($type, ['rich_text_section', 'rich_text_quote'], true)) {
                $text = self::inline($elements);
                if ($text !== '') {
                    $lines[] = $type === 'rich_text_quote' ? '> '.str_replace("\n", "\n> ", $text) : $text;
                }
            }
        }

        return self::join($lines);
    }

    /** @param list<stdClass> $elements */
    private static function inline(array $elements): string
    {
        $line = '';
        foreach ($elements as $element) {
            $line .= match ($element->type ?? null) {
                'text' => SlackText::styled($element->text ?? '', $element->style ?? null),
                'link' => SlackText::link($element->text ?? '', $element->url ?? ''),
                'emoji' => is_string($element->name ?? null) ? ':'.$element->name.':' : '',
                'user' => is_string($element->user_id ?? null) ? '@'.$element->user_id : '',
                'channel' => is_string($element->channel_id ?? null) ? '#'.$element->channel_id : '',
                default => '',
            };
        }

        return trim($line);
    }

    private static function textObject(mixed $object): string
    {
        if (! $object instanceof stdClass) {
            return '';
        }

        return match ($object->type ?? null) {
            'plain_text' => SlackText::format($object->text ?? '', false),
            'mrkdwn' => SlackText::format($object->text ?? ''),
            'image' => SlackText::format($object->alt_text ?? '', false),
            default => '',
        };
    }

    private static function button(stdClass $button): string
    {
        if (($button->type ?? null) !== 'button' || ! is_string($button->url ?? null)) {
            return '';
        }

        return SlackText::link($button->text->text ?? $button->text ?? '', $button->url);
    }

    /** @return list<stdClass> */
    private static function objects(mixed $items): array
    {
        return is_array($items) ? array_values(array_filter($items, 'is_object')) : [];
    }

    private static function join(array $parts, string $separator = "\n"): string
    {
        return trim(implode($separator, array_filter($parts, fn (string $part) => $part !== '')));
    }
}
