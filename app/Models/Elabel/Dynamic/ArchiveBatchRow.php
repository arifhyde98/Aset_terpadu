<?php

namespace App\Models\Elabel\Dynamic;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveBatchRow extends Model
{
    public const STATE_VALID = 'valid';

    public const STATE_INVALID = 'invalid';

    public const STATE_COMMITTED = 'committed';

    public const STATE_SKIPPED = 'skipped';

    public const STATE_FAILED = 'failed';

    public const STATES = [
        self::STATE_VALID,
        self::STATE_INVALID,
        self::STATE_COMMITTED,
        self::STATE_SKIPPED,
        self::STATE_FAILED,
    ];

    protected $table = 'archive_batch_rows';

    protected $fillable = [
        'batch_id',
        'row_no',
        'raw_payload',
        'normalized_payload',
        'errors',
        'archive_item_id',
        'state',
    ];

    protected $casts = [
        'row_no' => 'integer',
        'raw_payload' => 'array',
        'normalized_payload' => 'array',
        'errors' => 'array',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ArchiveBatch::class, 'batch_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function stateLabel(): string
    {
        return match ($this->state) {
            self::STATE_VALID => 'Valid',
            self::STATE_INVALID => 'Tidak Valid',
            self::STATE_COMMITTED => 'Berhasil Disimpan',
            self::STATE_SKIPPED => 'Dilewati',
            self::STATE_FAILED => 'Gagal Saat Simpan',
            default => ucfirst((string) $this->state),
        };
    }
}
