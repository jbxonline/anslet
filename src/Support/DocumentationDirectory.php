<?php

namespace Anslet\Support;

use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Illuminate\Support\Str;

final class DocumentationDirectory
{
    /** @var array<string, self> */
    public array $folders = [];

    /** @var list<KnowledgeBaseArticle> */
    public array $articles = [];

    private function __construct(public readonly string $path) {}

    public static function forSection(Section $section): self
    {
        $root = new self('');
        // Build only branches with visible pages. Stored folders can outlive their last publication.
        $pages = KnowledgeBaseArticle::published()->where('section_id', $section->id)
            ->orderBy('title')->orderBy('path')->get(['id', 'path', 'slug', 'title']);

        /** @var KnowledgeBaseArticle $page */
        foreach ($pages as $page) {
            $directory = $root;
            foreach (self::segments($page->folderPath()) as $name) {
                $directory->folders[$name] ??= new self(ltrim($directory->path.'/'.$name, '/'));
                $directory = $directory->folders[$name];
            }

            if ($page->slug === null) {
                array_unshift($directory->articles, $page);
            } else {
                $directory->articles[] = $page;
            }
        }
        $root->sortFolders();

        return $root;
    }

    public function firstPage(string $path): ?KnowledgeBaseArticle
    {
        $directory = $this;
        foreach (self::segments($path) as $name) {
            $directory = $directory->folders[$name] ?? abort(404);
        }

        while (! $directory->articles && $directory->folders) {
            $directory = reset($directory->folders);
        }

        return $directory->articles[0] ?? null;
    }

    public function title(): string
    {
        return Str::headline(Str::afterLast($this->path, '/'));
    }

    private static function segments(string $path): array
    {
        return $path === '' ? [] : explode('/', $path);
    }

    private function sortFolders(): void
    {
        ksort($this->folders, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($this->folders as $folder) {
            $folder->sortFolders();
        }
    }
}
