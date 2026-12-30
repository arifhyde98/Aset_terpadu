<?php

namespace App\Services\Sipat;

use App\Models\AsetTanah;
use App\Models\ProsesAset;
use App\Models\StatusProses;
use App\Models\User;
use App\Enums\UserRole;
use App\Services\ActivityLogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;

class SipatService
{
    public const DASHBOARD_CACHE_VERSION_KEY = 'sipat_dashboard_cache_version';
    public const DASHBOARD_CACHE_PREFIX = 'sipat_dashboard_stats_v2';

    /** @var array<int, string> */
    private const TENANT_SCOPED_AUDIT_ENTITIES = [
        'aset_tanah',
        'proses_aset',
        'dokumen_aset',
        'pengamanan_fisik',
    ];

    /** @var array<int, string> */
    private const GLOBAL_AUDIT_ENTITIES = [
        'aset_tanah',
        'proses_aset',
        'status_proses',
        'dokumen_aset',
        'pengamanan_fisik',
        'opd',
    ];
    /**
     * Menghitung durasi hari antara dua tanggal.
     */
    public function calculateDuration(?string $tglMulai, ?string $tglSelesai): ?int
    {
        if (!empty($tglMulai) && !empty($tglSelesai)) {
            $durasi = (int) floor((strtotime($tglSelesai) - strtotime($tglMulai)) / 86400);
            return $durasi >= 0 ? $durasi : null;
        }
        return null;
    }

    /**
     * Memproses bulk update status untuk aset tanah.
     * 
     * @return int Jumlah aset yang berhasil diperbarui
     */
    public function bulkUpdateStatus(
        array $asetIds, 
        string $nibarListRaw, 
        int $idStatus, 
        ?string $tanggalProses = null, 
        ?string $tglMulai = null, 
        ?string $tglSelesai = null, 
        ?string $keterangan = null
    ): int {
        if (trim($nibarListRaw) !== '') {
            $nibarItems = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $nibarListRaw))));
            if (!empty($nibarItems)) {
                $rows = $this->getAsetQuery()
                    ->select('id_aset')
                    ->whereIn('kode_aset', $nibarItems)
                    ->get();
                foreach ($rows as $r) {
                    $asetIds[] = (int) $r->id_aset;
                }
            }
        }

        $asetIds = array_values(array_unique(array_filter(array_map('intval', $asetIds))));

        if (empty($asetIds)) {
            return 0; // Tidak ada aset yang diproses
        }

        $tglEff = $tanggalProses ?: ($tglMulai ?: date('Y-m-d'));
        $durasi = $this->calculateDuration($tglMulai, $tglSelesai);
        $insertedCount = 0;

        foreach ($asetIds as $idAset) {
            $idAset = (int) $idAset;
            if ($idAset <= 0) continue;

            ProsesAset::create([
                'id_aset'        => $idAset,
                'id_status'      => $idStatus,
                'tanggal_proses' => $tglEff,
                'tgl_mulai'      => $tglEff,
                'tgl_selesai'    => $tglSelesai ?: null,
                'keterangan'     => $keterangan ?: 'Update status massal',
                'durasi_hari'    => $durasi,
            ]);
            $insertedCount++;
        }

        return $insertedCount;
    }

    /**
     * Mendapatkan query AsetTanah terisolasi tenant sesuai peran pengguna.
     */
    private function getAsetQuery(?User $user = null)
    {
        $user = $user ?? auth()->user();
        if ($user) {
            $role = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;
            if ($role === UserRole::OPD->value || $role === 'opd') {
                if ($user->opd_id) {
                    return AsetTanah::withoutGlobalScopes()->where('opd_id', $user->opd_id);
                }
                return AsetTanah::withoutGlobalScopes()->whereRaw('1 = 0');
            }
            if ($role === UserRole::KPB->value || $role === 'kpb') {
                if ($user->sub_opd_id) {
                    return AsetTanah::withoutGlobalScopes()->where('sub_opd_id', $user->sub_opd_id);
                }
                return AsetTanah::withoutGlobalScopes()->whereRaw('1 = 0');
            }
        }
        return AsetTanah::withoutGlobalScopes();
    }

    /**
     * Menentukan cakupan akses dashboard SIPAT secara fail-closed sebelum membaca cache.
     *
     * @return array{type: string, opd_id: ?int, sub_opd_id: ?int}
     */
    public function resolveDashboardScope(?User $user, bool $forPortal = false): array
    {
        if ($forPortal) {
            return ['type' => 'portal', 'opd_id' => null, 'sub_opd_id' => null];
        }

        if (!$user) {
            return ['type' => 'denied', 'opd_id' => null, 'sub_opd_id' => null];
        }

        $role = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;

        if ($role === UserRole::SUPERADMIN->value || $role === UserRole::ADMIN->value) {
            return ['type' => 'global', 'opd_id' => null, 'sub_opd_id' => null];
        }

        if ($role === UserRole::OPD->value) {
            $opdId = (int) ($user->opd_id ?? 0);
            if ($opdId > 0) {
                return ['type' => 'opd', 'opd_id' => $opdId, 'sub_opd_id' => null];
            }

            return ['type' => 'denied', 'opd_id' => null, 'sub_opd_id' => null];
        }

        if ($role === UserRole::KPB->value) {
            $subOpdId = (int) ($user->sub_opd_id ?? 0);
            if ($subOpdId > 0) {
                return ['type' => 'kpb', 'opd_id' => null, 'sub_opd_id' => $subOpdId];
            }

            return ['type' => 'denied', 'opd_id' => null, 'sub_opd_id' => null];
        }

        return ['type' => 'denied', 'opd_id' => null, 'sub_opd_id' => null];
    }

    /**
     * Mendapatkan epoch versi cache dashboard SIPAT.
     */
    private function getDashboardCacheVersion(): int
    {
        $version = (int) Cache::get(self::DASHBOARD_CACHE_VERSION_KEY, 1);
        return $version >= 1 ? $version : 1;
    }

    /**
     * Mendapatkan key cache dashboard dinamis terversi berdasarkan cakupan akses terverifikasi.
     *
     * @param  array{type: string, opd_id: ?int, sub_opd_id: ?int}  $scope
     */
    private function getDashboardCacheKeyForScope(array $scope): string
    {
        $version = $this->getDashboardCacheVersion();

        return match ($scope['type']) {
            'opd' => self::DASHBOARD_CACHE_PREFIX . "_{$version}_opd_{$scope['opd_id']}",
            'kpb' => self::DASHBOARD_CACHE_PREFIX . "_{$version}_kpb_{$scope['sub_opd_id']}",
            'portal' => self::DASHBOARD_CACHE_PREFIX . "_{$version}_portal",
            default => self::DASHBOARD_CACHE_PREFIX . "_{$version}_global",
        };
    }

    /**
     * Menghapus cache dashboard SIPAT termasuk KPB dan OPD induk tanpa melakukan flush global.
     */
    public function invalidateDashboardCache(?int $opdId = null, ?int $subOpdId = null): void
    {
        $version = $this->getDashboardCacheVersion();
        $mustBumpVersion = false;

        Cache::forget('sipat_landing_portal_stats');
        Cache::forget('sipat_dashboard_stats');
        Cache::forget('sipat_dashboard_stats_global');
        Cache::forget(self::DASHBOARD_CACHE_PREFIX . "_{$version}_global");
        Cache::forget(self::DASHBOARD_CACHE_PREFIX . "_{$version}_portal");

        $hasOpdId = $opdId !== null && $opdId > 0;
        $hasSubOpdId = $subOpdId !== null && $subOpdId > 0;

        if ($hasSubOpdId) {
            Cache::forget("sipat_dashboard_stats_kpb_{$subOpdId}");
            Cache::forget(self::DASHBOARD_CACHE_PREFIX . "_{$version}_kpb_{$subOpdId}");

            // Jika hanya subunit diberikan, tentukan OPD induk yang sah dari sub_opds.
            if (!$hasOpdId) {
                $parentOpdId = 0;
                if (Schema::hasTable('sub_opds')) {
                    $resolvedParent = DB::table('sub_opds')
                        ->where('id', $subOpdId)
                        ->value('opd_id');
                    $parentOpdId = (int) ($resolvedParent ?? 0);
                }

                if ($parentOpdId > 0) {
                    Cache::forget("sipat_dashboard_stats_opd_{$parentOpdId}");
                    Cache::forget(self::DASHBOARD_CACHE_PREFIX . "_{$version}_opd_{$parentOpdId}");
                } else {
                    // Subunit tidak dikenal / induk tak dapat ditentukan: gunakan invalidasi versi.
                    $mustBumpVersion = true;
                }
            }
        }

        if ($hasOpdId) {
            Cache::forget("sipat_dashboard_stats_opd_{$opdId}");
            Cache::forget(self::DASHBOARD_CACHE_PREFIX . "_{$version}_opd_{$opdId}");

            if (!$hasSubOpdId && Schema::hasTable('sub_opds')) {
                $childSubOpdIds = DB::table('sub_opds')
                    ->where('opd_id', $opdId)
                    ->pluck('id');
                foreach ($childSubOpdIds as $childId) {
                    $childId = (int) $childId;
                    Cache::forget("sipat_dashboard_stats_kpb_{$childId}");
                    Cache::forget(self::DASHBOARD_CACHE_PREFIX . "_{$version}_kpb_{$childId}");
                }
            }
        }

        // Jika tidak ada unit spesifik atau induk subunit tak dapat ditentukan, naikkan versi epoch.
        if ((!$hasOpdId && !$hasSubOpdId) || $mustBumpVersion) {
            Cache::forever(self::DASHBOARD_CACHE_VERSION_KEY, $version + 1);
        }
    }

    /**
     * Mengambil statistik agregat kabupaten untuk portal publik tanpa recentLogs.
     */
    public function getPortalDashboardStats(): array
    {
        $scope = $this->resolveDashboardScope(null, forPortal: true);
        $cacheKey = $this->getDashboardCacheKeyForScope($scope);

        return Cache::remember($cacheKey, 600, function () use ($scope) {
            return $this->computeDashboardStats(null, $scope);
        });
    }

    /**
     * Mengambil statistik dashboard terisolasi sesuai peran & unit sebelum membaca cache.
     */
    public function getDashboardStats(?User $user = null): array
    {
        $user = $user ?? auth()->user();
        $scope = $this->resolveDashboardScope($user);

        // Fail-closed SEBELUM menyentuh cache: unit kosong/role tidak sah tidak pernah menerima data global.
        if ($scope['type'] === 'denied') {
            return $this->emptyDashboardStats();
        }

        $cacheKey = $this->getDashboardCacheKeyForScope($scope);

        return Cache::remember($cacheKey, 600, function () use ($user, $scope) {
            return $this->computeDashboardStats($user, $scope);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyDashboardStats(): array
    {
        return [
            'totalAset'               => 0,
            'totalTanahTercatat'      => 0,
            'totalTanahTakTercatat'   => 0,
            'totalLuas'               => 0,
            'asetBersertifikat'       => 0,
            'asetKendala'             => 0,
            'asetProses'              => 0,
            'asetBelumDiurus'         => 0,
            'asetTargetCount'         => 0,
            'totalBelumBersertifikat' => 0,
            'pctBersertifikat'        => 0,
            'pctProses'               => 0,
            'pctKendala'              => 0,
            'pctBelumDiurus'          => 0,
            'pctBelumBersertifikat'   => 0,
            'opdStats'                => [],
            'opdTableStats'           => [],
            'opdChartLabels'          => [],
            'opdChartData'            => [],
            'opdChartBreakdown'       => [],
            'opdLainnyaCount'         => 0,
            'opdLainnyaPct'           => 0,
            'kecamatanStats'          => [],
            'kecChartLabels'          => [],
            'kecChartData'            => [],
            'kecChartBreakdown'       => [],
            'kecLainnyaCount'         => 0,
            'kecLainnyaPct'           => 0,
            'statusCounts'            => ['Belum Diurus' => 0],
            'statusBreakdowns'        => [
                'bersertifikat' => [],
                'proses'        => [],
                'kendala'       => [],
                'belum_diurus'  => [],
            ],
            'recentLogs'              => [],
            'chartSelesai'            => array_fill(0, 12, 0),
            'chartProses'             => array_fill(0, 12, 0),
            'chartBelum'              => array_fill(0, 12, 0),
            'chartYear'               => (int) date('Y'),
        ];
    }

    /**
     * @param  array{type: string, opd_id: ?int, sub_opd_id: ?int}  $scope
     */
    private function getAsetQueryForScope(array $scope)
    {
        return match ($scope['type']) {
            'opd' => AsetTanah::withoutGlobalScopes()->where('opd_id', $scope['opd_id']),
            'kpb' => AsetTanah::withoutGlobalScopes()->where('sub_opd_id', $scope['sub_opd_id']),
            'global', 'portal' => AsetTanah::withoutGlobalScopes(),
            default => AsetTanah::withoutGlobalScopes()->whereRaw('1 = 0'),
        };
    }

    /**
     * @param  array{type: string, opd_id: ?int, sub_opd_id: ?int}|null  $scope
     */
    private function computeDashboardStats(?User $user = null, ?array $scope = null): array
    {
        $scope = $scope ?? $this->resolveDashboardScope($user);
        if ($scope['type'] === 'denied') {
            return $this->emptyDashboardStats();
        }

        $totalAset = $this->getAsetQueryForScope($scope)->count();
        $totalTanahTercatat = $this->getAsetQueryForScope($scope)->where(function($q) {
            $q->where('status_pencatatan', 'TERCATAT_KIB_A')
              ->orWhereNull('status_pencatatan')
              ->orWhere('status_pencatatan', '!=', 'USULAN_BELUM_TERCATAT');
        })->count();
        $totalTanahTakTercatat = $this->getAsetQueryForScope($scope)->where('status_pencatatan', 'USULAN_BELUM_TERCATAT')->count();
        $totalLuas = $this->getAsetQueryForScope($scope)->sum('luas');
        $statusMaster = StatusProses::orderBy('urutan', 'asc')->get();

        $statusMap = [];
        $statusCategoryMap = [];
        foreach ($statusMaster as $sm) {
            $statusMap[$sm->id_status] = trim($sm->nama_status);
            $statusCategoryMap[$sm->id_status] = trim($sm->kategori);
        }

        // Fetch latest process per asset with Eager Loading concepts / raw optimized
        $latestRows = DB::select("
            SELECT p1.id_aset, p1.id_status, sp.nama_status, sp.kategori
            FROM proses_aset p1
            JOIN (
                SELECT id_aset, MAX(id_proses) AS max_id
                FROM proses_aset
                GROUP BY id_aset
            ) p2 ON p1.id_aset = p2.id_aset AND p1.id_proses = p2.max_id
            LEFT JOIN status_proses sp ON sp.id_status = p1.id_status
        ");

        $latestMap = [];
        foreach ($latestRows as $row) {
            $latestMap[$row->id_aset] = [
                'id_status'   => (int) $row->id_status,
                'nama_status' => trim((string) $row->nama_status),
                'kategori'    => trim((string) $row->kategori),
            ];
        }

        $asetRows = $this->getAsetQueryForScope($scope)->with(['opdSipat', 'wilayahKecamatan'])->select('id_aset', 'opd', 'opd_id', 'kecamatan_id', 'luas', 'alamat')->get();
        $asetBersertifikat = 0;
        $asetKendala       = 0;
        $asetProses        = 0;
        $asetBelumDiurus   = 0;

        $statusBreakdowns = [
            'bersertifikat' => [],
            'proses'        => [],
            'kendala'       => [],
            'belum_diurus'  => [],
        ];

        $statusCounts = [];
        foreach ($statusMaster as $status) {
            $name = trim($status->nama_status);
            if ($name !== '') {
                $statusCounts[$name] = 0;
            }
        }
        if (!array_key_exists('Belum Diurus', $statusCounts)) {
            $statusCounts['Belum Diurus'] = 0;
        }

        $opdStats = [];
        $opdFullStats = [];
        $kecamatanStats = [];

        foreach ($asetRows as $aset) {
            $idAset = $aset->id_aset;
            $latest = $latestMap[$idAset] ?? null;

            $statusName = $latest['nama_status'] ?? '';
            $statusId   = $latest['id_status'] ?? 0;
            if ($statusName === '') {
                $statusName = 'Belum Diurus';
            }

            if (!array_key_exists($statusName, $statusCounts)) {
                $statusCounts[$statusName] = 0;
            }
            $statusCounts[$statusName]++;

            $explicitCategory = $statusCategoryMap[$statusId] ?? ($latest['kategori'] ?? null);
            $categories = $this->getStatusCategories($explicitCategory, $statusName);
            
            foreach ($categories as $cat) {
                if (!isset($statusBreakdowns[$cat])) {
                    $statusBreakdowns[$cat] = [];
                }
                $statusBreakdowns[$cat][$statusName] = ($statusBreakdowns[$cat][$statusName] ?? 0) + 1;
            }

            if (in_array('kendala', $categories, true)) {
                $asetKendala++;
            }
            if (in_array('bersertifikat', $categories, true)) {
                $asetBersertifikat++;
            }
            if (in_array('belum_diurus', $categories, true)) {
                $asetBelumDiurus++;
            }
            if (in_array('proses', $categories, true)) {
                $asetProses++;
            }

            $opdLabel = $aset->opdSipat->nama ?? trim((string) $aset->opd);
            $opdKey   = $opdLabel !== '' ? $opdLabel : 'Tidak Diketahui';
            $opdId    = $aset->opd_id ?? ($aset->opdSipat->id ?? null);

            if (!isset($opdFullStats[$opdKey])) {
                $opdFullStats[$opdKey] = [
                    'opd_id'         => $opdId,
                    'nama'           => $opdKey,
                    'total'          => 0,
                    'luas'           => 0.0,
                    'bersertifikat'  => 0,
                    'proses'         => 0,
                    'belum_diproses' => 0,
                    'kendala'        => 0,
                ];
            }
            $opdFullStats[$opdKey]['total']++;
            $opdFullStats[$opdKey]['luas'] += (float) ($aset->luas ?? 0);
            if (!$opdFullStats[$opdKey]['opd_id'] && $opdId) {
                $opdFullStats[$opdKey]['opd_id'] = $opdId;
            }

            if (in_array('bersertifikat', $categories, true)) {
                $opdFullStats[$opdKey]['bersertifikat']++;
            } elseif (in_array('proses', $categories, true)) {
                $opdFullStats[$opdKey]['proses']++;
            } elseif (in_array('kendala', $categories, true)) {
                $opdFullStats[$opdKey]['kendala']++;
                $opdFullStats[$opdKey]['belum_diproses']++;
            } else {
                $opdFullStats[$opdKey]['belum_diproses']++;
            }

            // Grouping by Kecamatan
            $kecLabel = $aset->wilayahKecamatan->nama ?? 'Luar Wilayah / Lainnya';
            $kecId = $aset->kecamatan_id ?? 0;
            if (!isset($kecamatanStats[$kecLabel])) {
                $kecamatanStats[$kecLabel] = [
                    'id'            => $kecId,
                    'nama'          => $kecLabel,
                    'total'         => 0,
                    'luas'          => 0,
                    'bersertifikat' => 0,
                    'proses'        => 0,
                    'kendala'       => 0,
                    'belum_diurus'  => 0,
                ];
            }
            $kecamatanStats[$kecLabel]['total']++;
            $kecamatanStats[$kecLabel]['luas'] += (float) ($aset->luas ?? 0);
            if (in_array('bersertifikat', $categories, true)) {
                $kecamatanStats[$kecLabel]['bersertifikat']++;
            }
            if (in_array('proses', $categories, true)) {
                $kecamatanStats[$kecLabel]['proses']++;
            }
            if (in_array('kendala', $categories, true)) {
                $kecamatanStats[$kecLabel]['kendala']++;
            }
            if (in_array('belum_diurus', $categories, true)) {
                $kecamatanStats[$kecLabel]['belum_diurus']++;
            }
        }

        uasort($opdFullStats, fn($a, $b) => $b['total'] <=> $a['total']);

        foreach ($opdFullStats as &$opdItem) {
            $t = $opdItem['total'];
            $opdItem['persen_bersertifikat'] = $t > 0 ? round(($opdItem['bersertifikat'] / $t) * 100, 1) : 0;
            $opdItem['pct_of_total']         = $totalAset > 0 ? round(($t / $totalAset) * 100, 1) : 0;
            $opdItem['pct_bersertifikat']    = $t > 0 ? round(($opdItem['bersertifikat'] / $t) * 100, 1) : 0;
            $opdItem['pct_proses']           = $t > 0 ? round(($opdItem['proses'] / $t) * 100, 1) : 0;
            $opdItem['pct_belum_diproses']   = $t > 0 ? round(($opdItem['belum_diproses'] / $t) * 100, 1) : 0;
        }
        unset($opdItem);

        $topOpdStats = array_slice($opdFullStats, 0, 5, true);
        $top5Sum = array_sum(array_column($topOpdStats, 'total'));
        $opdLainnyaCount = max(0, $totalAset - $top5Sum);
        $opdLainnyaPct   = $totalAset > 0 ? round(($opdLainnyaCount / $totalAset) * 100, 1) : 0;

        $opdChartLabels    = [];
        $opdChartData      = [];
        $opdChartBreakdown = [];

        foreach ($topOpdStats as $opdItem) {
            $opdChartLabels[]    = $opdItem['nama'];
            $opdChartData[]      = $opdItem['total'];
            $opdChartBreakdown[] = $opdItem;
        }

        if ($opdLainnyaCount > 0) {
            $opdChartLabels[]    = 'OPD Lainnya';
            $opdChartData[]      = $opdLainnyaCount;
            $opdChartBreakdown[] = [
                'nama'           => 'OPD Lainnya',
                'total'          => $opdLainnyaCount,
                'bersertifikat'  => max(0, $asetBersertifikat - array_sum(array_column($topOpdStats, 'bersertifikat'))),
                'proses'         => max(0, $asetProses - array_sum(array_column($topOpdStats, 'proses'))),
                'belum_diproses' => max(0, $asetBelumDiurus - array_sum(array_column($topOpdStats, 'belum_diproses'))),
                'pct_of_total'   => $opdLainnyaPct,
            ];
        }

        uasort($kecamatanStats, fn($a, $b) => $b['total'] <=> $a['total']);
        foreach ($kecamatanStats as &$ks) {
            $ks['persen_bersertifikat'] = $ks['total'] > 0 ? round(($ks['bersertifikat'] / $ks['total']) * 100, 1) : 0;
            $ks['pct_of_total']         = $totalAset > 0 ? round(($ks['total'] / $totalAset) * 100, 1) : 0;
        }
        unset($ks);

        $topKecStats = array_slice($kecamatanStats, 0, 5, true);
        $top5KecSum  = array_sum(array_column($topKecStats, 'total'));
        $kecLainnyaCount = max(0, $totalAset - $top5KecSum);
        $kecLainnyaPct   = $totalAset > 0 ? round(($kecLainnyaCount / $totalAset) * 100, 1) : 0;

        $kecChartLabels    = [];
        $kecChartData      = [];
        $kecChartBreakdown = [];

        foreach ($topKecStats as $kItem) {
            $kecChartLabels[]    = $kItem['nama'];
            $kecChartData[]      = $kItem['total'];
            $kecChartBreakdown[] = $kItem;
        }

        if ($kecLainnyaCount > 0) {
            $kecChartLabels[]    = 'Kecamatan Lainnya';
            $kecChartData[]      = $kecLainnyaCount;
            $kecChartBreakdown[] = [
                'nama'           => 'Kecamatan Lainnya',
                'total'          => $kecLainnyaCount,
                'bersertifikat'  => max(0, $asetBersertifikat - array_sum(array_column($topKecStats, 'bersertifikat'))),
                'proses'         => max(0, $asetProses - array_sum(array_column($topKecStats, 'proses'))),
                'belum_diurus'   => max(0, $asetBelumDiurus - array_sum(array_column($topKecStats, 'belum_diurus'))),
                'pct_of_total'   => $kecLainnyaPct,
            ];
        }

        foreach ($statusBreakdowns as $cat => &$items) {
            arsort($items);
        }

        $pctBersertifikat = $totalAset > 0 ? round(($asetBersertifikat / $totalAset) * 100, 1) : 0;
        $pctProses        = $totalAset > 0 ? round(($asetProses / $totalAset) * 100, 1) : 0;
        $pctKendala       = $totalAset > 0 ? round(($asetKendala / $totalAset) * 100, 1) : 0;
        $pctBelumDiurus   = $totalAset > 0 ? round(($asetBelumDiurus / $totalAset) * 100, 1) : 0;

        // Monthly trends
        $year = (int) date('Y');
        $chartSelesai = array_fill(0, 12, 0);
        $chartProses  = array_fill(0, 12, 0);
        $chartBelum   = array_fill(0, 12, 0);

        $allAsetsForChart = $this->getAsetQueryForScope($scope)->select('id_aset', 'created_at')->get();
        $scopedAsetIds = $allAsetsForChart->pluck('id_aset')->toArray();

        $allProsesQuery = DB::table('proses_aset')
            ->select('id_aset', 'id_status', DB::raw('COALESCE(tanggal_proses, tgl_mulai) as tgl_mulai'), 'created_at')
            ->orderBy(DB::raw('COALESCE(tanggal_proses, tgl_mulai)'), 'asc');

        if (!empty($scopedAsetIds)) {
            $allProsesQuery->whereIn('id_aset', $scopedAsetIds);
        } else {
            $allProsesQuery->whereRaw('1 = 0');
        }
        $allProses = $allProsesQuery->get();

        $prosesByAset = [];
        foreach ($allProses as $p) {
            $prosesByAset[$p->id_aset][] = $p;
        }

        for ($m = 1; $m <= 12; $m++) {
            $cutoffDate = sprintf('%04d-%02d-31 23:59:59', $year, $m);
            foreach ($allAsetsForChart as $a) {
                $asetId = $a->id_aset;
                $prosesList = $prosesByAset[$asetId] ?? [];
                
                $currentStatusName = 'Belum Diurus';
                $explicitCat = null;
                
                if (!empty($prosesList)) {
                    $validProses = array_filter($prosesList, function($p) use ($cutoffDate) {
                        return ($p->tgl_mulai && $p->tgl_mulai <= $cutoffDate) || ($p->created_at && $p->created_at <= $cutoffDate);
                    });
                    
                    if (!empty($validProses)) {
                        $latestProsesInMonth = end($validProses);
                        $stId = (int) $latestProsesInMonth->id_status;
                        $currentStatusName = $statusMap[$stId] ?? 'Belum Diurus';
                        $explicitCat = $statusCategoryMap[$stId] ?? null;
                    }
                }
                
                $cats = $this->getStatusCategories($explicitCat, $currentStatusName);
                if (in_array('bersertifikat', $cats, true)) {
                    $chartSelesai[$m - 1]++;
                } elseif (in_array('proses', $cats, true) || in_array('kendala', $cats, true)) {
                    $chartProses[$m - 1]++;
                } else {
                    $chartBelum[$m - 1]++;
                }
            }
        }

        $recentLogs = $scope['type'] === 'portal'
            ? []
            : $this->resolveSafeRecentLogs($scope);

        $targetAsetIds = $this->getAsetQueryForScope($scope)
            ->join('sipat_target_sertifikat', 'sipat_target_sertifikat.aset_tanah_id', '=', 'aset_tanah.id_aset')
            ->pluck('aset_tanah.id_aset')
            ->filter()
            ->toArray();
        $targetBelumSertifikatIds = $this->getAsetQueryForScope($scope)->whereIn('id_aset', $targetAsetIds)
            ->where(function($q) {
                $q->doesntHave('latestProses')
                  ->orWhereHas('latestProses', function($lq) {
                      $lq->whereHas('statusProses', function($sq) {
                          $sq->where('kategori', 'NOT LIKE', '%bersertifikat%')
                            ->where('kategori', 'NOT LIKE', '%kendala%');
                      });
                  });
            })->pluck('id_aset')->toArray();
        $asetTargetCount = count(array_unique($targetBelumSertifikatIds));

        $totalBelumBersertifikat = max(0, $totalAset - $asetBersertifikat - $asetKendala - $asetTargetCount);
        $pctBelumBersertifikat   = $totalAset > 0 ? round(($totalBelumBersertifikat / $totalAset) * 100, 1) : 0;

        return [
            'totalAset'               => $totalAset,
            'totalTanahTercatat'      => $totalTanahTercatat,
            'totalTanahTakTercatat'   => $totalTanahTakTercatat,
            'totalLuas'               => $totalLuas,
            'asetBersertifikat'       => $asetBersertifikat,
            'asetKendala'             => $asetKendala,
            'asetProses'              => $asetProses,
            'asetBelumDiurus'         => $asetBelumDiurus,
            'asetTargetCount'         => $asetTargetCount,
            'totalBelumBersertifikat' => $totalBelumBersertifikat,
            'pctBersertifikat'        => $pctBersertifikat,
            'pctProses'               => $pctProses,
            'pctKendala'              => $pctKendala,
            'pctBelumDiurus'          => $pctBelumDiurus,
            'pctBelumBersertifikat'   => $pctBelumBersertifikat,
            'opdStats'                => $topOpdStats,
            'opdTableStats'           => $opdFullStats,
            'opdChartLabels'          => $opdChartLabels,
            'opdChartData'            => $opdChartData,
            'opdChartBreakdown'       => $opdChartBreakdown,
            'opdLainnyaCount'         => $opdLainnyaCount,
            'opdLainnyaPct'           => $opdLainnyaPct,
            'kecamatanStats'          => $kecamatanStats,
            'kecChartLabels'          => $kecChartLabels,
            'kecChartData'            => $kecChartData,
            'kecChartBreakdown'       => $kecChartBreakdown,
            'kecLainnyaCount'         => $kecLainnyaCount,
            'kecLainnyaPct'           => $kecLainnyaPct,
            'statusCounts'            => $statusCounts,
            'statusBreakdowns'        => $statusBreakdowns,
            'recentLogs'              => $recentLogs,
            'chartSelesai'            => $chartSelesai,
            'chartProses'             => $chartProses,
            'chartBelum'              => $chartBelum,
            'chartYear'               => $year,
        ];
    }

    public function getStatusCategories(?string $explicitCategory, string $statusName): array
    {
        if (!empty($explicitCategory)) {
            $raw = trim($explicitCategory);
            $cats = [];
            if (str_contains($raw, ',')) {
                $cats = array_values(array_filter(array_map('trim', explode(',', $raw))));
            } else {
                $cats = [$raw];
            }

            $normalized = [];
            foreach ($cats as $c) {
                $cLower = strtolower($c);
                if ($cLower === 'permohonan_bpn' || $cLower === 'permohonan') {
                    $normalized[] = 'proses';
                } else {
                    $normalized[] = $cLower;
                }
            }
            if (!empty($normalized)) {
                return array_values(array_unique($normalized));
            }
        }

        $normalized = strtolower(trim($statusName));

        if ($normalized === '' || str_contains($normalized, 'belum') || str_contains($normalized, 'tanpa')) {
            return ['belum_diurus'];
        }

        if (str_contains($normalized, 'kendala')
            || str_contains($normalized, 'sengketa')
            || str_contains($normalized, 'masalah')
            || str_contains($normalized, 'bermasalah')
            || str_contains($normalized, 'batal')
            || str_contains($normalized, 'ditolak')) {
            return ['kendala'];
        }

        if (((str_contains($normalized, 'sertifikat') || str_contains($normalized, 'sertipikat')) && !str_contains($normalized, 'proses'))
            || str_contains($normalized, 'terbit sertifikat')
            || str_contains($normalized, 'terbit sertipikat')
            || $normalized === 'selesai') {
            return ['bersertifikat'];
        }

        return ['proses'];
    }

    /**
     * Mengambil ringkasan aktivitas SIPAT yang aman (tanpa payload mentah, IP, UA, email, atau entity users).
     * Pembatasan tenant OPD/KPB hanya didasarkan pada kepemilikan objek aset_tanah yang terbukti.
     *
     * @param  array{type: string, opd_id: ?int, sub_opd_id: ?int}  $scope
     * @return Collection<int, object>
     */
    private function resolveSafeRecentLogs(array $scope): Collection
    {
        if (!in_array($scope['type'], ['global', 'opd', 'kpb'], true)) {
            return collect();
        }

        $sanitizer = app(ActivityLogService::class);
        $hasDokumen = Schema::hasTable('dokumen_aset');
        $hasPengamanan = Schema::hasTable('pengamanan_fisik');
        $hasProses = Schema::hasTable('proses_aset');
        $hasAset = Schema::hasTable('aset_tanah');

        if (Schema::hasTable('audit_logs') && $hasAset) {
            $allowedEntities = $scope['type'] === 'global'
                ? self::GLOBAL_AUDIT_ENTITIES
                : self::TENANT_SCOPED_AUDIT_ENTITIES;

            $query = DB::table('audit_logs')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
                ->leftJoin('aset_tanah as at_direct', function ($join): void {
                    $join->on('at_direct.id_aset', '=', 'audit_logs.entity_id')
                        ->where('audit_logs.entity', '=', 'aset_tanah');
                });

            $asetNameParts = ['at_direct.nama_aset'];
            $opdIdParts = ['at_direct.opd_id'];
            $subOpdIdParts = ['at_direct.sub_opd_id'];

            if ($hasProses) {
                $query->leftJoin('proses_aset as pa_link', function ($join): void {
                    $join->on('pa_link.id_proses', '=', 'audit_logs.entity_id')
                        ->where('audit_logs.entity', '=', 'proses_aset');
                })->leftJoin('aset_tanah as at_proses', 'at_proses.id_aset', '=', 'pa_link.id_aset');

                $asetNameParts[] = 'at_proses.nama_aset';
                $opdIdParts[] = 'at_proses.opd_id';
                $subOpdIdParts[] = 'at_proses.sub_opd_id';
            }

            if ($hasDokumen) {
                $query->leftJoin('dokumen_aset as da_link', function ($join): void {
                    $join->on('da_link.id_dokumen', '=', 'audit_logs.entity_id')
                        ->where('audit_logs.entity', '=', 'dokumen_aset');
                })->leftJoin('aset_tanah as at_dok', 'at_dok.id_aset', '=', 'da_link.id_aset');

                $asetNameParts[] = 'at_dok.nama_aset';
                $opdIdParts[] = 'at_dok.opd_id';
                $subOpdIdParts[] = 'at_dok.sub_opd_id';
            }

            if ($hasPengamanan) {
                $query->leftJoin('pengamanan_fisik as pf_link', function ($join): void {
                    $join->on('pf_link.id_pengamanan', '=', 'audit_logs.entity_id')
                        ->where('audit_logs.entity', '=', 'pengamanan_fisik');
                })->leftJoin('aset_tanah as at_pf', 'at_pf.id_aset', '=', 'pf_link.id_aset');

                $asetNameParts[] = 'at_pf.nama_aset';
                $opdIdParts[] = 'at_pf.opd_id';
                $subOpdIdParts[] = 'at_pf.sub_opd_id';
            }

            $ownerOpdExpr = 'COALESCE(' . implode(', ', $opdIdParts) . ')';
            $ownerSubOpdExpr = 'COALESCE(' . implode(', ', $subOpdIdParts) . ')';
            $asetNameExpr = 'COALESCE(' . implode(', ', $asetNameParts) . ')';

            $query->whereIn('audit_logs.entity', $allowedEntities);

            if ($scope['type'] === 'opd') {
                $query->whereRaw("{$ownerOpdExpr} = ?", [$scope['opd_id']]);
            } elseif ($scope['type'] === 'kpb') {
                $query->whereRaw("{$ownerSubOpdExpr} = ?", [$scope['sub_opd_id']]);
            }

            $rows = $query->select([
                'audit_logs.id',
                'audit_logs.action',
                'audit_logs.entity',
                'audit_logs.created_at',
                'users.name as user_name',
                DB::raw("{$asetNameExpr} as nama_aset"),
            ])
                ->orderBy('audit_logs.id', 'desc')
                ->limit(5)
                ->get();

            if ($rows->isNotEmpty()) {
                return $rows->map(function (object $row) use ($sanitizer): object {
                    $actionLabel = match (strtolower((string) ($row->action ?? ''))) {
                        'create', 'insert' => 'Penambahan data',
                        'update', 'edit' => 'Pembaruan data',
                        'delete', 'destroy' => 'Penghapusan data',
                        default => 'Aktivitas data',
                    };
                    $entityLabel = match (strtolower((string) ($row->entity ?? ''))) {
                        'aset_tanah' => 'Aset Tanah',
                        'proses_aset' => 'Proses BPN',
                        'dokumen_aset' => 'Dokumen Aset',
                        'pengamanan_fisik' => 'Pengamanan Fisik',
                        'status_proses' => 'Master Status BPN',
                        'opd' => 'Master OPD',
                        default => 'Data SIPAT',
                    };

                    $namaAset = $row->nama_aset !== null && trim((string) $row->nama_aset) !== ''
                        ? $sanitizer->sanitizeInlineText((string) $row->nama_aset)
                        : $entityLabel;

                    return (object) [
                        'id' => (int) $row->id,
                        'action' => (string) ($row->action ?? ''),
                        'entity' => (string) ($row->entity ?? ''),
                        'nama_aset' => $namaAset,
                        'nama_status' => $sanitizer->sanitizeInlineText($actionLabel . ' ' . $entityLabel),
                        'user_name' => ($row->user_name !== null && trim((string) $row->user_name) !== '')
                            ? $sanitizer->sanitizeInlineText((string) $row->user_name)
                            : 'Pelaku tidak diketahui',
                        'created_at' => $row->created_at ? (string) $row->created_at : null,
                    ];
                })->values();
            }
        }

        if (!$hasProses || !$hasAset || !Schema::hasTable('status_proses')) {
            return collect();
        }

        $fallbackQuery = DB::table('proses_aset as p')
            ->join('status_proses as s', 'p.id_status', '=', 's.id_status')
            ->join('aset_tanah as a', 'p.id_aset', '=', 'a.id_aset');

        if ($scope['type'] === 'opd') {
            $fallbackQuery->where('a.opd_id', $scope['opd_id']);
        } elseif ($scope['type'] === 'kpb') {
            $fallbackQuery->where('a.sub_opd_id', $scope['sub_opd_id']);
        }

        return $fallbackQuery->select([
            'p.id_proses as id',
            DB::raw("'update' as action"),
            DB::raw("'proses_aset' as entity"),
            DB::raw('COALESCE(p.tanggal_proses, p.tgl_mulai, p.created_at) as created_at'),
            's.nama_status',
            'a.nama_aset',
        ])
            ->orderBy('p.id_proses', 'desc')
            ->limit(5)
            ->get()
            ->map(function (object $row) use ($sanitizer): object {
                return (object) [
                    'id' => (int) $row->id,
                    'action' => (string) ($row->action ?? 'update'),
                    'entity' => (string) ($row->entity ?? 'proses_aset'),
                    'nama_aset' => $sanitizer->sanitizeInlineText((string) ($row->nama_aset ?? 'Aset Tanah')),
                    'nama_status' => $sanitizer->sanitizeInlineText((string) ($row->nama_status ?? 'Pembaruan data')),
                    'user_name' => 'Pelaku tidak diketahui',
                    'created_at' => $row->created_at ? (string) $row->created_at : null,
                ];
            })->values();
    }

    public function getStatusCategory(string $statusName, ?string $explicitCategory = null): string
    {
        $cats = $this->getStatusCategories($explicitCategory, $statusName);
        return $cats[0] ?? 'proses';
    }
}
