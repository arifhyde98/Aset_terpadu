<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model Templat Berkas Kegiatan (Paket A6.2).
 *
 * Templat dimiliki masing-masing unit pengelola arsip dan hanya menyimpan
 * struktur persyaratan (nama persyaratan, wajib/opsional, urutan).
 * Tidak menyimpan dokumen aktual, lampiran, tautan, maupun data sensitif.
 */
class ArchiveDossierTemplate extends Model
{
    protected $table = 'archive_dossier_templates';

    protected $fillable = [
        'unit_id',
        'kode',
        'nama',
        'deskripsi',
        'active',
        'created_by',
        'updated_by',
        'deactivated_by',
        'deactivated_at',
        'lock_version',
    ];

    protected $casts = [
        'unit_id' => 'integer',
        'active' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
        'deactivated_by' => 'integer',
        'deactivated_at' => UtcDatetimeCast::class,
        'lock_version' => 'integer',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ArchiveDossierTemplateItem::class, 'template_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function deactivator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function isActive(): bool
    {
        return (bool) $this->active;
    }

    public function statusLabel(): string
    {
        return $this->isActive() ? 'Aktif' : 'Nonaktif';
    }
}
