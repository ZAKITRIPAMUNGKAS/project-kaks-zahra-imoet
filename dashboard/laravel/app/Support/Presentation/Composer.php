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
        // Bleed edge-to-edge shapes slightly past the 13.333" constant so no sliver
        // of white shows on the right edge (the slide is 13.3333" wide).
        $W = self::W + 0.01;
        $H = self::H;
        $bandY = 7.02;

        // Photo fills the right side; a white mask with a wave-shaped edge sits on
        // top of it. The text column stays left of x=7.0 so it never meets the photo.
        $this->deck->picture(3.0, 0, $W - 3.0, $H, self::ASSETS.'photos/bni-tower-close.jpg', ['focusX' => 1.0, 'focusY' => 0.0]);

        $wave = Geometry::spline([
            [$W, 1.28], [10.60, 1.28], [9.97, 1.52], [9.41, 2.03], [8.13, 2.19], [7.62, 2.55],
            [7.42, 3.35], [7.02, 4.15], [5.74, 4.86], [5.26, 5.42], [4.79, 6.22], [3.43, $H],
        ]);
        $wave[0][0] = 'l';
        $this->deck->shape(0, 0, $W, $H, [['m', [0, 0]], ['l', [$W, 0]], ...$wave, ['l', [0, $H]], ['z', []]], ['fill' => Palette::WHITE]);
        // Faint diagonal plane behind the title, as in the reference cover.
        $this->deck->shape(0, 0, 7.40, 6.60, [['m', [0, 0]], ['l', [7.40, 0]], ['l', [0, 6.60]], ['z', []]], ['fill' => Palette::OFF_WHITE]);

        // Bottom band: pale under the text column, translucent deep teal over the photo.
        $this->deck->shape(0, $bandY, 3.90, $H - $bandY, [['m', [0, 0]], ['l', [3.90, 0]], ['l', [3.45, $H - $bandY]], ['l', [0, $H - $bandY]], ['z', []]], ['fill' => Palette::ICE_TEAL]);
        $this->deck->shape(3.45, $bandY, $W - 3.45, $H - $bandY, [['m', [0.45, 0]], ['l', [$W - 3.45, 0]], ['l', [$W - 3.45, $H - $bandY]], ['l', [0, $H - $bandY]], ['z', []]], ['fill' => Palette::TEAL_INK, 'alpha' => 0.88]);
        $this->deck->shape(0, 6.54, 1.80, $H - 6.54, [['m', [0, 0]], ['l', [1.80, $H - 6.54]], ['l', [0, $H - 6.54]], ['z', []]], ['fill' => Palette::ORANGE]);

        // Brand row.
        $this->deck->picture(0.50, 0.52, 1.46, 1.46 * 284 / 1151, self::ASSETS.'serap-logo.png');
        $this->deck->rect(2.14, 0.48, 0.013, 0.46, Palette::MUTED);
        $this->deck->text(2.36, 0.50, 2.80, 0.50, [
            [['SISTEM EVALUASI', []]], [['REALISASI ANGGARAN', []]],
        ], Type::style(Type::LABEL, Palette::MUTED, false, ['linePoints' => 14, 'wrap' => false]));
        $this->deck->picture(self::W - 0.45 - 1.50, 0.42, 1.50, 1.50 * 564 / 1922, self::ASSETS.'bni-logo.png');

        // Title block.
        $titleW = 6.50;
        $headline = Measure::fit('ANGGARAN SSE', $titleW, 70.0, 0.70, true);
        $this->deck->text(self::MARGIN - 0.02, 2.16, $titleW, 0.60, 'LAPORAN SALDO',
            Type::style(round($headline * 0.50, 1), Palette::INK, false, ['wrap' => false, 'tracking' => 300]));
        $this->deck->text(self::MARGIN - 0.04, 2.62, $titleW + 0.40, 1.05, [
            [['ANGGARAN ', []], ['SSE', ['color' => Palette::ORANGE]]],
        ], Type::style($headline, Palette::DEEP_TEAL, true, ['wrap' => false]));
        $this->deck->rect(self::MARGIN, 3.78, 1.72, 0.05, Palette::ORANGE, ['radius' => 0.025]);

        // Period pill with calendar icon.
        $this->deck->rect(0.56, 4.08, 4.30, 0.94, Palette::ICE_TEAL, ['radius' => 0.47]);
        $ix = 0.94;
        $this->deck->rect($ix, 4.34, 0.42, 0.42, null, ['radius' => 0.06, 'line' => Palette::DEEP_TEAL, 'lineWidth' => 2.0]);
        $this->deck->rect($ix, 4.34, 0.42, 0.12, Palette::DEEP_TEAL, ['radius' => 0.06]);
        $this->deck->rect($ix + 0.10, 4.27, 0.04, 0.12, Palette::DEEP_TEAL, ['radius' => 0.02]);
        $this->deck->rect($ix + 0.28, 4.27, 0.04, 0.12, Palette::DEEP_TEAL, ['radius' => 0.02]);
        $this->dots($ix + 0.10, 4.56, 3, 2, 0.11, Palette::DEEP_TEAL, 0.03);
        $this->copy(1.62, 4.26, 3.00, 'Periode laporan', 12.0, Palette::INK);
        $periodSize = Measure::fit($this->period, 3.05, 22.0, 0.75, true);
        $this->value(1.62, 4.50, 3.10, $this->period, $periodSize, Palette::DEEP_TEAL);

        $this->deck->text(0.56, 6.18, 3.20, 0.50, [
            [['SERAP – BNI', []]], [['Laporan Saldo Anggaran SSE', []]],
        ], Type::style(Type::LABEL, Palette::INK, false, ['linePoints' => 16, 'wrap' => false]));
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
        $latestDate = null;
        foreach ($data as $report) {
            $balance = (string) $report->latest->total_balance;
            $total = bcadd($total, $balance, 2);
            $nonNegative = $nonNegative && bccomp($balance, '0', 2) >= 0;
            if ($latestDate === null || $report->lastDate->gt($latestDate)) {
                $latestDate = $report->lastDate;
            }
        }

        $this->deck->rect($left, 2.00, $panelW, 2.00, Palette::DEEP_TEAL, ['radius' => 0.15]);
        $this->copy($left + 0.27, 2.22, $panelW - 0.54, 'Total saldo tersedia', Type::LABEL, Palette::ICE_TEAL, true);
        $this->value($left + 0.26, 2.56, $panelW - 0.52, $data === [] ? '—' : Money::rupiah($total), Type::HERO, Palette::WHITE);
        $caption = $data === []
            ? 'Belum ada saldo terbit pada rentang ini.'
            : 'Per '.Money::date($latestDate).'  ·  '.implode(' + ', array_keys($data));
        $this->copy($left + 0.27, 3.52, $panelW - 0.54, $caption, Type::BODY, Palette::ICE_TEAL);

        $this->photo('bni-tower-skyline.jpg', $right, 2.00, $rightW, 4.40, 0.15, 0.88);

        $this->copy($left, 4.30, $panelW, 'Komposisi saldo per kategori', Type::LABEL, Palette::TEAL_INK, true);
        $offset = $left;
        if ($nonNegative && bccomp($total, '0', 2) > 0) {
            foreach ($data as $category => $report) {
                $width = (float) bcdiv((string) $report->latest->total_balance, $total, 10) * $panelW;
                if ($width > 0) {
                    $this->deck->rect($offset, 4.66, $width, 0.12, Palette::category($category));
                    $offset += $width;
                }
            }
        } elseif ($data !== []) {
            $this->copy($left, 4.66, $panelW, 'Porsi ditampilkan untuk komposisi dengan saldo nonnegatif dan total positif.', Type::FOOTNOTE, Palette::MUTED);
        }

        $n = count($data);
        if ($n > 0) {
            $width = ($panelW - ($n - 1) * self::GUTTER) / $n;
            $x = $left;
            foreach ($data as $category => $report) {
                $balance = (string) $report->latest->total_balance;
                $share = $nonNegative && bccomp($total, '0', 2) > 0 ? Money::share($balance, $total) : null;
                $this->deck->rect($x, 5.00, 0.10, 0.10, Palette::category($category));
                $this->deck->text($x + 0.18, 4.94, $width - 0.18, 0.25, [
                    $share === null
                        ? [[$category, []]]
                        : [[$category.'  ·  ', []], [$share, ['bold' => true]]],
                ], Type::style(Type::BODY, Palette::INK, false));
                $this->value($x, 5.20, $width, Money::rupiah($balance), Type::KPI, Palette::INK);
                if ($latestDate !== null && ! $report->lastDate->isSameDay($latestDate)) {
                    $this->copy($x, 5.62, $width, 'Per '.Money::date($report->lastDate), Type::FOOTNOTE, Palette::MUTED);
                }
                $x += $width + self::GUTTER;
            }
        }

        $empty = array_diff_key($reports, $data);
        $unallocated = array_filter($data, static fn (CategoryReport $report): bool => $report->allocation === null);
        $notes = [];
        if ($empty !== []) {
            $notes[] = implode(', ', array_keys($empty)).' belum memiliki saldo terbit pada rentang ini';
        }
        if ($unallocated !== []) {
            $notes[] = 'Alokasi '.implode(', ', array_keys($unallocated)).' belum tersedia pada snapshot terbaru';
        }
        if ($notes !== []) {
            $this->deck->rect($left, 6.10, $panelW, 0.012, Palette::BORDER);
            $this->copy($left, 6.24, $panelW, 'Catatan: '.implode('  ·  ', $notes).'.', Type::FOOTNOTE, Palette::MUTED);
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

        // Top left dark card (2.00 - 4.20)
        $this->deck->rect($left, 2.00, $leftW, 2.20, Palette::DEEP_TEAL, ['radius' => 0.15]);
        $this->copy($left + 0.24, 2.22, $leftW - 0.48, 'Saldo terbaru', Type::LABEL, Palette::ICE_TEAL, true);
        $this->hero($left + 0.24, 2.50, $leftW - 0.48, (string) $report->latest->total_balance);
        $this->copy($left + 0.24, 3.70, $leftW - 0.48, 'Per '.Money::date($report->lastDate), Type::LABEL, Palette::ICE_TEAL, false);

        $single = $report->change === null;

        // Bottom left light card (4.40 - 6.80)
        $this->deck->rect($left, 4.40, $leftW, 2.40, Palette::OFF_WHITE, ['radius' => 0.15, 'line' => Palette::BORDER, 'lineWidth' => 0.75]);
        $this->copy($left + 0.24, 4.60, $leftW - 0.48, 'Perubahan sepanjang periode', Type::LABEL, Palette::MUTED, true);
        if ($single) {
            $this->value($left + 0.24, 4.86, $leftW - 0.48, '—', Type::KPI, Palette::DEEP_TEAL);
            $this->copy($left + 0.24, 5.26, $leftW - 0.48, 'Belum ada tanggal pembanding.', Type::BODY, Palette::MUTED);
            $this->deck->rect($left + 0.24, 5.66, $leftW - 0.48, 0.012, Palette::BORDER);
            $this->copy($left + 0.24, 5.82, $leftW - 0.48, 'Tren terbentuk setelah snapshot berikutnya.', Type::FOOTNOTE, Palette::MUTED);
        } else {
            $delta = Money::signed($report->change);
            $this->value($left + 0.24, 4.86, $leftW - 0.48, $delta, Type::KPI, Palette::DEEP_TEAL);
            $percent = $report->changePercent();
            $this->copy($left + 0.24, 5.30, $leftW - 0.48, $percent === null ? 'Persentase tidak tersedia.' : $percent.' dari saldo awal', Type::BODY, Palette::MUTED);
            $largest = $report->largestStep;
            if ($largest !== null) {
                $this->deck->rect($left + 0.24, 5.64, $leftW - 0.48, 0.012, Palette::BORDER);
                $this->copy($left + 0.24, 5.76, $leftW - 0.48, 'Perubahan terbesar', Type::LABEL, Palette::MUTED, true);
                $this->value($left + 0.24, 6.02, $leftW - 0.48, Money::signed($largest['amount']), 18.0, Palette::INK);
                $this->copy($left + 0.24, 6.42, $leftW - 0.48, Money::shortDate($largest['previous']).' – '.Money::shortDate($largest['date']), Type::FOOTNOTE, Palette::MUTED);
            }
        }

        // Right chart panel (2.00 - 6.80)
        $this->deck->rect($chartX, 2.00, $chartW, 4.80, Palette::OFF_WHITE, ['radius' => 0.15, 'line' => Palette::BORDER, 'lineWidth' => 0.75]);
        [$min, $max, $step, $unit, $divisor, $format] = $this->trendScale($report);
        $this->copy($chartX + 0.27, 2.22, $chartW - 0.54, 'Saldo tersedia'.($unit === '' ? ' (Rp)' : ' (Rp '.$unit.')'), Type::BODY, Palette::DEEP_TEAL, true);

        $axisFrom = $single ? $this->from->copy()->min($report->firstDate) : $report->firstDate;
        $axisTo = $single ? $this->to->copy()->max($report->lastDate) : $report->lastDate;
        $days = max(1, (int) $axisFrom->diffInDays($axisTo));

        $scaledPoints = array_map(static fn (array $p): array => [
            'at' => $p['at'],
            'value' => $p['value'] / $divisor,
            'label' => $p['label'],
        ], $report->trendPoints());

        $this->deck->lineChart($scaledPoints, ['x' => $chartX + 0.18, 'y' => 2.56, 'w' => $chartW - 0.36, 'h' => 3.74], [
            'color' => $accent, 'weight' => 3.5, 'min' => $min, 'max' => $max, 'step' => $step,
            'numberFormat' => $format, 'dateFormat' => 'd mmm', 'unit' => $days > 60 ? 14 : 7,
            'emphasisLast' => true,
            ...($single ? ['from' => $axisFrom, 'to' => $axisTo] : []),
        ]);

        if ($min > 0 || $max < 0) {
            $this->copy($chartX + 0.27, 6.44, $chartW - 0.54, 'Sumbu saldo tidak mencakup nol', Type::FOOTNOTE, Palette::MUTED);
        }
        $this->footer();
    }

    private function history(CategoryReport $report): void
    {
        $pageSize = 10;
        $pages = $report->entries->reverse()->values()->chunk($pageSize);
        $width = $this->span(12);
        $columns = array_map(static fn (float $share): float => $share * $width, [0.20, 0.22, 0.24, 0.22, 0.12]);

        foreach ($pages as $page => $entries) {
            $subtitle = $this->dateSpan($report).($pages->count() > 1 ? '  ·  Bagian '.($page + 1).' dari '.$pages->count() : '');
            $this->section('Riwayat saldo '.$report->category, 'Saldo per tanggal efektif', $subtitle);
            $rows = [['Tanggal efektif', 'Snapshot', 'Saldo tersedia', 'Perubahan', '%']];
            $fills = $bold = $borders = [];
            $borders[0] = ['color' => Palette::DEEP_TEAL, 'w' => 1.25];
            foreach ($entries as $entry) {
                $previous = $entry['change'] === null ? null : bcsub($entry['balance'], $entry['change'], 2);
                $rows[] = [
                    Money::date($entry['date']),
                    Money::monthYear(Carbon::parse($entry['snapshot']->period.'-01')).' · v'.$entry['snapshot']->version_number,
                    Money::rupiah($entry['balance']),
                    Money::signed($entry['change']),
                    Money::change($previous, $entry['balance']) ?? '—',
                ];
                $row = count($rows) - 1;
                if ($page === 0 && $row === 1) {
                    $fills[$row] = Palette::ICE_TEAL;
                    $bold[$row] = [2 => true];
                }
                $borders[$row] = ['color' => Palette::BORDER, 'w' => 0.5];
            }
            $this->deck->table(self::MARGIN, 2.00, $columns, $rows, [
                'header' => true, 'headerText' => Palette::MUTED, 'headerSize' => Type::LABEL,
                'size' => Type::BODY, 'rowHeight' => 0.42, 'sizes' => [0 => 0.40],
                'align' => ['l', 'l', 'r', 'r', 'r'], 'fills' => $fills, 'bold' => $bold,
                'bottoms' => $borders, 'fit' => true, 'numeric' => [2, 3, 4],
                'padLeft' => [0 => 0], 'padRight' => [4 => 0],
            ]);
            $this->footer();
        }
    }

    private function groups(CategoryReport $report): void
    {
        $difference = $report->groupsDifference;
        $reconcile = bccomp($difference, '0', 2) !== 0;
        $width = $this->span(12);
        $labelW = $width * 0.32;
        $barW = $width * 0.44;
        $nominalW = $width * 0.14;
        $shareW = $width - $labelW - $barW - $nominalW;
        $left = self::MARGIN;

        $leaders = $report->leadingGroups();
        $leader = $leaders->first();
        $leaderCopy = match ($leaders->count()) {
            1 => $leader['name'].' menyumbang '.($leader['share'] ?? '—').' saldo '.$report->category.'.',
            2 => 'Dua grup teratas masing-masing '.($leader['share'] ?? '—').' saldo '.$report->category.'.',
            default => $leaders->count().' grup teratas masing-masing '.($leader['share'] ?? '—').' saldo '.$report->category.'.',
        };

        $pages = [];
        $height = 0;
        $page = 0;
        $maxTableH = $reconcile ? 1.80 : 4.10;
        foreach ($report->groups as $rank => $group) {
            $isLeader = $rank < $leaders->count();
            $lines = Measure::wrap($group['name'], $labelW - 0.46, Type::BODY, $isLeader);
            $rowH = max(0.42, count($lines) * Measure::lineHeight(Type::BODY, 1.24) + 0.14);
            if ($height + $rowH > $maxTableH && $height > 0) {
                $page++;
                $height = 0;
            }
            $pages[$page][] = [$rank, $group, $lines, $rowH];
            $height += $rowH;
        }

        $total = (float) $report->latest->total_balance;
        $shareBasis = $total > 0;
        $values = $report->groups->pluck('balance')->map(static fn ($value): float => (float) $value);
        $max = max((float) $values->max(), 0.0);
        $min = min((float) $values->min(), 0.0);
        $range = max(1e-12, $max - $min);
        $barX = $left + $labelW + 0.09;
        $plotW = $barW - 0.18;
        $zero = $barX + (-$min / $range) * $plotW;
        $accent = Palette::category($report->category);

        foreach ($pages as $index => $rows) {
            $context = 'Saldo per '.Money::date($report->lastDate).(count($pages) > 1 ? '  ·  Bagian '.($index + 1).' dari '.count($pages) : '');
            $this->section('Komposisi grup '.$report->category, 'Rincian saldo menurut grup', $context);
            $this->copy($left, 2.00, $width, $leaderCopy, Type::SUBTITLE, Palette::DEEP_TEAL, true);

            $headerY = 2.38;
            $this->copy($left, $headerY, $labelW, 'Grup anggaran', Type::LABEL, Palette::MUTED, true);
            $this->copy($barX, $headerY, $plotW, $shareBasis ? 'Skala porsi' : 'Skala nominal', Type::LABEL, Palette::MUTED, true);
            $this->copy($left + $labelW + $barW, $headerY, $nominalW, 'Saldo tersedia', Type::LABEL, Palette::MUTED, true, 'r');
            $this->copy($left + $labelW + $barW + $nominalW, $headerY, $shareW, '% total', Type::LABEL, Palette::MUTED, true, 'r');

            $y = 2.66;
            $this->deck->rect($left, $y, $width, 0.017, Palette::DEEP_TEAL);
            foreach ($rows as [$rank, $group, $lines, $rowH]) {
                $top = $y + ($rowH - count($lines) * Measure::lineHeight(Type::BODY, 1.24)) / 2;
                $isLeader = $rank < $leaders->count();
                $balance = (float) $group['balance'];
                // Tied leaders share rank 1; mark the tie so "01, 01, 03" does not read as a numbering slip.
                $rankLabel = $isLeader
                    ? ($leaders->count() > 1 ? '=1' : '01')
                    : str_pad((string) ($rank + 1), 2, '0', STR_PAD_LEFT);
                $this->copy($left + 0.01, $top + 0.035, 0.31, $rankLabel, Type::LABEL, Palette::MUTED, true);
                $this->deck->text($left + 0.33, $top, $labelW - 0.40, $rowH, $lines,
                    Type::style(Type::BODY, Palette::INK, $isLeader, ['linePoints' => Type::BODY * 1.24, 'wrap' => false]));

                if ($min < 0) {
                    $this->deck->rect($zero - 0.006, $y, 0.012, $rowH, Palette::BORDER);
                }
                $barLength = abs($balance) / $range * $plotW;
                if ($barLength > 0) {
                    $this->deck->rect($balance < 0 ? $zero - $barLength : $zero, $y + ($rowH - 0.145) / 2, $barLength, 0.145,
                        $balance < 0 ? Palette::NEGATIVE : ($isLeader ? $accent : Palette::SOFT_TEAL));
                }

                $nominal = Money::rupiah($group['balance']);
                $this->value($left + $labelW + $barW, $y + ($rowH - 0.23) / 2, $nominalW, $nominal, Type::BODY, Palette::INK, 'r', $isLeader);
                $this->copy($left + $labelW + $barW + $nominalW, $y + ($rowH - 0.23) / 2, $shareW, $group['share'] ?? '—', Type::BODY, Palette::MUTED, false, 'r');
                $y += $rowH;
                $this->deck->rect($left, $y, $width, 0.009, Palette::BORDER);
            }

            if ($reconcile) {
                $this->reconciliation($report, max($y + 0.40, 4.20));
            } else {
                $this->copy($left, min(6.60, $y + 0.20), $width, 'Porsi dihitung terhadap saldo kategori. Rincian grup sesuai dengan total saldo.', Type::FOOTNOTE, Palette::MUTED);
            }
            $this->footer();
        }
    }

    private function reconciliation(CategoryReport $report, float $y): void
    {
        $difference = $report->groupsDifference;
        $delta = bccomp(ltrim($difference, '-'), '1', 2) < 0
            ? (str_starts_with($difference, '-') ? '−Rp ' : '+Rp ').Money::decimal(ltrim($difference, '-'))
            : Money::signed($difference);

        $cards = [
            ['Total saldo kategori', Money::rupiah($report->latest->total_balance), Palette::DEEP_TEAL],
            ['Jumlah rincian grup', Money::rupiah($report->groupsTotal), Palette::DEEP_TEAL],
            ['Selisih rekonsiliasi', $delta, Palette::NEGATIVE],
        ];

        $w = $this->span(4);
        foreach ($cards as $i => [$label, $val, $color]) {
            $x = $this->column($i * 4);
            // Equal top and bottom padding around label + value.
            $this->deck->rect($x, $y, $w, 1.20, Palette::ICE_TEAL, ['radius' => 0.15]);
            $this->copy($x + 0.26, $y + 0.24, $w - 0.52, $label, Type::LABEL, Palette::TEAL_INK, true);
            $this->value($x + 0.26, $y + 0.56, $w - 0.52, $val, Type::KPI, $color);
        }

        $share = bccomp((string) $report->latest->total_balance, '0', 2) > 0
            ? Money::share(ltrim($difference, '-'), (string) $report->latest->total_balance)
            : null;
        $note = 'Selisih = jumlah rincian grup − total kategori'.($share !== null ? " ({$share} dari total)." : '.');
        $this->copy(self::MARGIN, $y + 1.34, $this->span(12), $note, Type::FOOTNOTE, Palette::MUTED);
    }

    private function closing(string $author, Carbon $generatedAt): void
    {
        $this->section('Dasar penyusunan laporan', 'Catatan dan metodologi', 'Ringkasan aturan perhitungan SERAP', 7);
        $photoX = $this->column(7);
        $this->photo('service-tablet.jpg', $photoX, 0.40, self::W - $photoX - self::MARGIN, 6.40, 0.15, 0.67);

        $notes = [
            ['Sumber data', 'Saldo setelah jurnal manual, dari snapshot terbit SERAP.'],
            ['Tanggal & versi', 'Tiap tanggal efektif memakai periode dan versi terbaru.'],
            ['Perubahan', 'Dibanding tanggal sebelumnya; persen terhadap nilai absolutnya.'],
            ['Rekonsiliasi', 'Selisih = jumlah saldo grup − total saldo kategori.'],
            ['Ketersediaan', 'Kategori tanpa snapshot dan alokasi kosong dicatat di ringkasan.'],
        ];
        $y = 2.00;
        $bodyW = $this->span(7) - 0.60;
        foreach ($notes as $index => [$title, $body]) {
            $this->copy(self::MARGIN, $y + 0.02, 0.45, str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT), Type::BODY, Palette::ORANGE, true);
            $this->copy(self::MARGIN + 0.55, $y, $bodyW, $title, Type::SUBTITLE, Palette::DEEP_TEAL, true);
            $h = $this->copy(self::MARGIN + 0.55, $y + 0.34, $bodyW, $body, Type::BODY, Palette::INK);
            $y += 0.34 + $h + 0.16;
        }
        $this->copy(self::MARGIN, max($y + 0.20, 6.40), $this->span(7), 'Disusun oleh Sistem SERAP  ·  '.Money::longDate($generatedAt), Type::FOOTNOTE, Palette::MUTED);
        $this->footer();
    }

    private function section(string $title, string $eyebrow, string $context, int $columns = 8): void
    {
        $this->newSlide();
        $width = $this->span($columns);
        $this->deck->rect(self::MARGIN, 0.40, 0.50, 0.05, Palette::ORANGE);
        $this->copy(self::MARGIN, 0.54, $width, $eyebrow, Type::LABEL, Palette::TEAL_INK, true);
        $this->value(self::MARGIN, 0.82, $width, $title, Type::TITLE, Palette::DEEP_TEAL);
        if ($context !== '') {
            $this->copy(self::MARGIN, 1.45, $width, $context, Type::CONTEXT, Palette::MUTED);
        }
    }

    private function newSlide(): void
    {
        $this->deck->slide(Palette::WHITE);
        $this->page++;
    }

    private function dots(float $x, float $y, int $cols, int $rows, float $gap, string $color, float $r = 0.028): void
    {
        for ($i = 0; $i < $cols; $i++) {
            for ($j = 0; $j < $rows; $j++) {
                $this->deck->rect($x + $i * $gap - $r, $y + $j * $gap - $r, $r * 2, $r * 2, $color, ['radius' => $r]);
            }
        }
    }

    private function footer(): void
    {
        $this->deck->rect(self::MARGIN, 6.98, $this->span(12), 0.012, Palette::BORDER);
        $this->copy(self::MARGIN, 7.06, $this->span(11), 'SERAP  ·  Laporan Saldo SSE  ·  '.$this->period, Type::FOOTNOTE, Palette::MUTED);
        $this->copy($this->column(11), 7.06, $this->span(1), str_pad((string) $this->page, 2, '0', STR_PAD_LEFT), Type::FOOTNOTE, Palette::TEAL_INK, true, 'r');
    }

    private function photo(string $file, float $x, float $y, float $w, float $h, float $radius, float $focusX): void
    {
        $this->deck->picture($x, $y, $w, $h, self::ASSETS.'photos/'.$file, [
            'radius' => $radius,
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

    private function value(float $x, float $y, float $w, string $text, float $size, string $color, string $align = 'l', bool $bold = true): void
    {
        $size = Measure::fit($text, $w * 0.96, $size, 0.75, $bold);
        $this->deck->text($x, $y, $w, Measure::lineHeight($size, 1.28) + 0.05, $text,
            Type::style($size, $color, $bold, ['align' => $align, 'wrap' => false]));
    }

    private function hero(float $x, float $y, float $w, string $balance): void
    {
        $full = Money::rupiah($balance);
        $compact = FontMetrics::layoutWidth($full, 36, true) > $w * 0.92;
        $this->value($x, $y, $w, $compact ? Money::compact($balance) : $full, Type::HERO, Palette::WHITE);
        if ($compact) {
            $this->value($x, $y + 0.86, $w, $full, Type::BODY, Palette::ICE_TEAL, 'l', false);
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

    /** @return array{float, float, float, string, float, string} */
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

        [$unit, $divisor] = match (true) {
            max(abs($floor), abs($ceiling)) >= 1e12 => ['triliun', 1e12],
            max(abs($floor), abs($ceiling)) >= 1e10 => ['miliar', 1e9],
            max(abs($floor), abs($ceiling)) >= 1e6 => ['juta', 1e6],
            max(abs($floor), abs($ceiling)) >= 1e3 => ['ribu', 1e3],
            default => ['', 1.0],
        };

        $scaledStep = $step / $divisor;
        $format = $scaledStep < 1.0 ? '#,##0.##' : '#,##0';

        return [$floor / $divisor, $ceiling / $divisor, $scaledStep, $unit, $divisor, $format];
    }
}
