<?php

namespace App\Models\Elabel\Dynamic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Map Penyimpanan Fisik Arsip di dalam Box.
 *
 * @property int $id
 * @property int $archive_box_id
 * @property string $kode
 * @property string $nama
 * @property bool $active
 */
class ArchiveFolder extends Model
{
    protected $table = 'archive_folders';

    protected $fillable = [
        'archive_box_id',
        'kode',
        'nama',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function box(): BelongsTo
    {
        return $this->belongsTo(ArchiveBox::class, 'archive_box_id');
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }
}
