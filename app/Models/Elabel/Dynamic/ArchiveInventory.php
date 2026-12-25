<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArchiveInventory extends Model
{
    public const STATE_OPEN = 'open';

    public const STATE_CLOSED = 'closed';

    public const STATES = [
        self::STATE_OPEN,
        self::STATE_CLOSED,
    ];

    protected $table = 'archive_inventories';

    protected $fillable = [
        'unit_id',
        'archive_box_id',
        'kode',
        'state',
        'active_box_id',
        'expected_box_snapshot',
        'notes',
        'closing_notes',
        'box_drift_acknowledged_at',
        'box_drift_acknowledged_by',
        'box_drift_reviewed_item_ids',
        'scope_reviews',
        'started_by',
        'started_at',
        'closed_by',
        'closed_at',
        'lock_version',
    ];

    protected $casts = [
        'expected_box_snapshot' => 'array',
        'box_drift_reviewed_item_ids' => 'array',
        'scope_reviews' => 'array',
        'box_drift_acknowledged_at' => UtcDatetimeCast::class,
        'started_at' => UtcDatetimeCast::class,
        'closed_at' => UtcDatetimeCast::class,
        'lock_version' => 'integer',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function box(): BelongsTo
    {
        return $this->belongsTo(ArchiveBox::class, 'archive_box_id');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ArchiveInventoryLine::class, 'inventory_id')->orderBy('id');
    }

    public function scopeForUnit(Builder $query, int $unitId): Builder
    {
        return $query->where('unit_id', $unitId);
    }

    public function isOpen(): bool
    {
        return $this->state === self::STATE_OPEN;
    }

    public function isClosed(): bool
    {
        return $this->state === self::STATE_CLOSED;
    }

    public function stateLabel(): string
    {
        return match ($this->state) {
            self::STATE_OPEN => 'Berjalan',
            self::STATE_CLOSED => 'Selesai & Terkunci',
            default => ucfirst((string) $this->state),
        };
    }
}
