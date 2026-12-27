<?php

namespace App\Models\Pemanfaatan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Master Mitra Pemanfaatan BMD (Pihak Ketiga / Pemerintah Pusat / Pemda Lain / Swasta).
 */
class PemanfaatanMitra extends Model
{
    use SoftDeletes;

    protected $table = 'pemanfaatan_mitra';

    public const JENIS_MITRA = [
        'pemerintah_pusat' => 'Pemerintah Pusat / Instansi Vertikal',
        'pemda_lain' => 'Pemerintah Daerah Lainnya',
        'bumn_bumd' => 'BUMN / BUMD',
        'swasta_badan_usaha' => 'Swasta / Badan Usaha (PT/CV)',
        'koperasi' => 'Koperasi',
        'yayasan_lembaga' => 'Yayasan / Lembaga Sosial',
        'perorangan' => 'Perorangan / UMKM',
    ];

    protected $fillable = [
        'jenis_mitra',
        'nama_mitra',
        'npwp_nik',
        'nomor_akta_izin',
        'alamat',
        'nama_penanggung_jawab',
        'jabatan_pj',
        'telepon',
        'email',
        'aktif',
        'created_by',
    ];

    protected $casts = [
        'aktif' => 'boolean',
    ];

    public function pemanfaatan(): HasMany
    {
        return $this->hasMany(PemanfaatanBmd::class, 'mitra_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getJenisMitraLabelAttribute(): string
    {
        return self::JENIS_MITRA[$this->jenis_mitra] ?? ucfirst(str_replace('_', ' ', (string) $this->jenis_mitra));
    }
}
