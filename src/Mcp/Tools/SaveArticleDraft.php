<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\Permission;
use Anslet\Mcp\SectionAccess;
use Anslet\Support\ArticleEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Throwable;

final class SaveArticleDraft extends SectionTool
{
    protected Permission $permission = Permission::WriteArticles;

    protected string $description = 'Create a draft or replace the title and full Markdown of an editable draft. Supply both article_id and the latest get-article revision for edits. Never publishes.';

    public function schema(JsonSchema $schema): array
    {
        return parent::schema($schema) + [
            'title' => $schema->string()->max(255)->required(),
            'markdown' => $schema->string()->max(200000)->required(),
            'folder' => $schema->string()->description('New drafts only. Lowercase folder path such as setup/install.'),
            'article_id' => $schema->string(),
            'revision' => $schema->string(),
        ];
    }

    /** @throws Throwable */
    protected function run(Request $request, SectionAccess $access): array
    {
        $input = $request->validate([
            'article_id' => ['filled', 'required_with:revision', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'revision' => ['filled', 'required_with:article_id', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'folder' => ['missing_with:article_id', 'string'],
            'published' => ['missing'],
        ]);
        $draft = ArticleEditor::save($access->section, $input['article_id'] ?? null,
            $request->all(['title', 'markdown', 'folder']) + ['published' => false], $input['revision'] ?? null);

        return [
            'article_id' => $draft->id, 'title' => $draft->title, 'published' => false,
            'url' => route('anslet.articles.edit', [$access->section, $draft]),
        ];
    }
}
