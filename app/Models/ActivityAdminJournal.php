<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Prototipe Tahap 1B Paket B2.2 — Model jurnal administratif append-only.
 */
class ActivityAdminJournal extends Model
{
    public $timestamps = false;

    protected $table = 'activity_admin_journals';

    protected $fillable = [
        'journal_uuid',
        'sequence_no',
        'correlation_id',
        'event_type',
        'actor_id',
        'actor_name',
        'actor_role',
        'actor_opd_id',
        'actor_opd_name',
        'actor_type',
        'target_type',
        'target_id',
        'summary',
        'metadata',
        'prev_hash',
        'entry_hash',
        'is_retention_exempt',
        'recorded_at',
    ];

    protected $casts = [
        'sequence_no' => 'integer',
        'actor_id' => 'integer',
        'actor_opd_id' => 'integer',
        'is_retention_exempt' => 'boolean',
        'recorded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('activity_admin_journals bersifat append-only: operasi UPDATE dilarang pada model.');
        });

        static::deleting(static function (): void {
            throw new LogicException('activity_admin_journals bersifat append-only: operasi DELETE dilarang pada model.');
        });

        if (method_exists(static::class, 'forceDeleting')) {
            static::forceDeleting(static function (): void {
                throw new LogicException('activity_admin_journals bersifat append-only: operasi FORCE DELETE dilarang pada model.');
            });
        }
    }
}
