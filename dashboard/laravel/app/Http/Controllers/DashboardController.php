<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BudgetGroup;
use App\Models\CategoryState;
use App\Models\ImportDraft;
use App\Models\Snapshot;
use App\Models\SnapshotRow;
use App\Services\BalanceTimeline;
use App\Services\ExcelExporter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    public function index(Request $request, BalanceTimeline $timeline): View
    {
        $category = strtoupper($this->queryString($request, 'category', 'BK'));
        if (! in_array($category, CategoryState::CATEGORIES, true)) {
            $category = 'BK';
        }

        $snapshotId = filter_var($this->queryString($request, 'snapshot'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $period = $this->queryString($request, 'period');
        $requestedPeriod = preg_match('/\A(?:initial|[0-9]{4}-(?:0[1-9]|1[0-2]))\z/', $period) ? $period : null;
        $search = trim($this->queryString($request, 'q'));
        $source = $this->queryString($request, 'source');
        if (! in_array($source, ['efs', 'rekap', 'carried_forward'], true)) {
            $source = '';
        }
        $frequency = $this->queryString($request, 'freq') === 'harian' ? 'harian' : 'bulanan';

        $selectedSnapshot = null;
        if ($snapshotId !== false) {
            $selectedSnapshot = Snapshot::with(['rows', 'publisher', 'acknowledger', 'mappingVersion'])
                ->find($snapshotId);
            if ($selectedSnapshot !== null) {
                $category = $selectedSnapshot->category;
            }
        }

        if ($selectedSnapshot === null && $requestedPeriod !== null) {
            $selectedSnapshot = Snapshot::with(['rows', 'publisher', 'acknowledger', 'mappingVersion'])
                ->where('category', $category)
                ->where('period', $requestedPeriod)
                ->where('is_active', true)
                ->first();
        }

        if ($selectedSnapshot === null && $requestedPeriod === null) {
            $state = CategoryState::with('activeSnapshot.rows', 'activeSnapshot.publisher', 'activeSnapshot.mappingVersion')
                ->where('category', $category)
                ->first();
            $selectedSnapshot = $state?->activeSnapshot;

            if ($selectedSnapshot === null && ! $request->has('category')) {
                $fallbackState = CategoryState::with('activeSnapshot.rows', 'activeSnapshot.publisher', 'activeSnapshot.mappingVersion')
                    ->whereNotNull('active_snapshot_id')
                    ->first();
                if ($fallbackState?->activeSnapshot !== null) {
                    $selectedSnapshot = $fallbackState->activeSnapshot;
                    $category = $selectedSnapshot->category;
                }
            }
        }

        $periods = Snapshot::where('category', $category)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN period = 'initial' THEN 1 ELSE 0 END")
            ->orderByDesc('period')
            ->pluck('period');

        $categoryTotals = array_fill_keys(CategoryState::CATEGORIES, null);
        $categoryChanges = $categoryTotals;
        $categorySnapshots = collect();
        $versions = collect();
        $trend = collect();
        $displayPeriod = $selectedSnapshot?->period ?? $requestedPeriod;
        if ($displayPeriod !== null) {
            $categorySnapshots = Snapshot::where('period', $displayPeriod)
                ->where('is_active', true)
                ->get(['category', 'period', 'total_balance', 'effective_on', 'published_at'])
                ->keyBy('category');
            $categoryTotals = $categorySnapshots->pluck('total_balance', 'category')->all() + $categoryTotals;
        }
        if ($requestedPeriod === null) {
            $activeStates = CategoryState::with('activeSnapshot')->get()->keyBy('category');
            foreach (CategoryState::CATEGORIES as $catKey) {
                $catSnap = $activeStates->get($catKey)?->activeSnapshot;
                if (! $categorySnapshots->has($catKey) && $catSnap !== null) {
                    $categorySnapshots->put($catKey, $catSnap);
                }
            }
        }
        if ($selectedSnapshot !== null) {
            $categorySnapshots->put($category, $selectedSnapshot);
        }
        $categoryTotals = array_replace($categoryTotals, $categorySnapshots->pluck('total_balance', 'category')->all());

        if ($selectedSnapshot !== null) {
            $versions = Snapshot::where('category', $category)
                ->where('period', $selectedSnapshot->period)
                ->orderByDesc('version_number')
                ->get(['id', 'version_number', 'is_active']);

            if ($selectedSnapshot->period !== 'initial') {
                $previousPeriod = Carbon::createFromFormat('!Y-m', $selectedSnapshot->period)->subMonth()->format('Y-m');
                $previousTotals = Snapshot::where('period', $previousPeriod)
                    ->where('is_active', true)->pluck('total_balance', 'category');

                foreach ($categoryTotals as $key => $total) {
                    $previous = $previousTotals->get($key);
                    if ($total !== null && $previous !== null && bccomp($previous, '0', 2) !== 0) {
                        $difference = bcsub($total, $previous, 2);
                        $percent = bcdiv(bcmul($difference, '100'), ltrim($previous, '-'), 2);
                        $categoryChanges[$key] = bcadd($percent, str_starts_with($percent, '-') ? '-0.05' : '0.05', 1);
                    }
                }

                $monthlyTrend = Snapshot::where('category', $category)
                    ->where('is_active', true)
                    ->where('period', '!=', 'initial')
                    ->where('period', '<', $selectedSnapshot->period)
                    ->orderByDesc('period')
                    ->limit(5)
                    ->get(['id', 'period', 'total_balance'])
                    ->reverse()
                    ->values()
                    ->push($selectedSnapshot);
                if ($frequency === 'bulanan') {
                    $trend = $monthlyTrend;
                }
            }
        }

        $dailyRows = collect();
        if ($selectedSnapshot !== null && $selectedSnapshot->balanceDate() !== null) {
            $selectedDate = $selectedSnapshot->balanceDate()->toDateString();
            $dated = $timeline->forCategory($category)
                ->reject(static fn (Snapshot $entry): bool => $entry->balanceDate()->toDateString() >= $selectedDate)
                ->push($selectedSnapshot)
                ->values();
            $changes = $timeline->withChanges($dated);

            if ($frequency === 'harian') {
                $trend = $dated->slice(-8)->values();
                $dailyRows = $changes->slice(-8);
            } else {
                $dailyRows = $changes->filter(static fn (array $entry): bool => $entry['snapshot']->period === $selectedSnapshot->period);
            }
            $dailyRows = $dailyRows->reverse()->values();
        }

        $rows = new LengthAwarePaginator(
            [],
            0,
            10,
            1,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ],
        );
        $updatedCount = 0;
        if ($selectedSnapshot !== null) {
            if ($trend->count() > 1) {
                $updatedCount = SnapshotRow::where('snapshot_id', $selectedSnapshot->id)
                    ->where('is_subtotal', false)
                    ->whereColumn('balance_before_journal', '<>', 'balance_after_journal')
                    ->count();
            }

            $q = mb_strtolower($search);
            $filteredRows = $selectedSnapshot->rows->filter(function ($row) use ($q, $source) {
                if ($row->is_subtotal || ($source !== '' && $row->source !== $source)) {
                    return false;
                }

                return $q === ''
                    || str_contains(mb_strtolower($row->rekap_code), $q)
                    || str_contains(mb_strtolower((string) $row->efs_task_number), $q)
                    || str_contains(mb_strtolower($row->account_name), $q);
            })->values();

            $perPage = 10;
            $currentPage = LengthAwarePaginator::resolveCurrentPage();
            $rows = new LengthAwarePaginator(
                $filteredRows->forPage($currentPage, $perPage)->values(),
                $filteredRows->count(),
                $perPage,
                $currentPage,
                [
                    'path' => LengthAwarePaginator::resolveCurrentPath(),
                    'query' => $request->query(),
                ],
            );
        }

        $withoutComparison = $categorySnapshots->filter(static fn (Snapshot $card): bool => $categoryChanges[$card->category] === null);
        $historyByCategory = $withoutComparison->isEmpty() ? collect() : Snapshot::query()
            ->whereIn('category', $withoutComparison->keys())
            ->whereIn('period', $withoutComparison->pluck('period')->unique())
            ->get(['category', 'period', 'effective_on', 'published_at'])
            ->groupBy('category');
        $categoryCoverage = $withoutComparison->map(static function (Snapshot $card) use ($historyByCategory): array {
            $asOf = $card->balanceDate();
            $first = $asOf === null ? null : $historyByCategory->get($card->category, collect())
                ->where('period', $card->period)
                ->map(static fn (Snapshot $entry) => $entry->balanceDate())
                ->filter(static fn ($date): bool => $date !== null && $date->lte($asOf))
                ->min();

            return ['first' => $first ?? $asOf, 'asOf' => $asOf, 'period' => $card->period];
        });

        return view('dashboard.index', [
            'category' => $category,
            'periods' => $periods,
            'displayPeriod' => $displayPeriod,
            'snapshot' => $selectedSnapshot,
            'rows' => $rows,
            'search' => $search,
            'source' => $source,
            'categoryTotals' => $categoryTotals,
            'trend' => $trend,
            'versions' => $versions,
            'categoryChanges' => $categoryChanges,
            'categoryCoverage' => $categoryCoverage,
            'updatedCount' => $updatedCount,
            'frequency' => $frequency,
            'dailyRows' => $dailyRows,
        ]);
    }

    public function dataSaldo(Request $request): View
    {
        $category = strtoupper((string) $request->query('category', 'ALL'));
        if (! in_array($category, array_merge(['ALL'], CategoryState::CATEGORIES), true)) {
            $category = 'ALL';
        }
        $search = trim((string) $request->query('q', ''));

        $states = CategoryState::with('activeSnapshot.rows')->get()->keyBy('category');
        $allRows = collect();
        $counts = ['ALL' => 0, 'BK' => 0, 'BT' => 0, 'BL' => 0];

        foreach (CategoryState::CATEGORIES as $cat) {
            $snap = $states->get($cat)?->activeSnapshot;
            if ($snap === null) {
                continue;
            }
            foreach ($snap->rows as $row) {
                if ($row->is_subtotal) {
                    continue;
                }
                $counts['ALL']++;
                $counts[$cat]++;
                $allRows->push([
                    'category' => $cat,
                    'period' => $snap->period,
                    'version' => $snap->versionLabel(),
                    'snapshot_id' => $snap->id,
                    'rekap_code' => $row->rekap_code,
                    'efs_task_number' => $row->efs_task_number,
                    'account_name' => $row->account_name,
                    'balance_after_journal' => $row->balance_after_journal,
                    'source' => $row->source,
                ]);
            }
        }

        $filtered = $allRows->filter(function (array $item) use ($category, $search): bool {
            if ($category !== 'ALL' && $item['category'] !== $category) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $q = mb_strtolower($search);

            return str_contains(mb_strtolower($item['rekap_code']), $q)
                || str_contains(mb_strtolower((string) $item['efs_task_number']), $q)
                || str_contains(mb_strtolower($item['account_name']), $q);
        })->values();

        $perPage = 10;
        $lastPage = max(1, (int) ceil($filtered->count() / $perPage));
        $currentPage = min(LengthAwarePaginator::resolveCurrentPage(), $lastPage);
        $rows = new LengthAwarePaginator(
            $filtered->forPage($currentPage, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ],
        );

        $groupRows = collect();
        $codeToGroups = [];
        $groupsQuery = BudgetGroup::orderBy('category')->orderBy('name');
        if ($category !== 'ALL') {
            $groupsQuery->where('category', $category);
        }
        foreach ($groupsQuery->get() as $group) {
            $snap = $states[$group->category]?->activeSnapshot;
            $activeCatRows = $snap?->rows ?? collect();
            $groupRows->push([
                'category' => $group->category,
                'name' => $group->name,
                'rekap_codes' => $group->rekap_codes ?? [],
                'combined_balance' => $group->combinedBalance($activeCatRows),
            ]);
            foreach ($group->rekap_codes ?? [] as $code) {
                $codeToGroups["{$group->category}:{$code}"][] = $group->name;
            }
        }

        return view('dashboard.data-saldo', [
            'category' => $category,
            'search' => $search,
            'counts' => $counts,
            'rows' => $rows,
            'groupRows' => $groupRows,
            'codeToGroups' => $codeToGroups,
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

    public function destroySnapshot(Request $request, Snapshot $snapshot): RedirectResponse
    {
        $period = $snapshot->period;
        $category = $snapshot->category;
        $version = $snapshot->versionLabel();

        try {
            [$wasActive, $replacement] = DB::transaction(function () use ($request, $snapshot, $period, $category, $version): array {
                $state = CategoryState::where('category', $category)->lockForUpdate()->first();
                $snapshot = Snapshot::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
                $wasActive = $snapshot->is_active;
                $wasShown = $state !== null && (int) $state->active_snapshot_id === $snapshot->id;

                SnapshotRow::where('origin_snapshot_id', $snapshot->id)->update(['origin_snapshot_id' => null]);
                Snapshot::where('basis_snapshot_id', $snapshot->id)->update(['basis_snapshot_id' => null]);
                ImportDraft::where('basis_snapshot_id', $snapshot->id)->update(['basis_snapshot_id' => null]);
                $snapshot->delete();

                $replacement = null;
                if ($wasActive) {
                    $replacement = Snapshot::where('category', $category)
                        ->where('period', $period)
                        ->orderByDesc('version_number')
                        ->first();
                    $replacement?->update(['is_active' => true]);
                }
                if ($wasShown) {
                    $state->update(['active_snapshot_id' => ($replacement ?? $this->latestActiveSnapshot($category))?->id]);
                }

                $description = $wasActive
                    ? "Menghapus versi aktif saldo {$category} periode {$period} {$version}"
                        .($replacement ? "; {$replacement->versionLabel()} diaktifkan kembali." : '; tidak ada versi pengganti.')
                    : "Menghapus arsip saldo {$category} periode {$period} {$version}.";
                ActivityLog::record($request->user(), 'snapshot.delete', $description, 'Snapshot', $snapshot->id, $request->ip());

                return [$wasActive, $replacement];
            });
        } catch (ModelNotFoundException) {
            return redirect()->route('history', ['category' => $category])
                ->withErrors(['snapshot' => 'Versi saldo tidak ditemukan.']);
        }

        $status = match (true) {
            ! $wasActive => "Arsip saldo {$category} periode {$period} {$version} berhasil dihapus.",
            $replacement !== null => "Versi aktif {$category} periode {$period} {$version} dihapus. Versi {$replacement->versionLabel()} kini aktif.",
            default => "Versi aktif {$category} periode {$period} {$version} dihapus. Tidak ada versi lain pada periode ini.",
        };

        return redirect()->route('history', ['category' => $category])->with('status', $status);
    }

    /**
     * The newest active snapshot of a category, preferring dated periods over the initial rekap.
     */
    private function latestActiveSnapshot(string $category): ?Snapshot
    {
        return Snapshot::where('category', $category)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN period = 'initial' THEN 0 ELSE 1 END DESC")
            ->orderByDesc('period')
            ->first();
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
