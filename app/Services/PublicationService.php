<?php

namespace App\Services;

use App\Models\CategoryState;
use App\Models\ImportDraft;
use App\Models\MappingVersion;
use App\Models\Snapshot;
use App\Models\SnapshotRow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicationService
{
    private const MAX_PUBLISHED_AMOUNT = '999999999999999999.99';

    public function __construct(
        private readonly SpreadsheetReader $reader
    ) {}

    public function ensureCategoryState(string $category): CategoryState
    {
        $category = strtoupper(trim($category));
        if (! in_array($category, CategoryState::CATEGORIES, true)) {
            throw ValidationException::withMessages([
                'category' => 'Kategori harus salah satu dari BK, BT, atau BL.',
            ]);
        }

        return CategoryState::firstOrCreate(['category' => $category]);
    }

    /**
     * Determine whether a value is spreadsheet formula text, such as "=SUM(AR3:AR90)", rather than data.
     */
    public static function isSpreadsheetFormula(string $value): bool
    {
        return str_starts_with(ltrim($value), '=');
    }

    /**
     * Block EFS rows whose Task Name is a ledger (SL) code that disagrees with the mapped rekap code.
     *
     * @param  list<array{task_number: string, task_name: string}>  $efsRows
     * @param  array<string, array{efs_task_number: string, rekap_code: string}>  $mappingByEfs
     * @return list<string>
     */
    private function ledgerCodeMismatchErrors(array $efsRows, array $mappingByEfs): array
    {
        $mappedRekapCodes = array_flip(array_column($mappingByEfs, 'rekap_code'));
        $mismatches = [];
        $shiftedCount = 0;

        foreach ($efsRows as $row) {
            $pair = $mappingByEfs[$row['task_number']] ?? null;
            $efsCode = trim($row['task_name']);
            if ($pair === null || ! self::isLedgerCode($efsCode) || ! self::isLedgerCode($pair['rekap_code'])
                || $efsCode === $pair['rekap_code']) {
                continue;
            }

            $mismatches[] = "{$row['task_number']}: EFS {$efsCode}, pemetaan {$pair['rekap_code']}";
            if (isset($mappedRekapCodes[$efsCode])) {
                $shiftedCount++;
            }
        }

        if ($mismatches === []) {
            return [];
        }

        $examples = implode('; ', array_slice($mismatches, 0, 5));
        $more = count($mismatches) > 5 ? ' dan '.(count($mismatches) - 5).' lainnya' : '';
        $hint = $shiftedCount > 0
            ? " {$shiftedCount} kode SL dari EFS ada di pasangan Task lain, kemungkinan pemetaan bergeser baris."
            : '';

        return [
            count($mismatches)." baris EFS memiliki kode SL berbeda dengan pemetaan aktif ({$examples}{$more}).{$hint} Perbaiki pemetaan sebelum menerbitkan.",
        ];
    }

    private static function isLedgerCode(string $value): bool
    {
        return preg_match('/\A[0-9]{6,}\z/', $value) === 1;
    }

    public function proposeMapping(User $actor, string $category, array $pairs): MappingVersion
    {
        $state = $this->ensureCategoryState($category);
        $cleanPairs = [];
        $seenEfs = [];
        $seenRekap = [];

        foreach ($pairs as $idx => $pair) {
            $efs = trim((string) ($pair['efs_task_number'] ?? ''));
            $rekap = trim((string) ($pair['rekap_code'] ?? ''));
            $name = trim((string) ($pair['account_name'] ?? ''));

            if ($efs === '' || $rekap === '') {
                continue;
            }
            if (isset($seenEfs[$efs])) {
                throw ValidationException::withMessages([
                    'pairs' => "Task Number EFS ganda pada pemetaan: {$efs} (baris ".($idx + 1).').',
                ]);
            }
            if (isset($seenRekap[$rekap])) {
                throw ValidationException::withMessages([
                    'pairs' => "Kode rekap ganda pada pemetaan: {$rekap} (baris ".($idx + 1).').',
                ]);
            }

            foreach ([$efs, $rekap, $name] as $value) {
                if (self::isSpreadsheetFormula($value)) {
                    throw ValidationException::withMessages([
                        'pairs' => 'Baris '.($idx + 1).": berisi teks rumus Excel ({$value}). Tempel nilai, bukan rumus, dan jangan sertakan baris total.",
                    ]);
                }
            }

            $seenEfs[$efs] = true;
            $seenRekap[$rekap] = true;
            $cleanPairs[] = [
                'efs_task_number' => $efs,
                'rekap_code' => $rekap,
                'account_name' => $name !== '' ? $name : $rekap,
            ];
        }

        if (count($cleanPairs) === 0) {
            throw ValidationException::withMessages([
                'pairs' => 'Minimal satu pasangan Task Number EFS ↔ Kode Rekap harus diisi.',
            ]);
        }

        return DB::transaction(function () use ($actor, $state, $cleanPairs): MappingVersion {
            CategoryState::whereKey($state->id)->lockForUpdate()->firstOrFail();
            $nextVersion = ((int) MappingVersion::where('category', $state->category)->max('version_number')) + 1;

            return MappingVersion::create([
                'category' => $state->category,
                'version_number' => $nextVersion,
                'status' => 'proposed',
                'pairs' => $cleanPairs,
                'created_by' => $actor->id,
            ]);
        });
    }

    public function activateMapping(User $admin, MappingVersion $mapping): MappingVersion
    {
        if (! $admin->isAdmin()) {
            abort(403, 'Hanya Admin yang dapat mengaktifkan versi pemetaan.');
        }

        return DB::transaction(function () use ($admin, $mapping): MappingVersion {
            $state = CategoryState::where('category', $mapping->category)->lockForUpdate()->firstOrFail();
            $mapping->refresh();

            MappingVersion::where('category', $mapping->category)
                ->whereKeyNot($mapping->id)
                ->where('status', 'active')
                ->update(['status' => 'archived']);

            $mapping->update([
                'status' => 'active',
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]);

            $state->update([
                'active_mapping_version_id' => $mapping->id,
            ]);

            return $mapping->fresh();
        });
    }

    public function stageRekap(
        User $actor,
        string $category,
        string $filePath,
        string $originalName,
        array $config
    ): ImportDraft {
        $state = $this->ensureCategoryState($category);
        $basis = $this->resolveBasisSnapshot($state->category, 'initial');
        if (! is_file($filePath) || ($fileHash = hash_file('sha256', $filePath)) === false) {
            throw ValidationException::withMessages(['file' => 'Berkas rekap tidak dapat dibaca.']);
        }
        $parsed = $this->reader->parseRekap($filePath, $config);
        $previewRows = array_map(static fn (array $r): array => [
            'rekap_code' => $r['rekap_code'],
            'efs_task_number' => null,
            'account_name' => $r['account_name'],
            'balance_before_journal' => null,
            'balance_after_journal' => $r['balance_after_journal'],
            'source' => 'rekap',
            'is_subtotal' => $r['is_subtotal'],
            'source_row' => $r['source_row'],
        ], $parsed['rows']);

        $totalBalance = '0.00';
        foreach ($previewRows as $r) {
            if (! $r['is_subtotal']) {
                $totalBalance = bcadd($totalBalance, $r['balance_after_journal'], 2);
            }
        }

        $errors = array_merge($parsed['errors'], $this->balanceErrors($previewRows, [$totalBalance]));
        if ($this->hasPublishedRekap($state->category, $fileHash, $config)) {
            $errors[] = 'Berkas rekap dengan konfigurasi kolom yang sama sudah pernah diterbitkan.';
        }

        return ImportDraft::create([
            'kind' => 'rekap',
            'category' => $state->category,
            'period' => 'initial',
            'effective_on' => null,
            'source_filename' => $originalName,
            'file_hash' => $fileHash,
            'mapping_version_id' => null,
            'basis_snapshot_id' => $basis?->id,
            'source_config' => $config,
            'status' => empty($errors) ? 'ready' : 'blocked',
            'blocking_errors' => $errors,
            'reconciliation' => [
                'total_detail_after' => $totalBalance,
                'total_parent_after' => null,
                'difference_after' => null,
                'has_hierarchy_difference' => false,
                'parents' => [],
            ],
            'preview_rows' => $previewRows,
            'created_by' => $actor->id,
        ]);
    }

    public function stageEfs(
        User $actor,
        string $category,
        string $period,
        string $effectiveOn,
        string $bytes,
        string $originalName
    ): ImportDraft {
        $state = $this->ensureCategoryState($category);
        $fileHash = hash('sha256', $bytes);
        $errors = [];

        $basis = $this->resolveBasisSnapshot($state->category, $period);
        $activeMapping = $state->activeMappingVersion;

        if ($activeMapping === null) {
            $errors[] = "Belum ada konfigurasi pemetaan aktif untuk kategori {$state->category}. Minta Admin mengaktifkan pemetaan terlebih dahulu.";
        } else {
            $duplicatePublished = Snapshot::where('category', $state->category)
                ->where('period', $period)
                ->where('file_hash', $fileHash)
                ->where('mapping_version_id', $activeMapping->id)
                ->exists();

            if ($duplicatePublished) {
                $errors[] = "Berkas EFS dengan hash dan versi pemetaan v{$activeMapping->version_number} yang sama sudah pernah diterbitkan untuk {$state->category} periode {$period}.";
            }
        }

        $parsed = $this->reader->parseEfs($bytes);
        $errors = array_merge($errors, $parsed['errors']);

        $mappingByEfs = [];
        if ($activeMapping !== null) {
            foreach ($activeMapping->pairs as $pair) {
                $mappingByEfs[$pair['efs_task_number']] = $pair;
            }
        }

        $errors = array_merge($errors, $this->ledgerCodeMismatchErrors($parsed['rows'], $mappingByEfs));

        $efsMappedByRekap = [];
        foreach ($parsed['rows'] as $row) {
            $taskNo = $row['task_number'];
            if ($activeMapping !== null && ! isset($mappingByEfs[$taskNo])) {
                $errors[] = "Baris EFS rincian belum dipetakan: {$taskNo} ({$row['task_name']}).";

                continue;
            }
            if (isset($mappingByEfs[$taskNo])) {
                $pair = $mappingByEfs[$taskNo];
                $efsMappedByRekap[$pair['rekap_code']] = [
                    'rekap_code' => $pair['rekap_code'],
                    'efs_task_number' => $taskNo,
                    'efs_task_name' => $row['task_name'],
                    'account_name' => $pair['account_name'] !== '' && ! self::isSpreadsheetFormula($pair['account_name']) ? $pair['account_name'] : $row['task_name'],
                    'balance_before_journal' => $row['balance_before_journal'],
                    'balance_after_journal' => $row['balance_after_journal'],
                    'source' => 'efs',
                    'is_subtotal' => false,
                    'source_row' => $row['source_row'],
                    'origin_period' => $period,
                    'metrics' => $row['metrics'],
                ];
            }
        }

        $previewRows = [];
        $usedRekap = [];
        $tasksInFile = array_flip(array_column($parsed['rows'], 'task_number'));

        if ($basis !== null) {
            $basis->loadMissing('rows');
            foreach ($basis->rows as $basisRow) {
                if ($basisRow->is_subtotal) {
                    continue;
                }
                $code = $basisRow->rekap_code;
                if (! isset($efsMappedByRekap[$code])
                    && $basisRow->efs_task_number !== null
                    && isset($tasksInFile[$basisRow->efs_task_number])) {
                    // The task's balance is already in this file under its current code; carrying it would count it twice.
                    continue;
                }
                if (isset($efsMappedByRekap[$code])) {
                    $previewRows[] = $efsMappedByRekap[$code];
                    $usedRekap[$code] = true;
                } else {
                    $previewRows[] = [
                        'rekap_code' => $code,
                        'efs_task_number' => $basisRow->efs_task_number,
                        'efs_task_name' => $basisRow->efs_task_name,
                        'account_name' => $basisRow->account_name,
                        'balance_before_journal' => null,
                        'balance_after_journal' => bcadd((string) $basisRow->balance_after_journal, '0', 2),
                        'source' => 'carried_forward',
                        'is_subtotal' => false,
                        'source_row' => $basisRow->source_row,
                        'origin_period' => $basisRow->origin_period ?? ($basisRow->source !== 'carried_forward' ? $basis->period : null),
                        'origin_snapshot_id' => $basisRow->origin_snapshot_id ?? ($basisRow->source !== 'carried_forward' ? $basis->id : null),
                        'metrics' => $basisRow->metrics,
                    ];
                }
            }
        }

        foreach ($efsMappedByRekap as $code => $row) {
            if (! isset($usedRekap[$code])) {
                $previewRows[] = $row;
            }
        }

        $totalPublished = '0.00';
        foreach ($previewRows as $r) {
            $totalPublished = bcadd($totalPublished, $r['balance_after_journal'], 2);
        }
        $errors = array_merge($errors, $this->balanceErrors($previewRows, [
            $totalPublished, $parsed['total_parent_after'], $parsed['difference_after'],
        ]));

        return ImportDraft::create([
            'kind' => 'efs',
            'category' => $state->category,
            'period' => $period,
            'effective_on' => $effectiveOn,
            'source_filename' => $originalName,
            'file_hash' => $fileHash,
            'mapping_version_id' => $activeMapping?->id,
            'basis_snapshot_id' => $basis?->id,
            'status' => empty($errors) ? 'ready' : 'blocked',
            'blocking_errors' => $errors,
            'reconciliation' => [
                'total_published' => $totalPublished,
                'total_detail_after' => $parsed['total_detail_after'],
                'total_parent_after' => $parsed['total_parent_after'],
                'difference_after' => $parsed['difference_after'],
                'has_hierarchy_difference' => $parsed['has_hierarchy_difference'],
                'parents' => $parsed['parents'],
                'detail_count' => $parsed['detail_count'],
                'parent_count' => $parsed['parent_count'],
            ],
            'preview_rows' => $previewRows,
            'created_by' => $actor->id,
        ]);
    }

    public function publish(User $actor, ImportDraft $draft, bool $acknowledgeDifferences = false): Snapshot
    {
        if (! $actor->isAdmin()) {
            abort(403, 'Hanya Admin yang dapat menerbitkan saldo.');
        }

        return DB::transaction(function () use ($actor, $draft, $acknowledgeDifferences): Snapshot {
            $state = CategoryState::where('category', $draft->category)->lockForUpdate()->firstOrFail();
            $freshDraft = ImportDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();

            if (! $freshDraft->canPublish()) {
                throw ValidationException::withMessages([
                    'draft' => 'Draf tidak dapat diterbitkan karena memiliki kesalahan pemblokir atau sudah diterbitkan.',
                ]);
            }

            if ($freshDraft->kind === 'efs') {
                if ((int) $state->active_mapping_version_id !== (int) $freshDraft->mapping_version_id) {
                    throw ValidationException::withMessages([
                        'mapping' => 'Konfigurasi pemetaan aktif telah berubah sejak draf dibuat. Silakan unggah/tinjau ulang.',
                    ]);
                }
            }

            $currentBasis = $this->resolveBasisSnapshot($freshDraft->category, $freshDraft->period);
            $reviewedBasisId = $freshDraft->basis_snapshot_id;
            if ($currentBasis?->id !== ($reviewedBasisId === null ? null : (int) $reviewedBasisId)) {
                throw ValidationException::withMessages([
                    'basis' => 'Snapshot basis telah berubah sejak draf dibuat. Silakan tinjau ulang draf baru.',
                ]);
            }
            if ($freshDraft->kind === 'rekap' && $freshDraft->source_config === null) {
                throw ValidationException::withMessages(['draft' => 'Konfigurasi kolom draf tidak tersedia. Silakan unggah ulang.']);
            }

            if ($freshDraft->kind === 'efs') {
                $duplicatePublished = Snapshot::where('category', $freshDraft->category)
                    ->where('period', $freshDraft->period)
                    ->where('file_hash', $freshDraft->file_hash)
                    ->where('mapping_version_id', $freshDraft->mapping_version_id)
                    ->exists();

                if ($duplicatePublished) {
                    throw ValidationException::withMessages([
                        'duplicate' => 'Berkas dengan hash dan versi pemetaan yang sama sudah diterbitkan untuk periode ini.',
                    ]);
                }

                $hasDiff = (bool) ($freshDraft->reconciliation['has_hierarchy_difference'] ?? false);
                if ($hasDiff && ! $acknowledgeDifferences) {
                    throw ValidationException::withMessages([
                        'acknowledge' => 'Terdapat selisih antara alokasi dan jumlah saldo rincian. Centang pengakuan selisih sebelum menerbitkan.',
                    ]);
                }
            } elseif ($this->hasPublishedRekap($freshDraft->category, $freshDraft->file_hash, $freshDraft->source_config)) {
                throw ValidationException::withMessages([
                    'duplicate' => 'Berkas rekap dengan konfigurasi kolom yang sama sudah pernah diterbitkan.',
                ]);
            }

            $nextVersion = ((int) Snapshot::where('category', $freshDraft->category)
                ->where('period', $freshDraft->period)
                ->max('version_number')) + 1;

            $totalBalance = '0.00';
            foreach ($freshDraft->preview_rows as $row) {
                if (! ($row['is_subtotal'] ?? false)) {
                    $totalBalance = bcadd($totalBalance, (string) $row['balance_after_journal'], 2);
                }
            }
            $reconciliation = $freshDraft->reconciliation;
            $balanceErrors = $this->balanceErrors($freshDraft->preview_rows, [
                $totalBalance, $reconciliation['total_parent_after'] ?? null, $reconciliation['difference_after'] ?? null,
            ]);
            if ($balanceErrors !== []) {
                throw ValidationException::withMessages(['draft' => $balanceErrors]);
            }

            Snapshot::where('category', $freshDraft->category)
                ->where('period', $freshDraft->period)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $now = now();
            $hasDiff = (bool) ($freshDraft->reconciliation['has_hierarchy_difference'] ?? false);

            $snapshot = Snapshot::create([
                'category' => $freshDraft->category,
                'period' => $freshDraft->period,
                'effective_on' => $freshDraft->effective_on,
                'version_number' => $nextVersion,
                'is_active' => true,
                'kind' => $freshDraft->kind,
                'source_filename' => $freshDraft->source_filename,
                'file_hash' => $freshDraft->file_hash,
                'basis_snapshot_id' => $freshDraft->basis_snapshot_id,
                'mapping_version_id' => $freshDraft->mapping_version_id,
                'source_config' => $freshDraft->source_config,
                'draft_id' => $freshDraft->id,
                'total_balance' => $totalBalance,
                'parent_total' => $freshDraft->reconciliation['total_parent_after'] ?? null,
                'difference_amount' => $freshDraft->reconciliation['difference_after'] ?? null,
                'difference_acknowledged' => $hasDiff ? $acknowledgeDifferences : false,
                'acknowledged_by' => ($hasDiff && $acknowledgeDifferences) ? $actor->id : null,
                'acknowledged_at' => ($hasDiff && $acknowledgeDifferences) ? $now : null,
                'published_by' => $actor->id,
                'published_at' => $now,
            ]);

            $rowsToInsert = [];
            foreach ($freshDraft->preview_rows as $row) {
                $isCarried = $row['source'] === 'carried_forward';
                $rowsToInsert[] = [
                    'snapshot_id' => $snapshot->id,
                    'rekap_code' => $row['rekap_code'],
                    'efs_task_number' => $row['efs_task_number'] ?? null,
                    'efs_task_name' => $row['efs_task_name'] ?? null,
                    'account_name' => $row['account_name'],
                    'balance_before_journal' => $row['balance_before_journal'] ?? null,
                    'balance_after_journal' => $row['balance_after_journal'],
                    'source' => $row['source'],
                    'is_subtotal' => (bool) ($row['is_subtotal'] ?? false),
                    'source_row' => $row['source_row'] ?? null,
                    'origin_period' => $isCarried ? ($row['origin_period'] ?? null) : $snapshot->period,
                    'origin_snapshot_id' => $isCarried ? ($row['origin_snapshot_id'] ?? null) : $snapshot->id,
                    'metrics' => isset($row['metrics']) ? json_encode($row['metrics'], JSON_THROW_ON_ERROR) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (count($rowsToInsert) === 500) {
                    SnapshotRow::insert($rowsToInsert);
                    $rowsToInsert = [];
                }
            }
            if (! empty($rowsToInsert)) {
                SnapshotRow::insert($rowsToInsert);
            }

            $currentActive = $state->activeSnapshot;
            $shouldUpdateState = $currentActive === null
                || $freshDraft->period === $currentActive->period
                || ($currentActive->period === 'initial' && $freshDraft->period !== 'initial')
                || ($freshDraft->period !== 'initial' && strcmp($freshDraft->period, $currentActive->period) >= 0);

            $stateChanges = [];
            if ($shouldUpdateState) {
                $stateChanges['active_snapshot_id'] = $snapshot->id;
            }
            if ($freshDraft->kind === 'rekap') {
                $stateChanges['rekap_column_config'] = $freshDraft->source_config;
            }
            if ($stateChanges !== []) {
                $state->update($stateChanges);
            }

            $freshDraft->update([
                'status' => 'published',
                'published_at' => $now,
            ]);

            return $snapshot->load('rows');
        });
    }

    public function resolveBasisSnapshot(string $category, string $period): ?Snapshot
    {
        $samePeriod = Snapshot::where('category', $category)
            ->where('period', $period)
            ->where('is_active', true)
            ->first();

        if ($samePeriod !== null || $period === 'initial') {
            return $samePeriod;
        }

        $priorPeriod = Snapshot::where('category', $category)
            ->where('is_active', true)
            ->where('period', '!=', 'initial')
            ->where('period', '<', $period)
            ->orderByDesc('period')
            ->first();

        if ($priorPeriod !== null) {
            return $priorPeriod;
        }

        return Snapshot::where('category', $category)
            ->where('period', 'initial')
            ->where('is_active', true)
            ->first();
    }

    private function hasPublishedRekap(string $category, string $fileHash, array $config): bool
    {
        $configKey = $this->rekapConfigKey($config);

        return Snapshot::where('category', $category)
            ->where('period', 'initial')
            ->where('file_hash', $fileHash)
            ->get(['source_config'])
            ->contains(fn (Snapshot $snapshot): bool => $snapshot->source_config === null
                || $this->rekapConfigKey($snapshot->source_config) === $configKey);
    }

    private function rekapConfigKey(array $config): array
    {
        $subtotals = array_unique(array_map('intval', $config['subtotal_rows'] ?? []));
        sort($subtotals, SORT_NUMERIC);

        return [
            (string) ($config['sheet'] ?? ''),
            (int) ($config['header_row'] ?? 0),
            strtoupper(trim((string) ($config['code_col'] ?? ''))),
            strtoupper(trim((string) ($config['name_col'] ?? ''))),
            strtoupper(trim((string) ($config['balance_col'] ?? ''))),
            $subtotals,
        ];
    }

    private function balanceErrors(array $rows, array $totals): array
    {
        $errors = [];
        foreach ($rows as $row) {
            if (! $this->fitsPublishedAmount($row['balance_after_journal'])
                || ! $this->fitsPublishedAmount($row['balance_before_journal'] ?? null)) {
                $errors[] = "Saldo untuk kode {$row['rekap_code']} melebihi batas penyimpanan.";
            }
        }
        foreach ($totals as $total) {
            if (! $this->fitsPublishedAmount($total)) {
                $errors[] = 'Total atau selisih saldo melebihi batas penyimpanan.';
                break;
            }
        }

        return $errors;
    }

    private function fitsPublishedAmount(?string $amount): bool
    {
        return $amount === null || bccomp(ltrim($amount, '-'), self::MAX_PUBLISHED_AMOUNT, 2) <= 0;
    }
}
