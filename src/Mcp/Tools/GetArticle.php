<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\SectionAccess;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Support\ArticleEditor;
use Anslet\Support\KnowledgeBaseStorage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use League\CommonMark\Exception\CommonMarkException;

#[IsReadOnly]
final class GetArticle extends ArticleReader
{
    protected string $description = 'Read a published article or retrieve an editable draft with its Markdown and revision.';

    public function schema(JsonSchema $schema): array
    {
        return parent::schema($schema) + ['article_id' => $schema->string()->required()];
    }

    /** @throws CommonMarkException */
    protected function run(Request $request, SectionAccess $access): array
    {
        $input = $request->validate(['article_id' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']]);
        $article = $this->articles($access)->findOrFail($input['article_id']);
        $markdown = KnowledgeBaseStorage::read($article);

        return [
            'article_id' => $article->id, 'title' => $article->title, 'published' => $article->published,
            'intro' => KnowledgeBaseStorage::intro($article),
        ] + ($article->published ? [
            'url' => $article->url(route('anslet.sections.show', $access->section)),
            'text' => KnowledgeBaseArticle::plainBody($markdown, $article->title),
        ] : [
            'markdown' => $markdown,
            'revision' => ArticleEditor::revision($article, $markdown),
        ]);
    }
}
