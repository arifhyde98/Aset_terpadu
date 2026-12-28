<?php

namespace App\Models\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\Pemanfaatan\StatusPenguasaan;
use App\Models\Opd;
use App\Models\Scopes\TenantScope;
use App\Models\SubOpd;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Model utama Usulan dan Perjanjian Pemanfaatan BMD.
 * Mengacu pada Permendagri No. 19 Tahun 2016 jo. Permendagri No. 7 Tahun 2024.
 */
class PemanfaatanBmd extends Model
{
    use SoftDeletes;

    protected $table = 'pemanfaatan_bmd';

    public const POLA_PEMBAYARAN = [
        'sekaligus' => 'Sekaligus (Di Muka)',
        'tahunan' => 'Tahunan (Periodik)',
        'bulanan' => 'Bulanan',
        'bagi_hasil' => 'Kontribusi Tetap + Bagi Hasil',
        'tanpa_imbalan' => 'Tanpa Imbalan (Pinjam Pakai)',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
    }

    protected $fillable = [
        'kode_pemanfaatan',
        'opd_id',
        'sub_opd_id',
        'status_penguasaan',
        'bentuk_pemanfaatan',
        'mitra_id',
        'judul_peruntukan',
        'uraian_kegiatan',
        'nomor_laporan_penilaian',
        'tanggal_penilaian',
        'penilai_instansi',
        'nilai_wajar_penilaian',
        'nomor_sk_persetujuan',
        'tanggal_sk_persetujuan',
        'pejabat_pemberi_persetujuan',
        'nomor_perjanjian',
        'tanggal_perjanjian',
        'nomor_bast_serah',
        'tanggal_bast_serah',
        'tanggal_mulai',
        'tanggal_selesai',
        'jangka_waktu_bulan',
        'perpanjangan_ke',
        'parent_id',
        'tanggal_permohonan_perpanjangan',
        'alasan_perpanjangan',
        'nilai_sewa_atau_kontribusi',
        'pola_pembayaran',
        'persentase_bagi_hasil',
        'porsi_hasil_bangunan',
        'status',
        'nomor_bast_kembali',
        'tanggal_bast_kembali',
        'catatan_pengakhiran',
        'alasan_koreksi',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'keterangan',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'status_penguasaan' => StatusPenguasaan::class,
        'bentuk_pemanfaatan' => BentukPemanfaatan::class,
        'status' => StatusPemanfaatan::class,
        'tanggal_penilaian' => 'date',
        'tanggal_sk_persetujuan' => 'date',
        'tanggal_perjanjian' => 'date',
        'tanggal_bast_serah' => 'date',
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'tanggal_bast_kembali' => 'date',
        'tanggal_permohonan_perpanjangan' => 'date',
        'cancelled_at' => 'datetime',
        'nilai_wajar_penilaian' => 'decimal:2',
        'nilai_sewa_atau_kontribusi' => 'decimal:2',
        'persentase_bagi_hasil' => 'decimal:2',
        'jangka_waktu_bulan' => 'integer',
        'perpanjangan_ke' => 'integer',
    ];

    public function opd(): BelongsTo
    {
        return $this->belongsTo(Opd::class, 'opd_id');
    }

    public function subOpd(): BelongsTo
    {
        return $this->belongsTo(SubOpd::class, 'sub_opd_id');
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(PemanfaatanMitra::class, 'mitra_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function objek(): HasMany
    {
        return $this->hasMany(PemanfaatanObjek::class, 'pemanfaatan_id');
    }

    public function tahapan(): HasMany
    {
        return $this->hasMany(PemanfaatanTahapan::class, 'pemanfaatan_id')
            ->orderByDesc('tanggal_tahap')
            ->orderByDesc('id');
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(PemanfaatanPembayaran::class, 'pemanfaatan_id')
            ->orderBy('periode_tahun')
            ->orderBy('tanggal_jatuh_tempo');
    }

    public function dokumen(): HasMany
    {
        return $this->hasMany(PemanfaatanDokumen::class, 'pemanfaatan_id')
            ->orderByDesc('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Sisa hari sampai tanggal selesai (negatif jika melewati jatuh tempo).
     */
    public function getSisaHariAttribute(): ?int
    {
        if (!$this->tanggal_selesai) {
            return null;
        }

        return (int) Carbon::today()->diffInDays($this->tanggal_selesai, false);
    }

    /**
     * Menentukan apakah perjanjian aktif sudah melewati tanggal selesai.
     */
    public function getIsOverdueAttribute(): bool
    {
        return $this->status === StatusPemanfaatan::AKTIF
            && $this->sisa_hari !== null
            && $this->sisa_hari < 0;
    }

    /**
     * Menentukan apakah perjanjian aktif akan berakhir dalam N hari.
     */
    public function isExpiringWithin(int $days = 90): bool
    {
        return $this->status === StatusPemanfaatan::AKTIF
            && $this->sisa_hari !== null
            && $this->sisa_hari >= 0
            && $this->sisa_hari <= $days;
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * R5-01: Apakah kontrak sudah dibatalkan (baik berdasarkan status maupun timestamp pembatalan).
     */
    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null || $this->status === StatusPemanfaatan::DIBATALKAN;
    }

    /**
     * Apakah usulan masih boleh diubah langsung oleh operator OPD/KPB (P1-02).
     */
    public function isEditableByTenant(): bool
    {
        return in_array($this->status, [StatusPemanfaatan::DRAFT, StatusPemanfaatan::DIUSULKAN], true);
    }

    /**
     * Batas tanggal terakhir pengajuan perpanjangan (Pasal 155 Permendagri 7/2024).
     */
    public function batasPengajuanPerpanjangan(): ?Carbon
    {
        if (!$this->tanggal_selesai) {
            return null;
        }

        $bulan = $this->bentuk_pemanfaatan?->tenggatPerpanjanganBulan() ?? 0;
        if ($bulan <= 0) {
            return null;
        }

        return $this->tanggal_selesai->copy()->subMonthsNoOverflow($bulan);
    }

    /**
     * Cek apakah perjanjian boleh diperpanjang sesuai Permendagri 19/2016 jo. 7/2024 Pasal 155.
     */
    public function dapatDiperpanjang(?Carbon $tanggalPermohonan = null): bool
    {
        if (!in_array($this->status, [StatusPemanfaatan::AKTIF], true)) {
            return false;
        }

        $maxExt = $this->bentuk_pemanfaatan?->maxPerpanjangan();
        if ($maxExt === 0) {
            return false; // BGS / BSG tidak dapat diperpanjang
        }

        if ($maxExt !== null && $this->perpanjangan_ke >= $maxExt) {
            return false;
        }

        if ($tanggalPermohonan !== null) {
            $batas = $this->batasPengajuanPerpanjangan();
            if ($batas !== null && $tanggalPermohonan->gt($batas)) {
                return false;
            }
        }

        return true;
    }

    public function getPolaPembayaranLabelAttribute(): string
    {
        return self::POLA_PEMBAYARAN[$this->pola_pembayaran] ?? ucfirst((string) $this->pola_pembayaran);
    }
}
