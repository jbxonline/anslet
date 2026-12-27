<?php

namespace Anslet\Support;

use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use League\CommonMark\Exception\CommonMarkException;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use Throwable;

final class KnowledgeBaseImages
{
    public const string UPLOAD = '/^anslet-image:([a-f0-9]{64})$/D';

    /** @throws Throwable */
    public static function upload(int $sectionId, string $owner, UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };

        return DB::transaction(function () use ($sectionId, $owner, $file, $extension) {
            // Reclaim abandoned uploads in small batches without requiring a scheduled job.
            self::remove(KnowledgeBaseImage::query()->where('expires_at', '<=', now())->limit(25));

            $id = bin2hex(random_bytes(32));
            $image = (new KnowledgeBaseImage)->forceFill([
                'id' => $id, 'section_id' => $sectionId, 'uploaded_by' => $owner,
                'path' => $id.'.'.$extension,
                'expires_at' => now()->addDay(),
            ]);
            KnowledgeBaseStorage::writeImage($image, $file->get());

            return 'anslet-image:'.$id;
        });
    }

    /** @return array{string, ?int} */
    public static function source(Image $image): array
    {
        $url = $image->getUrl();
        if (str_contains($url, '#') && preg_match('/[#&]anslet-width=(\d{1,4})$/D', $url, $match)) {
            return [substr($url, 0, -strlen($match[0])), max(32, min(2048, (int) $match[1]))];
        }

        return [$url, null];
    }

    /**
     * Only actual Markdown images claim files. Ignore examples in code blocks and ordinary links.
     *
     * @throws CommonMarkException
     */
    public static function sync(KnowledgeBaseArticle $page, string $owner, string $markdown): void
    {
        $ids = [];
        if (str_contains($markdown, '![')) {
            foreach (KnowledgeBaseArticle::converter()->convert($markdown)->getDocument()->iterator() as $node) {
                if (! $node instanceof Image) {
                    continue;
                }

                [$url] = self::source($node);
                if (preg_match(self::UPLOAD, $url, $match)) {
                    $ids[$match[1]] = true;
                } elseif (preg_match('/^(?:anslet-image|data|blob):/i', $url)) {
                    throw ValidationException::withMessages(['markdown' => 'Upload the image again or use a web URL.']);
                }
            }
        }

        $ids = array_keys($ids);
        if ($ids) {
            $available = KnowledgeBaseImage::query()->where('section_id', $page->section_id)
                ->whereKey($ids)->where(fn ($query) => $query->where('article_id', $page->id)
                ->orWhere(fn ($pending) => $pending->whereNull('article_id')
                    ->where('uploaded_by', $owner)->where('expires_at', '>', now())))
                ->lockForUpdate()->pluck('id');
            if ($available->count() !== count($ids)) {
                throw ValidationException::withMessages(['markdown' => 'An image has expired or belongs to another article or author. Upload it again.']);
            }

            KnowledgeBaseImage::query()->whereKey($ids)->whereNull('article_id')
                ->update(['article_id' => $page->id, 'expires_at' => null]);
        }

        if ($page->exists) {
            self::removeUnused($page, $ids);
        }
    }

    public static function removeUnused(KnowledgeBaseArticle $page, array $keep = []): void
    {
        self::remove(KnowledgeBaseImage::query()->where('article_id', $page->id)->whereNotIn('id', $keep));
    }

    private static function remove(Builder $query): void
    {
        foreach ($query->lockForUpdate()->get(['id', 'storage_disk', 'path']) as $image) {
            KnowledgeBaseStorage::retireImage($image);
            $image->deleteQuietly();
        }
    }

    public static function embed(int $sectionId, array $images, string $html): string
    {
        $data = KnowledgeBaseImage::query()->where('section_id', $sectionId)->whereNull('uploaded_by')
            ->whereKey(array_filter(array_values($images)))->pluck('data_uri', 'id');

        // Substitute only image sources, including resized snapshots. Never rewrite anchors.
        return preg_replace_callback('/(<img(?: width="\d+")?) src="([^"]+)"/', function ($match) use ($images, $data) {
            if (! array_key_exists($match[2], $images)) {
                return $match[0];
            }
            $id = $images[$match[2]];

            return $match[1].(isset($data[$id]) ? ' src="'.$data[$id].'"' : '');
        }, $html);
    }
}
