<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BudgetGroup;
use App\Models\CategoryState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BudgetGroupController extends Controller
{
    public function index(Request $request): View
    {
        $category = strtoupper((string) $request->query('category', 'BK'));
        if (!in_array($category, CategoryState::CATEGORIES, true)) {
            $category = 'BK';
        }

        $state = CategoryState::with('activeSnapshot.rows')->where('category', $category)->first();
        $activeRows = $state?->activeSnapshot?->rows?->where('is_subtotal', false)->values() ?? collect();

        $groups = BudgetGroup::with('creator')
            ->where('category', $category)
            ->orderBy('name')
            ->get()
            ->map(function (BudgetGroup $group) use ($activeRows): array {
                return [
                    'model' => $group,
                    'combined_balance' => $group->combinedBalance($activeRows),
                ];
            });

        return view('groups.index', [
            'category' => $category,
            'activeRows' => $activeRows,
            'groups' => $groups,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:BK,BT,BL'],
            'name' => ['required', 'string', 'max:160'],
            'rekap_codes' => ['required', 'array', 'min:1'],
            'rekap_codes.*' => ['required', 'string', 'max:120'],
        ]);

        $codes = array_values(array_unique(array_map('trim', $validated['rekap_codes'])));

        $group = BudgetGroup::create([
            'category' => $validated['category'],
            'name' => trim($validated['name']),
            'rekap_codes' => $codes,
            'created_by' => $request->user()->id,
        ]);

        ActivityLog::record(
            $request->user(),
            'group.create',
            "Membuat grup anggaran {$group->category}: {$group->name} (" . count($codes) . ' akun).',
            'BudgetGroup',
            $group->id,
            $request->ip()
        );

        return redirect()
            ->route('groups.index', ['category' => $validated['category']])
            ->with('status', "Grup anggaran '{$group->name}' berhasil dibuat.");
    }

    public function destroy(Request $request, BudgetGroup $group): RedirectResponse
    {
        $category = $group->category;
        $name = $group->name;
        $groupId = $group->id;
        $group->delete();

        ActivityLog::record(
            $request->user(),
            'group.delete',
            "Menghapus grup anggaran {$category}: {$name}.",
            'BudgetGroup',
            $groupId,
            $request->ip()
        );

        return redirect()
            ->route('groups.index', ['category' => $category])
            ->with('status', "Grup anggaran '{$name}' dihapus.");
    }
}
