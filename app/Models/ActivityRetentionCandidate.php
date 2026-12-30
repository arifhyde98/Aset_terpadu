<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityRetentionCandidate extends Model
{
    public $timestamps = false;

    protected $table = 'activity_retention_candidates';

    protected $fillable = [
        'request_id',
        'source_table',
        'source_id',
        'module_key',
        'opd_id',
        'source_created_at',
        'eligibility_status',
        'exclusion_reason',
        'evaluated_at',
    ];

    protected $casts = [
        'request_id' => 'integer',
        'source_id' => 'integer',
        'opd_id' => 'integer',
        'source_created_at' => 'datetime',
        'evaluated_at' => 'datetime',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ActivityRetentionRequest::class, 'request_id');
    }
}
