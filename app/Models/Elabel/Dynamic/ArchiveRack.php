<?php

namespace App\Models\Elabel\Dynamic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model Rak Penyimpanan Fisik Arsip di dalam Ruangan.
 *
 * @property int $id
 * @property int $room_id
 * @property string $kode
 * @property int $levels
 * @property bool $active
 */
class ArchiveRack extends Model
{
    protected $table = 'archive_racks';

    protected $fillable = [
        'room_id',
        'kode',
        'levels',
        'active',
    ];

    protected $casts = [
        'levels' => 'integer',
        'active' => 'boolean',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(ArchiveRoom::class, 'room_id');
    }

    public function boxes(): HasMany
    {
        return $this->hasMany(ArchiveBox::class, 'rack_id');
    }

    public function activeBoxes(): HasMany
    {
        return $this->boxes()->where('active', true);
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }
}
