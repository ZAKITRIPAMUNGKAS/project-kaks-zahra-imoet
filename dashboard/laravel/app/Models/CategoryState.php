<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CategoryState extends Model
{
    public const CATEGORIES = ['BK', 'BT', 'BL'];

    protected $fillable = [
        'category',
        'active_snapshot_id',
        'active_mapping_version_id',
        'rekap_column_config',
    ];

    protected function casts(): array
    {
        return [
            'rekap_column_config' => 'array',
        ];
    }

    public function activeSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'active_snapshot_id');
    }

    public function activeMappingVersion(): BelongsTo
    {
        return $this->belongsTo(MappingVersion::class, 'active_mapping_version_id');
    }
}
