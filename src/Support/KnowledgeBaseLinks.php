<?php

namespace Anslet\Support;

use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use GuzzleHttp\Psr7\UriResolver;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;

final readonly class KnowledgeBaseLinks
{
    public function __construct(private KnowledgeBaseArticle $article, private ?string $libraryUrl) {}

    public static function folderUrl(string $libraryUrl, string $path): string
    {
        return $path === '' ? $libraryUrl : $libraryUrl.'/browse/'.self::encode($path);
    }

    public static function encode(string $path): string
    {
        // Encode each component separately so names such as "{id}" stay literal.
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    public function __invoke(DocumentParsedEvent $event): void
    {
        // Resolve relative Markdown links against the source directory, even on an overview page.
        $links = [];
        $sectionId = $this->article->section_id;
        foreach ($event->getDocument()->iterator() as $link) {
            if ($link instanceof Image) {
                [$url, $width] = KnowledgeBaseImages::source($link);
                if ($width !== null) {
                    $link->data->set('attributes/width', (string) $width);
                }
                if (preg_match(KnowledgeBaseImages::UPLOAD, $url, $matches)) {
                    $base ??= $this->libraryUrl ?? route('anslet.sections.show', Section::query()->findOrFail($sectionId));
                    $url = $base.'/articles/images/'.$matches[1];
                }
                $link->setUrl($url);
            }
            if ($this->libraryUrl === null || ! $link instanceof Link || ! preg_match('~^(?!/|[a-z][a-z0-9+.-]*:)([^?#]+)(.*)$~i', $link->getUrl(), $parts)) {
                continue;
            }

            $path = UriResolver::removeDotSegments($this->article->folderPath().'/'.rawurldecode($parts[1]));
            $path = ltrim($path, '/');
            if (preg_match('~\.(md|markdown)$~i', $path)) {
                $links[KnowledgeBaseArticle::documentId($sectionId, $path)][] = [$link, $parts[2]];
            } elseif ($path === '' || str_ends_with($path, '/')) {
                $link->setUrl(self::folderUrl($this->libraryUrl, rtrim($path, '/')).$parts[2]);
            }
        }

        if ($links === []) {
            return;
        }

        $targets = KnowledgeBaseArticle::published()->where('section_id', $sectionId)
            ->whereKey(array_keys($links))->get(['id', 'path', 'slug']);
        /** @var KnowledgeBaseArticle $target */
        foreach ($targets as $target) {
            foreach ($links[$target->id] as [$link, $suffix]) {
                $link->setUrl($target->url($this->libraryUrl).$suffix);
            }
        }
    }
}
