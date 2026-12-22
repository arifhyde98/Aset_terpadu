<?php

namespace App\Models\Elabel\Dynamic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model Ruangan Penyimpanan Fisik Arsip per Unit Pengelola.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $kode
 * @property string $nama
 * @property bool $active
 */
class ArchiveRoom extends Model
{
    protected $table = 'archive_rooms';

    protected $fillable = [
        'unit_id',
        'kode',
        'nama',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function racks(): HasMany
    {
        return $this->hasMany(ArchiveRack::class, 'room_id');
    }

    public function activeRacks(): HasMany
    {
        return $this->racks()->where('active', true);
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeForUnit($query, int $unitId)
    {
        return $query->where('unit_id', $unitId);
    }
}
