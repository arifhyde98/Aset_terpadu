<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArchiveBatch extends Model
{
    public const KIND_IMPORT_ITEMS = 'import_items';

    public const KIND_UPLOAD_FILES = 'upload_files';

    public const KIND_EXPORT_CATALOG = 'export_catalog';

    public const KIND_EXPORT_REPORT = 'export_report';

    public const KINDS = [
        self::KIND_IMPORT_ITEMS,
        self::KIND_UPLOAD_FILES,
        self::KIND_EXPORT_CATALOG,
        self::KIND_EXPORT_REPORT,
    ];

    public const STATE_PREVIEWED = 'previewed';

    public const STATE_QUEUED = 'queued';

    public const STATE_PROCESSING = 'processing';

    public const STATE_COMPLETED = 'completed';

    public const STATE_COMPLETED_WITH_ERRORS = 'completed_with_errors';

    public const STATE_FAILED = 'failed';

    public const STATE_EXPIRED = 'expired';

    public const STATES = [
        self::STATE_PREVIEWED,
        self::STATE_QUEUED,
        self::STATE_PROCESSING,
        self::STATE_COMPLETED,
        self::STATE_COMPLETED_WITH_ERRORS,
        self::STATE_FAILED,
        self::STATE_EXPIRED,
    ];

    protected $table = 'archive_batches';

    protected $fillable = [
        'unit_id',
        'actor_id',
        'archive_type_id',
        'archive_type_version_id',
        'kind',
        'kode',
        'source_filename',
        'source_path',
        'source_checksum',
        'idempotency_key',
        'payload_meta',
        'result_path',
        'result_checksum',
        'state',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'processed_rows',
        'committed_at',
        'expires_at',
        'lock_version',
    ];

    protected $casts = [
        'payload_meta' => 'array',
        'total_rows' => 'integer',
        'valid_rows' => 'integer',
        'invalid_rows' => 'integer',
        'processed_rows' => 'integer',
        'committed_at' => UtcDatetimeCast::class,
        'expires_at' => UtcDatetimeCast::class,
        'lock_version' => 'integer',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function archiveType(): BelongsTo
    {
        return $this->belongsTo(ArchiveType::class, 'archive_type_id');
    }

    public function typeVersion(): BelongsTo
    {
        return $this->belongsTo(ArchiveTypeVersion::class, 'archive_type_version_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ArchiveBatchRow::class, 'batch_id')->orderBy('row_no');
    }

    public function scopeForUnit(Builder $query, int $unitId): Builder
    {
        return $query->where('unit_id', $unitId);
    }

    public function isPreviewed(): bool
    {
        return $this->state === self::STATE_PREVIEWED;
    }

    public function canCommit(): bool
    {
        return $this->state === self::STATE_PREVIEWED && $this->valid_rows > 0;
    }

    public function canRetry(): bool
    {
        return in_array($this->state, [self::STATE_COMPLETED_WITH_ERRORS, self::STATE_FAILED], true)
            && $this->rows()->where('state', ArchiveBatchRow::STATE_FAILED)->exists();
    }

    public function stateLabel(): string
    {
        return match ($this->state) {
            self::STATE_PREVIEWED => 'Pratinjau Siap Commit',
            self::STATE_QUEUED => 'Antrean',
            self::STATE_PROCESSING => 'Sedang Diproses',
            self::STATE_COMPLETED => 'Selesai',
            self::STATE_COMPLETED_WITH_ERRORS => 'Selesai Sebagian (Ada Gagal)',
            self::STATE_FAILED => 'Gagal',
            self::STATE_EXPIRED => 'Kedaluwarsa',
            default => ucfirst((string) $this->state),
        };
    }
}
