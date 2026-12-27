<?php

namespace Anslet;

use Anslet\Enums\SectionType;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class KnowledgeBase
{
    public function search(Section $section, string $query = ''): LengthAwarePaginator
    {
        $this->ensureAvailable($section);
        $query = Str::squish($query);

        if ($query !== '') {
            return KnowledgeBaseArticle::search($query)
                ->where('section_id', $section->id)
                ->query(fn ($articles) => $articles->where('section_id', $section->id))
                ->paginate(15);
        }

        return KnowledgeBaseArticle::query()
            ->where('section_id', $section->id)
            ->orderBy('title')->orderBy('path')
            ->paginate(15, ['path', 'title', 'body']);
    }

    public function article(Section $section, string $path): KnowledgeBaseArticle
    {
        $this->ensureAvailable($section);

        return KnowledgeBaseArticle::query()
            ->where('section_id', $section->id)
            ->findOrFail(KnowledgeBaseArticle::documentId($section->id, $path));
    }

    private function ensureAvailable(Section $section): void
    {
        abort_unless($section->type === SectionType::KnowledgeBase && $section->is_active, 404);
    }
}
