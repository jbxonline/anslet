<?php

namespace Anslet\Support;

use Composer\InstalledVersions;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

final class KnowledgeBaseIcon
{
    public static function svg(?string $name, bool $folder): HtmlString
    {
        $directory = InstalledVersions::isInstalled('fortawesome/font-awesome')
            ? InstalledVersions::getInstallPath('fortawesome/font-awesome')
            : base_path('vendor/fortawesome/font-awesome');

        $name = Str::chopStart($name ?? '', 'fa-');
        $name = $name === 'course' ? 'graduation-cap' : $name;
        $fallback = $folder ? 'folder' : 'file-text';
        if (! preg_match('/^[a-z0-9-]{1,100}$/D', $name)) {
            $name = $fallback;
        }

        // Only the SVGs shipped with Font Awesome are trusted as inline markup.
        foreach ([$name, $fallback] as $icon) {
            foreach (['solid', 'regular', 'brands'] as $style) {
                $file = "$directory/svgs/$style/$icon.svg";
                if (is_file($file)) {
                    $svg = str_replace('<svg ', '<svg aria-hidden="true" data-icon="'.$icon.'" ', file_get_contents($file));

                    return new HtmlString($svg);
                }
            }
        }

        return new HtmlString('');
    }
}
