<?php

namespace App\Models\Elabel\Dynamic;

use App\Models\Opd;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model Unit Pengelola Arsip di bawah OPD induk.
 *
 * @property int $id
 * @property int $opd_id
 * @property string $kode
 * @property string $nama
 * @property bool $active
 * @property \Carbon\Carbon|null $activated_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class ArchiveUnit extends Model
{
    use HasFactory;

    protected $table = 'archive_units';

    protected $fillable = [
        'opd_id',
        'kode',
        'nama',
        'active',
        'activated_at',
    ];

    protected $casts = [
        'active' => 'boolean',
        'activated_at' => \App\Casts\UtcDatetimeCast::class,
    ];

    public function opd(): BelongsTo
    {
        return $this->belongsTo(Opd::class, 'opd_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ArchiveUnitUser::class, 'unit_id');
    }

    public function activeMemberships(): HasMany
    {
        return $this->memberships()->whereNull('revoked_at');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'archive_unit_users', 'unit_id', 'user_id')
            ->withPivot(['assigned_by', 'assigned_at', 'revoked_at'])
            ->withTimestamps();
    }

    public function activeUsers(): BelongsToMany
    {
        return $this->users()->wherePivotNull('revoked_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ArchiveEvent::class, 'unit_id');
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }
}
