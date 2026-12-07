<?php

namespace App\Http\Controllers;

use App\Models\CategoryState;
use App\Models\Snapshot;
use App\Models\SnapshotRow;
use App\Services\ExcelExporter;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $category = strtoupper($this->queryString($request, 'category', 'BK'));
        if (! in_array($category, CategoryState::CATEGORIES, true)) {
            $category = 'BK';
        }

        $snapshotId = filter_var($this->queryString($request, 'snapshot'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $period = $this->queryString($request, 'period');
        $search = trim($this->queryString($request, 'q'));
        $source = $this->queryString($request, 'source');
        if (! in_array($source, ['efs', 'rekap', 'carried_forward'], true)) {
            $source = '';
        }

        $selectedSnapshot = null;
        if ($snapshotId !== false) {
            $selectedSnapshot = Snapshot::with(['rows', 'publisher', 'acknowledger', 'mappingVersion'])
                ->find($snapshotId);
            if ($selectedSnapshot !== null) {
                $category = $selectedSnapshot->category;
            }
        }

        if ($selectedSnapshot === null && $period !== '') {
            $selectedSnapshot = Snapshot::with(['rows', 'publisher', 'acknowledger', 'mappingVersion'])
                ->where('category', $category)
                ->where('period', $period)
                ->where('is_active', true)
                ->first();
        }

        if ($selectedSnapshot === null) {
            $state = CategoryState::with('activeSnapshot.rows', 'activeSnapshot.publisher', 'activeSnapshot.mappingVersion')
                ->where('category', $category)
                ->first();
            $selectedSnapshot = $state?->activeSnapshot;
        }

        $periods = Snapshot::where('category', $category)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN period = 'initial' THEN 1 ELSE 0 END")
            ->orderByDesc('period')
            ->pluck('period');

        $categoryTotals = array_fill_keys(CategoryState::CATEGORIES, null);
        $trend = collect();
        if ($selectedSnapshot !== null) {
            $totals = Snapshot::where('period', $selectedSnapshot->period)
                ->where('is_active', true)->pluck('total_balance', 'category');
            $categoryTotals = $totals->all() + $categoryTotals;
            $categoryTotals[$category] = $selectedSnapshot->total_balance;

            if ($selectedSnapshot->period !== 'initial') {
                $trend = Snapshot::where('category', $category)
                    ->where('is_active', true)
                    ->where('period', '!=', 'initial')
                    ->where('period', '<', $selectedSnapshot->period)
                    ->orderByDesc('period')
                    ->limit(5)
                    ->get(['period', 'total_balance'])
                    ->reverse()
                    ->values()
                    ->push($selectedSnapshot);
            }
        }

        $rows = collect();
        if ($selectedSnapshot !== null) {
            $q = mb_strtolower($search);
            $rows = $selectedSnapshot->rows->filter(function ($row) use ($q, $source) {
                if ($row->is_subtotal || ($source !== '' && $row->source !== $source)) {
                    return false;
                }

                return $q === ''
                    || str_contains(mb_strtolower($row->rekap_code), $q)
                    || str_contains(mb_strtolower((string) $row->efs_task_number), $q)
                    || str_contains(mb_strtolower($row->account_name), $q);
            })->values();
        }

        return view('dashboard.index', [
            'category' => $category,
            'periods' => $periods,
            'snapshot' => $selectedSnapshot,
            'rows' => $rows,
            'search' => $search,
            'source' => $source,
            'categoryTotals' => $categoryTotals,
            'trend' => $trend,
        ]);
    }

    public function detail(Snapshot $snapshot, int $row): View
    {
        $account = $snapshot->rows()->with('originSnapshot')->whereKey($row)->where('is_subtotal', false)->firstOrFail();
        $history = SnapshotRow::query()
            ->with('snapshot')
            ->where('snapshot_rows.rekap_code', $account->rekap_code)
            ->where('snapshot_rows.is_subtotal', false)
            ->join('snapshots', 'snapshots.id', '=', 'snapshot_rows.snapshot_id')
            ->where('snapshots.category', $snapshot->category)
            ->orderByDesc('snapshots.published_at')
            ->orderByDesc('snapshots.id')
            ->select('snapshot_rows.*')
            ->paginate(25);

        $snapshot->load('publisher');

        return view('dashboard.detail', compact('snapshot', 'account', 'history'));
    }

    public function history(Request $request): View
    {
        $category = strtoupper($this->queryString($request, 'category', 'ALL'));

        $query = Snapshot::with(['publisher', 'mappingVersion'])
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if (in_array($category, CategoryState::CATEGORIES, true)) {
            $query->where('category', $category);
        } else {
            $category = 'ALL';
        }

        $snapshots = $query->paginate(25)->withQueryString();

        return view('dashboard.history', [
            'category' => $category,
            'snapshots' => $snapshots,
        ]);
    }

    public function export(Snapshot $snapshot, ExcelExporter $exporter): BinaryFileResponse
    {
        $tempPath = $exporter->exportSnapshotToTempFile($snapshot);
        $filename = sprintf(
            'saldo-sse-%s-%s-%s.xlsx',
            strtolower($snapshot->category),
            $snapshot->period,
            $snapshot->versionLabel()
        );

        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    private function queryString(Request $request, string $key, string $default = ''): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : $default;
    }
}
