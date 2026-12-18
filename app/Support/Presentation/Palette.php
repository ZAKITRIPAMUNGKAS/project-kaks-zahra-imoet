<?php

namespace App\Support\Presentation;

/**
 * Design tokens for the SERAP PowerPoint report.
 *
 * Every slide colour comes from here. Target distribution across the deck:
 * 65% white/off-white, 20% teal/deep teal, 10% soft teal, 5% orange accent.
 */
final class Palette
{
    public const WHITE = 'FFFFFF';

    public const OFF_WHITE = 'F7F9FA';

    public const DEEP_TEAL = '003D45';

    public const TEAL = '007E87';

    public const TEAL_INK = '005A63';

    public const ORANGE = 'F58220';

    public const ICE_TEAL = 'DDEEF0';

    public const SOFT_TEAL = 'B9DCE0';

    public const INK = '17262D';

    public const MUTED = '65767E';

    public const BORDER = 'E0E7E9';

    public const NEGATIVE = 'C62828';

    /** Negative amount on the deep-teal panel (contrast ≥ 4.5:1 against DEEP_TEAL). */
    public const NEGATIVE_ON_DARK = 'FF9E94';

    public const POSITIVE = '0F6B4F';

    /**
     * Category accent. BK carries the orange accent role, BT the corporate teal,
     * BL the soft teal — mirroring the dashboard but never tinting more than one
     * category per slide.
     */
    public const CATEGORY = [
        'BK' => self::ORANGE,
        'BT' => self::TEAL,
        'BL' => '4A9BA6',
    ];

    /**
     * Neutral bar colour used for every non-dominant group.
     */
    public const BAR_NEUTRAL = self::SOFT_TEAL;

    public static function category(string $category): string
    {
        return self::CATEGORY[$category] ?? self::TEAL;
    }

    /**
     * Colour used for a trend line / series of a category.
     */
    public static function series(string $category): string
    {
        return self::category($category);
    }

    /**
     * Signed amount colour: only genuinely negative balances turn red.
     */
    public static function sign(string $amount): string
    {
        $negative = str_starts_with(ltrim($amount), '-') || bccomp($amount, '0', 2) < 0;

        return $negative ? self::NEGATIVE : self::INK;
    }
}
