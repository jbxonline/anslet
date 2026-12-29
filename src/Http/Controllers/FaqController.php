<?php

namespace Anslet\Http\Controllers;

use Anslet\Models\Faq;
use Anslet\Models\Section;
use Anslet\Support\FaqAnswer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FaqController
{
    public function read(Section $section): View
    {
        return view('anslet::faqs.reader', [
            'section' => $section,
            'faqs' => $section->publishedFaqs()->orderBy('id')->get(),
        ]);
    }

    public function index(Section $section): View
    {
        return view('anslet::faqs.index', [
            'section' => $section,
            'faqs' => $section->faqs()->orderBy('id')->get(),
        ]);
    }

    public function create(Section $section): View
    {
        return view('anslet::faqs.form', ['section' => $section, 'faq' => new Faq]);
    }

    public function store(Request $request, Section $section): RedirectResponse
    {
        $section->faqs()->create($this->content($request));

        return $this->backToList($section, 'Draft saved.');
    }

    public function edit(Section $section, Faq $faq): View
    {
        return view('anslet::faqs.form', compact('section', 'faq'));
    }

    public function update(Request $request, Section $section, Faq $faq): RedirectResponse
    {
        $faq->update($this->content($request));

        return $this->backToList($section, 'FAQ updated.');
    }

    public function publication(Request $request, Section $section, Faq $faq): RedirectResponse
    {
        $request->validate(['published' => ['required', 'boolean']]);
        $faq->is_published = $request->boolean('published');
        $faq->save();

        return $this->backToList($section, $faq->is_published ? 'FAQ published.' : 'FAQ unpublished.');
    }

    public function confirmDeletion(Section $section, Faq $faq): View
    {
        return view('anslet::faqs.delete', compact('section', 'faq'));
    }

    public function destroy(Section $section, Faq $faq): RedirectResponse
    {
        $faq->delete();

        return $this->backToList($section, 'FAQ deleted.');
    }

    private function backToList(Section $section, string $message): RedirectResponse
    {
        return to_route($section->layoutComponent() ? 'anslet.faqs.index' : 'anslet.sections.show', $section)
            ->with('anslet.faq', $message);
    }

    private function content(Request $request): array
    {
        $content = $request->validate([
            'question' => ['bail', 'required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'answer' => ['required', 'string', 'max:'.FaqAnswer::MAX_LENGTH],
        ]);

        $html = FaqAnswer::render($content['answer']);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (! preg_match('/[^\s\p{Z}\p{Cf}]/u', $text)) {
            throw ValidationException::withMessages(['answer' => 'Enter an answer before saving.']);
        }

        return $content;
    }
}
