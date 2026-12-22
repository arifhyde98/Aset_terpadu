<?php

namespace App\Models\Elabel\Dynamic;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Log Peristiwa Audit Modul Manajemen Arsip Bidang.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int|null $actor_id
 * @property string $action
 * @property string $subject_type
 * @property int|null $subject_id
 * @property string|null $request_id
 * @property array|null $old_data
 * @property array|null $new_data
 * @property \Carbon\Carbon $occurred_at
 */
class ArchiveEvent extends Model
{
    protected $table = 'archive_events';

    protected $fillable = [
        'unit_id',
        'actor_id',
        'action',
        'subject_type',
        'subject_id',
        'request_id',
        'old_data',
        'new_data',
        'occurred_at',
    ];

    protected $casts = [
        'old_data' => 'array',
        'new_data' => 'array',
        'occurred_at' => \App\Casts\UtcDatetimeCast::class,
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
