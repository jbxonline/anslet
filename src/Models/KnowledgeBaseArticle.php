<?php

namespace Anslet\Models;

use Anslet\Support\KnowledgeBaseDocument;
use Anslet\Support\KnowledgeBaseImages;
use Anslet\Support\KnowledgeBaseLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use JsonException;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Laravel\Scout\Searchable;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Exception\CommonMarkException;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * @property string $id
 * @property int $section_id
 * @property string $path
 * @property string|null $slug
 * @property string $title
 * @property string|null $author
 * @property string|null $category
 * @property string|null $icon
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

    protected $hidden = ['author'];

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

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->select(['id', 'section_id', 'published', 'publish_date', ...self::SEARCH_FIELDS]);
    }

    public function searchableUsing(): Engine
    {
        return app(EngineManager::class)->engine(config('anslet.knowledge_base.scout.driver'));
    }

    public function toSearchableArray(): array
    {
        return $this->only(self::SEARCH_FIELDS);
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

    /** @throws JsonException|CommonMarkException */
    public static function indexEntry(int $sectionId, string $path, string $markdown, ?string $fallbackTitle = null, ?KnowledgeBaseImages $images = null): ?array
    {
        $document = KnowledgeBaseDocument::parse($path, $markdown);
        if ($document === null) {
            return null;
        }

        $metadata = $document->metadata;
        [$heading, $html] = self::render($document->markdown);
        $inline = $images?->inline($path, $html);
        $fallbackTitle ??= Str::headline(pathinfo($path, PATHINFO_FILENAME));
        $body = self::plainText($html);
        $intro = preg_match('~^<p>(.*?)</p>~s', ltrim($html), $first)
            ? Str::squish(self::plainText($first[1]))
            : Str::before($body, "\n");

        return [
            'id' => self::documentId($sectionId, $path),
            'section_id' => $sectionId,
            'path' => $path,
            'title' => $metadata['title'] ?? ($heading !== '' ? $heading : $fallbackTitle),
            'author' => $metadata['author'] ?? null,
            'category' => $metadata['category'] ?? null,
            'tags' => json_encode($metadata['tags'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'publish_date' => $metadata['publish_date'],
            'published' => true,
            'featured_image_id' => $images?->capture($path, $metadata['featured_image'] ?? null),
            'inline_images' => $inline ? json_encode($inline, JSON_THROW_ON_ERROR) : null,
            'icon' => $metadata['icon'] ?? null,
            'intro' => $metadata['intro'] ?? Str::limit($intro, 180, '…', preserveWords: true),
            'body' => $body,
            'markdown' => $document->markdown,
        ];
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

    public function excerpt(string $query): string
    {
        $intro = $this->intro ?? Str::limit(Str::before($this->body, "\n"), 180, '…', preserveWords: true);

        if ($query !== '' && ! Str::contains($intro, $query, ignoreCase: true)) {
            return Str::excerpt(Str::squish($this->body), $query, ['omission' => '…']) ?? $intro;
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
        $links = $libraryUrl === null ? null : new KnowledgeBaseLinks($this, $libraryUrl);
        [, $html] = self::render($this->markdown, $links);
        if ($this->inline_images) {
            $html = KnowledgeBaseImages::embed($this->section_id, $this->inline_images, $html);
        }

        return new HtmlString($html);
    }

    /**
     * @return array{string, string}
     *
     * @throws CommonMarkException
     */
    private static function render(string $markdown, ?KnowledgeBaseLinks $links = null): array
    {
        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 100,
            'max_delimiters_per_line' => 1000,
        ]);
        if ($links) {
            $converter->getEnvironment()->addEventListener(DocumentParsedEvent::class, $links);
        }
        $html = (string) $converter->convert($markdown);

        // The page renders the document title separately from the article body.
        if (preg_match('~^\s*<h1>(.*?)</h1>~s', $html, $match)) {
            return [Str::squish(self::plainText($match[1])), substr($html, strlen($match[0]))];
        }

        return ['', $html];
    }

    private static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/\n+/u', "\n", trim($text));
    }
}
