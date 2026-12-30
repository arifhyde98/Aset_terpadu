<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityRetentionPolicy extends Model
{
    protected $table = 'activity_retention_policies';

    protected $fillable = [
        'policy_code',
        'version',
        'name',
        'module_key',
        'retention_days',
        'timezone',
        'is_active',
        'legal_basis_reference',
        'created_by',
        'approved_by',
        'effective_at',
    ];

    protected $casts = [
        'version' => 'integer',
        'retention_days' => 'integer',
        'is_active' => 'boolean',
        'effective_at' => 'datetime',
    ];
}
