<?php

namespace App\Support\Presentation;

use Illuminate\Support\Carbon;

/**
 * Financial number formatting. One rounding rule for the whole deck: full
 * rupiah, no cents, Indonesian separators, minus sign as U+2212.
 */
final class Money
{
    /**
     * "Rp 1.415.212.228" / "−Rp 50.339.959".
     */
    public static function rupiah(string|float|int|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }

        $decimal = is_float($amount) ? sprintf('%.14F', $amount) : (string) $amount;
        $negative = str_starts_with($decimal, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($decimal, '+-'), 2), 2, '');
        $rounded = bcadd($whole, $fraction !== '' && (int) $fraction[0] >= 5 ? '1' : '0', 0);
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $rounded);

        return (($negative && $rounded !== '0') ? '−' : '').'Rp '.$grouped;
    }

    /**
     * Signed change: "+Rp 12.000.000" / "−Rp 12.000.000".
     */
    public static function signed(string|float|null $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        $nominal = self::rupiah($amount);

        return (! str_starts_with($nominal, '−') && $nominal !== 'Rp 0' ? '+' : '').$nominal;
    }

    /**
     * Axis / headline abbreviation: "Rp 1,42 T", "Rp 986,4 M", "Rp 42,7 jt".
     */
    public static function compact(string|float|null $amount, bool $withPrefix = true): string
    {
        if ($amount === null) {
            return '—';
        }

        $value = (float) $amount;
        $abs = abs($value);
        $sign = $value < 0 ? '−' : '';

        foreach ([[1e12, ' T'], [1e9, ' M'], [1e6, ' jt'], [1e3, ' rb']] as [$unit, $suffix]) {
            if ($abs >= $unit) {
                $scaled = $abs / $unit;
                $decimals = $scaled >= 100 ? 0 : ($scaled >= 10 ? 1 : 2);
                // Never round a real fraction away: Rp 541,5 jt must not print
                // as Rp 542 jt, or the headline stops matching the detail.
                if ($decimals === 0 && abs($scaled - round($scaled)) >= 0.05) {
                    $decimals = 1;
                }

                return $sign.($withPrefix ? 'Rp ' : '').number_format($scaled, $decimals, ',', '.').$suffix;
            }
        }

        return $sign.($withPrefix ? 'Rp ' : '').number_format($abs, 0, ',', '.');
    }

    /**
     * Percentage of $part inside $whole, based on actual nominal values.
     */
    public static function share(string|float $part, string|float $whole, int $decimals = 1): ?string
    {
        if ((float) $whole == 0.0) {
            return null;
        }

        $ratio = (float) $part / (float) $whole * 100;

        return str_replace('-', '−', number_format($ratio, $decimals, ',', '.')).'%';
    }

    /**
     * Percentage change between two balances, null when the base is zero.
     */
    public static function change(string|float|null $from, string|float|null $to, int $decimals = 1): ?string
    {
        if ($from === null || $to === null || (float) $from == 0.0) {
            return null;
        }

        $base = is_float($from) ? sprintf('%.14F', $from) : $from;
        $end = is_float($to) ? sprintf('%.14F', $to) : $to;
        $ratio = (float) bcdiv(bcmul(bcsub($end, $base, 8), '100', 8), ltrim($base, '-'), 8);
        $text = str_replace('-', '−', number_format($ratio, $decimals, ',', '.'));

        return ($ratio > 0 ? '+' : '').$text.'%';
    }

    public static function decimal(string|float $amount, int $decimals = 2): string
    {
        $value = (float) $amount;

        return ($value < 0 ? '−' : '').number_format(abs($value), $decimals, ',', '.');
    }

    public static function date(?Carbon $date): string
    {
        return $date?->locale('id')->translatedFormat('d M Y') ?? '—';
    }

    public static function shortDate(?Carbon $date): string
    {
        return $date?->locale('id')->translatedFormat('d M') ?? '—';
    }

    public static function longDate(?Carbon $date): string
    {
        return $date?->locale('id')->translatedFormat('d F Y') ?? '—';
    }

    public static function monthYear(?Carbon $date): string
    {
        return $date?->locale('id')->translatedFormat('F Y') ?? '—';
    }
}
