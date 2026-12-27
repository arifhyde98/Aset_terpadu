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
        'sebagian' => 'Disetor Sebagian',
        'lunas' => 'Lunas (Masuk RKUD)',
        'terlambat' => 'Menunggak / Terlambat',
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

    public function getStatusBadgeColorAttribute(): string
    {
        return match ($this->status_bayar) {
            'lunas' => 'success',
            'sebagian' => 'warning',
            'terlambat' => 'danger',
            default => 'secondary',
        };
    }
}
