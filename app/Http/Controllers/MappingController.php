<?php

namespace App\Http\Controllers;

use App\Models\CategoryState;
use App\Models\MappingVersion;
use App\Services\PublicationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MappingController extends Controller
{
    public function index(Request $request): View
    {
        $queryCategory = $request->query('category', 'BK');
        $category = is_string($queryCategory) ? strtoupper($queryCategory) : 'BK';
        if (! in_array($category, CategoryState::CATEGORIES, true)) {
            $category = 'BK';
        }

        $versions = MappingVersion::with(['creator', 'approver'])
            ->where('category', $category)
            ->orderByDesc('version_number')
            ->get();

        $activeVersion = $versions->firstWhere('status', 'active');

        return view('mapping.index', [
            'category' => $category,
            'versions' => $versions,
            'activeVersion' => $activeVersion,
        ]);
    }

    public function store(Request $request, PublicationService $publication): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:BK,BT,BL'],
            'pairs_text' => ['required', 'string', 'max:200000'],
        ]);

        $pairs = [];
        $lines = preg_split('/\r\n|\n|\r/', trim($validated['pairs_text']));
        foreach ($lines as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/[\t,;]/', $line, 3);
            $taskNumber = trim($parts[0]);
            $rekapCode = trim($parts[1] ?? '');
            $accountName = trim($parts[2] ?? '');

            if ($taskNumber === '' || $rekapCode === ''
                || mb_strlen($taskNumber) > 120 || mb_strlen($rekapCode) > 120 || mb_strlen($accountName) > 255
                || ! mb_check_encoding($line, 'UTF-8') || str_contains($line, "\0")
            ) {
                throw ValidationException::withMessages([
                    'pairs_text' => 'Baris '.($index + 1).': isi Task Number (maksimal 120 karakter), Kode Rekap (maksimal 120 karakter), dan nama opsional (maksimal 255 karakter).',
                ]);
            }
            if (count($pairs) >= 2000) {
                throw ValidationException::withMessages(['pairs_text' => 'Maksimal 2.000 pasangan per usulan.']);
            }
            $pairs[] = [
                'efs_task_number' => $taskNumber,
                'rekap_code' => $rekapCode,
                'account_name' => $accountName,
            ];
        }

        try {
            $version = $publication->proposeMapping($request->user(), $validated['category'], $pairs);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'pairs_text' => 'Usulan lain baru saja disimpan untuk kategori ini. Silakan coba lagi.',
            ]);
        }

        return redirect()
            ->route('mapping.index', ['category' => $validated['category']])
            ->with('status', "Usulan pemetaan {$validated['category']} v{$version->version_number} berhasil disimpan.");
    }

    public function activate(Request $request, MappingVersion $mapping, PublicationService $publication): RedirectResponse
    {
        $publication->activateMapping($request->user(), $mapping);

        return redirect()
            ->route('mapping.index', ['category' => $mapping->category])
            ->with('status', "Pemetaan {$mapping->category} v{$mapping->version_number} diaktifkan.");
    }
}
