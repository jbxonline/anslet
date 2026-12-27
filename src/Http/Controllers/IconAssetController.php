<?php

namespace Anslet\Http\Controllers;

use Anslet\Support\FontAwesome;
use Composer\InstalledVersions;
use Illuminate\Http\JsonResponse;
use JsonException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class IconAssetController
{
    public static function url(string $asset): string
    {
        return route('anslet.icons', ['asset' => $asset, 'v' => InstalledVersions::getVersion('fortawesome/font-awesome')]);
    }

    /** @throws JsonException */
    public function __invoke(string $asset): BinaryFileResponse|JsonResponse
    {
        $directory = FontAwesome::directory();
        $response = match ($asset) {
            'solid.woff2' => response()->file($directory.'/webfonts/fa-solid-900.woff2', ['Content-Type' => 'font/woff2']),
            'brands.woff2' => response()->file($directory.'/webfonts/fa-brands-400.woff2', ['Content-Type' => 'font/woff2']),
            'catalog.json' => response()->json($this->catalog(), options: JSON_UNESCAPED_UNICODE),
        };

        return $response->setPrivate()->setMaxAge(86400);
    }

    /** @throws JsonException */
    private function catalog(): array
    {
        $metadata = json_decode(file_get_contents(FontAwesome::directory().'/metadata/icons.json'), true, flags: JSON_THROW_ON_ERROR);
        $icons = [];
        foreach ($metadata as $name => $icon) {
            // Match the SVG renderer's preference for solid over duplicate styles.
            $icons[] = [
                'name' => (string) $name,
                'label' => $icon['label'],
                'aliases' => $icon['aliases']['names'] ?? [],
                'keywords' => implode(' ', $icon['search']['terms']),
                'brand' => ! in_array('solid', $icon['free'], true),
                'glyph' => mb_chr(hexdec($icon['unicode'])),
            ];
        }

        return $icons;
    }
}
