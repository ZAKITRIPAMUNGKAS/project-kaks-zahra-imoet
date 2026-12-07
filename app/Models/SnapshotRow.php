<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SnapshotRow extends Model
{
    protected $fillable = [
        'snapshot_id',
        'rekap_code',
        'efs_task_number',
        'efs_task_name',
        'account_name',
        'balance_before_journal',
        'balance_after_journal',
        'source',
        'is_subtotal',
        'source_row',
        'origin_period',
        'origin_snapshot_id',
        'metrics',
    ];

    protected function casts(): array
    {
        return [
            'is_subtotal' => 'boolean',
            'balance_before_journal' => 'decimal:2',
            'balance_after_journal' => 'decimal:2',
            'metrics' => 'array',
        ];
    }

    public function originSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'origin_snapshot_id');
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class);
    }
}
