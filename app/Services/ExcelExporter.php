<?php

namespace App\Services;

use App\Models\BudgetGroup;
use App\Models\Snapshot;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

class ExcelExporter
{
    public function exportSnapshotToTempFile(Snapshot $snapshot): string
    {
        $snapshot->loadMissing('rows');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr("{$snapshot->category}_{$snapshot->period}", 0, 31));

        $headers = [
            'A1' => 'Kode Rekap',
            'B1' => 'Task Number EFS',
            'C1' => 'Nama Akun',
            'D1' => 'Saldo Sebelum Jurnal',
            'E1' => 'Saldo Tersedia',
            'F1' => 'Sumber Saldo',
            'G1' => 'Periode',
            'H1' => 'Versi',
        ];

        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }

        $sheet->getStyle('A1:H1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3FB0']],
        ]);

        $rowNum = 2;
        $versionLabel = $snapshot->versionLabel();
        foreach ($snapshot->rows as $row) {
            $sheet->setCellValueExplicit("A{$rowNum}", (string) $row->rekap_code, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$rowNum}", (string) ($row->efs_task_number ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$rowNum}", (string) $row->account_name, DataType::TYPE_STRING);

            if ($row->balance_before_journal !== null) {
                $this->writeAmount($sheet, "D{$rowNum}", (string) $row->balance_before_journal);
            }
            $this->writeAmount($sheet, "E{$rowNum}", (string) $row->balance_after_journal);

            $sourceLabel = match ($row->source) {
                'efs' => 'EFS',
                'carried_forward' => 'Dibawa dari basis',
                default => 'Rekap awal',
            };
            $sheet->setCellValueExplicit("F{$rowNum}", $sourceLabel, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$rowNum}", (string) $snapshot->period, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("H{$rowNum}", $versionLabel, DataType::TYPE_STRING);
            $rowNum++;
        }

        if ($rowNum > 2) {
            $lastRow = $rowNum - 1;
            $sheet->getStyle("D2:E{$lastRow}")
                ->getNumberFormat()
                ->setFormatCode('#,##0.00');
            $sheet->getStyle("D2:E{$lastRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        $sheet->freezePane('A2');
        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $groups = BudgetGroup::where('category', $snapshot->category)->orderBy('name')->get();
        if ($groups->isNotEmpty()) {
            $groupSheet = $spreadsheet->createSheet();
            $groupSheet->setTitle('Ringkasan Grup');
            $groupSheet->setCellValue('A1', 'Nama Grup');
            $groupSheet->setCellValue('B1', 'Kode Anggaran Tergabung');
            $groupSheet->setCellValue('C1', 'Jumlah Anggaran');
            $groupSheet->setCellValue('D1', 'Total Saldo Gabungan');
            $groupSheet->getStyle('A1:D1')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0C6F7D']],
            ]);

            $gRow = 2;
            foreach ($groups as $group) {
                $codes = $group->rekap_codes ?? [];
                $combined = $group->combinedBalance($snapshot->rows);
                $groupSheet->setCellValueExplicit("A{$gRow}", (string) $group->name, DataType::TYPE_STRING);
                $groupSheet->setCellValueExplicit("B{$gRow}", implode(', ', $codes), DataType::TYPE_STRING);
                $groupSheet->setCellValue("C{$gRow}", count($codes));
                $groupSheet->setCellValue("D{$gRow}", (float) $combined);
                $gRow++;
            }

            if ($gRow > 2) {
                $lastG = $gRow - 1;
                $groupSheet->getStyle("D2:D{$lastG}")->getNumberFormat()->setFormatCode('#,##0.00');
                $groupSheet->getStyle("D2:D{$lastG}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
            $groupSheet->freezePane('A2');
            foreach (range('A', 'D') as $col) {
                $groupSheet->getColumnDimension($col)->setAutoSize(true);
            }
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'sse_export_');
        if ($tempPath === false) {
            throw new RuntimeException('Tidak dapat membuat berkas ekspor sementara.');
        }
        try {
            (new Xlsx($spreadsheet))->save($tempPath);
        } catch (Throwable $exception) {
            unlink($tempPath);
            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return $tempPath;
    }

    private function writeAmount(Worksheet $sheet, string $address, string $amount): void
    {
        // Excel keeps only 15 significant decimal digits in a numeric cell.
        [$integer, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $digits = ltrim(ltrim($integer, '-').rtrim($fraction, '0'), '0');
        $type = strlen($digits) > 15 ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC;
        $sheet->setCellValueExplicit($address, $amount, $type);
    }
}
