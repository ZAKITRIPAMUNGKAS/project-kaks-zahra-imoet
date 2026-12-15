<?php

namespace App\Support\Presentation;

use Illuminate\Support\Carbon;

/** Composes the editable, 16:9 SERAP V8 report. */
final class Composer
{
    private const ASSETS = __DIR__.'/../../../resources/pptx/';

    private const W = 13.333;

    private const H = 7.5;

    private const MARGIN = 0.60;

    private const GUTTER = 0.20;

    private Deck $deck;

    private int $page = 0;

    private string $period;

    private Carbon $from;

    private Carbon $to;

    /** @param array<string, CategoryReport> $reports */
    public function build(Deck $deck, array $reports, Carbon $from, Carbon $to, string $author, Carbon $generatedAt): void
    {
        $this->deck = $deck;
        $this->page = 0;
        $this->from = $from->copy()->startOfDay();
        $this->to = $to->copy()->startOfDay();
        $this->period = ($from->year === $to->year ? Money::shortDate($from) : Money::date($from)).' – '.Money::date($to);

        $this->cover();
        $this->summary($reports);

        foreach ($reports as $report) {
            if ($report->hasData) {
                $this->trend($report);
                $this->history($report);
                if ($report->hasGroups()) {
                    $this->groups($report);
                }
            }
        }

        $this->closing($author, $generatedAt);
    }

    private function cover(): void
    {
        $this->newSlide();
        $photoX = 4.14;
        $this->photo('tower-skyline.jpg', $photoX, 0.22, self::W - $photoX - 0.22, 7.06, 1.78, 3.66, 0.27, 0.0);
        $this->deck->picture(self::MARGIN, 0.60, 1.72, 1.72 * 284 / 1151, self::ASSETS.'serap-logo.png');
        $this->deck->rect(2.56, 0.59, 0.013, 0.42, Palette::BORDER);
        $this->copy(2.73, 0.60, 2.95, 'Sistem Evaluasi Realisasi Anggaran', 11, Palette::MUTED);

        $this->deck->rect(10.64, 0.54, 2.09, 0.71, Palette::DEEP_TEAL, ['radius' => 0.13]);
        $this->deck->picture(10.94, 0.61, 1.50, 1.50 * 816 / 2160, self::ASSETS.'bni-logo-dark.png');

        $this->copy(self::MARGIN, 1.47, 4.80, 'Laporan manajemen  /  SSE', 14, Palette::TEAL_INK, true);
        $headlineWidth = 5.20;
        $headlineSize = min(
            Measure::fit('LAPORAN SALDO', $headlineWidth, Type::COVER, 0.0, true),
            Measure::fit('ANGGARAN SSE', $headlineWidth, Type::COVER, 0.0, true),
        );
        $headlineStyle = Type::style($headlineSize, Palette::DEEP_TEAL, true, ['wrap' => false]);
        $this->deck->text(self::MARGIN, 1.91, $headlineWidth, 0.80, 'LAPORAN SALDO', $headlineStyle);
        $this->deck->text(self::MARGIN, 2.68, $headlineWidth, 0.80, [
            [['ANGGARAN ', []], ['SSE', ['color' => Palette::ORANGE]]],
        ], $headlineStyle);

        $this->copy(self::MARGIN, 3.65, 3.48, 'Ringkasan saldo anggaran untuk pelaporan internal BNI.', Type::SUBTITLE, Palette::MUTED);
        $this->deck->rect(self::MARGIN, 5.00, 3.26, 1.07, Palette::ICE_TEAL, ['radius' => 0.13]);
        $this->deck->rect(self::MARGIN + 0.15, 5.19, 0.045, 0.69, Palette::ORANGE);
        $this->copy(self::MARGIN + 0.30, 5.16, 2.80, 'Periode laporan', 12, Palette::TEAL_INK, true);
        $this->value(self::MARGIN + 0.30, 5.48, 2.80, $this->period, 16, Palette::DEEP_TEAL);
        $this->copy(self::MARGIN, 6.93, 3.40, 'SERAP  /  Dokumen internal', Type::FOOTNOTE, Palette::MUTED);
    }

    /** @param array<string, CategoryReport> $reports */
    private function summary(array $reports): void
    {
        $this->section('Posisi saldo anggaran SSE', 'Ringkasan eksekutif', $this->period);
        $left = self::MARGIN;
        $panelW = $this->span(8);
        $right = $this->column(8);
        $rightW = $this->span(4);
        $data = array_filter($reports, static fn (CategoryReport $report): bool => $report->hasData);
        $total = '0.00';
        $nonNegative = true;
        foreach ($data as $report) {
            $balance = (string) $report->latest->total_balance;
            $total = bcadd($total, $balance, 2);
            $nonNegative = $nonNegative && bccomp($balance, '0', 2) >= 0;
        }

        $this->deck->rect($left, 1.88, $panelW, 2.16, Palette::DEEP_TEAL, ['radius' => 0.17]);
        $this->copy($left + 0.27, 2.13, $panelW - 0.54, 'Total saldo tersedia', Type::SUBTITLE, Palette::ICE_TEAL, true);
        $this->value($left + 0.26, 2.49, $panelW - 0.52, $data === [] ? '—' : Money::rupiah($total), 48, Palette::WHITE);
        $this->copy($left + 0.27, 3.49, $panelW - 0.54, $data === []
            ? 'Belum ada saldo terbit pada rentang ini.'
            : 'Saldo terbaru dari setiap kategori yang memiliki data.', Type::BODY, Palette::ICE_TEAL);

        $this->photo('bni-tower.jpg', $right, 0.52, $rightW, 4.92, 0.38, 1.30, 0.20, 0.75);

        $this->copy($left, 4.28, $panelW, 'Komposisi saldo per kategori', Type::SUBTITLE, Palette::DEEP_TEAL, true);
        $offset = $left;
        if ($nonNegative && bccomp($total, '0', 2) > 0) {
            foreach ($data as $category => $report) {
                $width = (float) bcdiv((string) $report->latest->total_balance, $total, 10) * $panelW;
                if ($width > 0) {
                    $this->deck->rect($offset, 4.69, $width, 0.15, Palette::category($category));
                    $offset += $width;
                }
            }
        } elseif ($data !== []) {
            $this->copy($left, 4.66, $panelW, 'Porsi ditampilkan untuk komposisi dengan saldo nonnegatif dan total positif.', 11, Palette::MUTED);
        }

        $n = count($data);
        if ($n > 0) {
            $width = ($panelW - ($n - 1) * self::GUTTER) / $n;
            $x = $left;
            foreach ($data as $category => $report) {
                $balance = (string) $report->latest->total_balance;
                $share = $nonNegative && bccomp($total, '0', 2) > 0 ? Money::share($balance, $total) : null;
                $this->deck->rect($x, 5.13, 0.10, 0.10, Palette::category($category));
                $this->copy($x + 0.18, 5.04, $width - 0.18, $category.($share === null ? '' : '  ·  '.$share), 14, Palette::TEAL_INK, true);
                $this->value($x, 5.35, $width, Money::rupiah($balance), 22, Palette::INK);
                $this->copy($x, 5.79, $width, 'Per '.Money::date($report->lastDate), 12, Palette::MUTED);
                $x += $width + self::GUTTER;
            }
        }

        $empty = array_diff_key($reports, $data);
        $unallocated = array_filter($data, static fn (CategoryReport $report): bool => $report->allocation === null);
        if ($empty !== [] || $unallocated !== []) {
            $this->deck->rect($left, 6.11, $this->span(12), 0.013, Palette::BORDER);
        }
        if ($empty !== []) {
            $this->copy($left, 6.28, $this->span(6), 'Kategori '.implode(', ', array_keys($empty)), 12, Palette::TEAL_INK, true);
            $this->copy($left, 6.52, $this->span(6), 'Belum ada saldo terbit pada rentang ini.', 14, Palette::MUTED);
        }
        if ($unallocated !== []) {
            $notesX = $empty === [] ? $left : $this->column(6);
            $this->copy($notesX, 6.28, $this->span(6), 'Alokasi '.implode(', ', array_keys($unallocated)), 12, Palette::TEAL_INK, true);
            $this->copy($notesX, 6.52, $this->span(6), 'Alokasi belum tersedia pada snapshot terbaru.', 14, Palette::MUTED);
        }
        $this->footer();
    }

    private function trend(CategoryReport $report): void
    {
        $category = $report->category;
        $this->section('Tren saldo '.$category, 'Perubahan saldo selama periode laporan', $this->dateSpan($report));
        $left = self::MARGIN;
        $leftW = $this->span(4);
        $chartX = $this->column(4);
        $chartW = $this->span(8);
        $accent = Palette::category($category);
        $this->deck->rect($left, 2.04, $leftW, 2.30, Palette::DEEP_TEAL, ['radius' => 0.16]);
        $this->deck->rect($left + 0.23, 2.30, 0.28, 0.05, $accent);
        $this->copy($left + 0.23, 2.51, $leftW - 0.46, 'Saldo terbaru', Type::SUBTITLE, Palette::ICE_TEAL, true);
        $this->hero($left + 0.22, 2.87, $leftW - 0.44, (string) $report->latest->total_balance);
        $this->copy($left + 0.23, 3.92, $leftW - 0.46, 'Per '.Money::date($report->lastDate), 14, Palette::ICE_TEAL);

        // One balance date has no change yet, but the slide keeps the V8 layout: the chart
        // panel plots that single point on the report period's date axis.
        $single = $report->change === null;

        $this->copy($left, 4.67, $leftW, 'Perubahan sepanjang periode', Type::BODY, Palette::MUTED);
        if ($single) {
            $this->value($left, 4.96, $leftW, '—', 24, Palette::DEEP_TEAL);
            $this->copy($left, 5.44, $leftW, 'Belum ada tanggal pembanding.', 14, Palette::MUTED);
        } else {
            $delta = Money::signed($report->change);
            $this->value($left, 4.96, $leftW, $delta, 24, Palette::DEEP_TEAL);
            $percent = $report->changePercent();
            $this->copy($left, 5.44, $leftW, $percent === null ? 'Persentase tidak tersedia karena saldo awal Rp 0.' : $percent.' dari saldo awal', 14, Palette::MUTED);
        }

        $this->deck->rect($chartX, 2.04, $chartW, 4.63, Palette::OFF_WHITE, ['radius' => 0.15]);
        [$min, $max, $step, $unit, $format] = $this->trendScale($report);
        $this->copy($chartX + 0.27, 2.28, $chartW - 0.54, 'Saldo tersedia'.($unit === '' ? ' (Rp)' : ' (Rp '.$unit.')'), Type::BODY, Palette::DEEP_TEAL, true);
        if ($min > 0 || $max < 0) {
            $this->copy($chartX + 0.27, 2.30, $chartW - 0.54, 'Sumbu saldo tidak mencakup nol', 11, Palette::MUTED, false, 'r');
        }
        $axisFrom = $single ? $this->from->copy()->min($report->firstDate) : $report->firstDate;
        $axisTo = $single ? $this->to->copy()->max($report->lastDate) : $report->lastDate;
        $this->deck->trendChart($report->trendPoints(), ['x' => $chartX + 0.18, 'y' => 2.63, 'w' => $chartW - 0.36, 'h' => 3.28], [
            'color' => $accent, 'weight' => 3.5, 'min' => $min, 'max' => $max, 'step' => $step,
            'numberFormat' => $format, 'unit' => max(1, (int) ceil($axisFrom->diffInDays($axisTo) / 5)),
            'emphasisLast' => true,
            ...($single ? ['from' => $axisFrom, 'to' => $axisTo] : []),
        ]);

        $largest = $report->largestStep;
        if ($single) {
            $this->deck->rect($chartX + 0.27, 6.03, 0.055, 0.37, $accent);
            $this->copy($chartX + 0.43, 6.06, $chartW - 0.69, 'Tren terbentuk setelah snapshot berikutnya', 13, Palette::INK, true);
        } elseif ($largest !== null) {
            $this->deck->rect($chartX + 0.27, 6.03, 0.055, 0.37, $accent);
            $this->copy($chartX + 0.43, 6.06, $chartW - 0.69, 'Perubahan terbesar  ·  '.Money::signed($largest['amount']).'  ·  '.Money::shortDate($largest['previous']).' – '.Money::shortDate($largest['date']), 13, Palette::INK, true);
        }
        $this->footer();
    }

    private function history(CategoryReport $report): void
    {
        $pageSize = 10;
        $pages = $report->entries->reverse()->values()->chunk($pageSize);
        $width = $this->span(12);
        $columns = array_map(static fn (float $share): float => $share * $width, [0.18, 0.17, 0.10, 0.23, 0.20, 0.12]);

        foreach ($pages as $page => $entries) {
            $subtitle = $this->dateSpan($report).($pages->count() > 1 ? '  /  Bagian '.($page + 1).' dari '.$pages->count() : '');
            $this->section('Riwayat saldo '.$report->category, 'Saldo per tanggal efektif', $subtitle);
            $rows = [['Tanggal efektif', 'Periode', 'Versi', 'Saldo tersedia', 'Perubahan', '%']];
            $fills = $bold = $borders = [];
            foreach ($entries as $entry) {
                $previous = $entry['change'] === null ? null : bcsub($entry['balance'], $entry['change'], 2);
                $rows[] = [
                    Money::date($entry['date']), Money::monthYear(Carbon::parse($entry['snapshot']->period.'-01')),
                    'v'.$entry['snapshot']->version_number, Money::rupiah($entry['balance']),
                    Money::signed($entry['change']), Money::change($previous, $entry['balance']) ?? '—',
                ];
                $row = count($rows) - 1;
                if ($page === 0 && $row === 1) {
                    $fills[$row] = Palette::ICE_TEAL;
                    $bold[$row] = array_fill(0, count($columns), true);
                }
                $borders[$row] = ['color' => Palette::BORDER, 'w' => 0.65];
            }
            $rowHeight = min(0.77, 4.30 / (count($rows) - 1));
            $this->deck->table(self::MARGIN, 2.01, $columns, $rows, [
                'headerColor' => Palette::DEEP_TEAL, 'headerSize' => 12, 'size' => 13,
                'rowHeight' => $rowHeight, 'sizes' => [0 => 0.43], 'align' => ['l', 'l', 'l', 'r', 'r', 'r'],
                'fills' => $fills, 'bold' => $bold, 'bottoms' => $borders, 'fit' => true, 'numeric' => [3, 4, 5],
            ]);
            $this->footer();
        }
    }

    private function groups(CategoryReport $report): void
    {
        $difference = $report->groupsDifference;
        $reconcile = bccomp($difference, '0', 2) !== 0;
        $width = $this->span($reconcile ? 8 : 12);
        $labelW = $width * ($reconcile ? 0.40 : 0.34);
        $barW = $width * ($reconcile ? 0.24 : 0.37);
        $nominalW = $width * ($reconcile ? 0.25 : 0.19);
        $shareW = $width - $labelW - $barW - $nominalW;
        $left = self::MARGIN;
        $pages = [];
        $height = 0;
        $page = 0;
        foreach ($report->groups as $rank => $group) {
            $lines = Measure::wrap($group['name'], $labelW - 0.46, 13, true);
            $rowH = max(0.43, count($lines) * Measure::lineHeight(13, 1.24) + 0.14);
            if ($height + $rowH > ($reconcile ? 3.62 : 4.13) && $height > 0) {
                $page++;
                $height = 0;
            }
            $pages[$page][] = [$rank, $group, $lines, $rowH];
            $height += $rowH;
        }

        $leaders = $report->leadingGroups();
        $leader = $leaders->first();
        $leaderCopy = match ($leaders->count()) {
            1 => 'Grup terbesar menurut saldo',
            2 => 'Dua grup dengan kontribusi setara.',
            default => $leaders->count().' grup dengan kontribusi setara.',
        };

        $total = (float) $report->latest->total_balance;
        $shareBasis = $total > 0;
        $values = $report->groups->pluck('balance')->map(static fn ($value): float => (float) $value);
        $max = max((float) $values->max(), 0.0);
        $min = min((float) $values->min(), 0.0);
        $range = max(1e-12, $max - $min);
        $barX = $left + $labelW + 0.09;
        $plotW = $barW - 0.18;
        $zero = $barX + (-$min / $range) * $plotW;
        $title = ($reconcile ? 'Rekonsiliasi saldo anggaran ' : 'Komposisi grup ').$report->category;

        foreach ($pages as $index => $rows) {
            $context = 'Saldo per '.Money::date($report->lastDate).(count($pages) > 1 ? '  /  Bagian '.($index + 1).' dari '.count($pages) : '');
            $this->section($title, 'Rincian saldo menurut grup', $context);
            $this->copy($left, 1.88, $width, $leaderCopy, Type::BODY, Palette::TEAL_INK, true);
            $headerY = 2.23;
            $this->copy($left, $headerY, $labelW, 'Grup anggaran', 12, Palette::MUTED, true);
            $chartLabel = $shareBasis ? 'Skala porsi' : 'Skala nominal';
            $this->copy($barX, $headerY, $plotW + 0.10, $chartLabel, 12, Palette::MUTED, true);
            $this->copy($left + $labelW + $barW, $headerY, $nominalW, 'Saldo tersedia', 12, Palette::MUTED, true, 'r');
            $this->copy($left + $labelW + $barW + $nominalW, $headerY, $shareW, '% total', 12, Palette::MUTED, true, 'r');
            $y = 2.51;
            $this->deck->rect($left, $y, $width, 0.017, Palette::DEEP_TEAL);
            foreach ($rows as [$rank, $group, $lines, $rowH]) {
                $top = $y + ($rowH - count($lines) * Measure::lineHeight(13, 1.24)) / 2;
                $isLeader = $rank < $leaders->count();
                $balance = (float) $group['balance'];
                $rankLabel = $isLeader && $leaders->count() > 1 ? '=1' : str_pad((string) ($rank + 1), 2, '0', STR_PAD_LEFT);
                $this->copy($left + 0.01, $top + 0.01, 0.31, $rankLabel, 11, Palette::MUTED, true);
                $this->deck->text($left + 0.33, $top, $labelW - 0.40, $rowH, $lines,
                    Type::style(13, Palette::INK, $isLeader, ['linePoints' => 13 * 1.24, 'wrap' => false]));

                if ($min < 0) {
                    $this->deck->rect($zero - 0.006, $y, 0.012, $rowH, Palette::BORDER);
                }
                $barLength = abs($balance) / $range * $plotW;
                if ($barLength > 0) {
                    $this->deck->rect($balance < 0 ? $zero - $barLength : $zero, $y + ($rowH - 0.145) / 2, $barLength, 0.145,
                        $balance < 0 ? Palette::NEGATIVE : ($isLeader ? Palette::ORANGE : Palette::TEAL));
                }

                $nominal = Money::rupiah($group['balance']);
                $this->value($left + $labelW + $barW, $y + ($rowH - 0.23) / 2, $nominalW, $nominal, 13, Palette::INK, 'r');
                $this->copy($left + $labelW + $barW + $nominalW, $y + ($rowH - 0.23) / 2, $shareW, $group['share'] ?? '—', 12, Palette::MUTED, false, 'r');
                $y += $rowH;
                $this->deck->rect($left, $y, $width, 0.009, Palette::BORDER);
            }
            if ($reconcile) {
                $this->reconciliation($report, $leader);
                $share = bccomp((string) $report->latest->total_balance, '0', 2) > 0
                    ? Money::share(ltrim($difference, '-'), (string) $report->latest->total_balance)
                    : null;
                $message = str_starts_with($difference, '-') ? 'Rincian grup di bawah total kategori.' : 'Rincian grup melebihi total kategori.';
                if ($share !== null) {
                    $message .= ' Besar selisih '.$share.' dari total kategori.';
                }
                $this->copy($left, $y + 0.18, $width, $message, 13, Palette::TEAL_INK);
            } else {
                $this->copy($left, min(6.82, $y + 0.15), $width, 'Porsi dihitung terhadap saldo kategori. Rincian grup sesuai dengan total saldo.', 11, Palette::MUTED);
            }
            $this->footer();
        }
    }

    /** @param array{name: string, balance: string, share: ?string} $leader */
    private function reconciliation(CategoryReport $report, array $leader): void
    {
        $x = $this->column(8);
        $w = $this->span(4);
        $inner = $x + 0.22;
        $innerW = $w - 0.44;
        $difference = $report->groupsDifference;
        $delta = bccomp(ltrim($difference, '-'), '1', 2) < 0
            ? (str_starts_with($difference, '-') ? '−Rp ' : '+Rp ').Money::decimal(ltrim($difference, '-'))
            : Money::signed($difference);

        $this->deck->rect($x, 1.88, $w, 4.87, Palette::ICE_TEAL, ['radius' => 0.16]);
        $this->copy($inner, 2.12, $innerW, 'Total saldo kategori', 14, Palette::TEAL_INK, true);
        $this->value($inner, 2.43, $innerW, Money::rupiah($report->latest->total_balance), 23, Palette::DEEP_TEAL);
        $this->copy($inner, 3.04, $innerW, 'Jumlah saldo rincian grup', 14, Palette::TEAL_INK, true);
        $this->value($inner, 3.36, $innerW, Money::rupiah($report->groupsTotal), 23, Palette::DEEP_TEAL);
        $this->deck->rect($inner, 3.92, $innerW, 0.012, Palette::SOFT_TEAL);
        $this->copy($inner, 4.10, $innerW, 'Selisih rekonsiliasi', 14, Palette::TEAL_INK, true);
        $this->value($inner, 4.44, $innerW, $delta, 26, Palette::NEGATIVE);
        $this->copy($inner, 5.00, $innerW, 'Jumlah rincian grup dikurangi total kategori.', 13, Palette::INK);
        $topShare = $leader['share'] === null ? 'Porsi grup tidak tersedia saat total saldo nol.'
            : ($report->hasTiedLeaders() ? 'Porsi masing-masing grup teratas ' : 'Porsi grup terbesar ').$leader['share'].' dari total saldo kategori.';
        $this->copy($inner, 5.76, $innerW, $topShare, 13, Palette::INK, true);
    }

    private function closing(string $author, Carbon $generatedAt): void
    {
        $this->newSlide();
        $photoX = $this->column(7);
        $this->photo('tower-shafts.jpg', $photoX, 0.43, self::W - $photoX - self::MARGIN, 6.32, 1.10, 2.02, 0.28, 0.83);
        $this->copy(self::MARGIN, 0.45, $this->span(7), 'Catatan dan metodologi', 13, Palette::TEAL_INK, true);
        $this->value(self::MARGIN, 0.85, $this->span(7), 'Dasar penyusunan laporan', 34, Palette::DEEP_TEAL);
        $notes = [
            ['Sumber data', 'Saldo setelah jurnal manual diambil dari snapshot yang terbit di SERAP.'],
            ['Tanggal dan versi', 'Untuk tiap tanggal efektif, SERAP memakai periode dan versi terbaru.'],
            ['Perubahan saldo', 'Selisih dibandingkan dengan tanggal sebelumnya. Persentase memakai saldo pembanding absolut.'],
            ['Rincian dan rekonsiliasi', 'Selisih adalah jumlah saldo grup dikurangi total saldo kategori.'],
            ['Ketersediaan data', 'Ringkasan mencatat kategori tanpa snapshot dan alokasi yang belum tersedia.'],
        ];
        $y = 1.80;
        foreach ($notes as $index => [$title, $body]) {
            $this->copy(self::MARGIN, $y, 0.56, str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT), 22, Palette::TEAL_INK, true);
            $this->copy(self::MARGIN + 0.67, $y, $this->span(6), $title, 15, Palette::DEEP_TEAL, true);
            $h = $this->copy(self::MARGIN + 0.67, $y + 0.30, $this->span(6), $body, 14, Palette::INK);
            $y += 0.30 + $h + 0.16;
        }
        $this->copy(self::MARGIN, 6.63, $this->span(6), 'Disusun oleh '.$author.'  ·  '.Money::longDate($generatedAt), Type::FOOTNOTE, Palette::MUTED);
        $this->footer();
    }

    private function section(string $title, string $eyebrow, string $context): void
    {
        $this->newSlide();
        $this->copy(self::MARGIN, 0.43, $this->span(8), $eyebrow, 13, Palette::TEAL_INK, true);
        $this->value(self::MARGIN, 0.78, $this->span(8), $title, Type::SECTION, Palette::DEEP_TEAL);
        $this->copy(self::MARGIN, 1.48, $this->span(8), $context, 14, Palette::MUTED);
    }

    private function newSlide(): void
    {
        $this->deck->slide(Palette::WHITE);
        $this->page++;
    }

    private function footer(): void
    {
        $this->deck->rect(self::MARGIN, 7.02, $this->span(12), 0.012, Palette::BORDER);
        $this->copy(self::MARGIN, 7.14, $this->span(11), 'SERAP  /  Laporan Saldo SSE  /  '.$this->period, Type::FOOTNOTE, Palette::MUTED);
        $this->copy($this->column(11), 7.13, $this->span(1), str_pad((string) $this->page, 2, '0', STR_PAD_LEFT), 10, Palette::TEAL_INK, true, 'r');
    }

    private function photo(string $file, float $x, float $y, float $w, float $h, float $inset, float $step, float $radius, float $focusX): void
    {
        $this->deck->picture($x, $y, $w, $h, self::ASSETS.'photos/'.$file, [
            'geometry' => Geometry::steppedLeftEdge($w, $h, $inset, $step, $radius, [$radius, $radius, $radius, $radius]),
            'focusX' => $focusX,
        ]);
    }

    private function copy(float $x, float $y, float $w, string $text, float $size, string $color, bool $bold = false, string $align = 'l'): float
    {
        $lines = Measure::wrap($text, $w * 0.94, $size, $bold);
        $linePoints = $size * 1.26;
        $h = count($lines) * $linePoints / 72;
        $this->deck->text($x, $y, $w, $h + 0.06, $lines, Type::style($size, $color, $bold, [
            'linePoints' => $linePoints, 'align' => $align, 'wrap' => false,
        ]));

        return $h;
    }

    private function value(float $x, float $y, float $w, string $text, float $size, string $color, string $align = 'l'): void
    {
        $size = Measure::fit($text, $w * 0.96, $size, 0.0, true);
        $this->deck->text($x, $y, $w, Measure::lineHeight($size, 1.28) + 0.05, $text,
            Type::style($size, $color, true, ['align' => $align, 'wrap' => false]));
    }

    private function hero(float $x, float $y, float $w, string $balance): void
    {
        $full = Money::rupiah($balance);
        $compact = FontMetrics::layoutWidth($full, 36, true) > $w * 0.92;
        $this->value($x, $y, $w, $compact ? Money::compact($balance) : $full, Type::HERO, Palette::WHITE);
        if ($compact) {
            $this->value($x, $y + 0.78, $w, $full, 14, Palette::ICE_TEAL);
        }
    }

    private function span(int $columns): float
    {
        return (($this->gridWidth() + self::GUTTER) / 12) * $columns - self::GUTTER;
    }

    private function column(int $index): float
    {
        return self::MARGIN + (($this->gridWidth() + self::GUTTER) / 12) * $index;
    }

    private function gridWidth(): float
    {
        return self::W - 2 * self::MARGIN;
    }

    private function dateSpan(CategoryReport $report): string
    {
        return $report->pointCount() === 1 ? Money::date($report->firstDate).'  ·  1 tanggal data'
            : Money::date($report->firstDate).' – '.Money::date($report->lastDate).'  ·  '.$report->pointCount().' tanggal data';
    }

    /** @return array{float, float, float, string, string} */
    private function trendScale(CategoryReport $report): array
    {
        $values = array_column($report->trendPoints(), 'value');
        $min = min($values);
        $max = max($values);
        $pad = max(($max - $min) * 0.15, max(abs($min), abs($max)) * 0.015, 1.0);
        $stepBase = ($max - $min + 2 * $pad) / 4;
        $magnitude = 10 ** floor(log10($stepBase));
        $ratio = $stepBase / $magnitude;
        $step = $magnitude * ($ratio <= 1 ? 1 : ($ratio <= 2 ? 2 : ($ratio <= 5 ? 5 : 10)));
        $floor = floor(($min - $pad) / $step) * $step;
        $ceiling = ceil(($max + $pad) / $step) * $step;

        [$unit, $commas] = match (true) {
            max(abs($floor), abs($ceiling)) >= 1e12 => ['triliun', ',,,,'],
            max(abs($floor), abs($ceiling)) >= 1e10 => ['miliar', ',,,'],
            max(abs($floor), abs($ceiling)) >= 1e6 => ['juta', ',,'],
            max(abs($floor), abs($ceiling)) >= 1e3 => ['ribu', ','],
            default => ['', ''],
        };

        return [$floor, $ceiling, $step, $unit, $commas === '' ? '[$-421]#,##0.##' : '[$-421]0.##'.$commas];
    }
}
