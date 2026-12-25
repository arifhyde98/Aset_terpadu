<?php

namespace App\Services\Elabel;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Pembangun navigasi terpusat Modul Manajemen Arsip untuk sidebar,
 * horizontal topbar, dan mobile bottom-nav (satu instance per permintaan).
 */
class ArchiveNavigation
{
    /**
     * Memoisasi hasil navigasi dalam satu siklus permintaan HTTP.
     *
     * @var array<string, array<string, array<string, mixed>>>
     */
    private array $memoizedGroups = [];

    public function __construct(
        private ArchiveTypeQuery $typeQuery,
        private ArchiveFeatureFlag $features
    ) {}

    /**
     * Susun seluruh kelompok menu Manajemen Arsip sesuai konteks permintaan, unit, dan kemampuan pengguna.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $abilities
     * @return array<string, array<string, mixed>>
     */
    public function groups(Request $request, array $data = [], ?int $unitId = null, array $abilities = []): array
    {
        $user = $request->user();
        if (! $this->canViewArchiveMenu($user)) {
            return [];
        }

        $context = $this->resolveContext($request, $data, $user, $unitId, $abilities);
        $memoKey = spl_object_id($request).':'.$context['user']->id.':'.($context['unit_id'] ?? 'none').':'.($context['type_id'] ?? 0).':'.(int) $context['feature_enabled'];

        if (isset($this->memoizedGroups[$memoKey])) {
            return $this->memoizedGroups[$memoKey];
        }

        $dynamicTypes = $this->loadDynamicTypes($context['user'], $context['unit_id']);

        $candidates = [
            'registration' => $this->registrationGroup($request, $context),
            'catalog' => $this->catalogGroup($request, $context, $dynamicTypes),
            'storage' => $this->storageGroup($request, $context, $dynamicTypes),
            'services' => $this->servicesGroup($request, $context),
            'outgoing' => $this->outgoingGroup($request, $context),
            'digital' => $this->digitalGroup($request, $context),
            'reports' => $this->reportsGroup($request, $context),
            'settings' => $this->settingsGroup($request, $context),
        ];

        $groups = [];
        foreach ($candidates as $key => $group) {
            if ($group !== null && ! empty($group['links'])) {
                $groups[$key] = $group;
            }
        }

        return $this->memoizedGroups[$memoKey] = $groups;
    }

    /**
     * Periksa apakah pengguna berhak melihat menu Manajemen Arsip.
     */
    private function canViewArchiveMenu(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true)) {
            return true;
        }

        return $user->role === UserRole::ADMIN_ARSIP && $this->features->isEnabled();
    }

    /**
     * Resolusi konteks navigasi dari request, view data, unit aktif, dan kemampuan.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $abilities
     * @return array<string, mixed>
     */
    private function resolveContext(Request $request, array $data, User $user, ?int $unitId, array $abilities): array
    {
        $typeId = $request->integer('type_id');
        if (($data['item'] ?? null) instanceof ArchiveItem) {
            $typeId = (int) $data['item']->archive_type_id;
        } elseif (($data['box'] ?? null) instanceof ArchiveBox) {
            $typeId = (int) $data['box']->archive_type_id;
        } elseif (($data['selectedType'] ?? null) instanceof ArchiveType) {
            $typeId = (int) $data['selectedType']->id;
        }

        $isSuperadmin = $user->role === UserRole::SUPERADMIN;

        return [
            'user' => $user,
            'unit_id' => $unitId,
            'type_id' => $typeId > 0 ? $typeId : null,
            'is_superadmin' => $isSuperadmin,
            'can_manage_types' => (bool) ($abilities['manage_types'] ?? $isSuperadmin),
            'can_access_special' => (bool) ($abilities['access_special'] ?? in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true)),
            'feature_enabled' => $this->features->isEnabled(),
            'is_review' => $request->routeIs('elabel.bpkb.index') && $request->query('ocr_status') === 'pending',
            'is_scanner' => $request->routeIs('elabel.bpkb.smart-extractor.*'),
        ];
    }

    /**
     * Muat kategori arsip dinamis dengan fallback aman ke koleksi kosong saat gagal.
     */
    private function loadDynamicTypes(User $user, ?int $unitId): Collection
    {
        try {
            return $this->typeQuery->activeForNavigation($user, $unitId);
        } catch (\Throwable $e) {
            Log::warning('Gagal memuat jenis arsip dinamis pada ArchiveNavigation; fallback ke menu statis.', [
                'user_id' => $user->id,
                'unit_id' => $unitId,
                'error' => $e->getMessage(),
            ]);

            return collect();
        }
    }

    /**
     * Kelompok 1: Registrasi Arsip (Menu 01 Tambah Arsip saat fitur aktif).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function registrationGroup(Request $request, array $context): ?array
    {
        if (! $context['feature_enabled']) {
            return null;
        }

        $links = [
            $this->link('Tambah Arsip', 'bi-file-earmark-plus', 'dynamic.register.create', $request->routeIs('elabel.dynamic.register.*')),
        ];

        $unitId = $context['unit_id'] ?? null;
        if ($this->features->isBatchUnitEnabled($unitId) && app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class)->isBatchReady()) {
            $links[] = $this->link('Import Massal', 'bi-file-earmark-arrow-up', 'dynamic.imports.index', $request->routeIs('elabel.dynamic.imports.*') || $request->routeIs('elabel.dynamic.batches.*'));
            $links[] = $this->link('Upload Massal', 'bi-cloud-arrow-up', 'dynamic.uploads.index', $request->routeIs('elabel.dynamic.uploads.*'));
        }

        return $this->group('Registrasi Arsip', 'bi-plus-square', $links);
    }

    /**
     * Kelompok 2: Katalog Dokumen (3 katalog khusus + Seluruh Arsip + Kategori Dinamis).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function catalogGroup(Request $request, array $context, Collection $dynamicTypes): array
    {
        $links = [];

        if ($context['feature_enabled']) {
            $links[] = $this->link(
                'Seluruh Arsip',
                'bi-collection',
                'dynamic.catalog.index',
                ($request->routeIs('elabel.dynamic.catalog.*') && $request->query('digital') !== 'missing')
                    || $request->routeIs('elabel.dynamic.dossiers.*')
            );
        }

        if ($context['can_access_special']) {
            $links[] = $this->link(
                'Katalog BPKB',
                'bi-journal-check',
                'bpkb.index',
                $request->routeIs('elabel.bpkb.*') && ! $context['is_scanner'] && ! $context['is_review']
            );
            $links[] = $this->link(
                'Katalog Sertifikat',
                'bi-patch-check',
                'sertifikat.index',
                $request->routeIs('elabel.sertifikat.*')
            );
            $links[] = $this->link(
                'Surat Penyerahan',
                'bi-file-earmark-text',
                'surat-penyerahan.index',
                $request->routeIs('elabel.surat-penyerahan.*')
            );
        }

        $isDynamicItems = $request->routeIs('elabel.dynamic.items.*');
        $isUnitCatalog = $request->routeIs('elabel.dynamic.catalog.*');
        $useUnitCatalog = $context['feature_enabled'] && $context['unit_id'] !== null && ! $context['can_access_special'];

        foreach ($dynamicTypes as $type) {
            $selected = $context['type_id'] === (int) $type->id;
            $links[] = $this->link(
                'Katalog '.$type->nama,
                $type->icon ?: 'bi-folder2',
                $useUnitCatalog ? 'dynamic.catalog.index' : 'dynamic.items.index',
                ($useUnitCatalog ? $isUnitCatalog : $isDynamicItems) && $selected,
                ['type_id' => $type->id]
            );
        }

        if ($context['feature_enabled']) {
            $links[] = $this->link(
                'Kategori Dinamis',
                'bi-tags',
                'dynamic.categories.index',
                $request->routeIs('elabel.dynamic.categories.*')
            );
        }

        if ($context['is_superadmin']) {
            $links[] = $this->link(
                'Semua Berkas Dinamis',
                'bi-folder2-open',
                'dynamic.items.index',
                $isDynamicItems && $context['type_id'] === null
            );
        }

        return $this->group('Katalog Dokumen', 'bi-folder2-open', $links);
    }

    /**
     * Kelompok 3: Penyimpanan Fisik (box khusus + struktur ruangan-rak-box-map-label).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function storageGroup(Request $request, array $context, Collection $dynamicTypes): array
    {
        $links = [];

        if ($context['feature_enabled']) {
            $links[] = $this->link('Manajemen Ruangan', 'bi-door-open', 'dynamic.rooms.index', $request->routeIs('elabel.dynamic.rooms.*'));
            $links[] = $this->link('Manajemen Rak', 'bi-bookshelf', 'dynamic.racks.index', $request->routeIs('elabel.dynamic.racks.*'));
            $links[] = $this->link('Box Arsip Unit', 'bi-box-seam', 'dynamic.unit-boxes.index', $request->routeIs('elabel.dynamic.unit-boxes.*', 'elabel.dynamic.inventories.*'));
        }

        if ($context['can_access_special']) {
            $links[] = $this->link('Box BPKB', 'bi-box-seam', 'boxes.index', $request->routeIs('elabel.boxes.*'));
            $links[] = $this->link('Box Sertifikat Tanah', 'bi-box-seam', 'sertifikat-boxes.index', $request->routeIs('elabel.sertifikat-boxes.*'));
            $links[] = $this->link('Box Surat Penyerahan', 'bi-box-seam', 'surat-penyerahan-boxes.index', $request->routeIs('elabel.surat-penyerahan-boxes.*'));
        }

        if ($context['can_access_special']) {
            $isDynamicBoxes = $request->routeIs('elabel.dynamic.boxes.*');
            foreach ($dynamicTypes as $type) {
                $selected = $context['type_id'] === (int) $type->id;
                $links[] = $this->link(
                    'Box '.$type->nama,
                    'bi-box-seam',
                    'dynamic.boxes.index',
                    $isDynamicBoxes && $selected,
                    ['type_id' => $type->id]
                );
            }
        }

        if ($context['is_superadmin']) {
            $links[] = $this->link(
                'Manajemen Box Dinamis',
                'bi-boxes',
                'dynamic.boxes.index',
                $isDynamicBoxes && $context['type_id'] === null
            );
        }

        if ($context['feature_enabled']) {
            $links[] = $this->link('Manajemen Map', 'bi-folder', 'dynamic.folders.index', $request->routeIs('elabel.dynamic.folders.*'));
            $links[] = $this->link('Cetak Label', 'bi-upc', 'dynamic.labels.index', $request->routeIs('elabel.dynamic.labels.*'));
            $links[] = $this->link('Pemindahan Arsip', 'bi-arrow-left-right', 'dynamic.movements.index', $request->routeIs('elabel.dynamic.movements.*'));
        }

        return $this->group('Penyimpanan Fisik', 'bi-box-seam', $links);
    }

    /**
     * Kelompok 4: Layanan Arsip (pinjam & scan BPKB + layanan arsip bidang Menu 15-19).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function servicesGroup(Request $request, array $context): array
    {
        $links = [];

        if ($context['feature_enabled']) {
            $svc = $request->routeIs('elabel.dynamic.services.index');
            $svcPhysical = $request->query('jenis_layanan') === 'pinjam_fisik';
            $svcApproved = $request->query('status') === 'approved';

            $links[] = $this->link('Permintaan Dokumen', 'bi-inbox', 'dynamic.services.index', $svc && ! $svcPhysical && ! $svcApproved);
            $links[] = $this->link('Peminjaman Fisik', 'bi-box-arrow-right', 'dynamic.services.index', $svc && $svcPhysical && ! $svcApproved, ['jenis_layanan' => 'pinjam_fisik']);
            $links[] = $this->link('Sedang Dipinjam', 'bi-hourglass-split', 'dynamic.services.index', $svc && $svcPhysical && $svcApproved, ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']);
            $links[] = $this->link('Pengembalian', 'bi-box-arrow-in-left', 'dynamic.returns.index', $request->routeIs('elabel.dynamic.returns.*'));
            $links[] = $this->link('Riwayat Layanan', 'bi-clock-history', 'dynamic.services.index', false, ['status' => 'returned']);
        }

        if ($context['can_access_special']) {
            $loans = $request->routeIs('elabel.peminjaman.index');
            $physical = $request->query('loan_type') === 'pinjam_fisik';
            $scan = $request->query('loan_type') === 'scan_digital';
            $borrowed = $physical && $request->query('status') === 'Dipinjam';
            $returned = $physical && $request->query('status') === 'Dikembalikan';

            $links[] = $this->link('Request Scan & Pinjam BPKB', 'bi-clock-history', 'peminjaman.index', $loans && ! $physical && ! $scan);
            $links[] = $this->link('Permintaan Scan BPKB', 'bi-file-earmark-pdf', 'peminjaman.index', $loans && $scan, ['loan_type' => 'scan_digital']);
            $links[] = $this->link('Pinjam Fisik BPKB', 'bi-arrow-left-right', 'peminjaman.index', $loans && $physical && ! $borrowed && ! $returned, ['loan_type' => 'pinjam_fisik']);
            $links[] = $this->link('BPKB Dipinjamkan', 'bi-box-arrow-up-right', 'peminjaman.index', $loans && $borrowed, ['loan_type' => 'pinjam_fisik', 'status' => 'Dipinjam']);
            $links[] = $this->link('Riwayat Pengembalian BPKB', 'bi-box-arrow-in-down', 'peminjaman.index', $loans && $returned, ['loan_type' => 'pinjam_fisik', 'status' => 'Dikembalikan']);
        }

        if ($context['is_superadmin']) {
            $links[] = $this->link('Peminjaman Arsip Dinamis', 'bi-arrow-left-right', 'dynamic.loans.index', $request->routeIs('elabel.dynamic.loans.*'));
        }

        return $this->group('Layanan Arsip', 'bi-arrow-left-right', $links);
    }

    /**
     * Kelompok 5: Arsip Keluar (Menu 20-21 + BPKB Keluar).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function outgoingGroup(Request $request, array $context): ?array
    {
        $links = [];

        if ($context['feature_enabled']) {
            $isExits = $request->routeIs('elabel.dynamic.exits.*');
            $isOpen = $request->query('state') === 'open';
            $links[] = $this->link('Dokumen Keluar', 'bi-box-arrow-up-right', 'dynamic.exits.index', $isExits && ! $isOpen);
            $links[] = $this->link('Pemulihan Arsip', 'bi-arrow-counterclockwise', 'dynamic.exits.index', $isExits && $isOpen, ['state' => 'open']);
        }

        if ($context['can_access_special']) {
            $links[] = $this->link('BPKB Keluar', 'bi-archive', 'bpkb-deleted.index', $request->routeIs('elabel.bpkb-deleted.*'));
        }

        if (empty($links)) {
            return null;
        }

        return $this->group('Arsip Keluar', 'bi-box-arrow-up-right', $links);
    }

    /**
     * Kelompok 6: Digitalisasi.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function digitalGroup(Request $request, array $context): ?array
    {
        $links = [];

        if ($context['can_access_special']) {
            $links[] = $this->link('Smart Folder Scanner', 'bi-folder-symlink', 'bpkb.smart-extractor.index', $context['is_scanner']);
            $links[] = $this->link('Verifikasi OCR BPKB', 'bi-file-earmark-check', 'bpkb.index', $context['is_review'], ['ocr_status' => 'pending']);
        }

        if ($context['feature_enabled']) {
            $links[] = $this->link(
                'Belum Digitalisasi',
                'bi-file-earmark-excel',
                'dynamic.catalog.index',
                $request->routeIs('elabel.dynamic.catalog.index') && $request->query('digital') === 'missing',
                ['digital' => 'missing']
            );
        }

        if (empty($links)) {
            return null;
        }

        return $this->group('Digitalisasi', 'bi-upc-scan', $links);
    }

    /**
     * Kelompok 7: Laporan (Menu 28 Riwayat Aktivitas saat fitur aktif; Menu 25-27 masuk A7).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function reportsGroup(Request $request, array $context): ?array
    {
        if (! $context['feature_enabled']) {
            return null;
        }

        $links = [];
        $unitId = $context['unit_id'] ?? null;
        if ($this->features->isReportsUnitEnabled($unitId) && app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class)->isOperationalReady()) {
            $links[] = $this->link('Rekapitulasi Arsip', 'bi-file-earmark-bar-graph', 'dynamic.reports.items', $request->routeIs('elabel.dynamic.reports.items*'));
            $links[] = $this->link('Laporan Penyimpanan', 'bi-boxes', 'dynamic.reports.storage', $request->routeIs('elabel.dynamic.reports.storage*'));
            $links[] = $this->link('Laporan Peminjaman', 'bi-journal-check', 'dynamic.reports.loans', $request->routeIs('elabel.dynamic.reports.loans*'));
        }

        $links[] = $this->link('Riwayat Aktivitas', 'bi-activity', 'dynamic.reports.activity', $request->routeIs('elabel.dynamic.reports.activity'));

        return $this->group('Laporan', 'bi-bar-chart-line', $links);
    }

    /**
     * Kelompok 8: Pengaturan Arsip.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    protected function settingsGroup(Request $request, array $context): ?array
    {
        $links = [];

        if ($context['is_superadmin'] && $context['feature_enabled']) {
            $links[] = $this->link(
                'Unit Pengelola Arsip',
                'bi-diagram-3',
                'dynamic.units.index',
                $request->routeIs('elabel.dynamic.units.*')
            );
            $links[] = $this->link(
                'Izin Dokumen Sensitif',
                'bi-shield-lock',
                'dynamic.sensitive-grants.index',
                $request->routeIs('elabel.dynamic.sensitive-grants.*')
            );
        }

        if ($context['can_manage_types']) {
            $links[] = $this->link('Master Kategori & Form', 'bi-ui-checks', 'dynamic.types.index', $request->routeIs('elabel.dynamic.types.*'));
        }

        if ($context['feature_enabled']) {
            $links[] = $this->link('Form Builder', 'bi-sliders2-vertical', 'dynamic.forms.index', $request->routeIs('elabel.dynamic.forms.*'));
            $links[] = $this->link('Konfigurasi Penyimpanan', 'bi-hdd-stack', 'dynamic.storage-settings.index', $request->routeIs('elabel.dynamic.storage-settings.*'));
        }

        if (empty($links)) {
            return null;
        }

        return $this->group('Pengaturan', 'bi-sliders', $links);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{label: string, icon: string, url: string, active: bool}
     */
    private function link(string $label, string $icon, string $route, bool $active, array $query = []): array
    {
        $url = route('elabel.'.$route, $query);

        return compact('label', 'icon', 'url', 'active');
    }

    /**
     * @param  array<int, array{label: string, icon: string, url: string, active: bool}>  $links
     * @return array{title: string, icon: string, links: array<int, array{label: string, icon: string, url: string, active: bool}>, active: bool}
     */
    private function group(string $title, string $icon, array $links): array
    {
        $active = in_array(true, array_column($links, 'active'), true);

        return compact('title', 'icon', 'links', 'active');
    }
}
