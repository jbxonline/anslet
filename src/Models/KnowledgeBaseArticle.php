<?php

namespace Anslet\Models;

use Anslet\Support\KnowledgeBaseImages;
use Anslet\Support\KnowledgeBaseLinks;
use Anslet\Support\KnowledgeBaseStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Scout\Engines\Engine;
use Laravel\Scout\Searchable;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Exception\CommonMarkException;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * @property string $id
 * @property int $section_id
 * @property string|null $created_by
 * @property string|null $storage_disk
 * @property string|null $intro_path
 * @property string|null $storage_path
 * @property string $folder_id
 * @property string $path
 * @property string|null $slug
 * @property string $title
 * @property string|null $author
 * @property string|null $category
 * @property string|null $icon
 * @property string|null $icon_color
 * @property string|null $intro
 * @property list<string> $tags
 * @property bool $published
 * @property Carbon|null $publish_date
 * @property KnowledgeBaseImage|null $featuredImage
 * @property array|null $inline_images
 * @property string $body
 * @property string $markdown
 */
class KnowledgeBaseArticle extends Model
{
    use Searchable;

    private const array SEARCH_FIELDS = ['title', 'path', 'body', 'category', 'tags', 'intro'];

    protected $table = 'anslet_knowledge_base_articles';

    protected $hidden = ['author', 'created_by', 'storage_disk', 'storage_path', 'intro_path'];

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'section_id' => 'integer',
            'tags' => 'array',
            'publish_date' => 'date:Y-m-d',
            'published' => 'boolean',
            'inline_images' => 'array',
        ];
    }

    public function featuredImage(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseImage::class, 'featured_image_id');
    }

    /** @return Builder<self> */
    public static function published(?Builder $query = null): Builder
    {
        return ($query ?? static::query())->where('published', true)
            ->where(fn ($dates) => $dates->whereNull('publish_date')->orWhereDate('publish_date', '<=', today()->toDateString()));
    }

    public function shouldBeSearchable(): bool
    {
        return $this->published && ! $this->publish_date?->isAfter(today());
    }

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return self::published($query)->select(['id', 'section_id', 'published', 'publish_date', 'storage_disk', 'storage_path', 'intro_path', ...self::SEARCH_FIELDS]);
    }

    public function searchableUsing(): Engine
    {
        return KnowledgeBaseStorage::engine();
    }

    /** @throws CommonMarkException */
    public function toSearchableArray(): array
    {
        // A queued update can run after the article has returned to draft.
        if ($this->exists && ! $this->shouldBeSearchable()) {
            return [];
        }

        $fields = $this->only(self::SEARCH_FIELDS);
        if ($this->storage_path !== null) {
            $fields['body'] = self::plainBody(KnowledgeBaseStorage::read($this), $this->title);
            $fields['intro'] = KnowledgeBaseStorage::intro($this);
        }

        return $fields;
    }

    public function scoutMetadata(): array
    {
        return [
            'section_id' => $this->section_id,
            'published' => $this->published,
            'publish_date' => $this->publish_date?->toDateString(),
        ] + $this->scoutMetadata;
    }

    public static function documentId(int $sectionId, string $path): string
    {
        // Keep long and case-sensitive paths distinct regardless of database collation.
        return hash('sha256', $sectionId.'/'.$path);
    }

    /** @throws CommonMarkException */
    public static function plainBody(string $markdown, string $title): string
    {
        return self::plainText(self::render($markdown, $title));
    }

    public function categoryLabel(): ?string
    {
        $label = $this->category;
        if ($label && preg_match('/^[a-z0-9_-]+$/D', $label)) {
            $label = ucfirst(str_replace(['-', '_'], ' ', $label));
        }

        // Use the card type if the category would repeat the title.
        return $label && strcasecmp($label, $this->title) === 0 ? null : $label;
    }

    /** @throws CommonMarkException */
    public function excerpt(string $query): string
    {
        $intro = KnowledgeBaseStorage::intro($this);
        if ($intro !== null && ($query === '' || Str::contains($intro, $query, ignoreCase: true))) {
            return $intro;
        }

        $body = $this->storage_path === null ? $this->body : self::plainBody(KnowledgeBaseStorage::read($this), $this->title);
        $intro ??= Str::limit(Str::before($body, "\n"), 180, '…', preserveWords: true);

        if ($query !== '' && ! Str::contains($intro, $query, ignoreCase: true)) {
            return Str::excerpt(Str::squish($body), $query, ['omission' => '…']) ?? $intro;
        }

        return $intro;
    }

    public function encodedPath(): string
    {
        return KnowledgeBaseLinks::encode($this->path);
    }

    public function folderPath(): string
    {
        return KnowledgeBaseFolder::parentPath($this->path);
    }

    public function url(string $libraryUrl): string
    {
        if ($this->slug === null) {
            return KnowledgeBaseLinks::folderUrl($libraryUrl, $this->folderPath());
        }

        $directory = KnowledgeBaseLinks::encode($this->folderPath());

        return $libraryUrl.'/read/'.ltrim($directory.'/'.$this->slug, '/');
    }

    /** @throws CommonMarkException */
    public function formattedContent(?string $libraryUrl = null): HtmlString
    {
        $links = new KnowledgeBaseLinks($this, $libraryUrl);
        $html = self::render(KnowledgeBaseStorage::read($this), $this->title, $links);
        if ($this->inline_images) {
            $html = KnowledgeBaseImages::embed($this->section_id, $this->inline_images, $html);
        }

        return new HtmlString($html);
    }

    public static function converter(): GithubFlavoredMarkdownConverter
    {
        return new GithubFlavoredMarkdownConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 100,
            'max_delimiters_per_line' => 1000,
        ]);
    }

    /** @throws CommonMarkException */
    private static function render(string $markdown, string $title, ?KnowledgeBaseLinks $links = null): string
    {
        $converter = self::converter();
        if ($links) {
            $converter->getEnvironment()->addEventListener(DocumentParsedEvent::class, $links);
        }
        $html = (string) $converter->convert($markdown);

        // The page renders the document title separately from the article body.
        if (preg_match('~^\s*<h1>(.*?)</h1>~s', $html, $match) && Str::squish(self::plainText($match[1])) === $title) {
            return substr($html, strlen($match[0]));
        }

        return $html;
    }

    private static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/\n+/u', "\n", trim($text));
    }
}
