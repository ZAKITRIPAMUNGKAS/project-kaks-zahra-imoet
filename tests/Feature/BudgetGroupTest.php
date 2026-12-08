<?php

namespace Tests\Feature;

use App\Models\BudgetGroup;
use App\Models\CategoryState;
use App\Models\Snapshot;
use App\Models\SnapshotRow;
use App\Models\User;
use App\Services\ExcelExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class BudgetGroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_budget_group_combines_balances_in_ui_and_excel_export(): void
    {
        $operator = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $reader = User::factory()->create(['role' => User::ROLE_VISITOR, 'is_active' => true]);

        $snap = Snapshot::create([
            'category' => 'BK',
            'period' => '2026-12',
            'effective_on' => '2026-12-08',
            'version_number' => 1,
            'is_active' => true,
            'kind' => 'efs',
            'source_filename' => 'efs.tsv',
            'file_hash' => hash('sha256', 'efs-group-test'),
            'total_balance' => '350.00',
            'published_by' => $operator->id,
            'published_at' => now(),
        ]);

        SnapshotRow::create([
            'snapshot_id' => $snap->id,
            'rekap_code' => 'BK-001',
            'efs_task_number' => '01.001',
            'account_name' => 'Operasional Wilayah',
            'balance_after_journal' => '125.00',
            'source' => 'efs',
        ]);
        SnapshotRow::create([
            'snapshot_id' => $snap->id,
            'rekap_code' => 'BK-002',
            'efs_task_number' => '01.002',
            'account_name' => 'Program Layanan',
            'balance_after_journal' => '225.00',
            'source' => 'efs',
        ]);
        CategoryState::updateOrCreate(['category' => 'BK'], ['active_snapshot_id' => $snap->id]);

        // Reader blocked from /grup-anggaran
        $this->actingAs($reader)->get('/grup-anggaran')->assertForbidden();

        // Operator creates a budget group combining BK-001 + BK-002
        $this->actingAs($operator)->post('/grup-anggaran', [
            'category' => 'BK',
            'name' => 'Gabungan Wilayah & Layanan',
            'rekap_codes' => ['BK-001', 'BK-002'],
        ])->assertRedirect('/grup-anggaran?category=BK');

        $this->assertDatabaseHas('budget_groups', [
            'category' => 'BK',
            'name' => 'Gabungan Wilayah & Layanan',
        ]);

        // Data saldo shows the combined group summary
        $this->actingAs($reader)
            ->get('/data-saldo')
            ->assertOk()
            ->assertSee('Gabungan Wilayah &amp; Layanan', false)
            ->assertSee('350,00');

        // Excel export includes 'Ringkasan Grup' sheet with combined total
        $xlsxPath = app(ExcelExporter::class)->exportSnapshotToTempFile($snap);
        try {
            $spreadsheet = IOFactory::load($xlsxPath);
            $groupSheet = $spreadsheet->getSheetByName('Ringkasan Grup');
            $this->assertNotNull($groupSheet);
            $this->assertSame('Gabungan Wilayah & Layanan', $groupSheet->getCell('A2')->getValue());
            $this->assertSame(350.0, (float) $groupSheet->getCell('D2')->getValue());
        } finally {
            @unlink($xlsxPath);
        }
    }
}
