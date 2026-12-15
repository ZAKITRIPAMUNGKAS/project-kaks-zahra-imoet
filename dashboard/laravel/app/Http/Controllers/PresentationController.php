<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CategoryState;
use App\Models\Snapshot;
use App\Services\PresentationExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PresentationController extends Controller
{
    public function index(Request $request): View
    {
        $dates = Snapshot::query()->get(['effective_on', 'published_at'])
            ->map(static fn (Snapshot $snapshot) => $snapshot->balanceDate())
            ->filter();
        $firstDate = $dates->min();
        $lastDate = $dates->max();

        $selected = array_values(array_intersect(CategoryState::CATEGORIES, (array) $request->query('kategori', CategoryState::CATEGORIES)));

        return view('presentation.index', [
            'from' => $this->dateQuery($request, 'dari') ?? $firstDate?->toDateString() ?? now()->startOfMonth()->toDateString(),
            'to' => $this->dateQuery($request, 'sampai') ?? max($lastDate?->toDateString() ?? '', now()->toDateString()),
            'categories' => $selected === [] ? CategoryState::CATEGORIES : $selected,
            'firstDate' => $firstDate,
            'lastDate' => $lastDate,
            'presets' => $this->presets($firstDate),
        ]);
    }

    public function download(Request $request, PresentationExporter $exporter): BinaryFileResponse|RedirectResponse
    {
        $validated = $request->validate([
            'dari' => ['required', 'date_format:Y-m-d'],
            'sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:dari'],
            'kategori' => ['required', 'array', 'min:1'],
            'kategori.*' => ['string', 'in:'.implode(',', CategoryState::CATEGORIES)],
        ], [
            'sampai.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.',
            'kategori.required' => 'Pilih minimal satu kategori.',
        ], [
            'dari' => 'tanggal awal',
            'sampai' => 'tanggal akhir',
        ]);

        $from = Carbon::createFromFormat('!Y-m-d', $validated['dari']);
        $to = Carbon::createFromFormat('!Y-m-d', $validated['sampai']);
        $categories = array_values(array_intersect(CategoryState::CATEGORIES, $validated['kategori']));

        $series = $exporter->collect($categories, $from, $to);
        if (collect($series)->every(static fn ($timeline): bool => $timeline->isEmpty())) {
            return redirect()->route('presentation', $request->only('dari', 'sampai', 'kategori'))
                ->withErrors(['dari' => 'Tidak ada saldo terbit pada rentang tanggal ini.']);
        }

        $path = $exporter->export($series, $from, $to, $request->user()->name);
        ActivityLog::record(
            $request->user(),
            'presentation.export',
            'Mengekspor presentasi saldo '.implode(', ', $categories)." {$from->toDateString()} s.d. {$to->toDateString()}.",
            null,
            null,
            $request->ip(),
        );

        $filename = sprintf('laporan-saldo-sse-%s-sd-%s.pptx', $from->toDateString(), $to->toDateString());

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ])->deleteFileAfterSend(true);
    }

    private function dateQuery(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) ? $value : null;
    }

    /**
     * @return list<array{label: string, from: string, to: string}>
     */
    private function presets(?Carbon $firstDate): array
    {
        $today = now()->startOfDay();
        $presets = [
            ['label' => 'Bulan ini', 'from' => $today->copy()->startOfMonth()->toDateString(), 'to' => $today->toDateString()],
            ['label' => '3 bulan terakhir', 'from' => $today->copy()->subMonthsNoOverflow(2)->startOfMonth()->toDateString(), 'to' => $today->toDateString()],
            ['label' => 'Tahun ini', 'from' => $today->copy()->startOfYear()->toDateString(), 'to' => $today->toDateString()],
        ];
        if ($firstDate !== null) {
            $presets[] = ['label' => 'Semua data', 'from' => $firstDate->toDateString(), 'to' => $today->toDateString()];
        }

        return $presets;
    }
}
