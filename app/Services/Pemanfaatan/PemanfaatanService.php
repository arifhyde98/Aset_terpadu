<?php

namespace App\Services\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\UserRole;
use App\Models\AsetTanah;
use App\Models\Bangunan;
use App\Models\KendaraanPinjamPakai;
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
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Service inti pengelolaan Modul Pemanfaatan BMD.
 * Telah diperkuat sesuai hasil audit P1-01 s/d P1-07 & P2-01 serta Pasal 155 Permendagri 7/2024.
 */
class PemanfaatanService
{
    /**
     * Alokasi kode pemanfaatan atomik format PMF-{BENTUK}-{TAHUN}-{URUT} (P2-01).
     */
    public function generateKode(BentukPemanfaatan $bentuk): string
    {
        $tahun = now()->format('Y');
        $prefix = 'PMF-' . strtoupper($bentuk->value) . '-' . $tahun . '-';

        if (Schema::hasTable('pemanfaatan_sequences')) {
            return DB::transaction(function () use ($prefix) {
                // P2-01: Inisialisasi aman konkurensi menggunakan insertOrIgnore sebelum lockForUpdate
                $existingMax = $this->findMaxSequenceNumber($prefix);
                DB::table('pemanfaatan_sequences')->insertOrIgnore([
                    'prefix' => $prefix,
                    'last_number' => $existingMax,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = DB::table('pemanfaatan_sequences')
                    ->where('prefix', $prefix)
                    ->lockForUpdate()
                    ->first();

                $next = max((int) $row->last_number, $existingMax) + 1;
                DB::table('pemanfaatan_sequences')
                    ->where('prefix', $prefix)
                    ->update([
                        'last_number' => $next,
                        'updated_at' => now(),
                    ]);

                return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            });
        }

        $nextNumber = $this->findMaxSequenceNumber($prefix) + 1;

        return $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    private function findMaxSequenceNumber(string $prefix): int
    {
        $latest = PemanfaatanBmd::withoutGlobalScopes()
            ->withTrashed()
            ->where('kode_pemanfaatan', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('kode_pemanfaatan');

        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    /**
     * Kueri kanonikal untuk daftar, monitoring, dan pelaporan Pemanfaatan BMD.
     * P1-04: total_terbayar HANYA menghitung setoran terverifikasi & tidak dibatalkan;
     * filter tahun mendukung pemisahan tahun arus kas (tanggal_bayar/verified_at) vs periode kewajiban.
     */
    public function buildQuery(Request $request): Builder
    {
        // P1-04 R2: Pisahkan secara jelas tahun_kontrak, tahun_kewajiban, dan tahun_kas.
        // Parameter legacy `tahun` diselaraskan ke tahun_kas agar tidak menjumlah lintas tahun.
        $tahunKas = $request->filled('tahun_kas')
            ? $request->integer('tahun_kas')
            : ($request->filled('tahun') ? $request->integer('tahun') : null);
        $tahunKewajiban = $request->filled('tahun_kewajiban') ? $request->integer('tahun_kewajiban') : null;
        $tahunKontrak = $request->filled('tahun_kontrak') ? $request->integer('tahun_kontrak') : null;

        $query = PemanfaatanBmd::query()
            ->with(['opd', 'subOpd', 'mitra', 'objek'])
            ->withSum([
                'pembayaran as total_tagihan' => function (Builder $q) use ($tahunKewajiban) {
                    $q->whereNull('cancelled_at');
                    if ($tahunKewajiban) {
                        $q->where('periode_tahun', $tahunKewajiban);
                    }
                },
            ], 'nominal_tagihan')
            ->withSum([
                'pembayaran as total_terbayar' => function (Builder $q) use ($tahunKas) {
                    $q->whereNotNull('verified_at')->whereNull('cancelled_at');
                    if ($tahunKas) {
                        $q->whereRaw('YEAR(COALESCE(tanggal_bayar, verified_at)) = ?', [$tahunKas]);
                    }
                },
            ], 'nominal_terbayar');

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

        if ($tahunKontrak) {
            $query->where(function (Builder $q) use ($tahunKontrak) {
                $q->whereYear('tanggal_mulai', $tahunKontrak)
                    ->orWhereYear('tanggal_perjanjian', $tahunKontrak);
            });
        }

        if ($tahunKewajiban) {
            $query->whereHas('pembayaran', function (Builder $pq) use ($tahunKewajiban) {
                $pq->whereNull('cancelled_at')->where('periode_tahun', $tahunKewajiban);
            });
        }

        if ($request->filled('tahun_kas') || $request->filled('tahun')) {
            $tKas = $tahunKas;
            $query->where(function (Builder $q) use ($tKas) {
                $q->whereYear('tanggal_mulai', $tKas)
                    ->orWhereYear('tanggal_perjanjian', $tKas)
                    ->orWhereHas('pembayaran', function (Builder $pq) use ($tKas) {
                        $pq->whereNotNull('verified_at')
                            ->whereNull('cancelled_at')
                            ->whereRaw('YEAR(COALESCE(tanggal_bayar, verified_at)) = ?', [$tKas]);
                    });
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
     * Cek kalender eksak jangka waktu (P1-06): menghindari pembulatan bulan.
     */
    public function assertCalendarDurationWithinLimit(BentukPemanfaatan $bentuk, Carbon $mulai, Carbon $selesai): void
    {
        if ($selesai->lt($mulai)) {
            throw ValidationException::withMessages([
                'tanggal_selesai' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            ]);
        }

        $maxTahun = $bentuk->maxTahunAbsolut();
        $batasMaks = $mulai->copy()->addYearsNoOverflow($maxTahun);

        if ($selesai->gt($batasMaks)) {
            throw ValidationException::withMessages([
                'tanggal_selesai' => "Jangka waktu untuk {$bentuk->label()} maksimal {$maxTahun} tahun kalender (paling lambat {$batasMaks->format('d/m/Y')}) sesuai Permendagri 19/2016 jo. 7/2024.",
            ]);
        }
    }

    /**
     * Simpan data Pemanfaatan BMD baru secara transaksional dengan validasi objek & anti-bentrok (P1-01, P1-03, P1-07).
     */
    public function createPemanfaatan(array $data, array $objekItems, User $user): PemanfaatanBmd
    {
        return DB::transaction(function () use ($data, $objekItems, $user) {
            $bentuk = BentukPemanfaatan::from($data['bentuk_pemanfaatan']);
            $status = StatusPemanfaatan::from($data['status']);

            // P1-01 & P1-03: Resolusi & validasi penuh seluruh objek SEBELUM menyimpan ke DB
            $resolvedObjek = $this->resolveAndValidateObjek($objekItems, (int) $data['opd_id'], $data['sub_opd_id'] ?? null, $user);

            if (!empty($data['tanggal_mulai']) && !empty($data['tanggal_selesai'])) {
                $mulai = Carbon::parse($data['tanggal_mulai']);
                $selesai = Carbon::parse($data['tanggal_selesai']);
                $this->assertCalendarDurationWithinLimit($bentuk, $mulai, $selesai);
                $data['jangka_waktu_bulan'] = max(1, (int) floor($mulai->diffInMonths($selesai)));

                // P1-07: Cek bentrok objek jika status disetujui/aktif
                if (in_array($status, [StatusPemanfaatan::AKTIF, StatusPemanfaatan::DISETUJUI], true)) {
                    $this->assertNoObjectOverlap($resolvedObjek, $mulai, $selesai, null, null);
                }
            }

            $data['kode_pemanfaatan'] = $this->generateKode($bentuk);
            $data['created_by'] = $user->id;
            $data['updated_by'] = $user->id;

            if (!$bentuk->hasImbalan()) {
                $data['nilai_sewa_atau_kontribusi'] = 0;
                $data['pola_pembayaran'] = 'tanpa_imbalan';
                $data['persentase_bagi_hasil'] = null;
            }

            $pemanfaatan = PemanfaatanBmd::create($data);
            $this->persistResolvedObjek($pemanfaatan, $resolvedObjek);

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
     * Perbarui data Pemanfaatan BMD dengan proteksi tahap, validasi objek & anti-bentrok (P1-01, P1-02, P1-03, P1-07).
     */
    public function updatePemanfaatan(PemanfaatanBmd $pemanfaatan, array $data, ?array $objekItems, User $user): PemanfaatanBmd
    {
        return DB::transaction(function () use ($pemanfaatan, $data, $objekItems, $user) {
            $bentuk = BentukPemanfaatan::from($data['bentuk_pemanfaatan'] ?? $pemanfaatan->bentuk_pemanfaatan->value);
            $statusBaru = StatusPemanfaatan::from($data['status'] ?? $pemanfaatan->status->value);
            $wasActive = $pemanfaatan->status === StatusPemanfaatan::AKTIF;

            // P1-01 & P1-03: Validasi penuh objek BARU sebelum menghapus objek lama
            $resolvedObjek = $objekItems !== null
                ? $this->resolveAndValidateObjek($objekItems, (int) $data['opd_id'], $data['sub_opd_id'] ?? null, $user)
                : $pemanfaatan->objek->map(fn ($o) => $o->toArray())->all();

            if (empty($resolvedObjek)) {
                throw ValidationException::withMessages([
                    'objek' => 'Minimal satu objek aset BMD yang valid wajib terdaftar.',
                ]);
            }

            if (in_array($bentuk, [BentukPemanfaatan::BGS, BentukPemanfaatan::BSG], true)) {
                $hasTanah = collect($resolvedObjek)->contains(fn ($o) => ($o['jenis_aset'] ?? null) === 'tanah');
                if (!$hasTanah) {
                    throw ValidationException::withMessages([
                        'objek' => "Sesuai Permendagri 19/2016 jo. 7/2024, pemanfaatan bentuk {$bentuk->shortLabel()} wajib menyertakan objek Tanah (KIB A).",
                    ]);
                }
            }

            $mulaiStr = $data['tanggal_mulai'] ?? $pemanfaatan->tanggal_mulai?->toDateString();
            $selesaiStr = $data['tanggal_selesai'] ?? $pemanfaatan->tanggal_selesai?->toDateString();

            if (!empty($mulaiStr) && !empty($selesaiStr)) {
                $mulai = Carbon::parse($mulaiStr);
                $selesai = Carbon::parse($selesaiStr);
                $this->assertCalendarDurationWithinLimit($bentuk, $mulai, $selesai);
                $data['jangka_waktu_bulan'] = max(1, (int) floor($mulai->diffInMonths($selesai)));

                if (in_array($statusBaru, [StatusPemanfaatan::AKTIF, StatusPemanfaatan::DISETUJUI], true)) {
                    $this->assertNoObjectOverlap($resolvedObjek, $mulai, $selesai, $pemanfaatan->id, $pemanfaatan->parent_id);
                }
            }

            $data['updated_by'] = $user->id;
            if (!$bentuk->hasImbalan()) {
                $data['nilai_sewa_atau_kontribusi'] = 0;
                $data['pola_pembayaran'] = 'tanpa_imbalan';
                $data['persentase_bagi_hasil'] = null;
            }

            $pemanfaatan->update($data);

            if ($objekItems !== null) {
                $this->persistResolvedObjek($pemanfaatan, $resolvedObjek);
            }

            // P1-02: Catat histori koreksi berotorisasi jika kontrak aktif dikoreksi Admin/Superadmin
            if ($wasActive && !empty($data['alasan_koreksi'])) {
                PemanfaatanTahapan::create([
                    'pemanfaatan_id' => $pemanfaatan->id,
                    'tahap' => 'monitoring',
                    'tanggal_tahap' => now()->toDateString(),
                    'nomor_surat' => $pemanfaatan->nomor_perjanjian,
                    'keterangan' => 'Koreksi berotorisasi kontrak aktif: ' . $data['alasan_koreksi'],
                    'user_id' => $user->id,
                ]);
            }

            return $pemanfaatan->fresh(['opd', 'subOpd', 'mitra', 'objek']);
        });
    }

    /**
     * Resolusi dan validasi ketat seluruh objek aset BMD sesuai isolasi OPD/KPB (P1-01 & P1-03).
     *
     * @return array<int, array<string, mixed>>
     */
    public function resolveAndValidateObjek(array $objekItems, int $opdId, ?int $subOpdId, User $user): array
    {
        $resolved = [];
        $isTenantUser = in_array($user->role, [UserRole::OPD, UserRole::KPB], true);

        foreach ($objekItems as $idx => $item) {
            $jenis = $item['jenis_aset'] ?? 'lainnya';
            $kodeSnapshot = $item['kode_aset_snapshot'] ?? null;
            $namaSnapshot = trim((string) ($item['nama_objek_snapshot'] ?? ''));
            $lokasiSnapshot = $item['lokasi_snapshot'] ?? null;
            $luas = $item['luas_dimanfaatkan_m2'] ?? null;

            $asetTanahId = null;
            $asetBangunanId = null;
            $vehicleId = null;

            if ($jenis === 'tanah' && !empty($item['aset_tanah_id'])) {
                $tanahQuery = AsetTanah::query();
                if (!$isTenantUser) {
                    $tanahQuery->withoutGlobalScopes();
                }
                $tanah = $tanahQuery->find($item['aset_tanah_id']);

                if (!$tanah) {
                    throw ValidationException::withMessages([
                        "objek.{$idx}.aset_tanah_id" => 'Aset tanah yang dipilih tidak ditemukan atau berada di luar wewenang unit Anda.',
                    ]);
                }

                $this->assertAssetBelongsToScope($tanah->opd_id, $tanah->sub_opd_id, $opdId, $subOpdId, $user, "objek.{$idx}.aset_tanah_id", 'Aset tanah');

                $asetTanahId = $tanah->id_aset;
                $kodeSnapshot = $kodeSnapshot ?: $tanah->kode_aset;
                $namaSnapshot = $namaSnapshot !== '' ? $namaSnapshot : ($tanah->nama_aset ?? 'Aset Tanah');
                $lokasiSnapshot = $lokasiSnapshot ?: $tanah->alamat;
                $luas = ($luas !== null && $luas !== '') ? $luas : $tanah->luas;
            } elseif ($jenis === 'bangunan' && !empty($item['aset_bangunan_id'])) {
                $bangunan = Bangunan::find($item['aset_bangunan_id']);

                if (!$bangunan) {
                    throw ValidationException::withMessages([
                        "objek.{$idx}.aset_bangunan_id" => 'Aset bangunan yang dipilih tidak ditemukan.',
                    ]);
                }

                $this->assertAssetBelongsToScope($bangunan->opd_id, $bangunan->sub_opd_id, $opdId, $subOpdId, $user, "objek.{$idx}.aset_bangunan_id", 'Aset bangunan');

                $asetBangunanId = $bangunan->id;
                $kodeSnapshot = $kodeSnapshot ?: ($bangunan->kode_bangunan ?? $bangunan->kode_barang);
                $namaSnapshot = $namaSnapshot !== '' ? $namaSnapshot : ($bangunan->nama_bangunan ?? 'Gedung & Bangunan');
                $lokasiSnapshot = $lokasiSnapshot ?: $bangunan->alamat;
                $luas = ($luas !== null && $luas !== '') ? $luas : $bangunan->luas_lantai;
            } elseif ($jenis === 'kendaraan' && !empty($item['vehicle_id'])) {
                $vehicleQuery = Vehicle::query();
                if (!$isTenantUser) {
                    $vehicleQuery->withoutGlobalScopes();
                }
                $vehicle = $vehicleQuery->find($item['vehicle_id']);

                if (!$vehicle) {
                    throw ValidationException::withMessages([
                        "objek.{$idx}.vehicle_id" => 'Kendaraan dinas yang dipilih tidak ditemukan atau berada di luar wewenang unit Anda.',
                    ]);
                }

                $this->assertAssetBelongsToScope($vehicle->opd_id, $vehicle->sub_opd_id, $opdId, $subOpdId, $user, "objek.{$idx}.vehicle_id", 'Kendaraan dinas');

                $vehicleId = $vehicle->id;
                $kodeSnapshot = $kodeSnapshot ?: ($vehicle->no_polisi ?? $vehicle->nomor_register);
                $namaSnapshot = $namaSnapshot !== '' ? $namaSnapshot : trim(($vehicle->merk ?? '') . ' ' . ($vehicle->tipe ?? '') . ' (' . ($vehicle->no_polisi ?? '-') . ')');
            }

            if ($namaSnapshot === '') {
                throw ValidationException::withMessages([
                    "objek.{$idx}.nama_objek_snapshot" => 'Setiap baris objek wajib memilih aset dari master atau mengisi nama objek secara jelas.',
                ]);
            }

            $resolved[] = [
                'jenis_aset' => $jenis,
                'aset_tanah_id' => $asetTanahId,
                'aset_bangunan_id' => $asetBangunanId,
                'vehicle_id' => $vehicleId,
                'kode_aset_snapshot' => $kodeSnapshot,
                'nama_objek_snapshot' => $namaSnapshot,
                'lokasi_snapshot' => $lokasiSnapshot,
                'lingkup_pemanfaatan' => $item['lingkup_pemanfaatan'] ?? 'seluruhnya',
                'luas_dimanfaatkan_m2' => ($luas !== '' && $luas !== null) ? $luas : null,
                'keterangan_objek' => $item['keterangan_objek'] ?? null,
            ];
        }

        if (empty($resolved)) {
            throw ValidationException::withMessages([
                'objek' => 'Minimal satu objek aset BMD yang valid wajib disertakan.',
            ]);
        }

        return $resolved;
    }

    private function assertAssetBelongsToScope(?int $assetOpdId, ?int $assetSubOpdId, int $targetOpdId, ?int $targetSubOpdId, User $user, string $field, string $label): void
    {
        // 1. Validasi hak operator (tenant isolation)
        if ($user->role === UserRole::OPD) {
            if ((int) $assetOpdId !== (int) $user->opd_id) {
                throw ValidationException::withMessages([
                    $field => "{$label} yang dipilih bukan milik OPD Anda.",
                ]);
            }
        } elseif ($user->role === UserRole::KPB) {
            if ((int) $assetOpdId !== (int) $user->opd_id || (int) $assetSubOpdId !== (int) $user->sub_opd_id) {
                throw ValidationException::withMessages([
                    $field => "{$label} yang dipilih bukan milik Sub-OPD/KPB Anda.",
                ]);
            }
        }

        // 2. P1-01 R2: Validasi konsistensi unit aset terhadap OPD & Sub-OPD tujuan perjanjian untuk SEMUA peran
        if ($assetOpdId !== null && (int) $assetOpdId !== $targetOpdId) {
            throw ValidationException::withMessages([
                $field => "{$label} yang dipilih terdaftar pada OPD berbeda dari OPD perjanjian.",
            ]);
        }

        if ($targetSubOpdId !== null && $assetSubOpdId !== null && (int) $assetSubOpdId !== $targetSubOpdId) {
            throw ValidationException::withMessages([
                $field => "{$label} yang dipilih terdaftar pada Sub-OPD berbeda dari Sub-OPD tujuan perjanjian.",
            ]);
        }
    }

    private function persistResolvedObjek(PemanfaatanBmd $pemanfaatan, array $resolvedObjek): void
    {
        $pemanfaatan->objek()->delete();

        foreach ($resolvedObjek as $row) {
            $row['pemanfaatan_id'] = $pemanfaatan->id;
            PemanfaatanObjek::create($row);
        }
    }

    /**
     * P1-07 R2: Penguncian master aset, pengecekan irisan periode, validasi kapasitas luas
     * pada setiap irisan tanggal (termasuk pemanfaatan sebagian & objek berulang dalam satu pengajuan),
     * serta cek konflik Pinjam Pakai Kendaraan E-RANDIS.
     */
    public function assertNoObjectOverlap(array $resolvedObjek, Carbon $mulai, Carbon $selesai, ?int $ignorePemanfaatanId, ?int $ignoreParentId): void
    {
        // Kelompokkan objek pengajuan berdasarkan kunci master aset untuk mendeteksi objek berulang dalam 1 pengajuan
        $groupedIncoming = [];
        foreach ($resolvedObjek as $obj) {
            $col = match ($obj['jenis_aset'] ?? 'lainnya') {
                'tanah' => !empty($obj['aset_tanah_id']) ? ['aset_tanah_id', (int) $obj['aset_tanah_id']] : null,
                'bangunan' => !empty($obj['aset_bangunan_id']) ? ['aset_bangunan_id', (int) $obj['aset_bangunan_id']] : null,
                'kendaraan' => !empty($obj['vehicle_id']) ? ['vehicle_id', (int) $obj['vehicle_id']] : null,
                default => null,
            };

            if ($col === null) {
                continue;
            }

            $key = $col[0] . ':' . $col[1];
            $groupedIncoming[$key]['column'] = $col[0];
            $groupedIncoming[$key]['asset_id'] = $col[1];
            $groupedIncoming[$key]['items'][] = $obj;
        }

        foreach ($groupedIncoming as $group) {
            $column = $group['column'];
            $assetId = $group['asset_id'];
            $incomingItems = $group['items'];
            $labelNama = $incomingItems[0]['nama_objek_snapshot'] ?? "Aset #{$assetId}";

            // Kunci baris master aset di dalam transaksi untuk mencegah race condition kapasitas
            $masterCapacity = null;
            if ($column === 'aset_tanah_id') {
                $master = AsetTanah::withoutGlobalScopes()->where('id_aset', $assetId)->lockForUpdate()->first();
                $masterCapacity = $master ? (float) $master->luas : null;
            } elseif ($column === 'aset_bangunan_id') {
                $master = Bangunan::where('id', $assetId)->lockForUpdate()->first();
                $masterCapacity = $master ? (float) $master->luas_lantai : null;
            } elseif ($column === 'vehicle_id') {
                Vehicle::withoutGlobalScopes()->where('id', $assetId)->lockForUpdate()->first();
            }

            // Ambil semua pemanfaatan aktif/disetujui yang beririsan periode pada master aset yang sama
            $overlappingContracts = PemanfaatanBmd::withoutGlobalScopes()
                ->with(['objek' => fn ($oq) => $oq->where($column, $assetId)])
                ->whereNull('cancelled_at')
                ->whereIn('status', [StatusPemanfaatan::AKTIF->value, StatusPemanfaatan::DISETUJUI->value])
                ->when($ignorePemanfaatanId, fn (Builder $q) => $q->where('id', '!=', $ignorePemanfaatanId))
                ->when($ignoreParentId, fn (Builder $q) => $q->where('id', '!=', $ignoreParentId))
                ->whereNotNull('tanggal_mulai')
                ->whereNotNull('tanggal_selesai')
                ->whereDate('tanggal_mulai', '<=', $selesai->toDateString())
                ->whereDate('tanggal_selesai', '>=', $mulai->toDateString())
                ->whereHas('objek', fn (Builder $oq) => $oq->where($column, $assetId))
                ->lockForUpdate()
                ->get();

            // 1. Cek bentrok penuh (seluruhnya) antar kontrak atau objek duplikat seluruhnya dalam pengajuan
            $incomingHasFull = collect($incomingItems)->contains(fn ($o) => ($o['lingkup_pemanfaatan'] ?? 'seluruhnya') === 'seluruhnya');

            if ($incomingHasFull && (count($incomingItems) > 1 || $overlappingContracts->isNotEmpty())) {
                $codes = $overlappingContracts->pluck('kode_pemanfaatan')->implode(', ');
                $msg = $codes !== ''
                    ? "Objek [{$labelNama}] masih terikat pada perjanjian aktif/disetujui ({$codes}) pada rentang tanggal yang beririsan."
                    : "Objek [{$labelNama}] berlingkup seluruhnya tidak boleh diduplikasi dalam satu pengajuan.";
                throw ValidationException::withMessages(['objek' => $msg]);
            }

            $existingHasFull = $overlappingContracts->contains(function (PemanfaatanBmd $c) {
                return $c->objek->contains(fn ($o) => $o->lingkup_pemanfaatan === 'seluruhnya');
            });

            if ($existingHasFull) {
                $codes = $overlappingContracts->pluck('kode_pemanfaatan')->implode(', ');
                throw ValidationException::withMessages([
                    'objek' => "Objek [{$labelNama}] sudah dimanfaatkan seluruhnya oleh perjanjian ({$codes}) pada periode yang beririsan.",
                ]);
            }

            // 2. P1-07 R2: Validasi kapasitas luas pada setiap irisan tanggal untuk pemanfaatan sebagian (tanah/bangunan)
            if (in_array($column, ['aset_tanah_id', 'aset_bangunan_id'], true)) {
                $intervals = [];
                foreach ($incomingItems as $inc) {
                    $luasInc = (float) ($inc['luas_dimanfaatkan_m2'] ?? 0);
                    if ($luasInc <= 0) {
                        throw ValidationException::withMessages([
                            'objek' => "Pemanfaatan sebagian pada objek [{$labelNama}] wajib mengisi luas dimanfaatkan (> 0 m²).",
                        ]);
                    }
                    $intervals[] = [
                        'start' => $mulai->toDateString(),
                        'end' => $selesai->toDateString(),
                        'area' => $luasInc,
                    ];
                }

                foreach ($overlappingContracts as $c) {
                    $cArea = (float) $c->objek->sum('luas_dimanfaatkan_m2');
                    $intervals[] = [
                        'start' => $c->tanggal_mulai->toDateString(),
                        'end' => $c->tanggal_selesai->toDateString(),
                        'area' => $cArea,
                    ];
                }

                // Sweep-line pada setiap titik mulai interval untuk mencari puncak penggunaan luas pada irisan tanggal mana pun
                if ($masterCapacity !== null && $masterCapacity > 0) {
                    $checkPoints = array_unique(array_column($intervals, 'start'));
                    foreach ($checkPoints as $pt) {
                        $usedAtPoint = 0.0;
                        foreach ($intervals as $iv) {
                            if ($iv['start'] <= $pt && $iv['end'] >= $pt) {
                                $usedAtPoint += $iv['area'];
                            }
                        }
                        if ($usedAtPoint > $masterCapacity + 0.0001) {
                            throw ValidationException::withMessages([
                                'objek' => "Total luas pemanfaatan sebagian untuk [{$labelNama}] pada tanggal {$pt} sebesar " . number_format($usedAtPoint, 2, ',', '.') . " m² melebihi kapasitas master aset (" . number_format($masterCapacity, 2, ',', '.') . " m²).",
                            ]);
                        }
                    }
                }
            }

            // 3. Cek konflik kendaraan dengan Pinjam Pakai Kendaraan aktif di E-RANDIS
            if ($column === 'vehicle_id' && Schema::hasTable('kendaraan_pinjam_pakai')) {
                $erandisConflict = KendaraanPinjamPakai::where('vehicle_id', $assetId)
                    ->where('status_perjanjian', 'Aktif')
                    ->whereDate('tanggal_mulai', '<=', $selesai->toDateString())
                    ->whereDate('tanggal_selesai', '>=', $mulai->toDateString())
                    ->exists();

                if ($erandisConflict) {
                    throw ValidationException::withMessages([
                        'objek' => "Kendaraan [{$labelNama}] sedang berstatus Pinjam Pakai Aktif di modul E-RANDIS pada periode tersebut.",
                    ]);
                }
            }
        }
    }

    /**
     * P1-06 & P1-07: Perpanjangan sesuai Pasal 155 Permendagri 7/2024.
     * - BGS/BSG tetap tidak dapat diperpanjang.
     * - Pinjam Pakai dapat diperpanjang lebih dari 1 kali dengan pertimbangan, tenggat maks. 2 bulan sebelum berakhir.
     * - Jika tanggal_mulai penerus di masa depan (> hari ini), kontrak lama tetap AKTIF dan penerus berstatus DISETUJUI.
     */
    public function extendPemanfaatan(PemanfaatanBmd $pemanfaatan, array $data, User $user): PemanfaatanBmd
    {
        $bentuk = $pemanfaatan->bentuk_pemanfaatan;

        if ($pemanfaatan->status !== StatusPemanfaatan::AKTIF) {
            throw ValidationException::withMessages([
                'perpanjangan' => 'Hanya perjanjian berstatus Aktif yang dapat diajukan perpanjangan.',
            ]);
        }

        if ($bentuk->maxPerpanjangan() === 0) {
            throw ValidationException::withMessages([
                'perpanjangan' => 'Sesuai Permendagri 19/2016 jo. 7/2024, pemanfaatan bentuk BGS/BSG hanya berlaku 1 kali dan tidak dapat diperpanjang.',
            ]);
        }

        $tglPermohonan = Carbon::parse($data['tanggal_permohonan_perpanjangan']);
        $batasTenggat = $pemanfaatan->batasPengajuanPerpanjangan();

        if ($batasTenggat !== null && $tglPermohonan->gt($batasTenggat)) {
            throw ValidationException::withMessages([
                'tanggal_permohonan_perpanjangan' => "Permohonan perpanjangan melewati tenggat 2 bulan sebelum berakhir (batas akhir: {$batasTenggat->format('d/m/Y')}). Sesuai Pasal 155 Permendagri No. 7 Tahun 2024, permohonan terlambat wajib mengikuti prosedur permohonan baru.",
            ]);
        }

        $mulaiBaru = Carbon::parse($data['tanggal_mulai']);
        $selesaiBaru = Carbon::parse($data['tanggal_selesai']);
        $this->assertCalendarDurationWithinLimit($bentuk, $mulaiBaru, $selesaiBaru);

        return DB::transaction(function () use ($pemanfaatan, $data, $mulaiBaru, $selesaiBaru, $tglPermohonan, $user) {
            // Kunci kontrak induk untuk mencegah dua persetujuan perpanjangan bersamaan (P1-07)
            $lockedParent = PemanfaatanBmd::withoutGlobalScopes()->whereKey($pemanfaatan->id)->lockForUpdate()->firstOrFail();

            if ($lockedParent->status !== StatusPemanfaatan::AKTIF) {
                throw ValidationException::withMessages([
                    'perpanjangan' => 'Kontrak induk sudah tidak berstatus Aktif.',
                ]);
            }

            // P1-07 R2: Tanggal mulai penerus wajib SETELAH tanggal selesai kontrak induk (tidak boleh tumpang tindih)
            if ($lockedParent->tanggal_selesai && $mulaiBaru->lte($lockedParent->tanggal_selesai)) {
                throw ValidationException::withMessages([
                    'tanggal_mulai' => "Tanggal mulai kontrak penerus harus setelah tanggal berakhir kontrak induk ({$lockedParent->tanggal_selesai->format('d/m/Y')}).",
                ]);
            }

            $existingFutureExt = PemanfaatanBmd::withoutGlobalScopes()
                ->where('parent_id', $lockedParent->id)
                ->whereNull('cancelled_at')
                ->whereIn('status', [StatusPemanfaatan::DISETUJUI->value, StatusPemanfaatan::AKTIF->value])
                ->lockForUpdate()
                ->exists();

            if ($existingFutureExt) {
                throw ValidationException::withMessages([
                    'perpanjangan' => 'Kontrak ini sudah memiliki perjanjian perpanjangan yang disetujui/aktif.',
                ]);
            }

            $objekRows = $lockedParent->objek->map(fn ($o) => $o->toArray())->all();
            $this->assertNoObjectOverlap($objekRows, $mulaiBaru, $selesaiBaru, null, $lockedParent->id);

            // P1-07: Jika tanggal mulai penerus di masa depan, kontrak lama TETAP AKTIF & penerus DISETUJUI
            $isFutureStart = $mulaiBaru->gt(Carbon::today());
            $statusPenerus = $isFutureStart ? StatusPemanfaatan::DISETUJUI : StatusPemanfaatan::AKTIF;

            if (!$isFutureStart) {
                $lockedParent->update([
                    'status' => StatusPemanfaatan::DIPERPANJANG,
                    'updated_by' => $user->id,
                ]);
            }

            $durasiBulan = max(1, (int) floor($mulaiBaru->diffInMonths($selesaiBaru)));

            $baru = PemanfaatanBmd::create([
                'kode_pemanfaatan' => $this->generateKode($lockedParent->bentuk_pemanfaatan),
                'opd_id' => $lockedParent->opd_id,
                'sub_opd_id' => $lockedParent->sub_opd_id,
                'status_penguasaan' => $lockedParent->status_penguasaan->value,
                'bentuk_pemanfaatan' => $lockedParent->bentuk_pemanfaatan->value,
                'mitra_id' => $lockedParent->mitra_id,
                'judul_peruntukan' => $lockedParent->judul_peruntukan,
                'uraian_kegiatan' => $lockedParent->uraian_kegiatan,
                'nomor_sk_persetujuan' => $data['nomor_sk_persetujuan'] ?? null,
                'tanggal_sk_persetujuan' => $data['tanggal_sk_persetujuan'] ?? null,
                'pejabat_pemberi_persetujuan' => $lockedParent->pejabat_pemberi_persetujuan,
                'nomor_perjanjian' => $data['nomor_perjanjian'],
                'tanggal_perjanjian' => $data['tanggal_perjanjian'],
                'tanggal_mulai' => $mulaiBaru->toDateString(),
                'tanggal_selesai' => $selesaiBaru->toDateString(),
                'jangka_waktu_bulan' => $durasiBulan,
                'perpanjangan_ke' => $lockedParent->perpanjangan_ke + 1,
                'parent_id' => $lockedParent->id,
                'tanggal_permohonan_perpanjangan' => $tglPermohonan->toDateString(),
                'alasan_perpanjangan' => $data['alasan_perpanjangan'] ?? null,
                'nilai_sewa_atau_kontribusi' => $lockedParent->bentuk_pemanfaatan->hasImbalan()
                    ? ($data['nilai_sewa_atau_kontribusi'] ?? $lockedParent->nilai_sewa_atau_kontribusi)
                    : 0,
                'pola_pembayaran' => $lockedParent->pola_pembayaran,
                'persentase_bagi_hasil' => $lockedParent->persentase_bagi_hasil,
                'status' => $statusPenerus,
                'keterangan' => $data['keterangan'] ?? "Perpanjangan ke-" . ($lockedParent->perpanjangan_ke + 1) . " dari {$lockedParent->kode_pemanfaatan}.",
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            foreach ($lockedParent->objek as $obj) {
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
                'pemanfaatan_id' => $lockedParent->id,
                'tahap' => 'perpanjangan',
                'tanggal_tahap' => $tglPermohonan->toDateString(),
                'nomor_surat' => $data['nomor_perjanjian'],
                'keterangan' => "Perpanjangan disetujui menjadi {$baru->kode_pemanfaatan}" . ($isFutureStart ? " (efektif {$mulaiBaru->format('d/m/Y')})." : '.'),
                'user_id' => $user->id,
            ]);

            PemanfaatanTahapan::create([
                'pemanfaatan_id' => $baru->id,
                'tahap' => 'perjanjian',
                'tanggal_tahap' => $data['tanggal_perjanjian'],
                'nomor_surat' => $data['nomor_perjanjian'],
                'keterangan' => "Perpanjangan ke-{$baru->perpanjangan_ke} dari {$lockedParent->kode_pemanfaatan}. Pertimbangan: " . ($data['alasan_perpanjangan'] ?? '-'),
                'user_id' => $user->id,
            ]);

            return $baru;
        });
    }

    /**
     * P1-07 R2: Mengalihkan status kontrak penerus yang sudah memasuki tanggal efektif
     * (penerus DISETUJUI -> AKTIF, induk AKTIF -> DIPERPANJANG).
     */
    public function activateDueSuccessors(?Carbon $asOfDate = null): int
    {
        $today = ($asOfDate ?? Carbon::today())->toDateString();

        return DB::transaction(function () use ($today) {
            $dueSuccessors = PemanfaatanBmd::withoutGlobalScopes()
                ->whereNotNull('parent_id')
                ->whereNull('cancelled_at')
                ->where('status', StatusPemanfaatan::DISETUJUI->value)
                ->whereNotNull('tanggal_mulai')
                ->whereDate('tanggal_mulai', '<=', $today)
                ->lockForUpdate()
                ->get();

            $count = 0;
            foreach ($dueSuccessors as $successor) {
                $parent = PemanfaatanBmd::withoutGlobalScopes()
                    ->whereKey($successor->parent_id)
                    ->lockForUpdate()
                    ->first();

                if ($parent && $parent->status === StatusPemanfaatan::AKTIF) {
                    $parent->update(['status' => StatusPemanfaatan::DIPERPANJANG]);
                }

                $successor->update(['status' => StatusPemanfaatan::AKTIF]);
                $count++;
            }

            return $count;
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
     * P1-05: Pembatalan kontrak ber-alasan dengan pelaku & waktu (menggantikan hapus lunak untuk kontrak berhistori).
     */
    public function cancelPemanfaatan(PemanfaatanBmd $pemanfaatan, string $reason, User $user): PemanfaatanBmd
    {
        return DB::transaction(function () use ($pemanfaatan, $reason, $user) {
            $pemanfaatan->update([
                'status' => StatusPemanfaatan::DIBATALKAN,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
                'updated_by' => $user->id,
            ]);

            PemanfaatanTahapan::create([
                'pemanfaatan_id' => $pemanfaatan->id,
                'tahap' => 'pengakhiran',
                'tanggal_tahap' => now()->toDateString(),
                'nomor_surat' => $pemanfaatan->nomor_perjanjian,
                'keterangan' => "Pembatalan kontrak oleh {$user->name}: {$reason}",
                'user_id' => $user->id,
            ]);

            return $pemanfaatan->fresh();
        });
    }

    /**
     * Statistik Dashboard Pemanfaatan BMD terisolasi per tenant.
     * P1-04: Realisasi RKUD hanya menghitung setoran terverifikasi & tidak dibatalkan,
     * dengan realisasi tahun berjalan berbasis tanggal penerimaan (COALESCE(tanggal_bayar, verified_at)).
     */
    public function getDashboardStats(?User $user = null): array
    {
        $user = $user ?? auth()->user();
        $cacheKey = $this->resolveCacheKey($user);

        return Cache::remember($cacheKey, now()->addMinutes(10), function () {
            $base = PemanfaatanBmd::query()->whereNull('cancelled_at');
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

            // Sertakan seluruh kontrak tenant (termasuk yang dibatalkan/berakhir) agar histori setoran terverifikasi tidak hilang
            $allTenantIds = PemanfaatanBmd::query()->pluck('id');

            $totalTagihan = (float) PemanfaatanPembayaran::whereIn('pemanfaatan_id', $allTenantIds)
                ->whereNull('cancelled_at')
                ->sum('nominal_tagihan');

            $totalTerbayar = (float) PemanfaatanPembayaran::whereIn('pemanfaatan_id', $allTenantIds)
                ->whereNotNull('verified_at')
                ->whereNull('cancelled_at')
                ->sum('nominal_terbayar');

            $realisasiTahunIni = (float) PemanfaatanPembayaran::whereIn('pemanfaatan_id', $allTenantIds)
                ->whereNotNull('verified_at')
                ->whereNull('cancelled_at')
                ->whereRaw('YEAR(COALESCE(tanggal_bayar, verified_at)) = ?', [(int) now()->format('Y')])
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
