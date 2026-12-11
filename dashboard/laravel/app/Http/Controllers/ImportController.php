<?php

namespace App\Http\Controllers;

use App\Models\CategoryState;
use App\Models\ImportDraft;
use App\Services\PublicationService;
use App\Services\SpreadsheetReader;
use ErrorException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;

class ImportController extends Controller
{
    private const REKAP_DISK = 'local';

    public function showEfsForm(Request $request): View
    {
        $category = $this->queryCategory($request);

        $drafts = ImportDraft::where('category', $category)
            ->whereIn('status', ['pending_review', 'ready', 'blocked'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $states = CategoryState::with(['activeMappingVersion', 'activeSnapshot'])
            ->get()
            ->keyBy('category');

        return view('import.efs', [
            'category' => $category,
            'drafts' => $drafts,
            'states' => $states,
        ]);
    }

    public function storeEfs(Request $request, PublicationService $publication): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:BK,BT,BL'],
            'period' => ['required', 'string', 'regex:/\A(?!0000)[0-9]{4}-(0[1-9]|1[0-2])\z/'],
            'effective_on' => ['required', 'string', 'date_format:Y-m-d', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/'],
            'efs_file' => ['required', 'file', 'max:'.intdiv(SpreadsheetReader::MAX_FILE_BYTES, 1024)],
        ]);

        $file = $validated['efs_file'];
        $path = $file->getRealPath();
        try {
            $bytes = $path === false ? false : file_get_contents($path, length: SpreadsheetReader::MAX_FILE_BYTES + 1);
        } catch (ErrorException) {
            $bytes = false;
        }
        if ($bytes === false || strlen($bytes) > SpreadsheetReader::MAX_FILE_BYTES) {
            throw ValidationException::withMessages(['efs_file' => 'Gagal membaca berkas EFS atau ukurannya melebihi 10 MB.']);
        }

        $draft = $publication->stageEfs(
            $request->user(),
            $validated['category'],
            $validated['period'],
            $validated['effective_on'],
            $bytes,
            $this->originalFilename($file->getClientOriginalName())
        );

        return redirect()->route('import.review', $draft);
    }

    public function showRekapForm(Request $request): View
    {
        $upload = $this->pendingRekap($request);
        $category = $this->queryCategory($request, $upload['category'] ?? 'BK');
        $rekapUpload = ($upload['category'] ?? null) === $category
            ? Arr::except($upload, ['stored_path', 'user_id'])
            : null;

        return view('import.rekap', [
            'category' => $category,
            'rekapUpload' => $rekapUpload,
        ]);
    }

    public function uploadRekap(Request $request, SpreadsheetReader $reader): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:BK,BT,BL'],
            'rekap_file' => ['bail', 'required', 'file', 'max:'.intdiv(SpreadsheetReader::MAX_FILE_BYTES, 1024), 'extensions:xls,xlsx', 'mimes:xls,xlsx'],
        ]);

        $file = $validated['rekap_file'];
        $disk = Storage::disk(self::REKAP_DISK);
        $storedPath = $file->store('rekap-temp', ['disk' => self::REKAP_DISK, 'visibility' => 'private']);
        if ($storedPath === false) {
            throw ValidationException::withMessages(['rekap_file' => 'Gagal menyimpan berkas rekap. Silakan coba lagi.']);
        }

        try {
            $sheets = $reader->listRekapSheets($disk->path($storedPath));
        } catch (InvalidArgumentException|SpreadsheetException) {
            $disk->delete($storedPath);

            throw ValidationException::withMessages(['rekap_file' => 'Berkas rekap tidak dapat dibaca atau melebihi batas yang diizinkan.']);
        }

        if ($previous = $this->pendingRekap($request)) {
            $disk->delete($previous['stored_path']);
        }

        $request->session()->put('rekap_upload', [
            'category' => $validated['category'],
            'user_id' => $request->user()->getAuthIdentifier(),
            'stored_path' => $storedPath,
            'original_name' => $this->originalFilename($file->getClientOriginalName()),
            'sheets' => $sheets,
            'selected_sheet' => null,
            'preview' => null,
        ]);

        return redirect()->route('import.rekap', ['category' => $validated['category']]);
    }

    public function previewRekapSheet(Request $request, SpreadsheetReader $reader): RedirectResponse
    {
        $upload = $this->pendingRekap($request);
        if ($upload === null) {
            return redirect()->route('import.rekap')->withErrors(['rekap_file' => 'Sesi unggah rekap berakhir. Silakan unggah ulang.']);
        }

        $validated = $request->validate([
            'sheet' => ['required', 'string', 'max:31'],
            'preview_row' => ['nullable', 'integer', 'min:1', 'max:'.SpreadsheetReader::MAX_REKAP_ROWS],
            'preview_col' => ['nullable', 'string', 'regex:/\A[A-Za-z]{1,3}\z/'],
        ]);
        $sheet = $validated['sheet'];
        if (! in_array($sheet, $upload['sheets'], true)) {
            throw ValidationException::withMessages(['sheet' => 'Pilih sheet dari berkas rekap yang diunggah.']);
        }

        try {
            $preview = $reader->previewRekapSheet(
                Storage::disk(self::REKAP_DISK)->path($upload['stored_path']),
                $sheet,
                firstRow: (int) ($validated['preview_row'] ?? 1),
                firstColumn: $validated['preview_col'] ?? 'A',
            );
        } catch (InvalidArgumentException|SpreadsheetException) {
            throw ValidationException::withMessages(['sheet' => 'Sheet tidak dapat dibaca atau posisi pratinjau di luar batas. Periksa sheet, baris, dan kolom awal.']);
        }

        foreach ($preview['rows'] as $index => $row) {
            foreach ($row['cells'] as $column => $value) {
                if (strlen($value) > 256) {
                    $preview['rows'][$index]['cells'][$column] = mb_strcut($value, 0, 256, 'UTF-8').'…';
                }
            }
        }

        $upload['selected_sheet'] = $sheet;
        $upload['preview'] = $preview;
        $request->session()->put('rekap_upload', $upload);

        return redirect()->route('import.rekap', ['category' => $upload['category']]);
    }

    public function stageRekap(Request $request, PublicationService $publication): RedirectResponse
    {
        $upload = $this->pendingRekap($request);
        if ($upload === null) {
            return redirect()->route('import.rekap')->withErrors(['rekap_file' => 'Sesi unggah rekap berakhir. Silakan unggah ulang.']);
        }

        $validated = $request->validate([
            'sheet' => ['required', 'string', 'max:31'],
            'header_row' => ['required', 'integer', 'min:1', 'max:'.(SpreadsheetReader::MAX_REKAP_ROWS - 1)],
            'code_col' => ['required', 'string', 'regex:/\A[A-Za-z]{1,3}\z/'],
            'name_col' => ['required', 'string', 'regex:/\A[A-Za-z]{1,3}\z/'],
            'balance_col' => ['required', 'string', 'regex:/\A[A-Za-z]{1,3}\z/'],
            'subtotal_rows' => ['nullable', 'string', 'max:20000'],
        ]);

        if ($validated['sheet'] !== $upload['selected_sheet'] || $upload['preview'] === null) {
            throw ValidationException::withMessages(['sheet' => 'Tinjau sheet yang dipilih sebelum menyimpan pemetaan.']);
        }

        $headerRow = (int) $validated['header_row'];
        $totalRows = $upload['preview']['total_rows'];
        $totalColumns = $upload['preview']['total_columns'];
        if ($headerRow >= $totalRows) {
            throw ValidationException::withMessages(['header_row' => 'Baris header harus berada sebelum baris data pada sheet.']);
        }

        $columns = [];
        foreach (['code_col', 'name_col', 'balance_col'] as $field) {
            $column = strtoupper($validated[$field]);
            if (Coordinate::columnIndexFromString($column) > $totalColumns || in_array($column, $columns, true)) {
                throw ValidationException::withMessages([$field => 'Pilih kolom berbeda yang tersedia pada sheet.']);
            }
            $columns[$field] = $column;
        }

        $subtotalRows = [];
        if (isset($validated['subtotal_rows'])) {
            foreach (explode(',', $validated['subtotal_rows']) as $part) {
                $part = trim($part);
                $row = (int) $part;
                if (! preg_match('/\A[0-9]{1,5}\z/', $part) || $row <= $headerRow || $row > $totalRows || isset($subtotalRows[$row])) {
                    throw ValidationException::withMessages(['subtotal_rows' => 'Isi nomor unik baris subtotal setelah header, dipisahkan dengan koma.']);
                }
                $subtotalRows[$row] = $row;
            }
        }

        $disk = Storage::disk(self::REKAP_DISK);
        try {
            $draft = $publication->stageRekap(
                $request->user(),
                $upload['category'],
                $disk->path($upload['stored_path']),
                $upload['original_name'],
                $columns + [
                    'sheet' => $validated['sheet'],
                    'header_row' => $headerRow,
                    'subtotal_rows' => array_values($subtotalRows),
                ],
            );
        } catch (InvalidArgumentException|SpreadsheetException) {
            throw ValidationException::withMessages(['rekap_file' => 'Berkas rekap tidak dapat diproses. Periksa berkas dan pemetaan kolom.']);
        }

        $disk->delete($upload['stored_path']);
        $request->session()->forget('rekap_upload');

        return redirect()->route('import.review', $draft);
    }

    public function review(Request $request, ImportDraft $draft): View
    {
        $draft->load(['mappingVersion', 'basisSnapshot', 'creator']);
        $previewRows = collect($draft->preview_rows ?? []);
        $perPage = 10;
        $lastPage = max(1, (int) ceil($previewRows->count() / $perPage));
        $currentPage = min(LengthAwarePaginator::resolveCurrentPage(), $lastPage);
        $previewRows = new LengthAwarePaginator(
            $previewRows->forPage($currentPage, $perPage)->values(),
            $previewRows->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ],
        );

        return view('import.review', [
            'draft' => $draft,
            'previewRows' => $previewRows,
        ]);
    }

    public function publish(Request $request, ImportDraft $draft, PublicationService $publication): RedirectResponse
    {
        try {
            $snapshot = $publication->publish(
                $request->user(),
                $draft,
                $request->boolean('acknowledge_differences')
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()
            ->route('dashboard', ['snapshot' => $snapshot->id])
            ->with('status', "Saldo {$snapshot->category} ({$snapshot->period} {$snapshot->versionLabel()}) berhasil diterbitkan.");
    }

    public function destroy(ImportDraft $draft): RedirectResponse
    {
        $deleted = ImportDraft::whereKey($draft->getKey())
            ->whereIn('status', ['pending_review', 'ready', 'blocked'])
            ->whereNull('published_at')
            ->delete();

        if ($deleted === 0) {
            return redirect()->route('import.review', $draft)
                ->withErrors(['draft' => 'Hanya draf yang belum diterbitkan yang dapat dihapus.']);
        }

        return redirect()
            ->route($draft->kind === 'rekap' ? 'import.rekap' : 'import.efs', ['category' => $draft->category])
            ->with('status', 'Draf impor berhasil dihapus.');
    }

    private function queryCategory(Request $request, string $default = 'BK'): string
    {
        $query = $request->query('category', $default);
        $category = is_string($query) ? strtoupper($query) : $default;

        return in_array($category, CategoryState::CATEGORIES, true) ? $category : $default;
    }

    private function pendingRekap(Request $request): ?array
    {
        $upload = $request->session()->get('rekap_upload');
        if (($upload['user_id'] ?? null) !== $request->user()->getAuthIdentifier()
            || ! Storage::disk(self::REKAP_DISK)->exists($upload['stored_path'])) {
            return null;
        }

        return $upload;
    }

    private function originalFilename(string $name): string
    {
        return mb_substr(mb_scrub(str_replace("\0", '', $name), 'UTF-8'), 0, 255, 'UTF-8');
    }
}
