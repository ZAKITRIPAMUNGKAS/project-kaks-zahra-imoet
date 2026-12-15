<?php

namespace App\Support\Presentation;

/**
 * Text measurement and fitting.
 *
 * Titles, KPI labels and table columns are sized against real glyph advances so
 * an export never silently overflows: text shrinks to its minimum readable size
 * and wraps on word boundaries before it is allowed to clip.
 */
final class Measure
{
    /**
     * Largest size (<= $size) at which the text still fits $maxWidth inches.
     */
    public static function fit(string $text, float $maxWidth, float $size, float $min = 0.7, bool $bold = false): float
    {
        if ($maxWidth <= 0) {
            return $min;
        }

        // Renderers add a little side bearing and PowerPoint rounds text boxes,
        // so fitting exactly to the box makes the line wrap. Keep 4% slack.
        $target = $maxWidth * 0.96;
        $width = FontMetrics::layoutWidth($text, $size, $bold);
        if ($width <= $target) {
            return $size;
        }

        $scaled = $size * $target / $width;

        return max($size * $min, min($size, $scaled));
    }

    /**
     * Height in inches of one line of text at a size and spacing factor.
     */
    public static function lineHeight(float $size, float $lineSpacing = 1.2): float
    {
        return $size * $lineSpacing / 72;
    }

    /**
     * Greedy word wrap for a measured width.
     *
     * @return list<string>
     */
    public static function wrap(string $text, float $maxWidth, float $size, bool $bold = false): array
    {
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($current !== '' && FontMetrics::layoutWidth($candidate, $size, $bold) > $maxWidth) {
                $lines[] = $current;
                $current = '';
            }

            if (FontMetrics::layoutWidth($word, $size, $bold) <= $maxWidth) {
                $current .= ($current === '' ? '' : ' ').$word;

                continue;
            }

            foreach (mb_str_split($word) as $character) {
                if ($current !== '' && FontMetrics::layoutWidth($current.$character, $size, $bold) > $maxWidth) {
                    $lines[] = $current;
                    $current = '';
                }
                $current .= $character;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }

    /**
     * Truncate with an ellipsis when the text cannot fit its line.
     */
    public static function clip(string $text, float $maxWidth, float $size, bool $bold = false): string
    {
        if (FontMetrics::width($text, $size, $bold) <= $maxWidth) {
            return $text;
        }

        $chars = mb_str_split($text);
        while ($chars !== []) {
            array_pop($chars);
            $candidate = rtrim(implode('', $chars)).'…';
            if (FontMetrics::width($candidate, $size, $bold) <= $maxWidth) {
                return $candidate;
            }
        }

        return '…';
    }

    /**
     * Height of a paragraph block at a given size and line spacing factor.
     */
    public static function blockHeight(string $text, float $maxWidth, float $size, float $lineSpacing = 1.15, bool $bold = false): float
    {
        $lines = count(self::wrap($text, $maxWidth, $size, $bold));

        return $lines * $size * $lineSpacing / 72;
    }

    /**
     * Largest size from a descending list of candidates that fits the width.
     */
    public static function pick(string $text, float $maxWidth, array $candidates, bool $bold = false): float
    {
        foreach ($candidates as $size) {
            if (FontMetrics::width($text, $size, $bold) <= $maxWidth) {
                return $size;
            }
        }

        return (float) end($candidates);
    }
}
