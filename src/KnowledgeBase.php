<?php

namespace Anslet;

use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseFolder;
use Anslet\Models\Section;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class KnowledgeBase
{
    /** @return array{overview: ?KnowledgeBaseArticle, folders: Collection, articles: Collection} */
    public function browse(Section $section, string $path = ''): array
    {
        $this->ensureAvailable($section);

        $id = KnowledgeBaseArticle::documentId($section->id, $path);
        $folder = KnowledgeBaseFolder::query()->where('section_id', $section->id)
            ->with('overview.featuredImage')->find($id);
        abort_if(! $folder && $path !== '', 404);

        $folders = KnowledgeBaseFolder::query()
            ->where('section_id', $section->id)->where('parent_id', $id)
            ->with(['overview:id,folder_id,title,icon,icon_color,category,intro,storage_disk,intro_path,featured_image_id', 'overview.featuredImage'])->get()
            ->sortBy(fn (KnowledgeBaseFolder $folder) => $folder->title(), SORT_NATURAL | SORT_FLAG_CASE);

        $articles = KnowledgeBaseArticle::published()
            ->where('section_id', $section->id)->where('folder_id', $id)
            ->whereNotNull('slug')->orderBy('title')->orderBy('path')
            ->with('featuredImage')->get(['id', 'path', 'slug', 'title', 'body', 'storage_disk', 'storage_path', 'intro_path', 'category', 'icon', 'icon_color', 'intro', 'featured_image_id']);

        return ['overview' => $folder?->overview, 'folders' => $folders, 'articles' => $articles];
    }

    /** @return Collection<int, KnowledgeBaseFolder> */
    public function breadcrumbs(Section $section, string $path): Collection
    {
        $this->ensureAvailable($section);
        $ids = [];
        while ($path !== '') {
            $ids[] = KnowledgeBaseArticle::documentId($section->id, $path);
            $path = KnowledgeBaseFolder::parentPath($path);
        }

        if ($ids === []) {
            return collect();
        }

        return KnowledgeBaseFolder::query()->where('section_id', $section->id)
            ->whereKey($ids)->with('overview:id,folder_id,title')->get()
            ->sortBy(fn (KnowledgeBaseFolder $folder) => strlen($folder->path))->values();
    }

    public function search(Section $section, string $query = ''): LengthAwarePaginator
    {
        $this->ensureAvailable($section);
        $query = Str::squish($query);

        if ($query !== '') {
            return KnowledgeBaseArticle::search($query)
                ->where('section_id', $section->id)
                ->query(fn ($articles) => KnowledgeBaseArticle::published($articles)->where('section_id', $section->id)->with('featuredImage'))
                ->paginate(15);
        }

        return KnowledgeBaseArticle::published()
            ->where('section_id', $section->id)
            ->orderBy('title')->orderBy('path')
            ->with('featuredImage')
            ->paginate(15, ['id', 'path', 'slug', 'title', 'body', 'storage_disk', 'storage_path', 'intro_path', 'category', 'icon', 'icon_color', 'intro', 'featured_image_id']);
    }

    public function read(Section $section, string $path): KnowledgeBaseArticle
    {
        $this->ensureAvailable($section);
        $folder = KnowledgeBaseFolder::parentPath($path);

        return KnowledgeBaseArticle::published()
            ->where('section_id', $section->id)
            ->where('folder_id', KnowledgeBaseArticle::documentId($section->id, $folder))
            ->where('slug', Str::afterLast($path, '/'))->with('featuredImage')->firstOrFail();
    }

    public function article(Section $section, string $path): KnowledgeBaseArticle
    {
        $this->ensureAvailable($section);

        return KnowledgeBaseArticle::published()
            ->where('section_id', $section->id)
            ->findOrFail(KnowledgeBaseArticle::documentId($section->id, $path));
    }

    private function ensureAvailable(Section $section): void
    {
        abort_unless($section->type->usesArticles(), 404);
    }
}
