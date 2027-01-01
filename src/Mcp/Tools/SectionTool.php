<?php

namespace Anslet\Mcp\Tools;

use Anslet\Mcp\Permission;
use Anslet\Mcp\SectionAccess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

abstract class SectionTool extends Tool
{
    protected Permission $permission;

    public function shouldRegister(): bool
    {
        return SectionAccess::current()->contains(fn (SectionAccess $item) => $item->permission->allows($this->permission));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['section_id' => $schema->integer()->min(1)->required()];
    }

    final public function handle(Request $request): Response|ResponseFactory
    {
        $input = $request->validate(['section_id' => ['required', 'integer:strict', 'min:1']]);
        $access = SectionAccess::current()->get($input['section_id']);
        if (! $access?->permission->allows($this->permission)) {
            return Response::error('This operation is unavailable in that section.');
        }

        try {
            return Response::structured($this->run($request, $access));
        } catch (ModelNotFoundException|HttpExceptionInterface $exception) {
            if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 409) {
                return Response::error('The content has changed. Read it again before retrying.');
            }

            return Response::error('The item is unavailable or you do not have permission.');
        }
    }

    /** @throws HttpExceptionInterface */
    abstract protected function run(Request $request, SectionAccess $access): array;
}
