<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Laravel\Scout\Searchable;

/**
 * @property string $id
 * @property int $section_id
 * @property string $path
 * @property string $title
 * @property string $body
 * @property string $markdown
 */
class KnowledgeBaseArticle extends Model
{
    use Searchable;

    protected $table = 'anslet_knowledge_base_articles';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['section_id' => 'integer'];
    }

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->select(['id', 'section_id', 'title', 'path', 'body']);
    }

    public function searchableUsing(): Engine
    {
        return app(EngineManager::class)->engine(config('anslet.knowledge_base.scout.driver'));
    }

    public function toSearchableArray(): array
    {
        return $this->only(['title', 'path', 'body']);
    }

    public function scoutMetadata(): array
    {
        // Index the section as a filter without including its ID in local text searches.
        return ['section_id' => $this->section_id] + $this->scoutMetadata;
    }

    public static function documentId(int $sectionId, string $path): string
    {
        // Keep long and case-sensitive paths distinct regardless of database collation.
        return hash('sha256', $sectionId.'/'.$path);
    }

    /** @return array{id: string, section_id: int, path: string, title: string, body: string, markdown: string} */
    public static function indexEntry(int $sectionId, string $path, string $markdown): array
    {
        [$heading, $html] = self::render($markdown);

        return [
            'id' => self::documentId($sectionId, $path),
            'section_id' => $sectionId,
            'path' => $path,
            'title' => $heading !== '' ? $heading : Str::headline(pathinfo($path, PATHINFO_FILENAME)),
            'body' => self::plainText($html),
            'markdown' => $markdown,
        ];
    }

    public function excerpt(string $query): string
    {
        $intro = Str::limit(Str::before($this->body, "\n"), 180, '…', preserveWords: true);

        if ($query !== '' && ! Str::contains($intro, $query, ignoreCase: true)) {
            return Str::excerpt(Str::squish($this->body), $query, ['omission' => '…']) ?? $intro;
        }

        return $intro;
    }

    public function encodedPath(): string
    {
        // A filename such as "api/{id}.md" must not introduce another route parameter.
        return implode('/', array_map('rawurlencode', explode('/', $this->path)));
    }

    public function formattedContent(): HtmlString
    {
        [, $html] = self::render($this->markdown);

        return new HtmlString($html);
    }

    /** @return array{string, string} */
    private static function render(string $markdown): array
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 100,
            'max_delimiters_per_line' => 1000,
        ]);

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
