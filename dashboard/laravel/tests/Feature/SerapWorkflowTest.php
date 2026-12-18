<?php

namespace Tests\Feature;

use App\Models\ImportDraft;
use App\Models\MappingVersion;
use App\Models\Snapshot;
use App\Models\User;
use App\Services\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

class SerapWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_detail_uses_the_selected_published_version_not_the_current_one(): void
    {
        $visitor = User::factory()->create(['role' => User::ROLE_VISITOR]);
        $data = [
            'category' => 'BL', 'period' => '2026-11', 'effective_on' => '2026-11-30',
            'kind' => 'efs', 'source_filename' => 'synthetic.tsv', 'file_hash' => str_repeat('f', 64),
            'published_by' => $visitor->id, 'published_at' => now(),
        ];
        $old = Snapshot::create($data + ['version_number' => 1, 'total_balance' => '12.34', 'is_active' => false]);
        $new = Snapshot::create($data + ['version_number' => 2, 'total_balance' => '56.78', 'is_active' => true]);
        Snapshot::create(array_replace($data, ['category' => 'BK', 'period' => '2026-10'], [
            'version_number' => 1, 'total_balance' => '98.76', 'is_active' => true,
        ]));
        Snapshot::create(array_replace($data, ['category' => 'BK'], [
            'version_number' => 1, 'total_balance' => '23.45', 'is_active' => true,
        ]));
        $previous = Snapshot::create(array_replace($data, [
            'period' => '2026-10', 'effective_on' => '2026-10-31',
            'version_number' => 1, 'total_balance' => '10.00', 'is_active' => true,
        ]));
        $previous->rows()->create([
            'rekap_code' => 'BL-001', 'account_name' => 'Akun sintetis',
            'balance_before_journal' => '10.00', 'balance_after_journal' => '10.00', 'source' => 'efs',
        ]);
        $row = $old->rows()->create([
            'rekap_code' => 'BL-001', 'efs_task_number' => '03.001', 'account_name' => 'Akun sintetis',
            'balance_before_journal' => '10.00', 'balance_after_journal' => '12.34', 'source' => 'efs',
        ]);
        $old->rows()->create([
            'rekap_code' => 'BL-TOTAL', 'account_name' => 'Subtotal sintetis',
            'balance_before_journal' => '10.00', 'balance_after_journal' => '12.34', 'source' => 'efs',
            'is_subtotal' => true,
        ]);

        $this->get("/saldo/{$old->id}/akun/{$row->id}")->assertRedirect(route('login'));
        $this->actingAs($visitor)->get("/saldo/{$old->id}/akun/{$row->id}")
            ->assertOk()->assertSee('12,34')->assertSee('03.001')->assertSee('synthetic.tsv');
        $this->get("/saldo/{$new->id}/akun/{$row->id}")->assertNotFound();
        $this->get(route('dashboard', ['snapshot' => $old->id]))
            ->assertOk()->assertSee('Rp 12,34')->assertSee('Rp 23,45')
            ->assertDontSee('Rp 56,78')->assertDontSee('Rp 98,76')
            ->assertSee('+23,4%')
            ->assertSee('<select name="snapshot"', false)
            ->assertSee('v02 (Terbit)')
            ->assertSee(route('dashboard', ['category' => 'BK', 'period' => '2026-11']))
            ->assertSee('Okt 2026: Rp 10')
            ->assertSee('1 akun berubah setelah jurnal.')
            ->assertDontSee('Akun berubah per periode')
            ->assertDontSee('Akun terbit')
            ->assertSee('Rekonsiliasi saldo')
            ->assertSee('Alokasi')
            ->assertSee('Terpakai')
            ->assertDontSee('Saldo induk')
            ->assertSee('Rincian saldo')
            ->assertViewHas('versions', fn ($versions) => $versions->modelKeys() === [$new->id, $old->id])
            ->assertViewHas('categoryChanges', fn ($changes) => $changes['BL'] === '23.4' && $changes['BT'] === null)
            ->assertViewHas('updatedCount', 1);

        $this->get(route('dashboard', ['snapshot' => $previous->id]))
            ->assertOk()
            ->assertSee('Rekonsiliasi saldo')
            ->assertSee('Alokasi')
            ->assertSee('Terpakai')
            ->assertDontSee('Saldo induk')
            ->assertDontSee('id="serap-insight-title"', false);

        $this->get(route('dashboard', ['category' => 'BT', 'period' => '2026-11']))
            ->assertOk()
            ->assertSee('Belum ada saldo yang diterbitkan untuk kategori Beban Teknologi dan Telekomunikasi (BT) · November 2026.')
            ->assertSee('Rp 23,45')
            ->assertDontSee('Rp 98,76')
            ->assertDontSee('Ekspor Excel');
    }

    public function test_only_unpublished_drafts_can_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $visitor = User::factory()->create(['role' => User::ROLE_VISITOR]);
        $fields = [
            'kind' => 'efs', 'category' => 'BL', 'period' => '2026-11',
            'source_filename' => 'synthetic.tsv', 'file_hash' => str_repeat('f', 64),
            'blocking_errors' => [], 'reconciliation' => [], 'preview_rows' => [], 'created_by' => $admin->id,
        ];
        $draft = ImportDraft::create($fields + ['status' => 'blocked']);
        $published = ImportDraft::create($fields + ['status' => 'published']);

        $this->actingAs($visitor)->delete("/impor/draf/{$draft->id}")->assertForbidden();
        $this->actingAs($admin)->from(route('import.review', $published))
            ->delete("/impor/draf/{$published->id}")->assertSessionHasErrors('draft');
        $this->assertModelExists($published);
        $this->delete("/impor/draf/{$draft->id}")->assertRedirect(route('import.efs', ['category' => 'BL']));
        $this->assertModelMissing($draft);
    }

    public function test_admin_can_review_publish_and_visitor_can_open_and_export_the_result(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $visitor = User::factory()->create(['role' => User::ROLE_VISITOR]);

        $this->actingAs($admin)->get(route('users.index'))->assertOk();
        $this->get(route('mapping.index'))->assertOk();
        $this->post(route('mapping.store'), ['category' => 'BT', 'pairs_text' => "02.001\tBT-001\tJaringan"])->assertRedirect();
        $this->post(route('mapping.activate', MappingVersion::sole()))->assertRedirect();

        $this->actingAs($admin)->get(route('import.rekap', ['category' => 'BT']))->assertOk();
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->setTitle('Saldo')->fromArray([['Kode', 'Nama', 'Saldo'], ['BT-001', 'Jaringan', 95]]);
        $file = tempnam(sys_get_temp_dir(), 'serap-rekap-');
        try {
            (new Xls($workbook))->save($file);
            $upload = UploadedFile::fake()->createWithContent('rekap.xls', file_get_contents($file));
            $this->post(route('import.rekap.upload'), ['category' => 'BT', 'rekap_file' => $upload])->assertRedirect();
            $this->post(route('import.rekap.sheet'), ['sheet' => 'Saldo'])->assertRedirect();
            $this->post(route('import.rekap.stage'), ['sheet' => 'Saldo', 'header_row' => 1, 'code_col' => 'A', 'name_col' => 'B', 'balance_col' => 'C'])->assertRedirect();
            $this->post(route('import.publish', ImportDraft::sole()))->assertRedirect();
        } finally {
            unlink($file);
            $workbook->disconnectWorksheets();
        }

        $this->get(route('import.efs', ['category' => 'BT']))->assertOk();
        $tsv = implode("\n", [implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS), implode("\t", ['02', 'Induk', ...array_fill(0, 9, '110.00')]), implode("\t", ['02.001', 'Jaringan', ...array_fill(0, 9, '100.25')])]);
        $this->post(route('import.efs.store'), [
            'category' => 'BT', 'period' => '2026-11', 'effective_on' => '2026-11-30',
            'efs_file' => UploadedFile::fake()->createWithContent('efs.tsv', $tsv),
        ])->assertRedirect();
        $draft = ImportDraft::where('kind', 'efs')->sole();
        $this->get(route('import.review', $draft))->assertOk()->assertSee('BT-001')->assertSee('acknowledge_differences');
        $this->post(route('import.publish', $draft))->assertSessionHasErrors('acknowledge');
        $this->assertDatabaseMissing('snapshots', ['period' => '2026-11']);
        $this->post(route('import.publish', $draft), ['acknowledge_differences' => '1'])->assertRedirect();
        $snapshot = Snapshot::where('period', '2026-11')->sole();
        $row = $snapshot->rows()->sole();

        $this->actingAs($visitor)->get(route('import.review', $draft))->assertForbidden();
        $this->post(route('import.publish', $draft))->assertForbidden();
        $this->get(route('dashboard', ['snapshot' => $snapshot->id, 'q' => '02.001']))->assertOk()->assertSee('BT-001');
        $this->get(route('history', ['category' => 'BT']))->assertOk()->assertSee('2026-11');
        $detail = "/saldo/{$snapshot->id}/akun/{$row->id}";
        $this->get($detail)->assertOk()->assertSee('Jaringan')->assertSee('100,25')->assertSee('efs.tsv');
        $initial = Snapshot::where('period', 'initial')->sole();
        $this->get("/saldo/{$initial->id}/akun/{$row->id}")->assertNotFound();
        $response = $this->get(route('export', $snapshot))->assertOk()->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $export = IOFactory::load($path);
            $sheet = $export->getActiveSheet();
            $task = $sheet->getCell(Coordinate::stringFromColumnIndex(2).'2');
            $this->assertSame('02.001', $task->getValue());
            $this->assertSame('s', $task->getDataType());
            $export->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }
}
