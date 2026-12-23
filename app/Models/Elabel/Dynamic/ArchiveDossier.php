<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model ArchiveDossier (Berkas Kegiatan Arsip Bidang — Paket A6.1).
 *
 * Mengelompokkan dokumen archive_items dalam satu unit pengelola untuk suatu kegiatan,
 * tanpa rujukan lintas katalog khusus (BPKB/Sertifikat/Surat Penyerahan).
 */
class ArchiveDossier extends Model
{
    public const STATUS_DRAF = 'draf';

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_DITUTUP = 'ditutup';

    /**
     * Status kegiatan yang sah.
     *
     * @var array<int, string>
     */
    public const STATUSES = [
        self::STATUS_DRAF,
        self::STATUS_AKTIF,
        self::STATUS_DITUTUP,
    ];

    /**
     * Status kegiatan yang dapat dipilih saat buat/ubah (sebelum ditutup).
     *
     * @var array<int, string>
     */
    public const EDITABLE_STATUSES = [
        self::STATUS_DRAF,
        self::STATUS_AKTIF,
    ];

    public const COMPLETENESS_BELUM_DINILAI = 'belum_dinilai';

    public const COMPLETENESS_BELUM_LENGKAP = 'belum_lengkap';

    public const COMPLETENESS_LENGKAP = 'lengkap';

    /**
     * @var array<int, string>
     */
    public const COMPLETENESS_STATUSES = [
        self::COMPLETENESS_BELUM_DINILAI,
        self::COMPLETENESS_BELUM_LENGKAP,
        self::COMPLETENESS_LENGKAP,
    ];

    public const ACCESS_INTERNAL = 'internal';

    protected $table = 'archive_dossiers';

    protected $fillable = [
        'unit_id',
        'kode',
        'nama',
        'tahun',
        'keterangan',
        'responsible_user_id',
        'status',
        'access_level',
        'created_by',
        'closed_by',
        'closed_at',
        'lock_version',
    ];

    protected $casts = [
        'unit_id' => 'integer',
        'tahun' => 'integer',
        'responsible_user_id' => 'integer',
        'created_by' => 'integer',
        'closed_by' => 'integer',
        'closed_at' => UtcDatetimeCast::class,
        'lock_version' => 'integer',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ArchiveUnit::class, 'unit_id');
    }

    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ArchiveDossierEntry::class, 'dossier_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_DITUTUP;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAF => 'Draf',
            self::STATUS_AKTIF => 'Aktif',
            self::STATUS_DITUTUP => 'Ditutup',
            default => ucfirst((string) $this->status),
        };
    }

    public function scopeForUnit(Builder $query, int $unitId): Builder
    {
        return $query->where('unit_id', $unitId);
    }
}
