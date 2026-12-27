<?php

namespace Anslet\Console;

use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseImage;
use Anslet\Support\KnowledgeBaseStorage;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

class IndexKnowledgeBase extends Command
{
    protected $signature = 'anslet:knowledge-base:index {--move : Move existing articles to the configured storage before indexing}';

    protected $description = 'Refresh Scout from articles managed by Anslet';

    public function handle(): int
    {
        try {
            KnowledgeBaseStorage::engine();
            $disk = KnowledgeBaseStorage::disk();
            $differentStorage = static fn (Builder $query) => $disk === null
                ? $query->whereNotNull('storage_disk')
                : $query->whereNull('storage_disk')->orWhere('storage_disk', '!=', $disk);
            $images = KnowledgeBaseImage::query()->whereNotNull('uploaded_by')->where($differentStorage);
            if ($this->option('move')) {
                (clone $images)->select('id')->eachById(function (KnowledgeBaseImage $row) use ($disk) {
                    DB::transaction(function () use ($row, $disk) {
                        $image = KnowledgeBaseImage::query()->lockForUpdate()->find($row->id);
                        if ($image && $image->storage_disk !== $disk) {
                            KnowledgeBaseStorage::writeImage($image, KnowledgeBaseStorage::readImage($image));
                        }
                    });
                });
                KnowledgeBaseArticle::query()->select('id')->eachById(function (KnowledgeBaseArticle $row) use ($disk) {
                    DB::transaction(function () use ($row, $disk) {
                        $article = KnowledgeBaseArticle::query()->lockForUpdate()->find($row->id);
                        if ($article && $article->storage_disk !== $disk) {
                            KnowledgeBaseStorage::write($article, KnowledgeBaseStorage::read($article), KnowledgeBaseStorage::intro($article));
                            $article->saveQuietly();
                        }
                    });
                });
            }

            if ($images->exists() || KnowledgeBaseArticle::query()->where($differentStorage)->exists()) {
                $this->error('Some articles use different storage. Run anslet:knowledge-base:index --move to migrate them.');

                return self::FAILURE;
            }

            if ($disk !== null) {
                KnowledgeBaseArticle::makeAllSearchable();
                $this->info('Submitted published articles to Scout.');
            } else {
                $this->info('Database search uses the current articles directly.');
            }
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
