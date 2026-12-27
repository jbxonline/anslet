<?php

namespace Anslet\Http\Controllers;

use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseFolder;
use Anslet\Models\KnowledgeBaseImage;
use Anslet\Models\KnowledgeBaseSettings;
use Anslet\Models\Section;
use Anslet\Support\KnowledgeBaseImages;
use Anslet\Support\KnowledgeBaseStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class KnowledgeBaseEditorController
{
    public function index(Request $request, Section $section): View
    {
        $articles = $this->editable($request, $section)->orderBy('published')->orderBy('title')->orderBy('id')
            ->simplePaginate(20, ['id', 'title', 'path', 'slug', 'published']);

        return view('anslet::knowledge-base.manage', [
            'section' => $section,
            'articles' => $articles,
            'admin' => EnsureAdmin::allowed($request->user()),
        ]);
    }

    public function edit(Request $request, Section $section, ?string $article = null): View
    {
        $articles = $this->editable($request, $section);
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
        $this->editable($request, $section);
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
                && $this->editable($request, $section)->whereKey($file->article_id)->exists(), 404);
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
            $page = $this->persist($request, $section, $article);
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
    private function persist(Request $request, Section $section, ?string $article): KnowledgeBaseArticle
    {
        return DB::transaction(function () use ($request, $section, $article) {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            $articles = $this->editable($request, $section);
            $page = $article ? $articles->lockForUpdate()->findOrFail($article) : null;
            $data = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'markdown' => ['required', 'string', 'max:200000'],
                'published' => ['required', 'boolean'],
                'intro' => ['nullable', 'string', 'max:500'],
                'category' => ['nullable', 'string', 'max:100'],
                'icon' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,100}$/D'],
                'tags' => ['nullable', 'string', 'max:500'],
                'folder' => ['nullable', 'string', 'max:200', 'regex:~^[a-z0-9]+(?:[-/][a-z0-9]+)*$~D'],
                'overview' => ['sometimes', 'boolean'],
            ], [
                'title.required' => 'Enter an article title.',
                'markdown.required' => 'Write the article body before saving.',
                'icon.regex' => 'Use lowercase letters, numbers and hyphens for the icon name.',
                'folder.regex' => 'Use lowercase words separated by hyphens or forward slashes for the folder.',
            ]);

            $page ??= $this->newArticle($request, $section, $data);
            $wasPublished = $page->published;
            $page->title = $data['title'];
            $page->category = $data['category'] ?? null;
            $page->icon = $data['icon'] ?? null;
            $page->tags = collect(explode(',', $data['tags'] ?? ''))->map(fn ($tag) => Str::squish($tag))
                ->filter(fn ($tag) => $tag !== '')->unique()->values()->all();
            $page->published = (bool) $data['published'];
            if ($page->published) {
                $page->publish_date ??= today();
                KnowledgeBaseFolder::ensurePath($section->id, $page->folderPath());
            }

            KnowledgeBaseImages::sync($page, (string) $request->user()->getAuthIdentifier(), $data['markdown']);
            KnowledgeBaseStorage::write($page, $data['markdown'], $data['intro'] ?? null);
            $page->saveQuietly();
            if ($page->storage_path !== null && ($page->published || $wasPublished)) {
                DB::afterCommit(function () use ($page) {
                    if ($page->published) {
                        $page->searchable();
                    } else {
                        $page->unsearchable();
                    }
                });
            }

            return $page;
        });
    }

    /** @throws Throwable */
    public function destroy(Request $request, Section $section, string $article): RedirectResponse
    {
        DB::transaction(function () use ($request, $section, $article) {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            abort_unless(EnsureAdmin::allowed($request->user()), 403);
            $page = $this->editable($request, $section)->lockForUpdate()->findOrFail($article);
            KnowledgeBaseImages::removeUnused($page);
            KnowledgeBaseStorage::retire($page);
            $page->deleteQuietly();
            if (KnowledgeBaseStorage::usesDisk()) {
                DB::afterCommit(fn () => $page->unsearchable());
            }
        });

        return to_route('anslet.articles.index', $section)->with('anslet.article', 'Article deleted.');
    }

    /** @return Builder<KnowledgeBaseArticle> */
    private function editable(Request $request, Section $section): Builder
    {
        abort_unless($section->type->usesArticles(), 404);
        $user = $request->user();
        abort_unless(EnsureCanViewSection::allowed($section) && KnowledgeBaseSettings::canWrite($section, $user), 403);

        return KnowledgeBaseArticle::query()->where('section_id', $section->id)
            ->when(! EnsureAdmin::allowed($user), fn ($query) => $query->where('created_by', (string) $user->getAuthIdentifier()));
    }

    /** @throws ValidationException */
    private function newArticle(Request $request, Section $section, array $data): KnowledgeBaseArticle
    {
        $folder = $data['folder'] ?? '';
        $folderId = KnowledgeBaseArticle::documentId($section->id, $folder);
        $overview = $request->boolean('overview');
        abort_if($overview && ! EnsureAdmin::allowed($request->user()), 403);

        $slug = $overview ? null : Str::substr(Str::slug($data['title']), 0, 240);
        if ($slug === '' || $slug === 'index') {
            $slug = 'article';
        }
        $path = ($folder === '' ? '' : $folder.'/').($slug ?? 'index').'.md';
        $id = KnowledgeBaseArticle::documentId($section->id, $path);
        if (KnowledgeBaseArticle::query()->whereKey($id)->orWhere(fn ($query) => $query
            ->where('folder_id', $folderId)->where('slug', $slug))->exists()) {
            throw ValidationException::withMessages(['title' => $overview
                ? 'This folder already has an overview.'
                : 'An article with this URL already exists. Choose a different title or folder.']);
        }

        $user = $request->user();
        $owner = (string) $user->getAuthIdentifier();
        $byline = $user instanceof Model && (ctype_digit($owner) || Str::isUuid($owner) || Str::isUlid($owner));

        return (new KnowledgeBaseArticle)->forceFill([
            'id' => $id, 'section_id' => $section->id, 'folder_id' => $folderId, 'slug' => $slug,
            'path' => $path, 'created_by' => $owner, 'author' => $byline ? $owner : null,
        ]);
    }
}
