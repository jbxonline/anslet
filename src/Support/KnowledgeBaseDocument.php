<?php

namespace Anslet\Support;

use Illuminate\Support\Str;
use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;
use RuntimeException;

final readonly class KnowledgeBaseDocument
{
    private function __construct(public string $markdown, public array $metadata) {}

    public static function parse(string $path, string $markdown): ?self
    {
        try {
            $document = (new FrontMatterParser(new SymfonyYamlFrontMatterParser))->parse(Str::chopStart($markdown, "\u{FEFF}"));
        } catch (InvalidFrontMatterException $exception) {
            throw new RuntimeException("Invalid front matter in $path. ".$exception->getMessage(), previous: $exception);
        }

        $fields = $document->getFrontMatter() ?? [];
        if (! is_array($fields)) {
            throw new RuntimeException("Expected a YAML mapping in $path.");
        }
        if (array_key_exists('published', $fields) && ! filter_var($fields['published'], FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $date = $fields['publish_date'] ?? null;
        // Symfony YAML converts unquoted dates to Unix timestamps.
        if (is_int($date)) {
            $date = gmdate('Y-m-d', $date);
        }
        if ($date !== null) {
            if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                throw new RuntimeException("Expected publish_date in YYYY-MM-DD format in $path.");
            }
            if ($date > today()->toDateString()) {
                return null;
            }
        }

        $metadata = ['publish_date' => $date];
        if (is_int($fields['author'] ?? null)) {
            $fields['author'] = (string) $fields['author'];
        }
        foreach (['title', 'category', 'icon', 'intro', 'featured_image', 'author'] as $key) {
            $value = $fields[$key] ?? null;
            if (is_string($value) && filled($value)) {
                $metadata[$key] = trim($value);
            }
        }
        $metadata['tags'] = collect($fields['tags'] ?? [])
            ->filter(fn ($tag) => is_string($tag) && filled($tag))
            ->map(fn ($tag) => Str::squish($tag))->unique()->values()->all();

        return new self($document->getContent(), $metadata);
    }
}
