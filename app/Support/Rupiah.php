<?php

namespace App\Support;

final class Rupiah
{
    public static function format(?string $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        [$whole, $cents] = explode('.', $amount, 2) + [1 => ''];
        $grouped = strrev(implode('.', str_split(strrev(ltrim($whole, '-')), 3)));
        $sign = str_starts_with($whole, '-') ? '−' : '';

        return 'Rp '.$sign.$grouped.','.str_pad($cents, 2, '0');
    }
}
