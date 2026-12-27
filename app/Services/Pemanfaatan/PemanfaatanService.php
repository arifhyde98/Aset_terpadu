<?php

namespace App\Services\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\UserRole;
use App\Models\AsetTanah;
use App\Models\Bangunan;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Pemanfaatan\PemanfaatanObjek;
use App\Models\Pemanfaatan\PemanfaatanPembayaran;
use App\Models\Pemanfaatan\PemanfaatanTahapan;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service inti pengelolaan Modul Pemanfaatan BMD.
 * Mengadopsi pola kanonikal AsetTanahService & SipatService.
 */
class PemanfaatanService
{
    /**
     * Membuat kode pemanfaatan unik format PMF-{BENTUK}-{TAHUN}-{URUT}.
     */
    public function generateKode(BentukPemanfaatan $bentuk): string
    {
        $tahun = now()->format('Y');
        $prefix = 'PMF-' . strtoupper($bentuk->value) . '-' . $tahun . '-';

        $latest = PemanfaatanBmd::withoutGlobalScopes()
            ->withTrashed()
            ->where('kode_pemanfaatan', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('kode_pemanfaatan');

        $nextNumber = 1;
        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        }

        return $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Kueri kanonikal untuk daftar, monitoring, dan pelaporan Pemanfaatan BMD.
     */
    public function buildQuery(Request $request): Builder
    {
        $query = PemanfaatanBmd::query()
            ->with(['opd', 'subOpd', 'mitra', 'objek'])
            ->withSum('pembayaran as total_tagihan', 'nominal_tagihan')
            ->withSum('pembayaran as total_terbayar', 'nominal_terbayar');

        if ($request->filled('opd_id')) {
            $query->where('opd_id', $request->integer('opd_id'));
        }

        if ($request->filled('bentuk_pemanfaatan')) {
            $query->where('bentuk_pemanfaatan', $request->string('bentuk_pemanfaatan')->toString());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('status_penguasaan')) {
            $query->where('status_penguasaan', $request->string('status_penguasaan')->toString());
        }

        if ($request->filled('tahun')) {
            $tahun = $request->integer('tahun');
            $query->where(function (Builder $q) use ($tahun) {
                $q->whereYear('tanggal_mulai', $tahun)
                    ->orWhereYear('tanggal_perjanjian', $tahun)
                    ->orWhereYear('created_at', $tahun);
            });
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function (Builder $q) use ($search) {
                $q->where('kode_pemanfaatan', 'like', "%{$search}%")
                    ->orWhere('judul_peruntukan', 'like', "%{$search}%")
                    ->orWhere('nomor_perjanjian', 'like', "%{$search}%")
                    ->orWhere('nomor_sk_persetujuan', 'like', "%{$search}%")
                    ->orWhereHas('mitra', fn (Builder $mq) => $mq->where('nama_mitra', 'like', "%{$search}%"))
                    ->orWhereHas('objek', fn (Builder $oq) => $oq->where('nama_objek_snapshot', 'like', "%{$search}%")
                        ->orWhere('kode_aset_snapshot', 'like', "%{$search}%"));
            });
        }

        $sort = $request->string('sort', 'latest')->toString();
        match ($sort) {
            'oldest' => $query->orderBy('created_at', 'asc'),
            'selesai_asc' => $query->orderByRaw('CASE WHEN tanggal_selesai IS NULL THEN 1 ELSE 0 END, tanggal_selesai ASC'),
            'nilai_desc' => $query->orderByDesc('nilai_sewa_atau_kontribusi'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query;
    }

    /**
     * Memastikan pengguna ber-role OPD/KPB hanya dapat mengakses data instansinya.
     */
    public function checkOwnership(PemanfaatanBmd $pemanfaatan, User $user): void
    {
        if (in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true)) {
            return;
        }

        if ($user->role === UserRole::OPD) {
            if (is_null($user->opd_id) || (int) $pemanfaatan->opd_id !== (int) $user->opd_id) {
                abort(403, 'Anda tidak memiliki izin mengakses data Pemanfaatan BMD milik instansi lain.');
            }
            return;
        }

        if ($user->role === UserRole::KPB) {
            if (is_null($user->sub_opd_id) || (int) $pemanfaatan->sub_opd_id !== (int) $user->sub_opd_id) {
                abort(403, 'Anda tidak memiliki izin mengakses data Pemanfaatan BMD milik unit kerja lain.');
            }
            return;
        }

        abort(403, 'Akses ditolak.');
    }

    /**
     * Simpan data Pemanfaatan BMD baru beserta objek dan tahapan awal secara transaksional.
     */
    public function createPemanfaatan(array $data, array $objekItems, User $user): PemanfaatanBmd
    {
        return DB::transaction(function () use ($data, $objekItems, $user) {
            $bentuk = BentukPemanfaatan::from($data['bentuk_pemanfaatan']);

            $data['kode_pemanfaatan'] = $this->generateKode($bentuk);
            $data['created_by'] = $user->id;
            $data['updated_by'] = $user->id;

            if (!$bentuk->hasImbalan()) {
                $data['nilai_sewa_atau_kontribusi'] = 0;
                $data['pola_pembayaran'] = 'tanpa_imbalan';
                $data['persentase_bagi_hasil'] = null;
            }

            if (!empty($data['tanggal_mulai']) && !empty($data['tanggal_selesai'])) {
                $mulai = Carbon::parse($data['tanggal_mulai']);
                $selesai = Carbon::parse($data['tanggal_selesai']);
                $data['jangka_waktu_bulan'] = max(1, (int) round($mulai->diffInMonths($selesai, false)));
            }

            $pemanfaatan = PemanfaatanBmd::create($data);

            $this->syncObjek($pemanfaatan, $objekItems);

            PemanfaatanTahapan::create([
                'pemanfaatan_id' => $pemanfaatan->id,
                'tahap' => $pemanfaatan->status === StatusPemanfaatan::AKTIF ? 'perjanjian' : 'usulan',
                'tanggal_tahap' => $pemanfaatan->tanggal_perjanjian ?? now()->toDateString(),
                'nomor_surat' => $pemanfaatan->nomor_perjanjian ?? $pemanfaatan->nomor_sk_persetujuan,
                'keterangan' => 'Pencatatan awal Pemanfaatan BMD (' . $bentuk->label() . ').',
                'user_id' => $user->id,
            ]);

            return $pemanfaatan;
        });
    }

    /**
     * Perbarui data Pemanfaatan BMD dan objek terkait secara transaksional.
     */
    public function updatePemanfaatan(PemanfaatanBmd $pemanfaatan, array $data, ?array $objekItems, User $user): PemanfaatanBmd
    {
        return DB::transaction(function () use ($pemanfaatan, $data, $objekItems, $user) {
            $bentuk = BentukPemanfaatan::from($data['bentuk_pemanfaatan'] ?? $pemanfaatan->bentuk_pemanfaatan->value);
            $data['updated_by'] = $user->id;

            if (!$bentuk->hasImbalan()) {
                $data['nilai_sewa_atau_kontribusi'] = 0;
                $data['pola_pembayaran'] = 'tanpa_imbalan';
                $data['persentase_bagi_hasil'] = null;
            }

            if (!empty($data['tanggal_mulai']) && !empty($data['tanggal_selesai'])) {
                $mulai = Carbon::parse($data['tanggal_mulai']);
                $selesai = Carbon::parse($data['tanggal_selesai']);
                $data['jangka_waktu_bulan'] = max(1, (int) round($mulai->diffInMonths($selesai, false)));
            }

            $pemanfaatan->update($data);

            if ($objekItems !== null) {
                $this->syncObjek($pemanfaatan, $objekItems);
            }

            return $pemanfaatan->fresh(['opd', 'subOpd', 'mitra', 'objek']);
        });
    }

    /**
     * Sinkronisasi daftar objek aset BMD pada perjanjian.
     */
    public function syncObjek(PemanfaatanBmd $pemanfaatan, array $objekItems): void
    {
        $pemanfaatan->objek()->delete();

        foreach ($objekItems as $item) {
            $jenis = $item['jenis_aset'] ?? 'lainnya';
            $kodeSnapshot = $item['kode_aset_snapshot'] ?? null;
            $namaSnapshot = trim((string) ($item['nama_objek_snapshot'] ?? ''));
            $lokasiSnapshot = $item['lokasi_snapshot'] ?? null;
            $luas = $item['luas_dimanfaatkan_m2'] ?? null;

            $asetTanahId = null;
            $asetBangunanId = null;
            $vehicleId = null;

            if ($jenis === 'tanah' && !empty($item['aset_tanah_id'])) {
                $tanah = AsetTanah::withoutGlobalScopes()->find($item['aset_tanah_id']);
                if ($tanah) {
                    $asetTanahId = $tanah->id_aset;
                    $kodeSnapshot = $kodeSnapshot ?: $tanah->kode_aset;
                    $namaSnapshot = $namaSnapshot !== '' ? $namaSnapshot : ($tanah->nama_aset ?? 'Aset Tanah');
                    $lokasiSnapshot = $lokasiSnapshot ?: $tanah->alamat;
                    $luas = $luas ?: $tanah->luas;
                }
            } elseif ($jenis === 'bangunan' && !empty($item['aset_bangunan_id'])) {
                $bangunan = Bangunan::find($item['aset_bangunan_id']);
                if ($bangunan) {
                    $asetBangunanId = $bangunan->id;
                    $kodeSnapshot = $kodeSnapshot ?: ($bangunan->kode_bangunan ?? $bangunan->kode_barang);
                    $namaSnapshot = $namaSnapshot !== '' ? $namaSnapshot : ($bangunan->nama_bangunan ?? 'Gedung & Bangunan');
                    $lokasiSnapshot = $lokasiSnapshot ?: $bangunan->alamat;
                    $luas = $luas ?: $bangunan->luas_lantai;
                }
            } elseif ($jenis === 'kendaraan' && !empty($item['vehicle_id'])) {
                $vehicle = Vehicle::withoutGlobalScopes()->find($item['vehicle_id']);
                if ($vehicle) {
                    $vehicleId = $vehicle->id;
                    $kodeSnapshot = $kodeSnapshot ?: ($vehicle->no_polisi ?? $vehicle->nomor_register);
                    $namaSnapshot = $namaSnapshot !== '' ? $namaSnapshot : trim(($vehicle->merk ?? '') . ' ' . ($vehicle->tipe ?? '') . ' (' . ($vehicle->no_polisi ?? '-') . ')');
                }
            }

            if ($namaSnapshot === '') {
                continue;
            }

            PemanfaatanObjek::create([
                'pemanfaatan_id' => $pemanfaatan->id,
                'jenis_aset' => $jenis,
                'aset_tanah_id' => $asetTanahId,
                'aset_bangunan_id' => $asetBangunanId,
                'vehicle_id' => $vehicleId,
                'kode_aset_snapshot' => $kodeSnapshot,
                'nama_objek_snapshot' => $namaSnapshot,
                'lokasi_snapshot' => $lokasiSnapshot,
                'lingkup_pemanfaatan' => $item['lingkup_pemanfaatan'] ?? 'seluruhnya',
                'luas_dimanfaatkan_m2' => $luas !== '' ? $luas : null,
                'keterangan_objek' => $item['keterangan_objek'] ?? null,
            ]);
        }
    }

    /**
     * Perpanjang perjanjian sesuai batasan Permendagri 19/2016 jo. 7/2024.
     */
    public function extendPemanfaatan(PemanfaatanBmd $pemanfaatan, array $data, User $user): PemanfaatanBmd
    {
        if (!$pemanfaatan->dapatDiperpanjang()) {
            $bentuk = $pemanfaatan->bentuk_pemanfaatan;
            $pesan = match (true) {
                in_array($bentuk, [BentukPemanfaatan::BGS, BentukPemanfaatan::BSG], true)
                    => 'Sesuai Permendagri 19/2016 jo. 7/2024, pemanfaatan bentuk BGS/BSG hanya berlaku 1 kali dan tidak dapat diperpanjang.',
                $bentuk === BentukPemanfaatan::PINJAM_PAKAI
                    => 'Sesuai Permendagri 19/2016 jo. 7/2024, Pinjam Pakai hanya dapat diperpanjang maksimal 1 (satu) kali.',
                default => 'Perjanjian ini tidak memenuhi syarat status untuk diperpanjang.',
            };

            throw ValidationException::withMessages(['perpanjangan' => $pesan]);
        }

        $mulaiBaru = Carbon::parse($data['tanggal_mulai']);
        $selesaiBaru = Carbon::parse($data['tanggal_selesai']);
        $durasiBulan = max(1, (int) round($mulaiBaru->diffInMonths($selesaiBaru, false)));
        $maxBulan = $pemanfaatan->bentuk_pemanfaatan->maxTahunAbsolut() * 12;

        if ($durasiBulan > $maxBulan) {
            throw ValidationException::withMessages([
                'tanggal_selesai' => "Jangka waktu perpanjangan melebihi batas maksimal Permendagri ({$pemanfaatan->bentuk_pemanfaatan->maxTahunAbsolut()} tahun).",
            ]);
        }

        return DB::transaction(function () use ($pemanfaatan, $data, $durasiBulan, $user) {
            $pemanfaatan->update([
                'status' => StatusPemanfaatan::DIPERPANJANG,
                'updated_by' => $user->id,
            ]);

            $baru = PemanfaatanBmd::create([
                'kode_pemanfaatan' => $this->generateKode($pemanfaatan->bentuk_pemanfaatan),
                'opd_id' => $pemanfaatan->opd_id,
                'sub_opd_id' => $pemanfaatan->sub_opd_id,
                'status_penguasaan' => $pemanfaatan->status_penguasaan->value,
                'bentuk_pemanfaatan' => $pemanfaatan->bentuk_pemanfaatan->value,
                'mitra_id' => $pemanfaatan->mitra_id,
                'judul_peruntukan' => $pemanfaatan->judul_peruntukan,
                'uraian_kegiatan' => $pemanfaatan->uraian_kegiatan,
                'nomor_sk_persetujuan' => $data['nomor_sk_persetujuan'] ?? null,
                'tanggal_sk_persetujuan' => $data['tanggal_sk_persetujuan'] ?? null,
                'pejabat_pemberi_persetujuan' => $pemanfaatan->pejabat_pemberi_persetujuan,
                'nomor_perjanjian' => $data['nomor_perjanjian'] ?? null,
                'tanggal_perjanjian' => $data['tanggal_perjanjian'] ?? now()->toDateString(),
                'tanggal_mulai' => $data['tanggal_mulai'],
                'tanggal_selesai' => $data['tanggal_selesai'],
                'jangka_waktu_bulan' => $durasiBulan,
                'perpanjangan_ke' => $pemanfaatan->perpanjangan_ke + 1,
                'parent_id' => $pemanfaatan->id,
                'nilai_sewa_atau_kontribusi' => $pemanfaatan->bentuk_pemanfaatan->hasImbalan()
                    ? ($data['nilai_sewa_atau_kontribusi'] ?? $pemanfaatan->nilai_sewa_atau_kontribusi)
                    : 0,
                'pola_pembayaran' => $pemanfaatan->pola_pembayaran,
                'persentase_bagi_hasil' => $pemanfaatan->persentase_bagi_hasil,
                'status' => StatusPemanfaatan::AKTIF,
                'keterangan' => $data['keterangan'] ?? "Perpanjangan ke-" . ($pemanfaatan->perpanjangan_ke + 1) . " dari {$pemanfaatan->kode_pemanfaatan}.",
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            foreach ($pemanfaatan->objek as $obj) {
                PemanfaatanObjek::create([
                    'pemanfaatan_id' => $baru->id,
                    'jenis_aset' => $obj->jenis_aset,
                    'aset_tanah_id' => $obj->aset_tanah_id,
                    'aset_bangunan_id' => $obj->aset_bangunan_id,
                    'vehicle_id' => $obj->vehicle_id,
                    'kode_aset_snapshot' => $obj->kode_aset_snapshot,
                    'nama_objek_snapshot' => $obj->nama_objek_snapshot,
                    'lokasi_snapshot' => $obj->lokasi_snapshot,
                    'lingkup_pemanfaatan' => $obj->lingkup_pemanfaatan,
                    'luas_dimanfaatkan_m2' => $obj->luas_dimanfaatkan_m2,
                    'keterangan_objek' => $obj->keterangan_objek,
                ]);
            }

            PemanfaatanTahapan::create([
                'pemanfaatan_id' => $pemanfaatan->id,
                'tahap' => 'perpanjangan',
                'tanggal_tahap' => now()->toDateString(),
                'nomor_surat' => $data['nomor_perjanjian'] ?? null,
                'keterangan' => "Diperpanjang menjadi {$baru->kode_pemanfaatan}.",
                'user_id' => $user->id,
            ]);

            PemanfaatanTahapan::create([
                'pemanfaatan_id' => $baru->id,
                'tahap' => 'perjanjian',
                'tanggal_tahap' => $data['tanggal_perjanjian'] ?? now()->toDateString(),
                'nomor_surat' => $data['nomor_perjanjian'] ?? null,
                'keterangan' => "Perpanjangan ke-{$baru->perpanjangan_ke} dari {$pemanfaatan->kode_pemanfaatan}.",
                'user_id' => $user->id,
            ]);

            return $baru;
        });
    }

    /**
     * Mengakhiri Pemanfaatan BMD dan mencatat BAST Pengembalian objek.
     */
    public function terminatePemanfaatan(PemanfaatanBmd $pemanfaatan, array $data, User $user): PemanfaatanBmd
    {
        return DB::transaction(function () use ($pemanfaatan, $data, $user) {
            $pemanfaatan->update([
                'status' => StatusPemanfaatan::BERAKHIR,
                'nomor_bast_kembali' => $data['nomor_bast_kembali'],
                'tanggal_bast_kembali' => $data['tanggal_bast_kembali'],
                'catatan_pengakhiran' => $data['catatan_pengakhiran'] ?? null,
                'updated_by' => $user->id,
            ]);

            PemanfaatanTahapan::create([
                'pemanfaatan_id' => $pemanfaatan->id,
                'tahap' => 'pengakhiran',
                'tanggal_tahap' => $data['tanggal_bast_kembali'],
                'nomor_surat' => $data['nomor_bast_kembali'],
                'keterangan' => $data['catatan_pengakhiran'] ?? 'Pemanfaatan berakhir dan objek telah dikembalikan melalui BAST.',
                'user_id' => $user->id,
            ]);

            return $pemanfaatan->fresh();
        });
    }

    /**
     * Statistik Dashboard Pemanfaatan BMD terisolasi per tenant.
     */
    public function getDashboardStats(?User $user = null): array
    {
        $user = $user ?? auth()->user();
        $cacheKey = $this->resolveCacheKey($user);

        return Cache::remember($cacheKey, now()->addMinutes(10), function () {
            $base = PemanfaatanBmd::query();
            $today = Carbon::today();
            $in90Days = Carbon::today()->addDays(90);

            $total = (clone $base)->count();
            $aktif = (clone $base)->where('status', StatusPemanfaatan::AKTIF)->count();
            $usulanProses = (clone $base)->whereIn('status', [
                StatusPemanfaatan::DIUSULKAN,
                StatusPemanfaatan::VERIFIKASI,
                StatusPemanfaatan::PENILAIAN,
                StatusPemanfaatan::DISETUJUI,
            ])->count();
            $berakhir = (clone $base)->where('status', StatusPemanfaatan::BERAKHIR)->count();

            $akanBerakhir = (clone $base)
                ->where('status', StatusPemanfaatan::AKTIF)
                ->whereNotNull('tanggal_selesai')
                ->whereBetween('tanggal_selesai', [$today, $in90Days])
                ->count();

            $overdue = (clone $base)
                ->where('status', StatusPemanfaatan::AKTIF)
                ->whereNotNull('tanggal_selesai')
                ->where('tanggal_selesai', '<', $today)
                ->count();

            $nilaiKontrakAktif = (float) (clone $base)
                ->where('status', StatusPemanfaatan::AKTIF)
                ->sum('nilai_sewa_atau_kontribusi');

            $ids = (clone $base)->pluck('id');
            $totalTagihan = (float) PemanfaatanPembayaran::whereIn('pemanfaatan_id', $ids)->sum('nominal_tagihan');
            $totalTerbayar = (float) PemanfaatanPembayaran::whereIn('pemanfaatan_id', $ids)->sum('nominal_terbayar');
            $realisasiTahunIni = (float) PemanfaatanPembayaran::whereIn('pemanfaatan_id', $ids)
                ->where('periode_tahun', (int) now()->format('Y'))
                ->sum('nominal_terbayar');

            $perBentuk = (clone $base)
                ->selectRaw('bentuk_pemanfaatan, COUNT(*) as jumlah, SUM(nilai_sewa_atau_kontribusi) as total_nilai')
                ->groupBy('bentuk_pemanfaatan')
                ->get()
                ->keyBy(fn ($row) => $row->bentuk_pemanfaatan instanceof BentukPemanfaatan ? $row->bentuk_pemanfaatan->value : (string) $row->bentuk_pemanfaatan);

            $perOpd = (clone $base)
                ->join('opds', 'pemanfaatan_bmd.opd_id', '=', 'opds.id')
                ->selectRaw('opds.id as opd_id, opds.nama as opd_nama, COUNT(pemanfaatan_bmd.id) as total, SUM(CASE WHEN pemanfaatan_bmd.status = "aktif" THEN 1 ELSE 0 END) as aktif, SUM(pemanfaatan_bmd.nilai_sewa_atau_kontribusi) as total_nilai')
                ->groupBy('opds.id', 'opds.nama')
                ->orderByDesc('total')
                ->get();

            return [
                'total' => $total,
                'aktif' => $aktif,
                'usulan_proses' => $usulanProses,
                'berakhir' => $berakhir,
                'akan_berakhir' => $akanBerakhir,
                'overdue' => $overdue,
                'nilai_kontrak_aktif' => $nilaiKontrakAktif,
                'total_tagihan' => $totalTagihan,
                'total_terbayar' => $totalTerbayar,
                'realisasi_tahun_ini' => $realisasiTahunIni,
                'per_bentuk' => $perBentuk,
                'per_opd' => $perOpd,
            ];
        });
    }

    public function resolveCacheKey(?User $user = null): string
    {
        if (!$user) {
            return 'pemanfaatan_dashboard_stats_global';
        }

        if ($user->role === UserRole::OPD) {
            return 'pemanfaatan_dashboard_stats_opd_' . ($user->opd_id ?? 0);
        }

        if ($user->role === UserRole::KPB) {
            return 'pemanfaatan_dashboard_stats_kpb_' . ($user->sub_opd_id ?? 0);
        }

        return 'pemanfaatan_dashboard_stats_global';
    }

    public function invalidateDashboardCache(?int $opdId = null, ?int $subOpdId = null): void
    {
        Cache::forget('pemanfaatan_dashboard_stats_global');

        if ($opdId) {
            Cache::forget("pemanfaatan_dashboard_stats_opd_{$opdId}");
        }

        if ($subOpdId) {
            Cache::forget("pemanfaatan_dashboard_stats_kpb_{$subOpdId}");
        }
    }
}
