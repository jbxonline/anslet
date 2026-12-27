<?php

namespace Anslet\Support;

use Anslet\Models\Section;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class KnowledgeBasePath
{
    public string $path;

    private string $template;

    public function __construct(Section $section)
    {
        $slug = Str::afterLast($section->slug, '/');
        $configured = config('anslet.knowledge_base.section_paths')[$slug]
            ?? config('anslet.knowledge_base.path');

        $this->template = '/'.trim(str_replace('\\', '/', $configured), '/');
        $this->path = str_replace('{slug}', $slug, $this->template);
    }

    public function directory(): ?string
    {
        $base = realpath(base_path());
        $directory = $base.str_replace('/', DIRECTORY_SEPARATOR, $this->path);

        // Only a missing slug folder under an existing root represents an empty section.
        if (str_ends_with($this->template, '/{slug}') && ! file_exists($directory) && ! is_link($directory)) {
            $root = dirname($directory);
            if (realpath($root) === $root && is_dir($root) && is_readable($root)) {
                return null;
            }
        }

        if ($this->path === '/' || realpath($directory) !== $directory || ! is_dir($directory) || ! is_readable($directory)) {
            throw new RuntimeException("Expected a knowledge base directory inside the host repository at $this->path.");
        }

        return $directory;
    }
}
