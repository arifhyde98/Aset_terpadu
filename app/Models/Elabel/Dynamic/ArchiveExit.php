<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Pencatatan Arsip Keluar dan Pemulihan Arsip.
 *
 * @property int $id
 * @property int $archive_item_id
 * @property string $reason
 * @property array<string, mixed>|null $location_snapshot
 * @property \Carbon\Carbon $exited_at
 * @property int|null $exited_by
 * @property \Carbon\Carbon|null $restored_at
 * @property int|null $restored_by
 */
class ArchiveExit extends Model
{
    protected $table = 'archive_exits';

    protected $fillable = [
        'archive_item_id',
        'reason',
        'location_snapshot',
        'exited_at',
        'exited_by',
        'restored_at',
        'restored_by',
    ];

    protected $casts = [
        'location_snapshot' => 'array',
        'exited_at' => UtcDatetimeCast::class,
        'restored_at' => UtcDatetimeCast::class,
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function exiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exited_by');
    }

    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('restored_at');
    }
}
