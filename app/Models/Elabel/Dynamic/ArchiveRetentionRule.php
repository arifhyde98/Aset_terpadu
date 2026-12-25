<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArchiveRetentionRule extends Model
{
    public const TRIGGER_REGISTERED_AT = 'registered_at';

    public const TRIGGER_TAHUN_DOKUMEN = 'tahun_dokumen';

    public const TRIGGER_EXITED_AT = 'exited_at';

    public const TRIGGER_EVENTS = [
        self::TRIGGER_REGISTERED_AT,
        self::TRIGGER_TAHUN_DOKUMEN,
        self::TRIGGER_EXITED_AT,
    ];

    public const DISPOSITION_PERMANEN = 'permanen';

    public const DISPOSITION_MUSNAH = 'musnah';

    public const DISPOSITION_DINILAI_KEMBALI = 'dinilai_kembali';

    public const FINAL_DISPOSITIONS = [
        self::DISPOSITION_PERMANEN,
        self::DISPOSITION_MUSNAH,
        self::DISPOSITION_DINILAI_KEMBALI,
    ];

    protected $table = 'archive_retention_rules';

    protected $fillable = [
        'unit_id',
        'archive_type_id',
        'version',
        'basis',
        'trigger_event',
        'active_months',
        'inactive_months',
        'final_disposition',
        'notes',
        'approved_by',
        'approved_at',
        'created_by',
    ];

    protected $casts = [
        'version' => 'integer',
        'active_months' => 'integer',
        'inactive_months' => 'integer',
        'approved_at' => UtcDatetimeCast::class,
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function archiveType(): BelongsTo
    {
        return $this->belongsTo(ArchiveType::class, 'archive_type_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ArchiveRetentionReview::class, 'rule_id');
    }

    public function scopeForUnit(Builder $query, int $unitId): Builder
    {
        return $query->where('unit_id', $unitId);
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function triggerLabel(): string
    {
        return match ($this->trigger_event) {
            self::TRIGGER_REGISTERED_AT => 'Tanggal Registrasi',
            self::TRIGGER_TAHUN_DOKUMEN => 'Tahun Dokumen (1 Jan)',
            self::TRIGGER_EXITED_AT => 'Tanggal Keluar Arsip',
            default => $this->trigger_event,
        };
    }

    public function dispositionLabel(): string
    {
        return match ($this->final_disposition) {
            self::DISPOSITION_PERMANEN => 'Permanen (Simpan Selamanya)',
            self::DISPOSITION_MUSNAH => 'Usulkan Musnah',
            self::DISPOSITION_DINILAI_KEMBALI => 'Dinilai Kembali',
            default => $this->final_disposition,
        };
    }
}
