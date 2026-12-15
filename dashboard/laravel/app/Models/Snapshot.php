<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Snapshot extends Model
{
    protected $fillable = [
        'category',
        'period',
        'effective_on',
        'version_number',
        'is_active',
        'kind',
        'source_filename',
        'file_hash',
        'source_config',
        'basis_snapshot_id',
        'mapping_version_id',
        'draft_id',
        'total_balance',
        'parent_total',
        'difference_amount',
        'difference_acknowledged',
        'acknowledged_by',
        'acknowledged_at',
        'published_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_on' => 'date',
            'is_active' => 'boolean',
            'difference_acknowledged' => 'boolean',
            'acknowledged_at' => 'datetime',
            'published_at' => 'datetime',
            'basis_snapshot_id' => 'integer',
            'mapping_version_id' => 'integer',
            'total_balance' => 'decimal:2',
            'parent_total' => 'decimal:2',
            'difference_amount' => 'decimal:2',
            'source_config' => 'array',
        ];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(SnapshotRow::class)->orderBy('id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function mappingVersion(): BelongsTo
    {
        return $this->belongsTo(MappingVersion::class);
    }

    public function basisSnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'basis_snapshot_id');
    }

    public function versionLabel(): string
    {
        return 'v'.str_pad((string) $this->version_number, 2, '0', STR_PAD_LEFT);
    }

    /**
     * The date this balance describes: the EFS effective date, or the publish day for older rows.
     */
    public function balanceDate(): ?Carbon
    {
        $date = $this->effective_on ?? $this->published_at;

        return $date === null ? null : Carbon::parse($date->toDateString());
    }

    public function dateVersionLabel(): string
    {
        $date = $this->effective_on ?? $this->published_at;
        $dateText = $date ? $date->translatedFormat('d M Y') : '-';

        return "{$dateText} ({$this->versionLabel()})";
    }
}
