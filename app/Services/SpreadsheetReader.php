<?php

namespace App\Services;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

class SpreadsheetReader
{
    public const EXPECTED_EFS_HEADERS = [
        'Task Number',
        'Task Name',
        'Alokasi',
        'Commitment (Purchase Requisitions)',
        'Commitment (Sourcing)',
        'Commitment (Purchase Orders)',
        'Commitment (Prepayments)',
        'Actual (Receipts & Invoices)',
        'Funds Available (Sebelum Jurnal Manual)',
        'Actual (Jurnal Manual)',
        'Funds Available (Setelah Jurnal Manual)',
    ];

    public const MAX_FILE_BYTES = 10 * 1024 * 1024; // 10 MB

    public const MAX_REKAP_ROWS = 10_000;

    private const MAX_EFS_ROWS = 10_000;

    private const MAX_REKAP_EXPANDED_BYTES = 32 * 1024 * 1024;

    private const MAX_REKAP_ARCHIVE_ENTRIES = 4096;

    public function parseEfs(string $bytes): array
    {
        $errors = [];
        if ($bytes === '') {
            return $this->emptyEfsResult(['Berkas EFS kosong.']);
        }
        if (strlen($bytes) > self::MAX_FILE_BYTES) {
            return $this->emptyEfsResult(['Ukuran berkas EFS melebihi batas 10 MB.']);
        }

        $text = $this->decodeText($bytes);
        if ($text === null) {
            return $this->emptyEfsResult(['Encoding berkas EFS tidak valid. Gunakan UTF-16LE (BOM) atau UTF-8.']);
        }

        if (str_contains($text, "\0")) {
            return $this->emptyEfsResult(['Berkas EFS mengandung karakter NUL.']);
        }

        $lines = preg_split('/\r\n|\n|\r/', rtrim($text, "\r\n"), self::MAX_EFS_ROWS + 2);
        if (count($lines) > self::MAX_EFS_ROWS + 1) {
            return $this->emptyEfsResult(['Berkas EFS melebihi batas 10.000 baris data.']);
        }

        // Remove trailing completely empty lines
        while (count($lines) > 0 && trim((string) end($lines)) === '') {
            array_pop($lines);
        }

        if (count($lines) < 2) {
            return $this->emptyEfsResult(['Berkas EFS harus memiliki baris header dan minimal satu baris data.']);
        }

        $headerCols = $this->splitTsvLine($lines[0]);
        $headerCols = $this->trimOptionalEmptyTrailingColumn($headerCols, count(self::EXPECTED_EFS_HEADERS));

        if ($headerCols !== self::EXPECTED_EFS_HEADERS) {
            return $this->emptyEfsResult([
                'Header EFS tidak sesuai. Diharapkan 11 kolom standar EFS, ditemukan: '.implode(', ', array_slice($headerCols, 0, 12)),
            ]);
        }

        $parsedRows = [];
        $seenTaskNumbers = [];

        for ($i = 1; $i < count($lines); $i++) {
            $line = $lines[$i];
            if (trim($line) === '') {
                continue;
            }
            $sourceRow = $i + 1;
            $cols = $this->splitTsvLine($line);
            $cols = $this->trimOptionalEmptyTrailingColumn($cols, count(self::EXPECTED_EFS_HEADERS));

            if (count($cols) !== count(self::EXPECTED_EFS_HEADERS)) {
                $errors[] = "Baris {$sourceRow}: jumlah kolom (".count($cols).') tidak sama dengan 11.';

                continue;
            }

            $taskNumber = trim($cols[0]);
            $taskName = trim($cols[1]);

            if ($taskNumber === '') {
                $errors[] = "Baris {$sourceRow}: Task Number kosong.";

                continue;
            }
            if ($taskName === '') {
                $errors[] = "Baris {$sourceRow}: Task Name kosong untuk Task Number {$taskNumber}.";
            }
            if (mb_strlen($taskNumber) > 120 || mb_strlen($taskName) > 255) {
                $errors[] = "Baris {$sourceRow}: Task Number atau Task Name melebihi panjang yang diizinkan.";

                continue;
            }

            if (isset($seenTaskNumbers[$taskNumber])) {
                $errors[] = "Baris {$sourceRow}: Task Number ganda '{$taskNumber}' (sebelumnya di baris {$seenTaskNumbers[$taskNumber]}).";

                continue;
            }
            $seenTaskNumbers[$taskNumber] = $sourceRow;

            $metrics = [];
            $rowValid = true;
            for ($c = 2; $c < count(self::EXPECTED_EFS_HEADERS); $c++) {
                $colName = self::EXPECTED_EFS_HEADERS[$c];
                $normalized = $this->parseExactDecimal($cols[$c]);
                if ($normalized === null) {
                    $errors[] = "Baris {$sourceRow} ({$taskNumber}): nilai tidak valid pada kolom '{$colName}'. Hanya digit ASCII, minus opsional, dan maksimal 2 desimal titik yang diizinkan.";
                    $rowValid = false;
                } else {
                    $metrics[$colName] = $normalized;
                }
            }

            if (! $rowValid) {
                continue;
            }

            $parsedRows[] = [
                'source_row' => $sourceRow,
                'task_number' => $taskNumber,
                'task_name' => $taskName,
                'balance_before_journal' => $metrics['Funds Available (Sebelum Jurnal Manual)'],
                'balance_after_journal' => $metrics['Funds Available (Setelah Jurnal Manual)'],
                'metrics' => $metrics,
            ];
        }

        if (count($parsedRows) === 0 && empty($errors)) {
            $errors[] = 'Tidak ada baris data yang valid pada berkas EFS.';
        }

        // Appending a dot makes each subtree contiguous in bytewise sort order.
        $sortedKeys = [];
        foreach ($parsedRows as $index => $row) {
            $sortedKeys[$index] = $row['task_number'].'.';
        }
        asort($sortedKeys, SORT_STRING);

        $parents = [];
        $ancestors = [];
        $totalParentAfter = null;
        while (($index = key($sortedKeys)) !== null) {
            $key = current($sortedKeys);
            $nextKey = next($sortedKeys);
            while ($ancestors !== [] && ! str_starts_with($key, $sortedKeys[end($ancestors)])) {
                $this->rollUpParent($ancestors, $parents);
            }

            if ($nextKey !== false && str_starts_with($nextKey, $key)) {
                if ($ancestors === []) {
                    $totalParentAfter = bcadd($totalParentAfter ?? '0.00', $parsedRows[$index]['balance_after_journal'], 2);
                }
                $parents[$index] = ['before' => '0.00', 'after' => '0.00', 'count' => 0];
                $ancestors[] = $index;
            } elseif ($ancestors !== []) {
                $parent = end($ancestors);
                $parents[$parent]['before'] = bcadd($parents[$parent]['before'], $parsedRows[$index]['balance_before_journal'], 2);
                $parents[$parent]['after'] = bcadd($parents[$parent]['after'], $parsedRows[$index]['balance_after_journal'], 2);
                $parents[$parent]['count']++;
            }
        }
        while ($ancestors !== []) {
            $this->rollUpParent($ancestors, $parents);
        }

        $detailRows = [];
        $reconciledParents = [];
        $totalDetailAfter = '0.00';
        $hasHierarchyDifference = false;
        foreach ($parsedRows as $index => $row) {
            if (! isset($parents[$index])) {
                $row['is_parent'] = false;
                $detailRows[] = $row;
                $totalDetailAfter = bcadd($totalDetailAfter, $row['balance_after_journal'], 2);

                continue;
            }

            $parent = $parents[$index];
            $diffBefore = bcsub($parent['before'], $row['balance_before_journal'], 2);
            $diffAfter = bcsub($parent['after'], $row['balance_after_journal'], 2);
            $hasHierarchyDifference = $hasHierarchyDifference || $diffBefore !== '0.00' || $diffAfter !== '0.00';
            $reconciledParents[] = [
                'task_number' => $row['task_number'],
                'task_name' => $row['task_name'],
                'parent_before' => $row['balance_before_journal'],
                'parent_after' => $row['balance_after_journal'],
                'detail_sum_before' => $parent['before'],
                'detail_sum_after' => $parent['after'],
                'difference_before' => $diffBefore,
                'difference_after' => $diffAfter,
                'detail_count' => $parent['count'],
            ];
        }

        $overallDiffAfter = $totalParentAfter === null ? null : bcsub($totalDetailAfter, $totalParentAfter, 2);

        return [
            'rows' => $detailRows,
            'parents' => $reconciledParents,
            'detail_count' => count($detailRows),
            'parent_count' => count($reconciledParents),
            'total_detail_after' => $totalDetailAfter,
            'total_parent_after' => $totalParentAfter,
            'difference_after' => $overallDiffAfter,
            'has_hierarchy_difference' => $hasHierarchyDifference,
            'errors' => $errors,
        ];
    }

    private function rollUpParent(array &$ancestors, array &$parents): void
    {
        $child = array_pop($ancestors);
        if ($ancestors !== []) {
            $parent = end($ancestors);
            $parents[$parent]['before'] = bcadd($parents[$parent]['before'], $parents[$child]['before'], 2);
            $parents[$parent]['after'] = bcadd($parents[$parent]['after'], $parents[$child]['after'], 2);
            $parents[$parent]['count'] += $parents[$child]['count'];
        }
    }

    public function listRekapSheets(string $filePath): array
    {
        $reader = $this->openRekapReader($filePath);
        try {
            return $reader->listWorksheetNames($filePath);
        } catch (Throwable) {
            throw new InvalidArgumentException('Daftar sheet rekap tidak dapat dibaca.');
        }
    }

    public function previewRekapSheet(string $filePath, string $sheetName, int $maxRows = 25, int $firstRow = 1, string $firstColumn = 'A'): array
    {
        $reader = $this->openRekapReader($filePath);
        $dimensions = $this->rekapDimensions($reader, $filePath, $sheetName);
        $firstColIndex = Coordinate::columnIndexFromString(strtoupper($firstColumn));
        if ($firstRow < 1 || $firstRow > max(1, $dimensions['totalRows'])
            || $firstColIndex > max(1, $dimensions['totalColumns'])) {
            throw new InvalidArgumentException('Posisi awal pratinjau di luar ukuran sheet.');
        }

        $highestRow = min($dimensions['totalRows'], $firstRow + $maxRows - 1);
        $highestColIndex = min($dimensions['totalColumns'], $firstColIndex + 25);

        $columns = [];
        for ($c = $firstColIndex; $c <= $highestColIndex; $c++) {
            $columns[] = Coordinate::stringFromColumnIndex($c);
        }

        $sheet = $this->loadRekapSheet($reader, $filePath, $sheetName, $columns, $firstRow, $highestRow);
        try {
            $rows = [];
            for ($r = $firstRow; $r <= $highestRow; $r++) {
                $cells = [];
                foreach ($columns as $column) {
                    $cells[$column] = $this->formattedRekapValue($sheet->getCell($column.$r));
                }
                $rows[] = ['row_number' => $r, 'cells' => $cells];
            }
        } finally {
            $sheet->getParent()?->disconnectWorksheets();
        }

        return [
            'sheet' => $sheetName,
            'total_rows' => $dimensions['totalRows'],
            'total_columns' => $dimensions['totalColumns'],
            'first_row' => $firstRow,
            'first_column' => strtoupper($firstColumn),
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    public function parseRekap(string $filePath, array $config): array
    {
        $sheetName = (string) ($config['sheet'] ?? '');
        $headerRow = (int) ($config['header_row'] ?? 0);
        $codeCol = strtoupper(trim((string) ($config['code_col'] ?? '')));
        $nameCol = strtoupper(trim((string) ($config['name_col'] ?? '')));
        $balanceCol = strtoupper(trim((string) ($config['balance_col'] ?? '')));
        $subtotalRows = array_map('intval', $config['subtotal_rows'] ?? []);
        $subtotalLookup = array_flip($subtotalRows);

        if ($sheetName === '' || $headerRow < 1 || $codeCol === '' || $nameCol === '' || $balanceCol === '') {
            return ['rows' => [], 'errors' => ['Konfigurasi sheet, baris header, dan kolom rekap wajib diisi lengkap.']];
        }

        if (count(array_unique([$codeCol, $nameCol, $balanceCol])) < 3) {
            return ['rows' => [], 'errors' => ['Kolom kode, nama akun, dan saldo harus berbeda satu sama lain.']];
        }

        $columns = [$codeCol, $nameCol, $balanceCol];
        try {
            $reader = $this->openRekapReader($filePath);
            $dimensions = $this->rekapDimensions($reader, $filePath, $sheetName);
            $highestRow = $dimensions['totalRows'];
            if ($headerRow >= $highestRow) {
                return ['rows' => [], 'errors' => ['Tidak ditemukan baris saldo setelah baris header yang dipilih.']];
            }
            foreach ($columns as $column) {
                if (! preg_match('/\A[A-Z]{1,3}\z/', $column)
                    || Coordinate::columnIndexFromString($column) > $dimensions['totalColumns']) {
                    return ['rows' => [], 'errors' => ['Kolom rekap yang dipilih berada di luar sheet.']];
                }
            }
            foreach ($subtotalRows as $subtotalRow) {
                if ($subtotalRow <= $headerRow || $subtotalRow > $highestRow) {
                    return ['rows' => [], 'errors' => ['Baris subtotal harus berada dalam data setelah header.']];
                }
            }
            $sheet = $this->loadRekapSheet($reader, $filePath, $sheetName, $columns, $headerRow + 1, $highestRow);
        } catch (InvalidArgumentException $exception) {
            return ['rows' => [], 'errors' => [$exception->getMessage()]];
        }

        try {
            return $this->readRekapRows($sheet, $headerRow + 1, $highestRow, $columns, $subtotalLookup);
        } finally {
            $sheet->getParent()?->disconnectWorksheets();
        }
    }

    private function readRekapRows(Worksheet $sheet, int $firstRow, int $highestRow, array $columns, array $subtotalLookup): array
    {
        [$codeCol, $nameCol, $balanceCol] = $columns;
        $rows = [];
        $errors = [];
        $seenCodes = [];

        for ($r = $firstRow; $r <= $highestRow; $r++) {
            $rawCode = $this->formattedRekapValue($sheet->getCell($codeCol.$r));
            $rawName = $this->formattedRekapValue($sheet->getCell($nameCol.$r));
            $cellBalance = $sheet->getCell($balanceCol.$r);
            $rawBalanceVal = $this->rekapCellValue($cellBalance);

            if ($rawCode === '' && $rawName === '' && ($rawBalanceVal === null || trim((string) $rawBalanceVal) === '')) {
                if ($cellBalance->getDataType() === DataType::TYPE_FORMULA) {
                    $errors[] = "Baris {$r}: rumus saldo tidak memiliki nilai tersimpan.";
                }

                continue;
            }

            $isSubtotal = isset($subtotalLookup[$r]);

            if ($rawCode === '' && ! $isSubtotal) {
                $errors[] = "Baris {$r}: kode rekap kosong (tandai sebagai subtotal jika ini baris total).";

                continue;
            }
            if (mb_strlen($rawCode) > 120 || mb_strlen($rawName) > 255 || str_contains($rawCode.$rawName, "\0")) {
                $errors[] = "Baris {$r}: kode rekap atau nama akun tidak valid.";

                continue;
            }

            $decimalBalance = $this->parseSpreadsheetNumber($rawBalanceVal);
            if ($decimalBalance === null) {
                $errors[] = "Baris {$r} ({$rawCode}): nilai saldo tidak valid.";

                continue;
            }

            if (! $isSubtotal && $rawCode !== '') {
                if (isset($seenCodes[$rawCode])) {
                    $errors[] = "Baris {$r}: kode rekap ganda '{$rawCode}' (sebelumnya di baris {$seenCodes[$rawCode]}).";
                } else {
                    $seenCodes[$rawCode] = $r;
                }
            }

            $rows[] = [
                'source_row' => $r,
                'rekap_code' => $rawCode !== '' ? $rawCode : "SUBTOTAL-{$r}",
                'account_name' => $rawName !== '' ? $rawName : '(Tanpa nama)',
                'balance_after_journal' => $decimalBalance,
                'is_subtotal' => $isSubtotal,
            ];
        }

        if (count($rows) === 0 && empty($errors)) {
            $errors[] = 'Tidak ditemukan baris saldo setelah baris header yang dipilih.';
        }

        return [
            'rows' => $rows,
            'errors' => $errors,
        ];
    }

    public function parseExactDecimal(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        if (! preg_match('/\A-?[0-9]+(?:\.[0-9]{1,2})?\z/', $trimmed)) {
            return null;
        }

        return bcadd($trimmed, '0', 2);
    }

    private function parseSpreadsheetNumber(mixed $value): ?string
    {
        if (is_int($value)) {
            return bcadd((string) $value, '0', 2);
        }
        if (is_float($value)) {
            return is_finite($value) && $value === round($value, 2) ? number_format($value, 2, '.', '') : null;
        }

        if (is_string($value)) {
            return $this->parseExactDecimal($value);
        }

        return null;
    }

    private function rekapCellValue(Cell $cell): mixed
    {
        return $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();
    }

    private function formattedRekapValue(Cell $cell): string
    {
        return trim((string) NumberFormat::toFormattedString($this->rekapCellValue($cell), $cell->getStyle()->getNumberFormat()->getFormatCode() ?? 'General'));
    }

    private function openRekapReader(string $filePath): IReader
    {
        if (! is_file($filePath) || filesize($filePath) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Berkas rekap tidak ditemukan atau melebihi batas 10 MB.');
        }

        $archive = new ZipArchive;
        if ($archive->open($filePath, ZipArchive::RDONLY) === true) {
            try {
                if ($archive->numFiles > self::MAX_REKAP_ARCHIVE_ENTRIES) {
                    throw new InvalidArgumentException('Arsip Excel melebihi batas pemrosesan.');
                }
                $remaining = self::MAX_REKAP_EXPANDED_BYTES;
                for ($i = 0; $i < $archive->numFiles; $i++) {
                    $entry = $archive->statIndex($i);
                    if ($entry === false || ($remaining -= $entry['size']) < 0) {
                        throw new InvalidArgumentException('Arsip Excel melebihi batas pemrosesan.');
                    }
                }
            } finally {
                $archive->close();
            }
        }

        try {
            return IOFactory::createReaderForFile($filePath, [IOFactory::READER_XLS, IOFactory::READER_XLSX])->setReadEmptyCells(false);
        } catch (Throwable) {
            throw new InvalidArgumentException('Berkas rekap tidak dapat dibaca sebagai Excel (.xls/.xlsx).');
        }
    }

    private function rekapDimensions(IReader $reader, string $filePath, string $sheetName): array
    {
        try {
            $sheets = $reader->listWorksheetInfo($filePath);
        } catch (Throwable) {
            throw new InvalidArgumentException('Dimensi sheet rekap tidak dapat dibaca.');
        }

        foreach ($sheets as $sheet) {
            if ($sheet['worksheetName'] === $sheetName) {
                if ($sheet['totalRows'] > self::MAX_REKAP_ROWS || $sheet['totalColumns'] > 16_384) {
                    throw new InvalidArgumentException('Dimensi sheet rekap melebihi batas pemrosesan (10.000 baris).');
                }

                return $sheet;
            }
        }

        throw new InvalidArgumentException('Sheet yang dipilih tidak ditemukan.');
    }

    private function loadRekapSheet(IReader $reader, string $filePath, string $sheetName, array $columns, int $firstRow, int $lastRow): Worksheet
    {
        $reader->setLoadSheetsOnly([$sheetName]);
        $reader->setReadFilter(new class(array_fill_keys($columns, true), $firstRow, $lastRow) implements IReadFilter
        {
            public function __construct(private array $columns, private int $firstRow, private int $lastRow) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                if ($row > SpreadsheetReader::MAX_REKAP_ROWS) {
                    throw new InvalidArgumentException('Dimensi sheet rekap melebihi batas pemrosesan.');
                }

                return $row >= $this->firstRow && $row <= $this->lastRow && isset($this->columns[$columnAddress]);
            }
        });

        try {
            $workbook = $reader->load($filePath);
        } catch (Throwable) {
            throw new InvalidArgumentException('Gagal membaca sheet rekap.');
        }

        return $workbook->getSheetByName($sheetName) ?? throw new InvalidArgumentException('Sheet yang dipilih tidak ditemukan.');
    }

    private function decodeText(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\xFF\xFE")) {
            $body = substr($bytes, 2);

            return mb_check_encoding($body, 'UTF-16LE') ? mb_convert_encoding($body, 'UTF-8', 'UTF-16LE') : null;
        }

        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }

        if (! mb_check_encoding($bytes, 'UTF-8')) {
            return null;
        }

        return $bytes;
    }

    private function splitTsvLine(string $line): array
    {
        $cols = explode("\t", $line);

        return array_map(static function (string $cell): string {
            $trimmed = trim($cell);
            if (strlen($trimmed) >= 2 && str_starts_with($trimmed, '"') && str_ends_with($trimmed, '"')) {
                $trimmed = str_replace('""', '"', substr($trimmed, 1, -1));
            }

            return $trimmed;
        }, $cols);
    }

    private function trimOptionalEmptyTrailingColumn(array $cols, int $expectedCount): array
    {
        if (count($cols) === $expectedCount + 1 && trim((string) end($cols)) === '') {
            array_pop($cols);
        }

        return $cols;
    }

    private function emptyEfsResult(array $errors): array
    {
        return [
            'rows' => [],
            'parents' => [],
            'detail_count' => 0,
            'parent_count' => 0,
            'total_detail_after' => '0.00',
            'total_parent_after' => null,
            'difference_after' => null,
            'has_hierarchy_difference' => false,
            'errors' => $errors,
        ];
    }
}
