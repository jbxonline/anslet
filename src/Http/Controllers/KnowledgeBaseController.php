<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\KnowledgeBase;
use Anslet\Models\Section;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

readonly class KnowledgeBaseController
{
    public function __construct(private KnowledgeBase $library) {}

    public function redirect(Request $request, Section $section, ?string $path = null): RedirectResponse
    {
        abort_unless($section->type === SectionType::KnowledgeBase && $section->is_active, 404);

        $url = route('anslet.sections.show', $section);
        if ($path !== null) {
            $url = $this->library->article($section, $path)->url($url);
        }

        return redirect()->to(url()->query($url, $request->query()));
    }

    public function index(Request $request, Section $section, string $path = ''): View
    {
        $validated = $request->validate(['query' => ['nullable', 'string', 'max:200']]);
        $query = Str::squish($validated['query'] ?? '');

        if ($query !== '') {
            return view('anslet::knowledge-base.index', [
                'section' => $section,
                'query' => $query,
                'title' => 'Search results',
                'breadcrumbs' => collect(),
                'articles' => $this->library->search($section, $query)->appends(['query' => $query]),
            ]);
        }

        $contents = $this->library->browse($section, $path);
        $breadcrumbs = $this->library->breadcrumbs($section, $path);

        return view('anslet::knowledge-base.index', [
            'section' => $section,
            'query' => $query,
            'breadcrumbs' => $breadcrumbs,
            'title' => $contents['overview']?->title ?? $breadcrumbs->last()?->title() ?? $section->name,
        ] + $contents);
    }

    public function show(Section $section, string $path): View
    {
        $article = $this->library->read($section, $path);

        return view('anslet::knowledge-base.show', [
            'section' => $section,
            'article' => $article,
            'breadcrumbs' => $this->library->breadcrumbs($section, $article->folderPath()),
        ]);
    }
}
