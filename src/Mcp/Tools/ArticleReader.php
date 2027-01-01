<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\Permission;
use Anslet\Mcp\SectionAccess;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Support\ArticleEditor;
use Illuminate\Database\Eloquent\Builder;

abstract class ArticleReader extends SectionTool
{
    protected Permission $permission = Permission::ReadArticles;

    /** @return Builder<KnowledgeBaseArticle> */
    protected function articles(SectionAccess $access): Builder
    {
        $section = $access->section;
        $articles = KnowledgeBaseArticle::published()->where('section_id', $section->id);
        if ($access->permission !== Permission::WriteArticles) {
            return $articles;
        }

        $drafts = ArticleEditor::editable($section)->where('published', false);

        return KnowledgeBaseArticle::query()->where(fn ($query) => $query
            ->whereIn('id', $articles->select('id'))->orWhereIn('id', $drafts->select('id')));
    }
}
