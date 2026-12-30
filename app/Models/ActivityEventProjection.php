<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Prototipe Tahap 1B Paket B2 — Proyeksi kejadian aktivitas & identitas historis.
 */
class ActivityEventProjection extends Model
{
    public $timestamps = false;

    protected $table = 'activity_event_projections';

    protected $fillable = [
        'event_uuid',
        'correlation_id',
        'source_table',
        'source_id',
        'module_key',
        'activity_type',
        'source_created_at',
        'has_before',
        'has_after',
        'actor_identity_status',
        'actor_id',
        'actor_name',
        'actor_role',
        'actor_opd_id',
        'actor_opd_name',
        'actor_opd_source',
        'actor_type',
        'identity_recorded_at',
        'sanitized_description',
        'sanitized_search_text',
        'sanitizer_version',
        'projected_at',
        'search_rebuilt_at',
    ];

    protected $casts = [
        'source_id' => 'integer',
        'has_before' => 'boolean',
        'has_after' => 'boolean',
        'actor_id' => 'integer',
        'actor_opd_id' => 'integer',
        'source_created_at' => 'datetime',
        'identity_recorded_at' => 'datetime',
        'projected_at' => 'datetime',
        'search_rebuilt_at' => 'datetime',
    ];
}
