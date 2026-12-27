<?php

namespace Anslet\Support;

use Composer\InstalledVersions;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

final class FontAwesome
{
    public const array COLORS = [
        'Indigo' => '#6154ce', 'Pink' => '#ce4076', 'Blue' => '#2668cd',
        'Teal' => '#087f8c', 'Orange' => '#cf661b', 'Green' => '#0b9067',
    ];

    private const string COLOR = '/\A#[0-9a-fA-F]{6}\z/';

    public static function directory(): string
    {
        return InstalledVersions::getInstallPath('fortawesome/font-awesome');
    }

    public static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::COLOR, $value) ? $value : null;
    }

    private static function file(string $name): ?string
    {
        $name = Str::chopStart($name, 'fa-');
        $name = $name === 'course' ? 'graduation-cap' : $name;
        if (! preg_match('/\A[a-z0-9-]{1,100}\z/', $name)) {
            return null;
        }

        foreach (['solid', 'regular', 'brands'] as $style) {
            $file = self::directory()."/svgs/$style/$name.svg";
            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    public static function svg(?string $name, string $fallback, ?string $color = null): HtmlString
    {
        // Only inline files from the installed package, including its legacy aliases.
        $file = self::file($name ?? '') ?? self::file($fallback);
        if (! $file) {
            return new HtmlString('');
        }

        $attributes = 'aria-hidden="true" data-icon="'.basename($file, '.svg').'"';
        if (self::color($color)) {
            $attributes .= ' class="colored-icon" style="--icon-color: '.$color.'"';
        }

        return new HtmlString(str_replace('<svg ', '<svg '.$attributes.' ', file_get_contents($file)));
    }
}
