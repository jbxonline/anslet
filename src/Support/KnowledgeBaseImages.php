<?php

namespace Anslet\Support;

use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseFolder;
use Anslet\Models\KnowledgeBaseImage;
use GuzzleHttp\Psr7\UriResolver;

final class KnowledgeBaseImages
{
    private array $stored = [];

    public function __construct(
        private readonly int $sectionId,
        private readonly string $directory,
        private readonly string $root,
    ) {}

    public function capture(string $source, ?string $reference): ?string
    {
        if (! $reference || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $reference)) {
            return null;
        }

        $path = rawurldecode(strtok($reference, '?#') ?: '');
        if (str_starts_with($path, $this->root.'/')) {
            $path = substr($path, strlen($this->root) + 1);
        } elseif (! str_starts_with($path, 'img/')) {
            $parent = KnowledgeBaseFolder::parentPath($source);
            $path = UriResolver::removeDotSegments(($parent === '' ? '' : $parent.'/').$path);
        }

        if (! str_starts_with($path, 'img/') || str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }
        if (isset($this->stored[$path])) {
            return $this->stored[$path];
        }

        // Only real files below this section's img directory may be embedded.
        $file = $this->directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (realpath($file) !== $file || ! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => null,
        };
        if (! $mime || mime_content_type($file) !== $mime) {
            return null;
        }

        $id = KnowledgeBaseArticle::documentId($this->sectionId, $path);
        KnowledgeBaseImage::query()->insert([
            'id' => $id,
            'section_id' => $this->sectionId,
            'path' => $path,
            'data_uri' => 'data:'.$mime.';base64,'.base64_encode(file_get_contents($file)),
        ]);

        return $this->stored[$path] = $id;
    }

    public function inline(string $source, string $html): array
    {
        // CommonMark has already stripped raw HTML and resolved Markdown reference links.
        preg_match_all('~<img src="([^"]+)"~', $html, $matches);
        $images = [];
        foreach (array_unique($matches[1]) as $url) {
            $reference = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Leave public URLs alone. Only section images belong in the snapshot.
            if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $reference)
                || (str_starts_with($reference, '/') && ! str_starts_with(rawurldecode($reference), $this->root.'/'))) {
                continue;
            }

            $images[$url] = $this->capture($source, $reference);
        }

        return $images;
    }

    public static function embed(int $sectionId, array $images, string $html): string
    {
        $data = KnowledgeBaseImage::query()->where('section_id', $sectionId)
            ->whereKey(array_filter(array_values($images)))->pluck('data_uri', 'id');

        $replace = [];
        foreach ($images as $url => $id) {
            // Substitute only image sources. A data URI must never become an anchor or raw SVG.
            $replace['<img src="'.$url.'"'] = isset($data[$id]) ? '<img src="'.$data[$id].'"' : '<img';
        }

        return strtr($html, $replace);
    }
}
