<?php

namespace App\Models\Pemanfaatan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dokumen pendukung Pemanfaatan BMD yang disimpan pada disk privat.
 */
class PemanfaatanDokumen extends Model
{
    protected $table = 'pemanfaatan_dokumen';

    public const JENIS_DOKUMEN = [
        'surat_permohonan' => 'Surat Permohonan / Usulan',
        'laporan_penilaian' => 'Laporan Penilaian BMD (KJPP / Tim Penilai)',
        'sk_persetujuan' => 'SK Persetujuan Bupati / Pengelola Barang',
        'perjanjian' => 'Naskah Perjanjian Pemanfaatan',
        'bast_serah' => 'BAST Penyerahan Objek',
        'bast_kembali' => 'BAST Pengembalian Objek',
        'foto_lokasi' => 'Dokumentasi / Foto Objek',
        'lainnya' => 'Dokumen Pendukung Lainnya',
    ];

    protected $fillable = [
        'pemanfaatan_id',
        'jenis_dokumen',
        'nama_dokumen',
        'file_path',
        'mime_type',
        'file_size',
        'uploaded_by',
    ];

    public function pemanfaatan(): BelongsTo
    {
        return $this->belongsTo(PemanfaatanBmd::class, 'pemanfaatan_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getJenisDokumenLabelAttribute(): string
    {
        return self::JENIS_DOKUMEN[$this->jenis_dokumen] ?? ucfirst((string) $this->jenis_dokumen);
    }
}
