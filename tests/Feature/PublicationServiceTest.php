<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PublicationService;
use App\Services\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PublicationServiceTest extends TestCase
{
    use RefreshDatabase;

    private PublicationService $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(PublicationService::class);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    }

    public function test_full_rekap_mapping_efs_and_atomic_publication_with_carried_forward(): void
    {
        // 1. Stage & publish initial rekap
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Kode', 'Nama', 'Saldo'],
            ['BK-001', 'Operasional', 100.00],
            ['BK-002', 'Layanan', 200.00],
        ], null, 'A1');
        $tmp = tempnam(sys_get_temp_dir(), 'rekap_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        try {
            $rekapDraft = $this->service->stageRekap($this->admin, 'BK', $tmp, 'rekap.xlsx', [
                'sheet' => 'Worksheet',
                'header_row' => 1,
                'code_col' => 'A',
                'name_col' => 'B',
                'balance_col' => 'C',
                'subtotal_rows' => [],
            ]);
            $rekapSnap = $this->service->publish($this->admin, $rekapDraft);
            $this->assertSame('300.00', number_format((float) $rekapSnap->total_balance, 2, '.', ''));
        } finally {
            @unlink($tmp);
        }

        // 2. Propose & activate mapping (only BK-001 mapped; BK-002 will be carried forward)
        $mapping = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => 'BK-001', 'account_name' => 'Operasional'],
        ]);
        $this->service->activateMapping($this->admin, $mapping);

        // 3. Stage EFS with parent-detail difference
        $header = implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS);
        $efs = $header."\n"
            .implode("\t", ['01', 'Induk', '500', '0', '0', '0', '0', '0', '160.00', '0', '160.00'])."\n"
            .implode("\t", ['01.001', 'Operasional', '500', '0', '0', '0', '0', '0', '150.00', '0', '150.00']);

        $efsDraft = $this->service->stageEfs($this->admin, 'BK', '2026-11', '2026-11-30', $efs, 'efs.tsv');
        $this->assertTrue($efsDraft->canPublish());

        // 4. Reject publish without acknowledgement
        try {
            $this->service->publish($this->admin, $efsDraft, false);
            $this->fail('Seharusnya melempar ValidationException karena selisih belum diakui.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('acknowledge', $e->errors());
        }

        // 5. Publish with acknowledgement
        $snap = $this->service->publish($this->admin, $efsDraft, true);
        $this->assertSame('350.00', number_format((float) $snap->total_balance, 2, '.', ''));
        $this->assertTrue($snap->difference_acknowledged);
        $this->assertSame(2, $snap->rows->count());
        $this->assertSame('carried_forward', $snap->rows->firstWhere('rekap_code', 'BK-002')->source);

        // 6. Reject duplicate EFS import with same hash & mapping
        $dupDraft = $this->service->stageEfs($this->admin, 'BK', '2026-11', '2026-11-30', $efs, 'efs.tsv');
        $this->assertFalse($dupDraft->canPublish());
        $this->assertNotEmpty($dupDraft->blocking_errors);
    }

    public function test_mapping_proposal_rejects_spreadsheet_formula_text(): void
    {
        try {
            $this->service->proposeMapping($this->admin, 'BK', [
                ['efs_task_number' => '01.001', 'rekap_code' => '3709367291', 'account_name' => '=SUM(AR3:AR90)'],
            ]);
            $this->fail('Seharusnya menolak teks rumus Excel.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('rumus', $e->errors()['pairs'][0]);
        }

        $this->assertDatabaseCount('mapping_versions', 0);
    }

    public function test_efs_staging_blocks_mapping_shifted_against_efs_ledger_codes(): void
    {
        $mapping = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '3709367291', 'account_name' => 'Total'],
            ['efs_task_number' => '01.002', 'rekap_code' => '5060030001', 'account_name' => 'Beban Kertas'],
            ['efs_task_number' => '01.003', 'rekap_code' => '5060030002', 'account_name' => 'Beban Formulir'],
        ]);
        $this->service->activateMapping($this->admin, $mapping);

        $draft = $this->service->stageEfs($this->admin, 'BK', '2026-11', '2026-11-30', $this->efsText([
            ['01.001', '5060030001', '100.00'],
            ['01.002', '5060030002', '200.00'],
            ['01.003', '5060090001', '300.00'],
        ]), 'efs.tsv');

        $this->assertFalse($draft->canPublish());
        $message = implode("\n", $draft->blocking_errors);
        $this->assertStringContainsString('3 baris EFS', $message);
        $this->assertStringContainsString('01.001: EFS 5060030001, pemetaan 3709367291', $message);
        $this->assertStringContainsString('bergeser', $message);
    }

    public function test_efs_staging_accepts_matching_ledger_codes_and_non_code_task_names(): void
    {
        $mapping = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '5060030001', 'account_name' => 'Beban Kertas'],
            ['efs_task_number' => '01.002', 'rekap_code' => 'BK-002', 'account_name' => 'Layanan'],
            ['efs_task_number' => '01.003', 'rekap_code' => '5060030003', 'account_name' => 'Pos'],
        ]);
        $this->service->activateMapping($this->admin, $mapping);

        $draft = $this->service->stageEfs($this->admin, 'BK', '2026-11', '2026-11-30', $this->efsText([
            ['01.001', '5060030001', '100.00'],
            ['01.002', '5060030002', '200.00'],
            ['01.003', 'Beban Benda Pos', '300.00'],
        ]), 'efs.tsv');

        $this->assertTrue($draft->canPublish(), implode("\n", $draft->blocking_errors));
    }

    public function test_remapped_efs_task_is_not_carried_forward_under_its_old_code(): void
    {
        $shifted = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '3709367291', 'account_name' => 'Total lama'],
            ['efs_task_number' => '01.002', 'rekap_code' => '5060030001', 'account_name' => 'Beban Kertas'],
        ]);
        $this->service->activateMapping($this->admin, $shifted);
        $efs = $this->efsText([['01.001', 'Beban Kertas', '100.00'], ['01.002', 'Beban Formulir', '200.00']]);
        $first = $this->service->stageEfs($this->admin, 'BK', '2026-12', '2026-12-09', $efs, 'efs-lama.tsv');
        $this->service->publish($this->admin, $first, true);

        $fixed = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '5060030001', 'account_name' => 'Beban Kertas'],
            ['efs_task_number' => '01.002', 'rekap_code' => '5060030002', 'account_name' => 'Beban Formulir'],
        ]);
        $this->service->activateMapping($this->admin, $fixed);
        $second = $this->service->stageEfs($this->admin, 'BK', '2026-12', '2026-12-14', $efs, 'efs-baru.tsv');
        $snapshot = $this->service->publish($this->admin, $second, true);

        $this->assertSame('300.00', number_format((float) $snapshot->total_balance, 2, '.', ''));
        $this->assertNull($snapshot->rows->firstWhere('rekap_code', '3709367291'));
        $this->assertSame(['5060030001', '5060030002'], $snapshot->rows->pluck('rekap_code')->sort()->values()->all());
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $rows
     */
    private function efsText(array $rows): string
    {
        $lines = [implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS)];
        foreach ($rows as [$taskNumber, $taskName, $balance]) {
            $lines[] = implode("\t", [$taskNumber, $taskName, $balance, '0', '0', '0', '0', '0', $balance, '0', $balance]);
        }

        return implode("\n", $lines);
    }

    public function test_publication_ignores_formula_text_from_legacy_mapping_name(): void
    {
        $mapping = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '5060990012', 'account_name' => 'Sementara'],
        ]);
        $mapping->forceFill(['pairs' => [
            ['efs_task_number' => '01.001', 'rekap_code' => '5060990012', 'account_name' => '=SUM(AR3:AR90)'],
        ]])->save();
        $this->service->activateMapping($this->admin, $mapping);

        $header = implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS);
        $efs = $header."\n".implode("\t", ['01.001', 'Beban Software', '500', '0', '0', '0', '0', '0', '150.00', '0', '150.00']);
        $draft = $this->service->stageEfs($this->admin, 'BK', '2026-11', '2026-11-30', $efs, 'efs.tsv');
        $snapshot = $this->service->publish($this->admin, $draft, true);

        $this->assertSame('Beban Software', $snapshot->rows->firstWhere('rekap_code', '5060990012')->account_name);
    }
}
