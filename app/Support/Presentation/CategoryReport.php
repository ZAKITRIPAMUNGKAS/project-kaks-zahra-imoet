<?php

namespace App\Support\Presentation;

use App\Models\BudgetGroup;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only analytical view over a category timeline.
 *
 * Every number a slide prints comes from here, computed once from the published
 * snapshots: no slide recomputes, rounds or reinterprets a balance on its own.
 * Missing data stays missing (`hasData` false) instead of collapsing to zero.
 */
final class CategoryReport
{
    /** @var Collection<int, Snapshot> */
    public readonly Collection $timeline;

    /** @var Collection<int, array{snapshot: Snapshot, date: Carbon, balance: string, change: ?string}> */
    public readonly Collection $entries;

    public readonly bool $hasData;

    public readonly ?Snapshot $latest;

    public readonly ?Snapshot $first;

    public readonly ?Carbon $firstDate;

    public readonly ?Carbon $lastDate;

    /** Net change across the range, null when the range holds a single date. */
    public readonly ?string $change;

    /** Allocation (parent total) of the latest snapshot. */
    public readonly ?string $allocation;

    /** Allocation − available balance of the latest snapshot. */
    public readonly ?string $used;

    /** Share of allocation already consumed, e.g. "62,4%". */
    public readonly ?string $absorption;

    /** Largest single step between two consecutive dates. */
    public readonly ?array $largestStep;

    /** Dates whose balance equals the highest/lowest, so a flat series prints once. */
    public readonly bool $rangeIsFlat;

    /** @var Collection<int, array{name: string, balance: string, share: ?string}> */
    public readonly Collection $groups;

    public readonly ?string $groupsTotal;

    /** Sum of group balances minus the snapshot total, null when there are no groups. */
    public readonly ?string $groupsDifference;

    public readonly bool $groupsHaveNegative;

    public function __construct(public readonly string $category, Collection $timeline)
    {
        $this->timeline = $timeline->values();
        $this->hasData = $this->timeline->isNotEmpty();
        $this->entries = $this->withChanges($this->timeline);
        $this->latest = $this->timeline->last();
        $this->first = $this->timeline->first();
        $this->firstDate = $this->first?->balanceDate();
        $this->lastDate = $this->latest?->balanceDate();

        $this->change = $this->timeline->count() > 1
            ? bcsub((string) $this->latest->total_balance, (string) $this->first->total_balance, 2)
            : null;

        $this->allocation = $this->latest?->parent_total === null ? null : (string) $this->latest->parent_total;
        $this->used = ($this->allocation === null || $this->latest === null)
            ? null
            : bcsub($this->allocation, (string) $this->latest->total_balance, 2);
        $this->absorption = ($this->allocation === null || $this->used === null || (float) $this->allocation == 0.0)
            ? null
            : Money::share($this->used, $this->allocation);

        $this->largestStep = $this->findLargestStep();

        $balances = $this->timeline->map(static fn (Snapshot $s): float => (float) $s->total_balance);
        $this->rangeIsFlat = $balances->isNotEmpty() && $balances->min() === $balances->max();

        [$groups, $total, $difference] = $this->readGroups();
        $this->groups = $groups;
        $this->groupsTotal = $total;
        $this->groupsDifference = $difference;
        $this->groupsHaveNegative = $groups->contains(static fn (array $g): bool => (float) $g['balance'] < 0);
    }

    public function hasGroups(): bool
    {
        return $this->groups->isNotEmpty();
    }

    /**
     * Highest / lowest balance with the date it occurred (empty when flat).
     *
     * @return array{high: ?array{balance: string, date: ?Carbon}, low: ?array{balance: string, date: ?Carbon}}
     */
    public function extremes(): array
    {
        if (! $this->hasData) {
            return ['high' => null, 'low' => null];
        }

        $high = $this->timeline->sortByDesc(static fn (Snapshot $s): float => (float) $s->total_balance)->first();
        $low = $this->timeline->sortBy(static fn (Snapshot $s): float => (float) $s->total_balance)->first();

        return [
            'high' => ['balance' => (string) $high->total_balance, 'date' => $high->balanceDate()],
            'low' => ['balance' => (string) $low->total_balance, 'date' => $low->balanceDate()],
        ];
    }

    /**
     * Percentage change since the first date of the range.
     */
    public function changePercent(): ?string
    {
        return $this->hasData ? Money::change($this->first->total_balance, $this->latest->total_balance) : null;
    }

    /**
     * Number of published dates inside the range.
     */
    public function pointCount(): int
    {
        return $this->timeline->count();
    }

    /**
     * Trend points for the chart: actual date and nominal value.
     *
     * @return list<array{at: Carbon, value: float, label: string}>
     */
    public function trendPoints(): array
    {
        return $this->timeline->map(static fn (Snapshot $s): array => [
            'at' => $s->balanceDate(),
            'value' => (float) $s->total_balance,
            'label' => Money::date($s->balanceDate()),
        ])->values()->all();
    }

    /**
     * The dominant group, used as hero typography on the composition slide.
     *
     * @return ?array{name: string, balance: string, share: ?string}
     */
    public function dominantGroup(): ?array
    {
        return $this->groups->first();
    }

    /**
     * Every group sharing the top balance. Two groups on the same amount are a
     * tie, and calling one of them "the largest" would overstate the data.
     *
     * @return Collection<int, array{name: string, balance: string, share: ?string}>
     */
    public function leadingGroups(): Collection
    {
        $first = $this->groups->first();
        if ($first === null) {
            return collect();
        }

        return $this->groups
            ->takeWhile(static fn (array $group): bool => bccomp($group['balance'], $first['balance'], 2) === 0)
            ->values();
    }

    /**
     * True when the top balance is shared, so no single group can be named the
     * largest.
     */
    public function hasTiedLeaders(): bool
    {
        return $this->leadingGroups()->count() > 1;
    }

    /**
     * Groups beyond a budget, ordered as displayed.
     *
     * @return Collection<int, array{name: string, balance: string, share: ?string}>
     */
    public function groupsFrom(int $offset, int $limit): Collection
    {
        return $this->groups->slice($offset, $limit)->values();
    }

    /**
     * A group balance split as a diverging bar needs: negatives kept visible.
     */
    public function hasMaterialGroupsDifference(): bool
    {
        return $this->groupsDifference !== null && bccomp(ltrim($this->groupsDifference, '-'), '1', 2) >= 0;
    }

    /**
     * Attach each date's change against the previous date of the same timeline.
     *
     * @param  Collection<int, Snapshot>  $timeline
     * @return Collection<int, array{snapshot: Snapshot, date: Carbon, balance: string, change: ?string}>
     */
    private function withChanges(Collection $timeline): Collection
    {
        $previous = null;

        return $timeline->map(function (Snapshot $snapshot) use (&$previous): array {
            $balance = (string) $snapshot->total_balance;
            $entry = [
                'snapshot' => $snapshot,
                'date' => $snapshot->balanceDate(),
                'balance' => $balance,
                'change' => $previous === null ? null : bcsub($balance, $previous, 2),
            ];
            $previous = $balance;

            return $entry;
        })->values();
    }

    /**
     * @return array{0: Collection<int, array{name: string, balance: string, share: ?string}>, 1: ?string, 2: ?string}
     */
    private function readGroups(): array
    {
        if ($this->latest === null) {
            return [collect(), null, null];
        }

        $this->latest->loadMissing('rows');
        $definitions = BudgetGroup::where('category', $this->category)->orderBy('name')->get();
        if ($definitions->isEmpty()) {
            return [collect(), null, null];
        }

        $rows = $this->latest->rows;
        $total = (string) $this->latest->total_balance;
        $sum = '0.00';

        $items = $definitions->map(static function (BudgetGroup $group) use ($rows): array {
            return ['name' => $group->name, 'balance' => $group->combinedBalance($rows)];
        })->each(static function (array $item) use (&$sum): void {
            $sum = bcadd($sum, $item['balance'], 2);
        })->sort(static fn (array $a, array $b): int => bccomp($b['balance'], $a['balance'], 2))->values()
            ->map(static fn (array $item): array => [
                'name' => $item['name'],
                'balance' => $item['balance'],
                'share' => Money::share($item['balance'], $total),
            ]);

        return [$items, $sum, bcsub($sum, $total, 2)];
    }

    /**
     * @return ?array{date: ?Carbon, previous: ?Carbon, amount: string, percent: ?string}
     */
    private function findLargestStep(): ?array
    {
        if ($this->entries->count() < 2) {
            return null;
        }

        $best = null;
        foreach ($this->entries as $entry) {
            if ($entry['change'] === null) {
                continue;
            }
            if ($best === null || bccomp(ltrim($entry['change'], '-'), ltrim($best['change'], '-'), 2) > 0) {
                $best = $entry;
            }
        }

        if ($best === null || (float) $best['change'] == 0.0) {
            return null;
        }

        $index = $this->entries->search(static fn (array $e): bool => $e === $best);
        $previous = $index > 0 ? $this->entries[$index - 1] : null;

        return [
            'date' => $best['date'],
            'previous' => $previous['date'] ?? null,
            'amount' => $best['change'],
            'percent' => $previous === null ? null : Money::change($previous['balance'], $best['balance']),
        ];
    }
}
