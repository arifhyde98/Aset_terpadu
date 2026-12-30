<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityRetentionRequest extends Model
{
    protected $table = 'activity_retention_requests';

    protected $fillable = [
        'request_uuid',
        'policy_id',
        'policy_version',
        'module_key',
        'opd_id',
        'cutoff_at',
        'cutoff_timezone',
        'status',
        'requested_by',
        'approved_by',
        'rejected_by',
        'request_notes',
        'decision_notes',
        'requested_at',
        'decided_at',
    ];

    protected $casts = [
        'policy_id' => 'integer',
        'policy_version' => 'integer',
        'opd_id' => 'integer',
        'requested_by' => 'integer',
        'approved_by' => 'integer',
        'rejected_by' => 'integer',
        'cutoff_at' => 'datetime',
        'requested_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ActivityRetentionPolicy::class, 'policy_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(ActivityRetentionCandidate::class, 'request_id');
    }
}
