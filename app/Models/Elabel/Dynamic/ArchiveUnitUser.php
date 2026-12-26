<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Penugasan Pengguna ke Unit Pengelola Arsip.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $user_id
 * @property int|null $assigned_by
 * @property \Carbon\Carbon $assigned_at
 * @property \Carbon\Carbon|null $revoked_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class ArchiveUnitUser extends Model
{
    protected $table = 'archive_unit_users';

    protected $fillable = [
        'unit_id',
        'user_id',
        'assigned_by',
        'assigned_at',
        'revoked_at',
    ];

    protected $casts = [
        'assigned_at' => UtcDatetimeCast::class,
        'revoked_at' => UtcDatetimeCast::class,
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }
}
