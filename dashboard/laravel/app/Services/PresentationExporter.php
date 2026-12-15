<?php

namespace App\Services;

use App\Models\Snapshot;
use App\Support\Presentation\CategoryReport;
use App\Support\Presentation\Composer;
use App\Support\Presentation\Deck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the 16:9 PowerPoint report of published balances inside a date range.
 *
 * This service owns the data side only: it collects timelines, wraps each in a
 * CategoryReport and hands the analysed reports to the Composer, which owns all
 * visual decisions. No layout maths happens here.
 */
class PresentationExporter
{
    public function __construct(private readonly BalanceTimeline $timeline) {}

    /**
     * @param  list<string>  $categories
     * @return array<string, Collection<int, Snapshot>> timeline per category inside the range
     */
    public function collect(array $categories, Carbon $from, Carbon $to): array
    {
        $series = [];
        foreach ($categories as $category) {
            $series[$category] = $this->timeline->forCategory($category, $from, $to);
        }

        return $series;
    }

    /**
     * @param  array<string, Collection<int, Snapshot>>  $series
     * @return string path of the generated .pptx temp file
     */
    public function export(array $series, Carbon $from, Carbon $to, string $author): string
    {
        $reports = [];
        foreach ($series as $category => $timeline) {
            $reports[$category] = new CategoryReport($category, $timeline);
        }

        $deck = new Deck(resource_path('pptx/template.pptx'));
        (new Composer)->build($deck, $reports, $from, $to, $author, Carbon::now());

        $path = tempnam(sys_get_temp_dir(), 'serap-ppt-');
        if ($path === false) {
            throw new \RuntimeException('Berkas sementara presentasi tidak dapat dibuat.');
        }

        $deck->save($path, 'Laporan Saldo SSE '.$from->toDateString().' sd '.$to->toDateString(), $author);

        return $path;
    }
}
