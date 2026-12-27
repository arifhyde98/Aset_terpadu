<?php

namespace App\Services\Sipat;

use App\Models\AsetTanah;
use App\Models\Opd;
use App\Models\Bangunan;
use App\Models\ProsesAset;
use App\Models\StatusProses;
use App\Models\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

class AsetTanahService
{
    protected $sipatService;

    public function __construct(SipatService $sipatService)
    {
        $this->sipatService = $sipatService;
    }

    /**
     * Membangun Query Builder untuk Aset Tanah berdasarkan seluruh filter aktif.
     *
     * @param array $filters
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function buildAsetQuery(array $filters)
    {
        $query = AsetTanah::with([
            'latestProses.statusProses',
            'targetSertifikat',
            'opdSipat',
            'wilayahKecamatan',
            'wilayahDesa',
            'sertifikatElabel',
            'suratPenyerahanElabel',
            'masterNamaAset'
        ]);

        $search = $filters['search'] ?? ($filters['q'] ?? null);
        if (!empty($search)) {
            $query->where(function($q) use ($search) {
                $q->where('kode_aset', 'LIKE', "%{$search}%")
                  ->orWhere('nama_aset', 'LIKE', "%{$search}%")
                  ->orWhere('opd', 'LIKE', "%{$search}%")
                  ->orWhereHas('opdSipat', function ($opdQuery) use ($search) {
                      $opdQuery->where('nama', 'LIKE', "%{$search}%");
                  })
                  ->orWhereHas('wilayahKecamatan', function ($kecQuery) use ($search) {
                      $kecQuery->where('nama', 'LIKE', "%{$search}%");
                  })
                  ->orWhereHas('wilayahDesa', function ($desaQuery) use ($search) {
                      $desaQuery->where('nama', 'LIKE', "%{$search}%");
                  })
                  ->orWhere('peruntukan', 'LIKE', "%{$search}%")
                  ->orWhere('alamat', 'LIKE', "%{$search}%")
                  ->orWhereExists(function($sub) use ($search) {
                      $sub->select(DB::raw(1))
                          ->from('elabel_sertifikat_tanah')
                          ->whereColumn('elabel_sertifikat_tanah.nibar', 'aset_tanah.kode_aset')
                          ->where(function($sub2) use ($search) {
                              $sub2->where('nama_pemilik', 'LIKE', "%{$search}%")
                                   ->orWhere('status_penggunaan', 'LIKE', "%{$search}%");
                          });
                  })
                  ->orWhereExists(function($sub) use ($search) {
                      $sub->select(DB::raw(1))
                          ->from('elabel_surat_penyerahan')
                          ->whereColumn('elabel_surat_penyerahan.nibar', 'aset_tanah.kode_aset')
                          ->where(function($sub2) use ($search) {
                              $sub2->where('no_surat', 'LIKE', "%{$search}%")
                                   ->orWhere('pemberi_hibah', 'LIKE', "%{$search}%")
                                   ->orWhere('jenis_penyerahan', 'LIKE', "%{$search}%");
                          });
                  });
            });
        }

        $opdFilter = $filters['opd_id'] ?? ($filters['opd'] ?? '');
        if ($opdFilter !== '') {
            if ($opdFilter === 'KOSONG') {
                // Tampilkan aset yang opd_id-nya NULL (belum terpetakan ke master OPD)
                // Termasuk data lama yang nama OPD-nya tidak cocok saat migrasi
                $query->where(function($q) {
                    $q->whereNull('opd_id')
                      ->orWhere(function ($q2) {
                          $q2->whereNull('opd')->orWhere('opd', '');
                      });
                });
            } else {
                if (is_numeric($opdFilter)) {
                    $query->where('opd_id', (int) $opdFilter);
                } else {
                    $query->where('opd', $opdFilter);
                }
            }
        }

        if (!empty($filters['kecamatan_id'])) {
            if ($filters['kecamatan_id'] === 'KOSONG') {
                $query->whereNull('kecamatan_id');
            } else {
                $query->where('kecamatan_id', (int) $filters['kecamatan_id']);
            }
        }

        if (!empty($filters['desa_id'])) {
            if ($filters['desa_id'] === 'KOSONG') {
                $query->whereNull('desa_id');
            } else {
                $query->where('desa_id', (int) $filters['desa_id']);
            }
        }

        if (!empty($filters['kategori_status'])) {
            $query->filterKategoriStatus($filters['kategori_status']);
        }

        $rawStatus = $filters['status'] ?? ($filters['status_proses_id'] ?? null);
        if (!empty($rawStatus)) {
            $statusInput = (array) $rawStatus;
            $statusIds = array_filter($statusInput, fn($v) => !is_null($v) && $v !== '');
            if (!empty($statusIds)) {
                $query->whereHas('latestProses', function($q) use ($statusIds) {
                    $q->whereIn('id_status', $statusIds);
                });
            }
        }

        if (!empty($filters['tanggal_perolehan'])) {
            $query->whereDate('tanggal_perolehan', $filters['tanggal_perolehan']);
        }

        // Pengurutan (Default: Abjad A-Z berdasarkan Peruntukan / Nama Aset)
        $sortBy = $filters['sort_by'] ?? 'nama_aset';
        $sortOrder = strtolower($filters['sort_order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['nama_aset', 'peruntukan', 'luas', 'opd', 'alamat', 'kode_aset', 'id_aset'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'nama_aset';
        }

        if ($sortBy === 'nama_aset') {
            $query->orderByRaw("COALESCE(NULLIF(TRIM(peruntukan), ''), TRIM(nama_aset)) {$sortOrder}");
        } elseif ($sortBy === 'opd') {
            $query->orderBy('opd', $sortOrder);
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        return $query->orderBy('id_aset', 'desc');
    }

    /**
     * Mendapatkan daftar aset tanah terpaginasi beserta filter pencarian.
     *
     * @param array $filters
     * @return array
     */
    public function getPaginatedAset(array $filters): array
    {
        $orderQuery = $this->buildAsetQuery($filters);

        $perPage = $filters['per_page'] ?? 15;
        if ($perPage === 'all') {
            $asetTanah = $orderQuery->paginate(1000)->withQueryString();
        } else {
            $asetTanah = $orderQuery->paginate((int)$perPage)->withQueryString();
        }

        $user = auth()->user();
        if ($user && in_array($user->role, [\App\Enums\UserRole::OPD, \App\Enums\UserRole::KPB])) {
            $opdList = Opd::where('id', $user->opd_id)->get();
        } else {
            $opdList = Opd::where('aktif', 1)->orderBy('nama', 'asc')->get();
        }
        $statusList = StatusProses::with('kategoriProses')->orderBy('urutan', 'asc')->get();
        $kecamatanList = \App\Models\Kecamatan::orderBy('nama', 'asc')->get();

        $desaQuery = \App\Models\Desa::with('kecamatan')->orderBy('nama', 'asc');
        if (!empty($filters['kecamatan_id']) && is_numeric($filters['kecamatan_id'])) {
            $desaQuery->where('kecamatan_id', (int) $filters['kecamatan_id']);
        }
        $desaList = $desaQuery->get();

        return [
            'asetTanah'     => $asetTanah,
            'opdList'       => $opdList,
            'statusList'    => $statusList,
            'kecamatanList' => $kecamatanList,
            'desaList'      => $desaList,
        ];
    }

    /**
     * Menyimpan aset tanah baru beserta status awalnya.
     *
     * @param array $data
     * @param int|null $initialStatusId
     * @return AsetTanah
     */
    public function storeAset(array $data, ?int $initialStatusId): AsetTanah
    {
        $this->syncLegacyOpdLabel($data);
        $this->syncNamaAsetPayload($data);

        return DB::transaction(function () use ($data, $initialStatusId) {
            $aset = AsetTanah::create($data);

            if ($initialStatusId) {
                ProsesAset::create([
                    'id_aset'        => $aset->id_aset,
                    'id_status'      => $initialStatusId,
                    'tanggal_proses' => $data['tanggal_perolehan'] ?? date('Y-m-d'),
                    'tgl_mulai'      => $data['tanggal_perolehan'] ?? date('Y-m-d'),
                    'keterangan'     => 'Status awal pensertifikatan saat pendaftaran aset'
                ]);
            }

            $this->sipatService->invalidateDashboardCache();

            $newPayload = array_merge(['nibar' => $aset->kode_aset], $aset->toArray());
            Activity::logSipat("Menambahkan data aset tanah baru: {$aset->nama_aset} (NIB: {$aset->kode_aset})", 'success', null, $newPayload);

            return $aset;
        });
    }

    /**
     * Mengambil data lengkap untuk tampilan modal.
     *
     * @param int $id
     * @return array
     */
    public function getAsetDetailsForModal(int $id): array
    {
        $aset = AsetTanah::with(['prosesAset.statusProses', 'latestProses.statusProses', 'targetSertifikat', 'opdSipat', 'masterNamaAset'])->findOrFail($id);
        
        $prosesList = ProsesAset::with('statusProses')
            ->where('id_aset', $id)
            ->orderBy('id_proses', 'desc')
            ->get();
            
        $statusList = StatusProses::orderBy('urutan', 'asc')->get();
        $pengamanan = DB::table('pengamanan_fisik')->where('id_aset', $id)->first();
        $dokumenList = DB::table('dokumen_aset')->where('id_aset', $id)->orderBy('uploaded_at', 'desc')->get();

        $elabelSertifikat = null;
        $elabelSuratPenyerahan = collect();
        if (!empty($aset->kode_aset)) {
            $cleanNibar = trim($aset->kode_aset);
            if (class_exists(\App\Models\Elabel\ElabelSertifikat::class)) {
                $elabelSertifikat = \App\Models\Elabel\ElabelSertifikat::with('box')
                    ->where('nibar', $cleanNibar)
                    ->first();
            }
            if (class_exists(\App\Models\Elabel\ElabelSuratPenyerahan::class)) {
                $elabelSuratPenyerahan = \App\Models\Elabel\ElabelSuratPenyerahan::with(['box', 'opd'])
                    ->whereRaw('TRIM(nibar) = ?', [$cleanNibar])
                    ->orderBy('id', 'desc')
                    ->get();
            }
        }

        return compact('aset', 'prosesList', 'statusList', 'pengamanan', 'dokumenList', 'elabelSertifikat', 'elabelSuratPenyerahan');
    }

    /**
     * Memperbarui data informasi aset tanah.
     *
     * @param int $id
     * @param array $data
     * @return AsetTanah
     */
    public function updateAset(int $id, array $data): AsetTanah
    {
        $this->syncLegacyOpdLabel($data);
        $this->syncNamaAsetPayload($data);
        $aset = AsetTanah::findOrFail($id);
        $oldData = array_merge(['nibar' => $aset->kode_aset], $aset->toArray());
        $aset->update($data);
        $newData = array_merge(['nibar' => $aset->kode_aset], $aset->toArray());

        $konteks = $aset->peruntukan ? "Peruntukan: {$aset->peruntukan}" : "Peruntukan: -";
        
        $this->sipatService->invalidateDashboardCache();

        Activity::logSipat("Memperbarui informasi aset tanah: {$aset->nama_aset} ({$konteks})", 'warning', $oldData, $newData);

        return $aset;
    }

    /**
     * Menyelaraskan nama_aset string dan nama_aset_id secara dua arah.
     */
    private function syncNamaAsetPayload(array &$data): void
    {
        if (!empty($data['nama_aset_id'])) {
            $master = \App\Models\MasterNamaAset::find($data['nama_aset_id']);
            if ($master) {
                $data['nama_aset'] = $master->nama;
            }
        } elseif (!empty($data['nama_aset'])) {
            $cleanName = trim(preg_replace('/\s+/', ' ', str_replace(["\r", "\n"], ' ', $data['nama_aset'])));
            $master = \App\Models\MasterNamaAset::firstOrCreate(
                ['nama' => $cleanName],
                ['is_active' => true]
            );
            $data['nama_aset_id'] = $master->id;
            $data['nama_aset'] = $cleanName;
        }
    }

    /**
     * Menghapus secara permanen data aset tanah beserta riwayatnya.
     *
     * @param int $id
     * @return void
     */
    public function deleteAset(int $id): void
    {
        DB::transaction(function () use ($id) {
            $aset = AsetTanah::findOrFail($id);
            $oldData = array_merge(['nibar' => $aset->kode_aset], $aset->toArray());
            $kodeAset = $aset->kode_aset;
            $namaAset = $aset->nama_aset;

            // 1. Ambil seluruh file lampiran fisik dan hapus dari storage disk
            $dokumenList = DB::table('dokumen_aset')->where('id_aset', $id)->get();
            foreach ($dokumenList as $doc) {
                if (!empty($doc->file_path) && Storage::disk('public')->exists($doc->file_path)) {
                    Storage::disk('public')->delete($doc->file_path);
                }
            }

            // 2. Hapus data relasi terkait
            DB::table('dokumen_aset')->where('id_aset', $id)->delete();
            ProsesAset::where('id_aset', $id)->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('pengamanan_aset')) {
                DB::table('pengamanan_aset')->where('id_aset', $id)->delete();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('sipat_target_sertifikat')) {
                DB::table('sipat_target_sertifikat')->where('aset_tanah_id', $id)->delete();
            }

            // 3. Hapus data utama aset
            $aset->delete();

            $this->sipatService->invalidateDashboardCache();

            Activity::logSipat("Menghapus data aset tanah secara permanen: {$namaAset} (NIB: {$kodeAset})", 'danger', $oldData, null);
        });
    }

    /**
     * Menyimpan riwayat proses pengurusan BPN baru.
     *
     * @param int $id
     * @param array $data
     * @return ProsesAset
     */
    public function addProsesBpn(int $id, array $data): ProsesAset
    {
        $aset = AsetTanah::findOrFail($id);
        $tglProses = $data['tanggal_proses'] ?? ($data['tgl_mulai'] ?? date('Y-m-d'));

        $proses = ProsesAset::create([
            'id_aset'        => $aset->id_aset,
            'id_status'      => $data['id_status'],
            'tanggal_proses' => $tglProses,
            'tgl_mulai'      => $tglProses,
            'tgl_selesai'    => $data['tgl_selesai'] ?? null,
            'keterangan'     => $data['keterangan'] ?? null,
            'durasi_hari'    => null,
        ]);

        $this->sipatService->invalidateDashboardCache();

        $newPayload = array_merge(['nibar' => $aset->kode_aset, 'nama_aset' => $aset->nama_aset], $proses->toArray());
        Activity::logSipat("Memperbarui status pengurusan BPN (Status baru: {$proses->statusProses->nama_status}) untuk aset tanah: {$aset->nama_aset}", 'success', null, $newPayload);

        return $proses;
    }

    /**
     * Memperbarui data riwayat proses pengurusan BPN.
     *
     * @param int $idProses
     * @param array $data
     * @return ProsesAset
     */
    public function updateProsesBpn(int $idProses, array $data): ProsesAset
    {
        $proses = ProsesAset::findOrFail($idProses);
        $oldData = $proses->toArray();
        $tglProses = $data['tanggal_proses'] ?? ($data['tgl_mulai'] ?? $proses->tanggal_proses ?? date('Y-m-d'));

        $proses->update([
            'id_status'      => $data['id_status'] ?? $proses->id_status,
            'tanggal_proses' => $tglProses,
            'tgl_mulai'      => $tglProses,
            'tgl_selesai'    => array_key_exists('tgl_selesai', $data) ? $data['tgl_selesai'] : $proses->tgl_selesai,
            'keterangan'     => array_key_exists('keterangan', $data) ? $data['keterangan'] : $proses->keterangan,
        ]);

        $proses->load(['statusProses', 'aset']);
        $this->sipatService->invalidateDashboardCache();

        $namaStatus = $proses->statusProses->nama_status ?? 'Status BPN';
        $namaAset = $proses->aset->nama_aset ?? 'Aset Tanah';
        $nibar = $proses->aset->kode_aset ?? null;

        $oldPayload = array_merge(['nibar' => $nibar, 'nama_aset' => $namaAset], $oldData);
        $newPayload = array_merge(['nibar' => $nibar, 'nama_aset' => $namaAset], $proses->toArray());

        Activity::logSipat("Memperbarui riwayat status pengurusan BPN ({$namaStatus}) untuk aset tanah: {$namaAset}", 'info', $oldPayload, $newPayload);

        return $proses;
    }

    /**
     * Menghapus data riwayat proses pengurusan BPN.
     *
     * @param int $idProses
     * @return void
     */
    public function deleteProsesBpn(int $idProses): void
    {
        $proses = ProsesAset::with(['statusProses', 'aset'])->findOrFail($idProses);
        $oldData = $proses->toArray();
        $namaStatus = $proses->statusProses->nama_status ?? 'Status BPN';
        $namaAset = $proses->aset->nama_aset ?? 'Aset Tanah';
        $nibar = $proses->aset->kode_aset ?? null;

        $proses->delete();

        $this->sipatService->invalidateDashboardCache();

        $oldPayload = array_merge(['nibar' => $nibar, 'nama_aset' => $namaAset], $oldData);
        Activity::logSipat("Menghapus riwayat status pengurusan BPN ({$namaStatus}) untuk aset tanah: {$namaAset}", 'warning', $oldPayload, null);
    }

    /**
     * Menyimpan atau memperbarui data pengamanan fisik aset.
     *
     * @param int $id
     * @param array $data
     * @return void
     */
    public function savePengamananFisik(int $id, array $data): void
    {
        $aset = AsetTanah::findOrFail($id);
        $existing = DB::table('pengamanan_fisik')->where('id_aset', $id)->first();
        $oldData = $existing ? (array) $existing : null;

        $payload = [
            'sertifikat_ada' => isset($data['sertifikat_ada']) ? 1 : 0,
            'papan_nama' => isset($data['papan_nama']) ? 1 : 0,
            'pagar' => isset($data['pagar']) ? 1 : 0,
            'dikuasai_pihak_lain' => isset($data['dikuasai_pihak_lain']) ? 1 : 0,
            'tgl_cek' => $data['tgl_cek'] ?? date('Y-m-d'),
            'catatan' => $data['catatan'] ?? null,
            'updated_at' => now(),
        ];

        DB::table('pengamanan_fisik')->updateOrInsert(
            ['id_aset' => $id],
            $payload
        );

        $this->sipatService->invalidateDashboardCache();

        $nibarMeta = ['nibar' => $aset->kode_aset, 'nama_aset' => $aset->nama_aset];
        $oldPayload = $oldData ? array_merge($nibarMeta, $oldData) : null;
        $newPayload = array_merge($nibarMeta, $payload);

        Activity::logSipat("Mencatat laporan pengamanan fisik lapangan untuk aset tanah: {$aset->nama_aset}", 'info', $oldPayload, $newPayload);
    }

    /**
     * Menyimpan / mengunggah file dokumen lampiran aset.
     *
     * @param int $id
     * @param array $data
     * @param UploadedFile|null $file
     * @return void
     */
    public function saveDokumenAset(int $id, array $data, ?UploadedFile $file): void
    {
        $aset = AsetTanah::findOrFail($id);

        $path = null;
        if ($file) {
            $path = $file->store('dokumen_aset', 'public');
        }

        $docPayload = [
            'id_aset' => $id,
            'jenis_dokumen' => $data['jenis_dokumen'],
            'status_dokumen' => $data['status_dokumen'] ?? 'Asli',
            'file_path' => $path,
            'uploaded_at' => now(),
        ];

        DB::table('dokumen_aset')->insert($docPayload);

        $newPayload = array_merge(['nibar' => $aset->kode_aset, 'nama_aset' => $aset->nama_aset], $docPayload);

        Activity::logSipat("Mengunggah dokumen pendukung ({$data['jenis_dokumen']}) untuk aset tanah: {$aset->nama_aset}", 'success', null, $newPayload);
    }

    /**
     * Menjaga kolom legacy `opd` tetap selaras dengan relasi `opd_id`.
     */
    private function syncLegacyOpdLabel(array &$data): void
    {
        if (empty($data['opd_id'])) {
            return;
        }

        $opd = Opd::find($data['opd_id']);
        if ($opd) {
            $data['opd'] = $opd->nama;
        }
    }

    /**
     * Menganalisis dan mendeteksi daftar aset tanah ganda/identik di database secara presisi tinggi.
     *
     * @return array
     */
    public function getDuplicateAsetList(): array
    {
        $asets = AsetTanah::with('opdSipat')->get();
        $duplicates = [];
        $addedPairs = [];

        $opdNames = Opd::pluck('nama')->map(fn($n) => strtoupper(trim($n)))->toArray();
        $genericPrefixes = [
            'DINAS', 'BADAN', 'KANTOR', 'BAGIAN', 'SKPD', 'DPPKH', 'UPTD', 'PEMERINTAH',
            'TANAH BANGUNAN', 'TANAH UNTUK', 'TANAH KOSONG', 'TANAH TAMBAK', 'TANAH JALAN', 'BANGUNAN'
        ];

        $cleanCode = function($str) {
            if (!$str) return '';
            return preg_replace('/[^A-Za-z0-9]/', '', preg_replace('/\(\d+\)$/', '', $str));
        };

        // 1. Deteksi NIB / Kode Aset Identik atau Berakhiran Suffix Ganda (misal (2), (3))
        $codeGroups = [];
        foreach ($asets as $a) {
            $c = $cleanCode($a->kode_aset);
            if (strlen($c) > 5) {
                $codeGroups[$c][] = $a;
            }
        }

        foreach ($codeGroups as $code => $list) {
            if (count($list) > 1) {
                $orig = $list[0];
                for ($i = 1; $i < count($list); $i++) {
                    $dup = $list[$i];
                    $pair = min($orig->id_aset, $dup->id_aset) . '_' . max($orig->id_aset, $dup->id_aset);
                    if (!isset($addedPairs[$pair])) {
                        $addedPairs[$pair] = true;
                        $duplicates[] = [
                            'duplicate_aset' => $dup,
                            'original_aset'  => $orig,
                            'reason'         => "NIB / Kode Aset Identik Ganda: \"{$dup->kode_aset}\" vs \"{$orig->kode_aset}\""
                        ];
                    }
                }
            }
        }

        // 2. Deteksi Kode Aset dengan Suffix (2), (3)
        foreach ($asets as $a) {
            if (preg_match('/^(.+?)\s*\(\d+\)$/', $a->kode_aset ?? '', $m)) {
                $parentCode = trim($m[1]);
                $parent = AsetTanah::where('kode_aset', $parentCode)->where('id_aset', '!=', $a->id_aset)->first();
                if ($parent) {
                    $pair = min($parent->id_aset, $a->id_aset) . '_' . max($parent->id_aset, $a->id_aset);
                    if (!isset($addedPairs[$pair])) {
                        $addedPairs[$pair] = true;
                        $duplicates[] = [
                            'duplicate_aset' => $a,
                            'original_aset'  => $parent,
                            'reason'         => "NIB Terindikasi Ganda Hasil Impor: \"{$a->kode_aset}\" vs \"{$parentCode}\""
                        ];
                    }
                }
            }
        }

        // 3. Deteksi No Sertifikat BPN Sama Persis dari Relasi e-Label (nibar = kode_aset)
        $certGroups = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('elabel_sertifikat_tanah')) {
            $nibars = $asets->pluck('kode_aset')->filter()->unique()->toArray();
            if (!empty($nibars)) {
                $certs = DB::table('elabel_sertifikat_tanah')
                    ->whereIn('nibar', $nibars)
                    ->whereNotNull('no_sertipikat')
                    ->where('no_sertipikat', '!=', '')
                    ->pluck('no_sertipikat', 'nibar')
                    ->toArray();

                foreach ($asets as $a) {
                    $noSertipikat = $certs[$a->kode_aset] ?? null;
                    if (!empty($noSertipikat)) {
                        $cleanCert = preg_replace('/[^A-Za-z0-9]/', '', $noSertipikat);
                        if (strlen($cleanCert) > 4) {
                            $certGroups[$cleanCert][] = [
                                'aset'          => $a,
                                'no_sertifikat' => $noSertipikat,
                            ];
                        }
                    }
                }
            }
        }

        foreach ($certGroups as $cert => $list) {
            if (count($list) > 1) {
                $orig = $list[0]['aset'];
                $certNo = $list[0]['no_sertifikat'];
                for ($i = 1; $i < count($list); $i++) {
                    $dup = $list[$i]['aset'];
                    $pair = min($orig->id_aset, $dup->id_aset) . '_' . max($orig->id_aset, $dup->id_aset);
                    if (!isset($addedPairs[$pair])) {
                        $addedPairs[$pair] = true;
                        $duplicates[] = [
                            'duplicate_aset' => $dup,
                            'original_aset'  => $orig,
                            'reason'         => "No Sertifikat BPN Sama Persis: \"{$certNo}\""
                        ];
                    }
                }
            }
        }

        // 4. Deteksi Peruntukan SPESIFIK (Non-Generic & Non-OPD) + OPD + Luas Identik Ganda
        $specGroups = [];
        foreach ($asets as $a) {
            $peruntukan = trim($a->peruntukan ?? '');
            if ($peruntukan === '') continue;

            $upperPer = strtoupper($peruntukan);
            
            if (in_array($upperPer, $opdNames)) continue;

            $isGeneric = false;
            foreach ($genericPrefixes as $gp) {
                if (str_starts_with($upperPer, $gp)) {
                    $isGeneric = true;
                    break;
                }
            }

            if (!$isGeneric && strlen($peruntukan) > 4 && $a->luas > 0) {
                $opd = $a->opd_id ?: strtoupper(trim($a->opd ?? ''));
                $luas = number_format((float)$a->luas, 2, '.', '');
                $key = $upperPer . '_' . $opd . '_' . $luas;
                $specGroups[$key][] = $a;
            }
        }

        foreach ($specGroups as $key => $list) {
            if (count($list) > 1) {
                $orig = $list[0];
                for ($i = 1; $i < count($list); $i++) {
                    $dup = $list[$i];
                    $pair = min($orig->id_aset, $dup->id_aset) . '_' . max($orig->id_aset, $dup->id_aset);
                    if (!isset($addedPairs[$pair])) {
                        $addedPairs[$pair] = true;
                        $duplicates[] = [
                            'duplicate_aset' => $dup,
                            'original_aset'  => $orig,
                            'reason'         => "Peruntukan Spesifik, OPD & Luas Identik Ganda: \"{$dup->peruntukan}\" (" . number_format($dup->luas, 2) . " m²)"
                        ];
                    }
                }
            }
        }

        return $duplicates;
    }

    /**
     * Menganalisis dan mendeteksi daftar OPD/Dinas SIPAT yang terindikasi ganda atau mirip.
     *
     * @return array
     */
    public function getDuplicateOpdSipatList(): array
    {
        $opds = Opd::all();
        $duplicates = [];
        $checked = [];

        foreach ($opds as $opdA) {
            if (in_array($opdA->id, $checked)) continue;

            foreach ($opds as $opdB) {
                if ($opdA->id === $opdB->id) continue;
                if (in_array($opdB->id, $checked)) continue;

                $nameA = strtoupper(trim($opdA->nama));
                $nameB = strtoupper(trim($opdB->nama));

                $cleanA = trim(str_replace(['DINAS', 'KANTOR', 'BADAN', 'KABUPATEN', 'KOTA', 'KAB', 'UPTD'], '', $nameA));
                $cleanB = trim(str_replace(['DINAS', 'KANTOR', 'BADAN', 'KABUPATEN', 'KOTA', 'KAB', 'UPTD'], '', $nameB));

                $isDuplicate = false;
                $reason = "";

                if ($nameA === $nameB) {
                    $isDuplicate = true;
                    $reason = "Nama OPD sama persis: \"{$opdA->nama}\"";
                } elseif (!empty($cleanA) && !empty($cleanB) && strlen($cleanA) > 3 && ($cleanA === $cleanB)) {
                    $isDuplicate = true;
                    $reason = "Indikasi kemiripan nama instansi: \"{$opdA->nama}\" vs \"{$opdB->nama}\"";
                }

                if ($isDuplicate) {
                    $countA = AsetTanah::where('opd_id', $opdA->id)->count();
                    $countB = AsetTanah::where('opd_id', $opdB->id)->count();

                    $duplicates[] = [
                        'opd_a'   => $opdA,
                        'opd_b'   => $opdB,
                        'count_a' => $countA,
                        'count_b' => $countB,
                        'reason'  => $reason
                    ];

                    $checked[] = $opdB->id;
                }
            }
            $checked[] = $opdA->id;
        }

        return $duplicates;
    }

    /**
     * Menggabungkan data dari aset ganda ke aset asli (mengisi kolom kosong) lalu menghapus yang ganda.
     *
     * @param int $originalId
     * @param int $duplicateId
     * @return bool
     */
    public function mergeAset(int $originalId, int $duplicateId): bool
    {
        return DB::transaction(function () use ($originalId, $duplicateId) {
            $original = AsetTanah::find($originalId);
            $duplicate = AsetTanah::find($duplicateId);

            if (!$original || !$duplicate) return false;

            // 1. Pindahkan riwayat proses sertifikasi
            ProsesAset::where('id_aset', $duplicateId)->update(['id_aset' => $originalId]);

            // 2. Pindahkan surat SKPT
            DB::table('surat_skpt')->where('aset_tanah_id', $duplicateId)->update(['aset_tanah_id' => $originalId]);

            // 3. Pindahkan dokumen lampiran
            DB::table('dokumen_aset')->where('id_aset', $duplicateId)->update(['id_aset' => $originalId]);

            // 4. Pindahkan pengamanan fisik
            $originalPengamanan = DB::table('pengamanan_fisik')->where('id_aset', $originalId)->first();
            $duplicatePengamanan = DB::table('pengamanan_fisik')->where('id_aset', $duplicateId)->first();
            if (!$originalPengamanan && $duplicatePengamanan) {
                DB::table('pengamanan_fisik')->where('id_aset', $duplicateId)->update(['id_aset' => $originalId]);
            } else {
                DB::table('pengamanan_fisik')->where('id_aset', $duplicateId)->delete();
            }

            // 5. Salin atribut kosong pada data asli dari data ganda
            $fields = [
                'kode_aset', 'nama_aset', 'peruntukan', 'luas', 'alamat', 'lat', 'lng', 
                'opd_id', 'opd', 'dasar_perolehan', 'harga_perolehan', 'tanggal_perolehan', 'keterangan'
            ];

            $updated = false;
            foreach ($fields as $field) {
                if (empty($original->{$field}) && !empty($duplicate->{$field})) {
                    $original->{$field} = $duplicate->{$field};
                    $updated = true;
                }
            }

            if ($updated) {
                $original->save();
            }

            // 6. Hapus data ganda
            $duplicate->delete();

            $this->sipatService->invalidateDashboardCache();

            return true;
        });
    }

    /**
     * Menggabungkan OPD duplikat.
     *
     * @param int $targetId
     * @param int $sourceId
     * @return bool
     */
    public function mergeOpdSipat(int $targetId, int $sourceId): bool
    {
        return DB::transaction(function () use ($targetId, $sourceId) {
            $target = Opd::find($targetId);
            $source = Opd::find($sourceId);

            if (!$target || !$source) return false;

            // 1. Pindahkan seluruh aset tanah ke OPD target
            AsetTanah::where('opd_id', $sourceId)->update([
                'opd_id' => $targetId,
                'opd'    => $target->nama
            ]);

            // 2. Pindahkan aset bangunan
            if (Schema::hasTable('aset_bangunan')) {
                Bangunan::where('opd_id', $sourceId)->update(['opd_id' => $targetId]);
            }

            // 3. Pindahkan kendaraan dan pengguna
            if (Schema::hasTable('vehicles')) {
                \App\Models\Vehicle::withoutGlobalScopes()->where('opd_id', $sourceId)->update([
                    'opd_id' => $targetId,
                    'opd'    => $target->nama
                ]);
            }
            if (Schema::hasTable('ebmd_vehicles')) {
                \App\Models\EbmdVehicle::withoutGlobalScopes()->where('opd_id', $sourceId)->update([
                    'opd_id' => $targetId,
                    'opd'    => $target->nama
                ]);
            }
            if (Schema::hasTable('sub_opds')) {
                \App\Models\SubOpd::where('opd_id', $sourceId)->update(['opd_id' => $targetId]);
            }
            if (Schema::hasTable('users')) {
                \App\Models\User::where('opd_id', $sourceId)->update(['opd_id' => $targetId]);
            }

            // 4. Perbarui mapping OPD jika tabel ada
            if (Schema::hasTable('opd_mappings')) {
                DB::table('opd_mappings')->where('sipat_opd_id', $sourceId)->update([
                    'sipat_opd_id' => $targetId
                ]);
            }

            // 5. Pindahkan dokumen BPKB/Sertifikat di eLABEL
            if (Schema::hasTable('elabel_bpkb')) {
                DB::table('elabel_bpkb')->where('sipat_opd_id', $sourceId)->update(['sipat_opd_id' => $targetId]);
            }
            if (Schema::hasTable('elabel_sertifikat_tanah')) {
                DB::table('elabel_sertifikat_tanah')->where('sipat_opd_id', $sourceId)->update(['sipat_opd_id' => $targetId]);
            }
            if (Schema::hasTable('elabel_surat_penyerahan')) {
                DB::table('elabel_surat_penyerahan')->where('sipat_opd_id', $sourceId)->update(['sipat_opd_id' => $targetId]);
            }
            if (Schema::hasTable('elabel_loans')) {
                DB::table('elabel_loans')->where('sipat_opd_id', $sourceId)->update(['sipat_opd_id' => $targetId]);
            }

            // 6. Hapus OPD sumber
            $source->delete();

            $this->sipatService->invalidateDashboardCache();

            return true;
        });
    }
}
