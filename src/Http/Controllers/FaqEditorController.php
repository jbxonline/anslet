<?php

namespace Anslet\Http\Controllers;

use Illuminate\Http\Response;

class FaqEditorController
{
    public function __invoke(): Response
    {
        $directory = __DIR__.'/../../../resources/js/';
        $scripts = [
            file_get_contents($directory.'vendor/purify.min.js'),
            file_get_contents($directory.'vendor/squire.min.js'),
            file_get_contents($directory.'faq-editor.js'),
        ];

        return response(implode("\n", $scripts), 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
