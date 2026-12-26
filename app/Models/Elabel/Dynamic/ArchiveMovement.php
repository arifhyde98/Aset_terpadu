<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Riwayat Perpindahan Lokasi Fisik Arsip.
 *
 * @property int $id
 * @property int $archive_item_id
 * @property int $from_box_id
 * @property int $to_box_id
 * @property int|null $from_folder_id
 * @property int|null $to_folder_id
 * @property int|null $actor_id
 * @property \Carbon\Carbon $moved_at
 * @property string $reason
 */
class ArchiveMovement extends Model
{
    protected $table = 'archive_movements';

    protected $fillable = [
        'archive_item_id',
        'from_box_id',
        'to_box_id',
        'from_folder_id',
        'to_folder_id',
        'actor_id',
        'moved_at',
        'reason',
    ];

    protected $casts = [
        'moved_at' => UtcDatetimeCast::class,
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function fromBox(): BelongsTo
    {
        return $this->belongsTo(ArchiveBox::class, 'from_box_id');
    }

    public function toBox(): BelongsTo
    {
        return $this->belongsTo(ArchiveBox::class, 'to_box_id');
    }

    public function fromFolder(): BelongsTo
    {
        return $this->belongsTo(ArchiveFolder::class, 'from_folder_id');
    }

    public function toFolder(): BelongsTo
    {
        return $this->belongsTo(ArchiveFolder::class, 'to_folder_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
