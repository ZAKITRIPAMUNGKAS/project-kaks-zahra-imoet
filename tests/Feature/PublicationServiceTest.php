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
}
