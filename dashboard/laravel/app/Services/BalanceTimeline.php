<?php

namespace App\Services;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Balance per date: one published snapshot per balance date (the newest version on that day).
 */
class BalanceTimeline
{
    /**
     * @return Collection<int, Snapshot> ascending by date, re-indexed from 0
     */
    public function forCategory(string $category, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        return Snapshot::where('category', $category)
            ->orderByDesc('period')
            ->orderByDesc('version_number')
            ->get()
            ->filter(static function (Snapshot $snapshot) use ($from, $to): bool {
                $date = $snapshot->balanceDate();

                return $date !== null
                    && ($from === null || $date->gte($from->copy()->startOfDay()))
                    && ($to === null || $date->lte($to->copy()->startOfDay()));
            })
            ->unique(static fn (Snapshot $snapshot): string => $snapshot->balanceDate()->toDateString())
            ->sortBy(static fn (Snapshot $snapshot): string => $snapshot->balanceDate()->toDateString())
            ->values();
    }

    /**
     * Attach the change against the previous date of the same timeline.
     *
     * @param  Collection<int, Snapshot>  $timeline
     * @return Collection<int, array{snapshot: Snapshot, date: Carbon, balance: string, change: ?string}>
     */
    public function withChanges(Collection $timeline, ?Snapshot $before = null): Collection
    {
        $previous = $before?->total_balance;

        return $timeline->map(static function (Snapshot $snapshot) use (&$previous): array {
            $balance = (string) $snapshot->total_balance;
            $entry = [
                'snapshot' => $snapshot,
                'date' => $snapshot->balanceDate(),
                'balance' => $balance,
                'change' => $previous === null ? null : bcsub($balance, (string) $previous, 2),
            ];
            $previous = $balance;

            return $entry;
        })->values();
    }
}
