<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class BudgetGroup extends Model
{
    protected $fillable = [
        'category',
        'name',
        'rekap_codes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'rekap_codes' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function combinedBalance(Collection $rows): string
    {
        $codes = array_flip($this->rekap_codes ?? []);
        $total = '0.00';

        foreach ($rows as $row) {
            if (($row->is_subtotal ?? false) || !isset($codes[$row->rekap_code])) {
                continue;
            }
            $total = bcadd($total, (string) $row->balance_after_journal, 2);
        }

        return $total;
    }
}
