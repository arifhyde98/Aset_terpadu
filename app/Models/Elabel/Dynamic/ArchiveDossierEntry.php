<?php

namespace App\Models\Elabel\Dynamic;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model ArchiveDossierEntry (Persyaratan & Tautan Dokumen pada Berkas Kegiatan — A6.1).
 *
 * Hanya merujuk archive_items milik Arsip Bidang pada unit yang sama.
 */
class ArchiveDossierEntry extends Model
{
    protected $table = 'archive_dossier_entries';

    protected $fillable = [
        'dossier_id',
        'archive_item_id',
        'expected_label',
        'required',
        'sort_order',
        'created_by',
    ];

    protected $casts = [
        'dossier_id' => 'integer',
        'archive_item_id' => 'integer',
        'required' => 'boolean',
        'sort_order' => 'integer',
        'created_by' => 'integer',
    ];

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(ArchiveDossier::class, 'dossier_id');
    }

    public function archiveItem(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
