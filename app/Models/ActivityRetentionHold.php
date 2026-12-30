<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityRetentionHold extends Model
{
    protected $table = 'activity_retention_holds';

    protected $fillable = [
        'hold_code',
        'scope_type',
        'module_key',
        'opd_id',
        'source_table',
        'source_id',
        'reason',
        'status',
        'placed_by',
        'released_by',
        'placed_at',
        'released_at',
        'expires_at',
    ];

    protected $casts = [
        'opd_id' => 'integer',
        'source_id' => 'integer',
        'placed_at' => 'datetime',
        'released_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
