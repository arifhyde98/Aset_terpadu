<?php

namespace App\Models\Elabel\Dynamic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Baris Persyaratan pada Templat Berkas Kegiatan (Paket A6.2).
 */
class ArchiveDossierTemplateItem extends Model
{
    protected $table = 'archive_dossier_template_items';

    protected $fillable = [
        'template_id',
        'expected_label',
        'required',
        'sort_order',
    ];

    protected $casts = [
        'template_id' => 'integer',
        'required' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(ArchiveDossierTemplate::class, 'template_id');
    }
}
