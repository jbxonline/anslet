<?php

namespace Anslet\Support;

use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\CollectionEngine;
use Laravel\Scout\Engines\DatabaseEngine;
use Laravel\Scout\Engines\Engine;
use Laravel\Scout\Engines\NullEngine;
use League\CommonMark\Exception\CommonMarkException;
use LogicException;
use RuntimeException;

final class KnowledgeBaseStorage
{
    public static function usesDisk(): bool
    {
        return match (config('anslet.knowledge-base.storage.driver')) {
            'database' => false,
            'disk' => true,
            default => throw new LogicException('Set anslet.knowledge-base.storage.driver to database or disk.'),
        };
    }

    public static function scoutDriver(): string
    {
        if (! self::usesDisk()) {
            return 'database';
        }

        $driver = config('anslet.knowledge-base.scout.driver') ?? config('scout.driver');
        if (! is_string($driver) || blank($driver)) {
            throw new LogicException('Disk storage requires an external Scout driver in anslet.knowledge-base.scout.driver.');
        }

        return $driver;
    }

    public static function engine(): Engine
    {
        $engine = app(EngineManager::class)->engine(self::scoutDriver());
        if (self::usesDisk() && ($engine instanceof DatabaseEngine || $engine instanceof CollectionEngine || $engine instanceof NullEngine)) {
            throw new LogicException('Disk storage requires an external Scout driver in anslet.knowledge-base.scout.driver.');
        }

        return $engine;
    }

    public static function disk(): ?string
    {
        if (! self::usesDisk()) {
            return null;
        }

        $name = config('anslet.knowledge-base.storage.disk');
        $disks = config('filesystems.disks', []);
        if (! is_string($name) || blank($name) || ! isset($disks[$name]) || ($disks[$name]['visibility'] ?? null) === 'public') {
            throw new LogicException('Set anslet.knowledge-base.storage.disk to a private disk from config/filesystems.php.');
        }

        return $name;
    }

    public static function read(KnowledgeBaseArticle $article): string
    {
        if ($article->storage_path === null) {
            return $article->markdown;
        }

        return Storage::disk($article->storage_disk)->get($article->storage_path)
            ?? throw new RuntimeException('The knowledge base article could not be read from storage.');
    }

    public static function intro(KnowledgeBaseArticle $article): ?string
    {
        if ($article->intro_path === null) {
            return $article->intro;
        }

        return Storage::disk($article->storage_disk)->get($article->intro_path)
            ?? throw new RuntimeException('The article summary could not be read from storage.');
    }

    /**
     * Write new files under unique keys inside the caller's transaction.
     * Keep the previous version available until the row commits.
     *
     * @throws CommonMarkException
     */
    public static function write(KnowledgeBaseArticle $article, string $markdown, ?string $intro): void
    {
        $disk = self::disk();
        $path = $summary = null;
        if ($disk !== null) {
            self::engine();
            $key = 'anslet/knowledge-base/'.Str::uuid();
            $path = self::put($disk, $key.'.md', $markdown);
            if ($intro !== null) {
                $summary = self::put($disk, $key.'.txt', $intro);
            }
        }

        self::retire($article);
        $article->storage_disk = $disk;
        $article->storage_path = $path;
        $article->intro_path = $summary;
        $article->markdown = $disk === null ? $markdown : '';
        $article->body = $disk === null ? KnowledgeBaseArticle::plainBody($markdown, $article->title) : '';
        $article->intro = $disk === null ? $intro : null;
    }

    public static function readImage(KnowledgeBaseImage $image): string
    {
        if ($image->storage_disk === null) {
            return base64_decode(Str::after($image->data_uri, ','));
        }

        return Storage::disk($image->storage_disk)->get($image->path)
            ?? throw new RuntimeException('The article image could not be read from storage.');
    }

    public static function writeImage(KnowledgeBaseImage $image, string $bytes): void
    {
        $disk = self::disk();
        self::retireImage($image);
        if ($disk !== null) {
            // Two disk names can point to the same bucket. Never overwrite the source during a move.
            $path = 'anslet/knowledge-base/images/'.Str::uuid().'.'.pathinfo($image->path, PATHINFO_EXTENSION);
            $image->path = self::put($disk, $path, $bytes);
        }

        $image->storage_disk = $disk;
        $image->data_uri = $disk === null ? 'data:'.$image->mimeType().';base64,'.base64_encode($bytes) : '';
        $image->saveQuietly();
    }

    public static function retireImage(KnowledgeBaseImage $image): void
    {
        $disk = $image->storage_disk;
        if ($disk !== null) {
            $path = $image->path;
            DB::afterCommit(fn () => Storage::disk($disk)->delete($path));
        }
    }

    private static function put(string $disk, string $path, string $bytes): string
    {
        $files = Storage::disk($disk);
        if (! $files->put($path, $bytes, 'private')) {
            throw new RuntimeException('The knowledge base file could not be saved to storage.');
        }
        DB::afterRollBack(fn () => $files->delete($path));

        return $path;
    }

    public static function retire(KnowledgeBaseArticle $article): void
    {
        $paths = array_filter([$article->storage_path, $article->intro_path]);
        $disk = $article->storage_disk;
        if ($paths) {
            DB::afterCommit(fn () => Storage::disk($disk)->delete($paths));
        }
    }
}
