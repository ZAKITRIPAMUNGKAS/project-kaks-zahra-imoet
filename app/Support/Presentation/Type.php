<?php

namespace App\Support\Presentation;

/**
 * Centralised typography configuration: one family, one hierarchy, no more than
 * two weights per slide (regular 400 / bold 700) plus an optional tracking change.
 */
final class Type
{
    /** Preferred face available on most corporate tenants; falls back automatically. */
    public const FAMILY = 'Arial';

    public const TABLE_NUMERALS = 'Arial';

    public const DISPLAY = 44.0;

    public const COVER = 44.0;

    public const DISPLAY_LEAD = 26.0;

    public const HERO = 44.0;

    public const TITLE = 30.0;

    public const SECTION = 30.0;

    public const KPI = 22.0;

    public const SUBTITLE = 15.0;

    public const BODY = 13.0;

    public const CONTEXT = 13.0;

    public const LABEL = 11.0;

    public const SMALL = 11.0;

    public const TABLE = 13.0;

    public const FOOTNOTE = 10.0;

    /** Labels retain normal sentence spacing. */
    public const EYEBROW = 11.0;

    public const EYEBROW_TRACK = 0;

    /**
     * Style preset used by text boxes.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function style(float $size, string $color = Palette::INK, bool $bold = false, array $overrides = []): array
    {
        return $overrides + [
            'size' => $size,
            'color' => $color,
            'bold' => $bold,
            'font' => self::FAMILY,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function eyebrow(string $color = Palette::TEAL, array $overrides = []): array
    {
        return self::style(self::EYEBROW, $color, true, $overrides + [
            'tracking' => self::EYEBROW_TRACK,
        ]);
    }
}
