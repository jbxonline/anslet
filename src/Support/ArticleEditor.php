<?php

namespace Anslet\Support;

use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseFolder;
use Anslet\Models\KnowledgeBaseSettings;
use Anslet\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ArticleEditor
{
    /** @return Builder<KnowledgeBaseArticle> */
    public static function editable(Section $section): Builder
    {
        abort_unless($section->type->usesArticles(), 404);
        $user = request()->user();
        abort_unless(EnsureCanViewSection::allowed($section) && KnowledgeBaseSettings::canWrite($section, $user), 403);

        return KnowledgeBaseArticle::query()->where('section_id', $section->id)
            ->when(! EnsureAdmin::allowed($user), fn ($query) => $query->where('created_by', (string) $user->getAuthIdentifier()));
    }

    public static function revision(KnowledgeBaseArticle $page, string $markdown): string
    {
        return hash('sha256', serialize([$page->id, $page->title, $markdown]));
    }

    /** @throws Throwable */
    public static function save(Section $section, ?string $article, array $input, ?string $draftRevision = null): KnowledgeBaseArticle
    {
        return DB::transaction(function () use ($section, $article, $input, $draftRevision) {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            $articles = self::editable($section);
            $page = $article ? $articles->lockForUpdate()->whereKey($article)->firstOrFail() : null;
            if ($draftRevision !== null) {
                if (! $page instanceof KnowledgeBaseArticle || $page->published) {
                    abort(404);
                }
                abort_unless($draftRevision === self::revision($page, KnowledgeBaseStorage::read($page)), 409);
            }
            $data = Validator::validate($input, [
                'title' => ['required', 'string', 'max:255'],
                'markdown' => ['required', 'string', 'max:200000'],
                'published' => ['required', 'boolean'],
                'intro' => ['nullable', 'string', 'max:500'],
                'category' => ['nullable', 'string', 'max:100'],
                ...FontAwesome::rules(),
                'tags' => ['nullable', 'string', 'max:500'],
                'folder' => ['nullable', 'string', 'max:200', 'regex:~^[a-z0-9]+(?:[-/][a-z0-9]+)*$~D'],
                'overview' => ['sometimes', 'boolean'],
            ], [
                'title.required' => 'Enter an article title.',
                'markdown.required' => 'Write the article body before saving.',
                'folder.regex' => 'Use lowercase words separated by hyphens or forward slashes for the folder.',
            ]);

            $page ??= self::newArticle($section, $data);
            $wasPublished = $page->published;
            $page->title = $data['title'];
            if ($draftRevision === null) {
                $page->category = $data['category'] ?? null;
                $page->icon = $data['icon'] ?? null;
                $page->icon_color = $data['icon_color'] ?? null;
                $page->tags = collect(explode(',', $data['tags'] ?? ''))->map(fn ($tag) => Str::squish($tag))
                    ->filter(fn ($tag) => $tag !== '')->unique()->values()->all();
            } else {
                // A draft revision updates only the title and Markdown.
                $data['intro'] = KnowledgeBaseStorage::intro($page);
                $data['published'] = false;
            }
            $page->published = (bool) $data['published'];
            if ($page->published) {
                $page->publish_date ??= today();
                KnowledgeBaseFolder::ensurePath($section->id, $page->folderPath());
            }

            KnowledgeBaseImages::sync($page, (string) request()->user()->getAuthIdentifier(), $data['markdown']);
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

    /** @throws ValidationException */
    private static function newArticle(Section $section, array $data): KnowledgeBaseArticle
    {
        $folder = $data['folder'] ?? '';
        $folderId = KnowledgeBaseArticle::documentId($section->id, $folder);
        $overview = (bool) ($data['overview'] ?? false);
        abort_if($overview && ! EnsureAdmin::allowed(request()->user()), 403);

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

        $user = request()->user();
        $owner = (string) $user->getAuthIdentifier();
        $byline = $user instanceof Model && (ctype_digit($owner) || Str::isUuid($owner) || Str::isUlid($owner));

        return (new KnowledgeBaseArticle)->forceFill([
            'id' => $id, 'section_id' => $section->id, 'folder_id' => $folderId, 'slug' => $slug,
            'path' => $path, 'created_by' => $owner, 'author' => $byline ? $owner : null,
        ]);
    }
}
