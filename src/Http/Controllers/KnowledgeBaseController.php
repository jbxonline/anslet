<?php

namespace Anslet\Http\Controllers;

use Anslet\KnowledgeBase;
use Anslet\Models\Section;
use Anslet\Support\KnowledgeBasePath;
use Illuminate\Http\Request;
use Illuminate\View\View;

readonly class KnowledgeBaseController
{
    public function __construct(private KnowledgeBase $library) {}

    public function index(Request $request, Section $section): View
    {
        $validated = $request->validate(['query' => ['nullable', 'string', 'max:200']]);
        $query = $validated['query'] ?? '';

        return view('anslet::knowledge-base.index', [
            'section' => $section,
            'query' => $query,
            'articles' => $this->library->search($section, $query)->appends(['query' => $query]),
            'directory' => (new KnowledgeBasePath($section))->path,
        ]);
    }

    public function show(Section $section, string $path): View
    {
        return view('anslet::knowledge-base.show', [
            'section' => $section,
            'article' => $this->library->article($section, $path),
        ]);
    }
}
