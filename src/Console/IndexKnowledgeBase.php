<?php

namespace Anslet\Console;

use Anslet\Enums\SectionType;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Anslet\Support\KnowledgeBasePath;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\LazyCollection;
use Laravel\Scout\Engines\CollectionEngine;
use Laravel\Scout\Engines\DatabaseEngine;
use RuntimeException;
use Throwable;

class IndexKnowledgeBase extends Command
{
    protected $signature = 'anslet:knowledge-base:index';

    protected $description = 'Index Markdown documents for all Anslet knowledge base sections';

    public function handle(): int
    {
        try {
            $engine = (new KnowledgeBaseArticle)->searchableUsing();
            $sync = ! $engine instanceof DatabaseEngine && ! $engine instanceof CollectionEngine;
            [$indexed, $removed] = DB::transaction(fn () => $this->index($sync));
            $this->info("Indexed $indexed articles and removed $removed.");

            if ($sync) {
                // Include unchanged documents when switching to a new Scout index.
                KnowledgeBaseArticle::makeAllSearchable();
                $this->info('Submitted the knowledge base to Scout.');
            }
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return array{int, int} */
    private function index(bool $sync): array
    {
        $stale = KnowledgeBaseArticle::query()->pluck('id')->flip();
        $indexed = 0;
        $entries = LazyCollection::make($this->entries(...));

        foreach ($entries->chunk(50) as $batch) {
            $rows = $batch->all();
            KnowledgeBaseArticle::query()->upsert($rows, 'id');
            $stale->forget(array_column($rows, 'id'));
            $indexed += count($rows);
        }

        foreach ($stale->keys()->chunk(100) as $ids) {
            if ($sync) {
                $articles = KnowledgeBaseArticle::query()->whereKey($ids)->get(['id']);
                (new KnowledgeBaseArticle)->queueRemoveFromSearch($articles);
            }

            KnowledgeBaseArticle::query()->whereKey($ids)->delete();
        }

        return [$indexed, $stale->count()];
    }

    private function entries(): Generator
    {
        $sections = Section::query()->where('type', SectionType::KnowledgeBase)->where('is_active', true);
        $directories = [];

        /** @var Section $section */
        foreach ($sections->get() as $section) {
            $directory = (new KnowledgeBasePath($section))->directory();

            if ($directory === null) {
                $this->warn("No folder for $section->slug. Its index will be empty.");

                continue;
            }

            foreach ($directories as $other => $slug) {
                if (str_starts_with($directory.'/', $other.'/') || str_starts_with($other.'/', $directory.'/')) {
                    throw new RuntimeException("Choose separate knowledge base folders for $slug and $section->slug in anslet.knowledge_base.section_paths.");
                }
            }
            $directories[$directory] = $section->slug;

            foreach (File::allFiles($directory) as $file) {
                if ($file->isLink() || ! in_array(strtolower($file->getExtension()), ['md', 'markdown'], true)) {
                    continue;
                }

                $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
                yield KnowledgeBaseArticle::indexEntry($section->id, $path, $file->getContents());
            }
        }
    }
}
