<?php

namespace App\Models\Pemanfaatan;

use App\Models\AsetTanah;
use App\Models\Bangunan;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Objek aset BMD (KIB A Tanah / KIB C Bangunan / KIB B Kendaraan / Lainnya)
 * yang menjadi cakupan sebuah perjanjian Pemanfaatan BMD.
 */
class PemanfaatanObjek extends Model
{
    protected $table = 'pemanfaatan_objek';

    public const JENIS_ASET = [
        'tanah' => 'Tanah (KIB A - SIPAT)',
        'bangunan' => 'Gedung & Bangunan (KIB C)',
        'kendaraan' => 'Kendaraan Dinas (KIB B - E-RANDIS)',
        'lainnya' => 'BMD Selain Tanah/Bangunan',
    ];

    protected $fillable = [
        'pemanfaatan_id',
        'jenis_aset',
        'aset_tanah_id',
        'aset_bangunan_id',
        'vehicle_id',
        'kode_aset_snapshot',
        'nama_objek_snapshot',
        'lokasi_snapshot',
        'lingkup_pemanfaatan',
        'luas_dimanfaatkan_m2',
        'keterangan_objek',
    ];

    protected $casts = [
        'luas_dimanfaatkan_m2' => 'decimal:2',
    ];

    public function pemanfaatan(): BelongsTo
    {
        return $this->belongsTo(PemanfaatanBmd::class, 'pemanfaatan_id');
    }

    public function asetTanah(): BelongsTo
    {
        return $this->belongsTo(AsetTanah::class, 'aset_tanah_id', 'id_aset')->withoutGlobalScopes();
    }

    public function asetBangunan(): BelongsTo
    {
        return $this->belongsTo(Bangunan::class, 'aset_bangunan_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id')->withoutGlobalScopes();
    }

    public function getJenisAsetLabelAttribute(): string
    {
        return self::JENIS_ASET[$this->jenis_aset] ?? ucfirst((string) $this->jenis_aset);
    }
}
