<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\SectionAccess;
use Anslet\Models\KnowledgeBaseArticle;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListArticles extends ArticleReader
{
    protected string $description = 'List published articles and, with write access, editable drafts. Optionally filter by title.';

    public function schema(JsonSchema $schema): array
    {
        return parent::schema($schema) + [
            'title' => $schema->string()->max(200),
            'page' => $schema->integer()->min(1)->default(1),
        ];
    }

    protected function run(Request $request, SectionAccess $access): array
    {
        $input = $request->validate(['title' => ['string', 'max:200'], 'page' => ['filled', 'integer:strict', 'between:1,1000000']]);
        $query = $this->articles($access);
        if (isset($input['title'])) {
            $query->whereLike('title', '%'.$input['title'].'%');
        }
        $page = $query->orderBy('title')->orderBy('id')->simplePaginate(20, ['id', 'title', 'path', 'published'], page: $input['page'] ?? 1);

        return [
            'articles' => $page->map(fn (KnowledgeBaseArticle $article) => [
                'article_id' => $article->id, 'title' => $article->title, 'path' => $article->path, 'published' => $article->published,
            ])->all(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ];
    }
}
