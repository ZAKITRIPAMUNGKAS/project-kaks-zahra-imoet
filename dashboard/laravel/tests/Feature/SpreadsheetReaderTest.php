<?php

namespace Tests\Feature;

use App\Services\SpreadsheetReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SpreadsheetReaderTest extends TestCase
{
    private SpreadsheetReader $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new SpreadsheetReader;
    }

    public function test_parses_utf16le_and_utf8_bom_with_hierarchy_and_exact_decimals(): void
    {
        $header = implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS)."\t";
        $rows = [
            implode("\t", ['01', 'Induk Wilayah', '1000.00', '0', '0', '0', '0', '0', '500.00', '0', '500.00', '']),
            implode("\t", ['01.001', 'Rincian A', '600.00', '0', '0', '0', '0', '0', '200.00', '0', '200.00', '']),
            implode("\t", ['01.002', 'Rincian B', '400.00', '0', '0', '0', '0', '0', '250.50', '0', '250.50', '']),
        ];
        $tsv = $header."\r\n".implode("\r\n", $rows);

        // UTF-16LE with BOM
        $utf16 = "\xFF\xFE".mb_convert_encoding($tsv, 'UTF-16LE', 'UTF-8');
        $res16 = $this->reader->parseEfs($utf16);

        $this->assertSame([], $res16['errors']);
        $this->assertSame(1, $res16['parent_count']);
        $this->assertSame(2, $res16['detail_count']);
        $this->assertSame('450.50', $res16['total_detail_after']);
        $this->assertSame('500.00', $res16['total_parent_after']);
        $this->assertSame('-49.50', $res16['difference_after']);
        $this->assertTrue($res16['has_hierarchy_difference']);

        // UTF-8 with BOM
        $utf8 = "\xEF\xBB\xBF".$tsv;
        $res8 = $this->reader->parseEfs($utf8);
        $this->assertSame([], $res8['errors']);
        $this->assertSame('450.50', $res8['total_detail_after']);
    }

    public function test_rejects_thousand_separators_empty_amounts_and_duplicate_task_numbers(): void
    {
        $header = implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS);
        $tsv = $header."\n"
            .implode("\t", ['01.001', 'A', '1,000.00', '0', '0', '0', '0', '0', '100', '0', '100'])."\n"
            .implode("\t", ['01.001', 'B', '100', '0', '0', '0', '0', '0', '', '0', '100']);

        $res = $this->reader->parseEfs($tsv);
        $this->assertNotEmpty($res['errors']);
    }

    public function test_parses_synthetic_rekap_xlsx_with_subtotals(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('RekapBK');
        $sheet->fromArray([
            ['Kode', 'Nama Akun', 'Saldo'],
            ['001', 'Operasional', 1500000.25],
            ['002', 'Layanan', 2500000.00],
            ['', 'TOTAL', 4000000.25],
        ], null, 'A1');

        $tmp = tempnam(sys_get_temp_dir(), 'rekap_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        try {
            $sheets = $this->reader->listRekapSheets($tmp);
            $this->assertSame(['RekapBK'], $sheets);

            $preview = $this->reader->previewRekapSheet($tmp, 'RekapBK', 10);
            $this->assertCount(4, $preview['rows']);

            $parsed = $this->reader->parseRekap($tmp, [
                'sheet' => 'RekapBK',
                'header_row' => 1,
                'code_col' => 'A',
                'name_col' => 'B',
                'balance_col' => 'C',
                'subtotal_rows' => [4],
            ]);

            $this->assertSame([], $parsed['errors']);
            $this->assertCount(3, $parsed['rows']);
            $this->assertFalse($parsed['rows'][0]['is_subtotal']);
            $this->assertTrue($parsed['rows'][2]['is_subtotal']);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_reads_local_sample_efs_counts_without_printing_values(): void
    {
        $samplePath = 'D:\\website\\proj\\zahra\\fnd_gfm_1943274.tsv';
        if (! is_file($samplePath)) {
            $this->markTestSkipped('Sampel lokal tidak tersedia.');
        }

        $bytes = file_get_contents($samplePath);
        $this->assertNotFalse($bytes);

        $res = $this->reader->parseEfs($bytes);
        $this->assertSame([], $res['errors']);
        $this->assertSame(1, $res['parent_count']);
        $this->assertSame(23, $res['detail_count']);
    }
}
