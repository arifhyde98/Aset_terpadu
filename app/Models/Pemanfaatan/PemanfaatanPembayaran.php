<?php

namespace App\Models\Pemanfaatan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jadwal tagihan & realisasi setoran penerimaan Pemanfaatan BMD ke RKUD (PAD).
 */
class PemanfaatanPembayaran extends Model
{
    protected $table = 'pemanfaatan_pembayaran';

    public const JENIS_SETORAN = [
        'sewa' => 'Uang Sewa BMD',
        'kontribusi_tetap' => 'Kontribusi Tetap (KSP)',
        'kontribusi_tahunan' => 'Kontribusi Tahunan (BGS/BSG)',
        'pembagian_keuntungan' => 'Pembagian Keuntungan / Clawback',
        'upfront_payment' => 'Pembayaran di Muka (KETUPI)',
        'denda' => 'Denda Keterlambatan',
    ];

    public const STATUS_BAYAR = [
        'belum_bayar' => 'Belum Disetor',
        'menunggu_verifikasi' => 'Menunggu Verifikasi RKUD',
        'sebagian' => 'Disetor Sebagian',
        'lunas' => 'Lunas (Terverifikasi RKUD)',
        'terlambat' => 'Menunggak / Terlambat',
        'dibatalkan' => 'Dibatalkan',
    ];

    protected $fillable = [
        'pemanfaatan_id',
        'jenis_setoran',
        'periode_tahun',
        'keterangan_periode',
        'tanggal_jatuh_tempo',
        'nominal_tagihan',
        'tanggal_bayar',
        'nominal_terbayar',
        'nomor_sts_ntpd',
        'status_bayar',
        'file_bukti_path',
        'verified_by',
        'verified_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'keterangan',
        'created_by',
    ];

    protected $casts = [
        'periode_tahun' => 'integer',
        'tanggal_jatuh_tempo' => 'date',
        'tanggal_bayar' => 'date',
        'nominal_tagihan' => 'decimal:2',
        'nominal_terbayar' => 'decimal:2',
        'verified_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function pemanfaatan(): BelongsTo
    {
        return $this->belongsTo(PemanfaatanBmd::class, 'pemanfaatan_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getJenisSetoranLabelAttribute(): string
    {
        return self::JENIS_SETORAN[$this->jenis_setoran] ?? ucfirst((string) $this->jenis_setoran);
    }

    public function getStatusBayarLabelAttribute(): string
    {
        return self::STATUS_BAYAR[$this->status_bayar] ?? ucfirst((string) $this->status_bayar);
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('cancelled_at');
    }

    public function scopeVerified($query)
    {
        return $query->whereNotNull('verified_at')->whereNull('cancelled_at');
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null && $this->cancelled_at === null;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function getStatusBadgeColorAttribute(): string
    {
        return match ($this->status_bayar) {
            'lunas' => 'success',
            'menunggu_verifikasi' => 'info',
            'sebagian' => 'warning',
            'terlambat' => 'danger',
            'dibatalkan' => 'secondary',
            default => 'secondary',
        };
    }
}
