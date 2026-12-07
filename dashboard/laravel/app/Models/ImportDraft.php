<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportDraft extends Model
{
    protected $fillable = [
        'kind',
        'category',
        'period',
        'effective_on',
        'source_filename',
        'file_hash',
        'source_config',
        'mapping_version_id',
        'basis_snapshot_id',
        'status',
        'blocking_errors',
        'reconciliation',
        'preview_rows',
        'created_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_on' => 'date',
            'blocking_errors' => 'array',
            'reconciliation' => 'array',
            'preview_rows' => 'array',
            'published_at' => 'datetime',
            'basis_snapshot_id' => 'integer',
            'mapping_version_id' => 'integer',
            'source_config' => 'array',
        ];
    }

    public function mappingVersion(): BelongsTo
    {
        return $this->belongsTo(MappingVersion::class);
    }

    public function basisSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'basis_snapshot_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canPublish(): bool
    {
        return empty($this->blocking_errors) && in_array($this->status, ['pending_review', 'ready'], true);
    }
}
