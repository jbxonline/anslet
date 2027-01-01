<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\Permission;
use Anslet\Mcp\SectionAccess;
use Anslet\Models\Faq;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListFaqs extends SectionTool
{
    protected Permission $permission = Permission::ReadFaqs;

    protected string $description = 'Read published FAQ questions and answers, five at a time.';

    public function schema(JsonSchema $schema): array
    {
        return parent::schema($schema) + ['page' => $schema->integer()->min(1)->default(1)];
    }

    protected function run(Request $request, SectionAccess $access): array
    {
        $input = $request->validate(['page' => ['filled', 'integer:strict', 'between:1,1000000']]);
        $page = $access->section->publishedFaqs()->orderBy('id')->simplePaginate(5, page: $input['page'] ?? 1);

        return [
            'faqs' => array_map(fn (Faq $faq) => [
                'question' => $faq->question, 'answer_html' => $faq->formattedAnswer()->toHtml(),
            ], $page->items()),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ];
    }
}
