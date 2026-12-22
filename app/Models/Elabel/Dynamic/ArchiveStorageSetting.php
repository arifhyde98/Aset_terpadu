<?php

namespace App\Models\Elabel\Dynamic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Konfigurasi Penyimpanan Arsip per Unit Pengelola.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $capacity_default
 * @property string $label_format
 * @property int $max_upload_bytes
 */
class ArchiveStorageSetting extends Model
{
    protected $table = 'archive_storage_settings';

    protected $fillable = [
        'unit_id',
        'capacity_default',
        'label_format',
        'max_upload_bytes',
    ];

    protected $casts = [
        'capacity_default' => 'integer',
        'max_upload_bytes' => 'integer',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }
}
