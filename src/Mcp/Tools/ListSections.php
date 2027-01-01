<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\SectionAccess;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListSections extends Tool
{
    protected string $description = 'List the sections and effective permissions of this connection.';

    public function handle(): ResponseFactory
    {
        return Response::structured(['sections' => SectionAccess::current()->values()->map(fn (SectionAccess $item) => [
            'section_id' => $item->section->id,
            'name' => $item->section->name,
            'type' => $item->section->type->value,
            'permission' => $item->permission->value,
            'url' => route('anslet.sections.show', $item->section),
        ])->all()]);
    }
}
