<?php

namespace Anslet\Http\Controllers;

use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseImage;
use Anslet\Models\KnowledgeBaseSettings;
use Anslet\Models\Section;
use Anslet\Support\ArticleEditor;
use Anslet\Support\KnowledgeBaseImages;
use Anslet\Support\KnowledgeBaseStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class KnowledgeBaseEditorController
{
    public function index(Request $request, Section $section): View
    {
        $articles = ArticleEditor::editable($section)->orderBy('published')->orderBy('title')->orderBy('id')
            ->simplePaginate(20, ['id', 'title', 'path', 'slug', 'published']);

        return view('anslet::knowledge-base.manage', [
            'section' => $section,
            'articles' => $articles,
            'admin' => EnsureAdmin::allowed($request->user()),
        ]);
    }

    public function edit(Request $request, Section $section, ?string $article = null): View
    {
        $articles = ArticleEditor::editable($section);
        $page = $article ? $articles->findOrFail($article) : null;

        return view('anslet::knowledge-base.edit', [
            'section' => $section,
            'article' => $page,
            'intro' => $page ? KnowledgeBaseStorage::intro($page) : null,
            'markdown' => $page ? KnowledgeBaseStorage::read($page) : '',
            'admin' => EnsureAdmin::allowed($request->user()),
        ]);
    }

    /** @throws Throwable */
    public function upload(Request $request, Section $section): JsonResponse
    {
        ArticleEditor::editable($section);
        $request->validate([
            'image' => ['bail', 'required', 'file', 'max:1024', 'mimetypes:image/jpeg,image/png,image/webp',
                'dimensions:max_width=2048,max_height=2048'],
        ]);
        $src = KnowledgeBaseImages::upload($section->id, (string) $request->user()->getAuthIdentifier(), $request->file('image'));

        return response()->json(['src' => $src], 201);
    }

    public function image(Request $request, Section $section, string $image): Response
    {
        abort_unless($section->type->usesArticles(), 404);
        $file = KnowledgeBaseImage::query()->where('section_id', $section->id)->whereNotNull('uploaded_by')->findOrFail($image);
        $user = $request->user();
        if ($file->article_id === null) {
            abort_unless($file->expires_at?->isFuture() && $file->uploaded_by === (string) $user?->getAuthIdentifier()
                && KnowledgeBaseSettings::canWrite($section, $user), 404);
        } elseif (! KnowledgeBaseArticle::published()->where('section_id', $section->id)->whereKey($file->article_id)->exists()) {
            abort_unless(KnowledgeBaseSettings::canWrite($section, $user)
                && ArticleEditor::editable($section)->whereKey($file->article_id)->exists(), 404);
        }

        return response(KnowledgeBaseStorage::readImage($file), 200, [
            'Content-Type' => $file->mimeType(),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @throws Throwable */
    public function save(Request $request, Section $section, ?string $article = null): RedirectResponse|Response
    {
        try {
            $page = ArticleEditor::save($section, $article, $request->all());
        } catch (ValidationException $exception) {
            if ($request->expectsJson() || ! KnowledgeBaseStorage::usesDisk()) {
                throw $exception;
            }

            // Laravel normally flashes invalid input to the session, which may use the database.
            $view = $this->edit($request, $section, $article)
                ->withErrors($exception->validator)->with('submitted', $request->input());

            return response($view, 422)->header('Cache-Control', 'private, no-store');
        }

        return $page->published
            ? redirect()->to($page->url(route('anslet.sections.show', $section)))
            : to_route('anslet.articles.index', $section)->with('anslet.article', 'Draft saved.');
    }

    /** @throws Throwable */
    public function destroy(Request $request, Section $section, string $article): RedirectResponse
    {
        DB::transaction(function () use ($request, $section, $article) {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            abort_unless(EnsureAdmin::allowed($request->user()), 403);
            $page = ArticleEditor::editable($section)->lockForUpdate()->findOrFail($article);
            KnowledgeBaseImages::removeUnused($page);
            KnowledgeBaseStorage::retire($page);
            $page->deleteQuietly();
            if (KnowledgeBaseStorage::usesDisk()) {
                DB::afterCommit(fn () => $page->unsearchable());
            }
        });

        return to_route('anslet.articles.index', $section)->with('anslet.article', 'Article deleted.');
    }
}
