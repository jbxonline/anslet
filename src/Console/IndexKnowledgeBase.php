<?php

namespace Anslet\Console;

use Anslet\Enums\SectionType;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseFolder;
use Anslet\Models\KnowledgeBaseImage;
use Anslet\Models\Section;
use Anslet\Support\KnowledgeBaseImages;
use Anslet\Support\KnowledgeBasePath;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use JsonException;
use Laravel\Scout\Engines\CollectionEngine;
use Laravel\Scout\Engines\DatabaseEngine;
use League\CommonMark\Exception\CommonMarkException;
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

    /**
     * @return array{int, int}
     *
     * @throws JsonException|CommonMarkException
     */
    private function index(bool $sync): array
    {
        KnowledgeBaseFolder::query()->delete();
        KnowledgeBaseImage::query()->delete();
        $stale = KnowledgeBaseArticle::query()->pluck('id')->flip();
        $indexed = 0;

        // Each nested generator starts at key zero. Re-key before chunking across folders.
        $entries = LazyCollection::make($this->entries(...))->values();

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

    /** @throws JsonException|CommonMarkException */
    private function entries(): Generator
    {
        $sections = Section::query()->where('type', SectionType::KnowledgeBase)->where('is_active', true);
        $directories = [];

        /** @var Section $section */
        foreach ($sections->get() as $section) {
            $source = new KnowledgeBasePath($section);
            $directory = $source->directory();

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

            yield from $this->folder($section, $directory, new KnowledgeBaseImages($section->id, $directory, $source->path));
        }
    }

    /** @throws JsonException|CommonMarkException */
    private function folder(Section $section, string $directory, KnowledgeBaseImages $images, string $path = '', ?string $parentId = null): Generator
    {
        $id = KnowledgeBaseArticle::documentId($section->id, $path);
        $prefix = $path === '' ? '' : $path.'/';
        $files = collect(File::files($directory))->filter(fn ($file) => ! $file->isLink()
            && in_array(strtolower($file->getExtension()), ['md', 'markdown'], true));
        [$indexes, $articles] = $files->partition(fn ($file) => strtolower($file->getFilenameWithoutExtension()) === 'index');
        if ($indexes->count() > 1) {
            throw new RuntimeException("Multiple index files in $section->slug/$prefix");
        }

        // An unpublished overview hides the entire section beneath it.
        if ($index = $indexes->first()) {
            $folderTitle = $path === '' ? $section->name : Str::headline(basename($path));
            $entry = KnowledgeBaseArticle::indexEntry($section->id, $prefix.$index->getFilename(), $index->getContents(), $folderTitle, $images);
            if ($entry === null) {
                return;
            }
            yield $entry + ['folder_id' => $id, 'slug' => null];
        }

        KnowledgeBaseFolder::query()->insert([
            'id' => $id,
            'section_id' => $section->id,
            'parent_id' => $parentId,
            'path' => $path,
        ]);

        $slugs = [];
        foreach ($articles as $file) {
            $entry = KnowledgeBaseArticle::indexEntry($section->id, $prefix.$file->getFilename(), $file->getContents(), images: $images);
            if ($entry === null) {
                continue;
            }

            $slug = $this->articleSlug($file->getFilenameWithoutExtension(), $slugs);
            $slugs[$slug] = true;
            yield $entry + ['folder_id' => $id, 'slug' => $slug];
        }

        foreach (File::directories($directory) as $child) {
            if (! is_link($child) && strtolower(basename($child)) !== 'img') {
                yield from $this->folder($section, $child, $images, $prefix.basename($child), $id);
            }
        }
    }

    private function articleSlug(string $name, array $slugs): string
    {
        $base = Str::limit(Str::slug($name), 240, '');
        $base = $base === '' ? 'article' : $base;
        $slug = $base;
        for ($suffix = 2; isset($slugs[$slug]); $suffix++) {
            $slug = "$base-$suffix";
        }

        return $slug;
    }
}
