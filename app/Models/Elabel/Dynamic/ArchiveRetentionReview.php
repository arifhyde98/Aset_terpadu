<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveRetentionReview extends Model
{
    public const STATUS_AKTIF = 'aktif';

    public const STATUS_INAKTIF = 'inaktif';

    public const STATUS_USULAN = 'usulan';

    public const STATUS_DITAHAN = 'ditahan';

    public const STATUS_DIPUTUSKAN = 'diputuskan';

    public const STATUSES = [
        self::STATUS_AKTIF,
        self::STATUS_INAKTIF,
        self::STATUS_USULAN,
        self::STATUS_DITAHAN,
        self::STATUS_DIPUTUSKAN,
    ];

    public const DECISION_PERTAHANKAN = 'pertahankan';

    public const DECISION_PERMANEN = 'permanen';

    public const DECISION_USULKAN_MUSNAH = 'usulkan_musnah';

    public const DECISION_DINILAI_KEMBALI = 'dinilai_kembali';

    public const DECISIONS = [
        self::DECISION_PERTAHANKAN,
        self::DECISION_PERMANEN,
        self::DECISION_USULKAN_MUSNAH,
        self::DECISION_DINILAI_KEMBALI,
    ];

    protected $table = 'archive_retention_reviews';

    protected $fillable = [
        'unit_id',
        'archive_item_id',
        'rule_id',
        'trigger_date',
        'inactive_on',
        'due_on',
        'status',
        'hold_reason',
        'held_by',
        'held_at',
        'decision',
        'decision_notes',
        'decided_by',
        'decided_at',
        'evidence_path',
        'evidence_name',
        'lock_version',
    ];

    protected $casts = [
        'trigger_date' => 'date',
        'inactive_on' => 'date',
        'due_on' => 'date',
        'held_at' => UtcDatetimeCast::class,
        'decided_at' => UtcDatetimeCast::class,
        'lock_version' => 'integer',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ArchiveRetentionRule::class, 'rule_id');
    }

    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopeForUnit(Builder $query, int $unitId): Builder
    {
        return $query->where('unit_id', $unitId);
    }

    public function isHeld(): bool
    {
        return $this->status === self::STATUS_DITAHAN || trim((string) $this->hold_reason) !== '';
    }

    public function isDecided(): bool
    {
        return $this->status === self::STATUS_DIPUTUSKAN;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_AKTIF => 'Aktif',
            self::STATUS_INAKTIF => 'Inaktif',
            self::STATUS_USULAN => 'Usulan Penyusutan',
            self::STATUS_DITAHAN => 'Ditahan (Hold)',
            self::STATUS_DIPUTUSKAN => 'Diputuskan',
            default => ucfirst((string) $this->status),
        };
    }

    public function decisionLabel(): string
    {
        return match ($this->decision) {
            self::DECISION_PERTAHANKAN => 'Pertahankan',
            self::DECISION_PERMANEN => 'Permanen',
            self::DECISION_USULKAN_MUSNAH => 'Usulkan Musnah',
            self::DECISION_DINILAI_KEMBALI => 'Dinilai Kembali',
            default => '-',
        };
    }
}
