<?php

namespace App\Models\Pemanfaatan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Histori tahapan proses Pemanfaatan BMD sesuai Permendagri 19/2016 jo. 7/2024.
 */
class PemanfaatanTahapan extends Model
{
    protected $table = 'pemanfaatan_tahapan';

    public const TAHAP_LIST = [
        'usulan' => 'Usulan / Permohonan Pemanfaatan',
        'penelitian' => 'Penelitian Administrasi & Fisik',
        'penilaian' => 'Penilaian BMD (KJPP / Tim Penilai)',
        'persetujuan' => 'Persetujuan Bupati / Pengelola Barang',
        'perjanjian' => 'Penandatanganan Perjanjian & BAST Serah',
        'monitoring' => 'Pengawasan & Monitoring Berkala',
        'perpanjangan' => 'Proses Perpanjangan Perjanjian',
        'pengakhiran' => 'Pengakhiran & BAST Pengembalian',
    ];

    protected $fillable = [
        'pemanfaatan_id',
        'tahap',
        'tanggal_tahap',
        'nomor_surat',
        'keterangan',
        'user_id',
    ];

    protected $casts = [
        'tanggal_tahap' => 'date',
    ];

    public function pemanfaatan(): BelongsTo
    {
        return $this->belongsTo(PemanfaatanBmd::class, 'pemanfaatan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getTahapLabelAttribute(): string
    {
        return self::TAHAP_LIST[$this->tahap] ?? ucfirst((string) $this->tahap);
    }
}
