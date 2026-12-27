<?php

namespace Anslet\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EditorAssetController
{
    private const string ASSET = __DIR__.'/../../../resources/dist/editor.';

    public static function url(string $extension): string
    {
        return route('anslet.editor', ['extension' => $extension, 'v' => filemtime(self::ASSET.$extension)]);
    }

    public function __invoke(string $extension): BinaryFileResponse
    {
        $type = match ($extension) {
            'js' => 'text/javascript',
            'css' => 'text/css',
        };

        return response()->file(self::ASSET.$extension, [
            'Content-Type' => $type.'; charset=UTF-8',
        ])->setPrivate()->setMaxAge(3600);
    }
}
