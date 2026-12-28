<?php

namespace App\Services\Elabel;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use Illuminate\Http\Request;

/**
 * Pembangun navigasi lokal bergaya tab (GET murni tanpa JavaScript) untuk halaman saudara Arsip Bidang.
 * Mematuhi sakelar fitur, kesiapan skema, hak akses peran, dan selalu menandai paling banyak satu tautan aktif.
 */
class ArchiveLocalNavigation
{
    public function __construct(
        private ArchiveFeatureFlag $features,
        private ArchiveSchemaReadiness $schema
    ) {}

    /**
     * Susun konfigurasi navigasi lokal untuk kelompok halaman tertentu.
     *
     * @param  array<string, mixed>  $context
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    public function forSection(string $section, Request $request, ?int $unitId = null, array $context = []): array
    {
        $user = $request->user();
        if (! $user || ! $this->features->isEnabled()) {
            return ['label' => '', 'tabs' => []];
        }

        return match ($section) {
            'catalog' => $this->catalogTabs($request, $unitId),
            'dossiers' => $this->dossierTabs($request, $unitId),
            'registration' => $this->registrationTabs($request, $unitId, $context),
            'storage' => $this->storageTabs($request, $unitId),
            'services' => $this->servicesTabs($request),
            'reports' => $this->reportsTabs($request, $unitId),
            'retention' => $this->retentionTabs($request, $unitId),
            'settings' => $this->settingsTabs($request, $user, $unitId),
            default => ['label' => '', 'tabs' => []],
        };
    }

    /**
     * Navigasi lokal Katalog Arsip & Arsip Keluar.
     *
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function catalogTabs(Request $request, ?int $unitId): array
    {
        $isCatalog = $request->routeIs('elabel.dynamic.catalog.*');
        $isMissing = $isCatalog && $request->query('digital') === 'missing';
        $isCategories = $request->routeIs('elabel.dynamic.categories.*');
        $isExits = $request->routeIs('elabel.dynamic.exits.*');
        $isExitsOpen = $isExits && $request->query('state') === 'open';

        $typeFilter = $request->filled('type_id') ? ['type_id' => $request->integer('type_id')] : [];

        $tabs = [
            $this->tab(
                'Seluruh Arsip',
                'bi-collection',
                route('elabel.dynamic.catalog.index', $typeFilter),
                $isCatalog && ! $isMissing
            ),
            $this->tab(
                'Belum Digitalisasi',
                'bi-file-earmark-excel',
                route('elabel.dynamic.catalog.index', array_merge($typeFilter, ['digital' => 'missing'])),
                $isMissing
            ),
            $this->tab(
                'Jenis Arsip',
                'bi-tags',
                route('elabel.dynamic.categories.index'),
                $isCategories
            ),
            $this->tab(
                'Arsip Keluar',
                'bi-arrow-counterclockwise',
                route('elabel.dynamic.exits.index', ['state' => 'open']),
                $isExitsOpen
            ),
            $this->tab(
                'Riwayat Pengeluaran',
                'bi-box-arrow-up-right',
                route('elabel.dynamic.exits.index'),
                $isExits && ! $isExitsOpen
            ),
        ];

        if ($this->features->isDossierUnitEnabled($unitId) && $this->schema->isDossierReady()) {
            $tabs[] = $this->tab(
                'Berkas Kegiatan',
                'bi-folder2-open',
                route('elabel.dynamic.dossiers.index'),
                false
            );
        }

        return [
            'label' => 'Navigasi Katalog Arsip',
            'tabs' => $tabs,
        ];
    }

    /**
     * Navigasi lokal Berkas Kegiatan dan Templat Berkas Kegiatan.
     *
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function dossierTabs(Request $request, ?int $unitId): array
    {
        $tabs = [
            $this->tab(
                'Daftar Dokumen',
                'bi-file-earmark-text',
                route('elabel.dynamic.catalog.index'),
                false
            ),
        ];

        if ($this->features->isDossierUnitEnabled($unitId) && $this->schema->isDossierReady()) {
            $tabs[] = $this->tab(
                'Berkas Kegiatan',
                'bi-folder2-open',
                route('elabel.dynamic.dossiers.index'),
                $request->routeIs('elabel.dynamic.dossiers.*')
            );

            if ($this->features->isDossierTemplateUnitEnabled($unitId) && $this->schema->isDossierTemplateReady()) {
                $tabs[] = $this->tab(
                    'Templat Berkas Kegiatan',
                    'bi-collection',
                    route('elabel.dynamic.dossier-templates.index'),
                    $request->routeIs('elabel.dynamic.dossier-templates.*')
                );
            }
        }

        return [
            'label' => 'Navigasi Berkas Kegiatan',
            'tabs' => $tabs,
        ];
    }

    /**
     * Navigasi lokal Registrasi, Impor Massal, dan Upload Massal.
     *
     * @param  array<string, mixed>  $context
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function registrationTabs(Request $request, ?int $unitId, array $context): array
    {
        $batch = $context['batch'] ?? null;
        $batchKind = $batch instanceof ArchiveBatch ? $batch->kind : null;

        $isRegister = $request->routeIs('elabel.dynamic.register.*');
        $isImports = $request->routeIs('elabel.dynamic.imports.*')
            || ($request->routeIs('elabel.dynamic.batches.*') && $batchKind === ArchiveBatch::KIND_IMPORT_ITEMS);
        $isUploads = $request->routeIs('elabel.dynamic.uploads.*')
            || ($request->routeIs('elabel.dynamic.batches.*') && $batchKind === ArchiveBatch::KIND_UPLOAD_FILES);

        $tabs = [
            $this->tab(
                'Tambah Arsip',
                'bi-file-earmark-plus',
                route('elabel.dynamic.register.create'),
                $isRegister
            ),
        ];

        if ($this->features->isBatchUnitEnabled($unitId) && $this->schema->isBatchReady()) {
            $tabs[] = $this->tab(
                'Import Massal',
                'bi-file-earmark-arrow-up',
                route('elabel.dynamic.imports.index'),
                $isImports
            );
            $tabs[] = $this->tab(
                'Upload Massal',
                'bi-cloud-arrow-up',
                route('elabel.dynamic.uploads.index'),
                $isUploads
            );
        }

        return [
            'label' => 'Navigasi Registrasi dan Impor',
            'tabs' => $tabs,
        ];
    }

    /**
     * Navigasi lokal Penyimpanan Fisik (Box, Ruangan, Rak, Map, Cetak Label).
     * Pemindahan dan Stock Opname tetap terpisah sesuai rencana V3.
     *
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function storageTabs(Request $request, ?int $unitId): array
    {
        $tabs = [
            $this->tab(
                'Daftar Box',
                'bi-box-seam',
                route('elabel.dynamic.unit-boxes.index'),
                $request->routeIs('elabel.dynamic.unit-boxes.*')
            ),
            $this->tab(
                'Ruangan',
                'bi-door-open',
                route('elabel.dynamic.rooms.index'),
                $request->routeIs('elabel.dynamic.rooms.*')
            ),
            $this->tab(
                'Rak',
                'bi-bookshelf',
                route('elabel.dynamic.racks.index'),
                $request->routeIs('elabel.dynamic.racks.*')
            ),
            $this->tab(
                'Map',
                'bi-folder',
                route('elabel.dynamic.folders.index'),
                $request->routeIs('elabel.dynamic.folders.*')
            ),
            $this->tab(
                'Cetak Label',
                'bi-upc',
                route('elabel.dynamic.labels.index'),
                $request->routeIs('elabel.dynamic.labels.*')
            ),
        ];

        if ($this->features->isInventoryUnitEnabled($unitId) && $this->schema->isInventoryReady() && $request->routeIs('elabel.dynamic.unit-boxes.*')) {
            $tabs[] = $this->tab(
                'Cek Fisik Arsip',
                'bi-clipboard2-check',
                route('elabel.dynamic.inventories.index'),
                false
            );
        }

        return [
            'label' => 'Navigasi Penyimpanan Fisik',
            'tabs' => $tabs,
        ];
    }

    /**
     * Navigasi lokal Layanan & Peminjaman.
     *
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function servicesTabs(Request $request): array
    {
        $isServices = $request->routeIs('elabel.dynamic.services.index');
        $isReturns = $request->routeIs('elabel.dynamic.returns.*');

        $jenis = (string) $request->query('jenis_layanan', '');
        $status = (string) $request->query('status', '');
        $isOverdue = $isServices && $request->boolean('overdue');

        $isReturned = $isServices && $status === 'returned' && ! $isOverdue;
        $isActivePhysical = $isServices && ! $isReturned && ($isOverdue || ($jenis === 'pinjam_fisik' && $status === 'approved'));
        $isPhysical = $isServices && ! $isReturned && ! $isActivePhysical && $jenis === 'pinjam_fisik';
        $isAll = $isServices && ! $isReturned && ! $isActivePhysical && ! $isPhysical;

        $dateFilters = array_filter([
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
        ], static fn ($v): bool => $v !== null && $v !== '');

        return [
            'label' => 'Navigasi Layanan dan Peminjaman',
            'tabs' => [
                $this->tab(
                    'Semua Permintaan',
                    'bi-inbox',
                    route('elabel.dynamic.services.index', $dateFilters),
                    $isAll
                ),
                $this->tab(
                    'Peminjaman Fisik',
                    'bi-box-arrow-right',
                    route('elabel.dynamic.services.index', array_merge($dateFilters, ['jenis_layanan' => 'pinjam_fisik'])),
                    $isPhysical
                ),
                $this->tab(
                    'Sedang Dipinjam',
                    'bi-hourglass-split',
                    route('elabel.dynamic.services.index', array_merge($dateFilters, ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved'])),
                    $isActivePhysical
                ),
                $this->tab(
                    'Pengembalian',
                    'bi-box-arrow-in-left',
                    route('elabel.dynamic.returns.index'),
                    $isReturns
                ),
                $this->tab(
                    'Dikembalikan',
                    'bi-clock-history',
                    route('elabel.dynamic.services.index', array_merge($dateFilters, ['status' => 'returned'])),
                    $isReturned
                ),
            ],
        ];
    }

    /**
     * Navigasi lokal Laporan Arsip.
     *
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function reportsTabs(Request $request, ?int $unitId): array
    {
        $tabs = [];

        if ($this->features->isReportsUnitEnabled($unitId) && $this->schema->isOperationalReady()) {
            $tabs[] = $this->tab(
                'Rekapitulasi Arsip',
                'bi-file-earmark-bar-graph',
                route('elabel.dynamic.reports.items'),
                $request->routeIs('elabel.dynamic.reports.items*')
            );
            $tabs[] = $this->tab(
                'Laporan Penyimpanan',
                'bi-boxes',
                route('elabel.dynamic.reports.storage'),
                $request->routeIs('elabel.dynamic.reports.storage*')
            );
            $tabs[] = $this->tab(
                'Laporan Peminjaman',
                'bi-journal-check',
                route('elabel.dynamic.reports.loans'),
                $request->routeIs('elabel.dynamic.reports.loans*')
            );
        }

        $tabs[] = $this->tab(
            'Riwayat Aktivitas',
            'bi-activity',
            route('elabel.dynamic.reports.activity'),
            $request->routeIs('elabel.dynamic.reports.activity')
        );

        if ($this->features->isRetentionUnitEnabled($unitId) && $this->schema->isRetentionReady() && $request->routeIs('elabel.dynamic.reports.items*')) {
            $tabs[] = $this->tab(
                'Tinjauan Retensi',
                'bi-list-check',
                route('elabel.dynamic.retention-reviews.index'),
                false
            );
        }

        return [
            'label' => 'Navigasi Laporan Arsip',
            'tabs' => $tabs,
        ];
    }

    /**
     * Navigasi lokal Retensi JRA (Tinjauan Retensi & Aturan Retensi).
     * Mengikuti sakelar retensi secara mandiri, termasuk saat laporan lanjutan nonaktif.
     *
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function retentionTabs(Request $request, ?int $unitId): array
    {
        if (! ($this->features->isRetentionUnitEnabled($unitId) && $this->schema->isRetentionReady())) {
            return ['label' => 'Navigasi Retensi JRA', 'tabs' => []];
        }

        return [
            'label' => 'Navigasi Retensi JRA',
            'tabs' => [
                $this->tab(
                    'Tinjauan Retensi',
                    'bi-list-check',
                    route('elabel.dynamic.retention-reviews.index'),
                    $request->routeIs('elabel.dynamic.retention-reviews.*')
                ),
                $this->tab(
                    'Aturan Retensi (JRA)',
                    'bi-calendar-check',
                    route('elabel.dynamic.retention-rules.index'),
                    $request->routeIs('elabel.dynamic.retention-rules.*')
                ),
            ],
        ];
    }

    /**
     * Navigasi lokal Pengaturan Arsip.
     * Tab tata kelola (Unit & Izin Sensitif) hanya tampil untuk Superadmin.
     *
     * @return array{label: string, tabs: array<int, array{label: string, icon: string, url: string, active: bool}>}
     */
    private function settingsTabs(Request $request, User $user, ?int $unitId): array
    {
        $tabs = [
            $this->tab(
                'Kelola Jenis Arsip',
                'bi-sliders2-vertical',
                route('elabel.dynamic.forms.index'),
                $request->routeIs('elabel.dynamic.forms.*')
            ),
            $this->tab(
                'Pengaturan Penyimpanan',
                'bi-hdd-stack',
                route('elabel.dynamic.storage-settings.index'),
                $request->routeIs('elabel.dynamic.storage-settings.*')
            ),
        ];

        if ($this->features->isRetentionUnitEnabled($unitId) && $this->schema->isRetentionReady() && $request->routeIs('elabel.dynamic.forms.*')) {
            $tabs[] = $this->tab(
                'Aturan Retensi (JRA)',
                'bi-calendar-check',
                route('elabel.dynamic.retention-rules.index'),
                false
            );
        }

        if ($user->role === UserRole::SUPERADMIN) {
            $tabs[] = $this->tab(
                'Unit Pengelola Arsip',
                'bi-diagram-3',
                route('elabel.dynamic.units.index'),
                $request->routeIs('elabel.dynamic.units.*')
            );
            $tabs[] = $this->tab(
                'Izin Dokumen Sensitif',
                'bi-shield-lock',
                route('elabel.dynamic.sensitive-grants.index'),
                $request->routeIs('elabel.dynamic.sensitive-grants.*')
            );
        }

        return [
            'label' => 'Navigasi Pengaturan Arsip',
            'tabs' => $tabs,
        ];
    }

    /**
     * @return array{label: string, icon: string, url: string, active: bool}
     */
    private function tab(string $label, string $icon, string $url, bool $active): array
    {
        return compact('label', 'icon', 'url', 'active');
    }
}
