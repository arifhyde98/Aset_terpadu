<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveInventoryLine extends Model
{
    public const TYPE_EXPECTED = 'expected';

    public const TYPE_UNEXPECTED_FOUND = 'unexpected_found';

    public const RESULT_BELUM_DIPERIKSA = 'belum_diperiksa';

    public const RESULT_LENGKAP = 'lengkap';

    public const RESULT_DIPINJAM = 'dipinjam';

    public const RESULT_SALAH_LOKASI = 'salah_lokasi';

    public const RESULT_RUSAK = 'rusak';

    public const RESULT_TIDAK_DITEMUKAN = 'tidak_ditemukan';

    public const RESULTS = [
        self::RESULT_BELUM_DIPERIKSA,
        self::RESULT_LENGKAP,
        self::RESULT_DIPINJAM,
        self::RESULT_SALAH_LOKASI,
        self::RESULT_RUSAK,
        self::RESULT_TIDAK_DITEMUKAN,
    ];

    public const DISCREPANCY_RESULTS = [
        self::RESULT_DIPINJAM,
        self::RESULT_SALAH_LOKASI,
        self::RESULT_RUSAK,
        self::RESULT_TIDAK_DITEMUKAN,
    ];

    protected $table = 'archive_inventory_lines';

    protected $fillable = [
        'inventory_id',
        'archive_item_id',
        'line_type',
        'expected_location',
        'result',
        'notes',
        'actual_box_id',
        'actual_location_note',
        'active_loan_id',
        'observed_at',
        'actor_id',
        'review_acknowledged_at',
        'reviewed_state',
        'result_history',
    ];

    protected $casts = [
        'expected_location' => 'array',
        'reviewed_state' => 'array',
        'result_history' => 'array',
        'observed_at' => UtcDatetimeCast::class,
        'review_acknowledged_at' => UtcDatetimeCast::class,
    ];

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(ArchiveInventory::class, 'inventory_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function actualBox(): BelongsTo
    {
        return $this->belongsTo(ArchiveBox::class, 'actual_box_id');
    }

    public function activeLoan(): BelongsTo
    {
        return $this->belongsTo(ArchiveLoan::class, 'active_loan_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function resultLabel(string $result): string
    {
        return match ($result) {
            self::RESULT_BELUM_DIPERIKSA => 'Belum Diperiksa',
            self::RESULT_LENGKAP => 'Lengkap / Ditemukan',
            self::RESULT_DIPINJAM => 'Dipinjam',
            self::RESULT_SALAH_LOKASI => 'Salah Lokasi',
            self::RESULT_RUSAK => 'Rusak',
            self::RESULT_TIDAK_DITEMUKAN => 'Tidak Ditemukan',
            default => ucfirst(str_replace('_', ' ', $result)),
        };
    }

    public static function resultBadgeClass(string $result): string
    {
        return match ($result) {
            self::RESULT_LENGKAP => 'bg-success-subtle text-success-emphasis border border-success-subtle',
            self::RESULT_DIPINJAM => 'bg-info-subtle text-info-emphasis border border-info-subtle',
            self::RESULT_SALAH_LOKASI => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            self::RESULT_RUSAK => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
            self::RESULT_TIDAK_DITEMUKAN => 'bg-danger text-white',
            default => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        };
    }
}
