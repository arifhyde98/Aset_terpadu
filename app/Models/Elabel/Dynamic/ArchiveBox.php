<?php

namespace App\Models\Elabel\Dynamic;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model ArchiveBox (Manajemen Box Fisik Arsip Dinamis)
 * 
 * @property int $id
 * @property int $archive_type_id
 * @property string $nomor_box
 * @property string|null $barcode_code
 * @property string|null $lokasi_rak
 * @property int|null $tahun
 * @property int $kapasitas_maksimal
 * @property string|null $keterangan
 * @property int|null $created_by
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class ArchiveBox extends Model
{
    use HasFactory;

    protected $table = 'archive_boxes';

    protected $fillable = [
        'unit_id',
        'archive_type_id',
        'rack_id',
        'shelf_no',
        'nomor_box',
        'barcode_code',
        'lokasi_rak',
        'tahun',
        'kapasitas_maksimal',
        'active',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'shelf_no' => 'integer',
        'kapasitas_maksimal' => 'integer',
        'active' => 'boolean',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(ArchiveRack::class, 'rack_id');
    }

    public function folders(): HasMany
    {
        return $this->hasMany(ArchiveFolder::class, 'archive_box_id');
    }

    public function activeFolders(): HasMany
    {
        return $this->folders()->where('active', true);
    }

    public function archiveType(): BelongsTo
    {
        return $this->belongsTo(ArchiveType::class, 'archive_type_id');
    }

    public function scopeForUnit($query, int $unitId)
    {
        return $query->where('unit_id', $unitId);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ArchiveItem::class, 'archive_box_id');
    }

    public function getItemCountAttribute(): int
    {
        return $this->items()->count();
    }
}
