<?php

namespace Tests\Feature;

use App\Models\CategoryState;
use App\Models\Snapshot;
use App\Models\SnapshotRow;
use App\Models\User;
use App\Services\ExcelExporter;
use App\Services\PublicationService;
use App\Services\SpreadsheetReader;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ServiceInvariantsTest extends TestCase
{
    use RefreshDatabase;

    private const REKAP_CONFIG = ['sheet' => 'Saldo', 'header_row' => 1, 'code_col' => 'A', 'name_col' => 'B', 'balance_col' => 'C'];

    public function test_nested_parents_reconcile_against_leaves_and_are_not_added_twice(): void
    {
        $result = (new SpreadsheetReader)->parseEfs($this->efs([
            ['01.001.010', '6.25', '5.25'],
            ['01', '7.24', '6.25'],
            ['01-', '3.00', '3.00'],
            ['01.001', '6.25', '5.25'],
            ['01.002', '1.00', '1.00'],
            ['02.1', '-3.00', '-3.00'],
            ['02', '-3.00', '-3.00'],
        ]));

        $this->assertSame([], $result['errors']);
        $this->assertSame(['01.001.010', '01-', '01.002', '02.1'], array_column($result['rows'], 'task_number'));
        $this->assertSame(['01', '01.001', '02'], array_column($result['parents'], 'task_number'));
        $this->assertSame([2, 1, 1], array_column($result['parents'], 'detail_count'));
        $this->assertSame(['0.01', '0.00', '0.00'], array_column($result['parents'], 'difference_before'));
        $this->assertSame('3.25', $result['total_parent_after']);
        $this->assertSame('6.25', $result['total_detail_after']);
        $this->assertTrue($result['has_hierarchy_difference']);
    }

    public function test_efs_accepts_utf16le_terminal_columns_but_rejects_malformed_utf16(): void
    {
        $reader = new SpreadsheetReader;
        $text = str_replace("\n", "\t\r\n", $this->efs([['01.002', '-0.01', '9007199254740993.01']]))."\t\r\n";
        $bytes = "\xFF\xFE".mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $valid = $reader->parseEfs($bytes);

        $this->assertSame([], $valid['errors']);
        $this->assertSame('01.002', $valid['rows'][0]['task_number']);
        $this->assertSame('-0.01', $valid['rows'][0]['balance_before_journal']);
        $this->assertSame('9007199254740993.01', $valid['rows'][0]['balance_after_journal']);

        $name = mb_convert_encoding('Account 01.002', 'UTF-16LE', 'UTF-8');
        $invalid = $reader->parseEfs(str_replace($name, "\x00\xD8", $bytes));

        $this->assertSame([], $invalid['rows']);
        $this->assertCount(1, $invalid['errors']);
    }

    public function test_efs_draft_carries_the_exact_published_amount_without_a_new_journal_balance(): void
    {
        $service = app(PublicationService::class);
        $actor = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $mapping = $service->proposeMapping($actor, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '002', 'account_name' => 'Mapped alias'],
            ['efs_task_number' => '01.002', 'rekap_code' => '001'],
        ]);
        $service->activateMapping($actor, $mapping);
        $initial = $this->withRekap([
            ['001', 'Carry', '9007199254740993.01'],
            ['002', 'Replace', '0.00'],
        ], function (string $path) use ($service, $actor): Snapshot {
            return $service->publish($actor, $service->stageRekap($actor, 'BK', $path, 'initial.xls', self::REKAP_CONFIG));
        });

        $draft = $service->stageEfs($actor, 'BK', '2026-11', '2026-11-30', $this->efs([['01.001', '2.05', '1.25']]), 'efs.tsv');

        $carried = collect($draft->preview_rows)->firstWhere('rekap_code', '001');
        $this->assertSame('9007199254740993.01', $carried['balance_after_journal']);
        $this->assertNull($carried['balance_before_journal']);
        $this->assertSame('carried_forward', $carried['source']);
        $this->assertSame('9007199254740994.26', $draft->reconciliation['total_published']);

        $november = $service->publish($actor, $draft);
        $carriedRow = $november->rows->firstWhere('rekap_code', '001');
        $this->assertSame($initial->id, $carriedRow->origin_snapshot_id);
        $this->assertSame('initial', $carriedRow->origin_period);
        $this->assertSame(2, $carriedRow->source_row);
        $this->assertSame('9007199254740993.01', $carriedRow->balance_after_journal);

        $december = $service->stageEfs($actor, 'BK', '2026-12', '2026-12-31', $this->efs([['01.002', '4.00', '3.50']]), 'next.tsv');
        $previousEfs = $service->publish($actor, $december)->rows->firstWhere('rekap_code', '002');
        $this->assertSame($november->id, $previousEfs->origin_snapshot_id);
        $this->assertSame('2026-11', $previousEfs->origin_period);
        $this->assertSame('Account 01.001', $previousEfs->efs_task_name);
        $this->assertSame('Mapped alias', $previousEfs->account_name);
        $this->assertSame('2.05', $previousEfs->metrics['Funds Available (Sebelum Jurnal Manual)']);
        $this->assertNull($previousEfs->balance_before_journal);
    }

    public function test_efs_cannot_start_without_a_published_rekap(): void
    {
        $service = app(PublicationService::class);
        $actor = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $service->activateMapping($actor, $service->proposeMapping($actor, 'BL', [
            ['efs_task_number' => '02.001', 'rekap_code' => '001'],
        ]));

        $draft = $service->stageEfs($actor, 'BL', '2026-11', '2026-11-30', $this->efs([['02.001', '1.00', '1.00']]), 'efs.tsv');

        $this->assertFalse($draft->canPublish());
        $this->assertCount(1, $draft->blocking_errors);
    }

    public function test_reactivating_an_archived_mapping_with_a_stale_model_keeps_one_consistent_active_version(): void
    {
        $service = app(PublicationService::class);
        $actor = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $first = $service->activateMapping($actor, $service->proposeMapping($actor, 'BL', [
            ['efs_task_number' => '02.001', 'rekap_code' => '001'],
        ]));
        $second = $service->activateMapping($actor, $service->proposeMapping($actor, 'BL', [
            ['efs_task_number' => '02.001', 'rekap_code' => '002'],
        ]));

        $reinstated = $service->activateMapping($actor, $first);

        $this->assertSame('active', $reinstated->status);
        $this->assertSame('archived', $second->fresh()->status);
        $this->assertSame($reinstated->id, CategoryState::sole()->active_mapping_version_id);
    }

    public function test_rekap_blocks_amounts_when_the_sum_cannot_fit_the_published_total(): void
    {
        $service = app(PublicationService::class);
        $actor = User::factory()->create(['role' => User::ROLE_OPERATOR]);
        $this->withRekap([
            ['001', 'First', '500000000000000000.00'],
            ['002', 'Second', '500000000000000000.00'],
        ], function (string $path) use ($service, $actor): void {
            $draft = $service->stageRekap($actor, 'BK', $path, 'too-large.xls', self::REKAP_CONFIG);
            $this->assertSame('1000000000000000000.00', $draft->reconciliation['total_detail_after']);
            $this->assertFalse($draft->canPublish());
            $this->assertCount(1, $draft->blocking_errors);
        });
    }

    public function test_rekap_drafts_do_not_replace_the_published_configuration_or_overwrite_a_newer_basis(): void
    {
        $service = app(PublicationService::class);
        $actor = User::factory()->create(['role' => User::ROLE_OPERATOR]);
        $this->withRekap([['001', 'Balance', '10.10']], function (string $firstPath) use ($service, $actor): void {
            $first = $service->stageRekap($actor, 'BK', $firstPath, 'first.xls', self::REKAP_CONFIG);
            $this->withRekap([['002', 'Other balance', '20.20']], function (string $otherPath) use ($service, $actor, $first): void {
                $otherConfig = [...self::REKAP_CONFIG, 'subtotal_rows' => [2]];
                $stale = $service->stageRekap($actor, 'BK', $otherPath, 'other.xls', $otherConfig);
                $this->assertNull(CategoryState::sole()->rekap_column_config);
                $published = $service->publish($actor, $first);
                $this->assertSame(self::REKAP_CONFIG, CategoryState::sole()->rekap_column_config);

                try {
                    $service->publish($actor, $stale);
                    $this->fail('A rekap draft reviewed against an older basis was published.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('basis', $exception->errors());
                }
                $this->assertSame($published->id, Snapshot::where('is_active', true)->sole()->id);
            });

            $duplicate = $service->stageRekap($actor, 'BK', $firstPath, 'duplicate.xls', [
                ...self::REKAP_CONFIG,
                'code_col' => 'a',
                'subtotal_rows' => [],
            ]);
            $this->assertFalse($duplicate->canPublish());
            $this->assertCount(1, $duplicate->blocking_errors);
        });
    }

    public function test_rekap_preview_and_import_preserve_the_same_formatted_identifier(): void
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet()->setTitle('Saldo')->fromArray([['Kode', 'Nama', 'Saldo'], [12, 'Account', 20.25]]);
        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode('00000');
        $this->withWorkbook($workbook, function (string $path): void {
            $reader = new SpreadsheetReader;
            $preview = $reader->previewRekapSheet($path, 'Saldo');
            $this->assertSame('00012', $preview['rows'][1]['cells']['A']);
            $this->assertSame(2, $preview['total_rows']);
            $parsed = $reader->parseRekap($path, self::REKAP_CONFIG);
            $this->assertSame([], $parsed['errors']);
            $this->assertSame('00012', $parsed['rows'][0]['rekap_code']);
            $this->assertSame('20.25', $parsed['rows'][0]['balance_after_journal']);
        });
    }

    public function test_rekap_rejects_sparse_oversized_worksheets_without_silently_truncating_them(): void
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet()->setTitle('Saldo')->fromArray([['Kode', 'Nama', 'Saldo'], ['001', 'Balance', 1]]);
        $sheet->setCellValue('A10001', '002');
        $path = tempnam(sys_get_temp_dir(), 'serap-service-');
        try {
            (new Xlsx($workbook))->save($path);
            $parsed = (new SpreadsheetReader)->parseRekap($path, self::REKAP_CONFIG);

            $this->assertSame([], $parsed['rows']);
            $this->assertCount(1, $parsed['errors']);
        } finally {
            unlink($path);
            $workbook->disconnectWorksheets();
        }
    }

    public function test_export_preserves_text_and_uses_text_only_for_amounts_excel_cannot_represent(): void
    {
        $snapshot = new Snapshot(['category' => 'BK', 'period' => '2026-11', 'version_number' => 3]);
        $snapshot->setRelation('rows', new Collection([
            new SnapshotRow([
                'rekap_code' => '00012', 'efs_task_number' => '01.002', 'account_name' => '=1+1',
                'balance_before_journal' => '-100.25', 'balance_after_journal' => '9007199254740993.01', 'source' => 'efs',
            ]),
            new SnapshotRow([
                'rekap_code' => '00013', 'account_name' => 'Carried',
                'balance_before_journal' => null, 'balance_after_journal' => '20.50', 'source' => 'carried_forward',
            ]),
        ]));

        $path = (new ExcelExporter)->exportSnapshotToTempFile($snapshot);
        try {
            $workbook = IOFactory::load($path);
            $sheet = $workbook->getActiveSheet();
            $this->assertSame('00012', $sheet->getCell('A2')->getValue());
            $this->assertSame('01.002', $sheet->getCell('B2')->getValue());
            $this->assertSame('=1+1', $sheet->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            $this->assertSame(-100.25, $sheet->getCell('D2')->getValue());
            $this->assertSame('9007199254740993.01', $sheet->getCell('E2')->getValue());
            $this->assertNull($sheet->getCell('D3')->getValue());
            $this->assertSame(20.5, $sheet->getCell('E3')->getValue());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    private function efs(array $rows): string
    {
        $lines = [implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS)];
        foreach ($rows as [$code, $before, $after]) {
            $lines[] = implode("\t", [$code, 'Account '.$code, ...array_fill(0, 6, '0'), $before, '0', $after]);
        }

        return implode("\n", $lines);
    }

    private function withRekap(array $rows, callable $test): mixed
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet()->setTitle('Saldo')->fromArray([['Kode', 'Nama', 'Saldo']]);
        foreach ($rows as $index => [$code, $name, $balance]) {
            $row = $index + 2;
            $sheet->setCellValueExplicit('A'.$row, $code, DataType::TYPE_STRING);
            $sheet->setCellValue('B'.$row, $name);
            $sheet->setCellValueExplicit('C'.$row, $balance, DataType::TYPE_STRING);
        }

        return $this->withWorkbook($workbook, $test);
    }

    private function withWorkbook(Spreadsheet $workbook, callable $test): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'serap-service-');
        try {
            (new Xls($workbook))->save($path);

            return $test($path);
        } finally {
            unlink($path);
            $workbook->disconnectWorksheets();
        }
    }
}
