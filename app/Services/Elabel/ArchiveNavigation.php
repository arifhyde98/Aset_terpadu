<?php

namespace App\Services\Elabel;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use Illuminate\Http\Request;

/**
 * Pembangun navigasi terpusat Modul Manajemen Arsip (struktur 5 kelompok UX V3)
 * untuk sidebar Classic, horizontal topbar, dan mobile bottom-nav (satu instance per permintaan).
 *
 * Tidak memuat daftar jenis arsip per tampilan menu sehingga jumlah tautan tetap stabil
 * (maksimum 15 tautan untuk Superadmin dan 13 tautan untuk Admin / Admin Arsip).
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

        $context = $this->resolveContext($request, $user, $unitId);
        $memoKey = spl_object_id($request).':'.$context['user']->id.':'.($context['unit_id'] ?? 'none').':'.(int) $context['feature_enabled'];

        if (isset($this->memoizedGroups[$memoKey])) {
            return $this->memoizedGroups[$memoKey];
        }

        if (! $context['feature_enabled']) {
            return $this->memoizedGroups[$memoKey] = [];
        }

        $candidates = [
            'catalog' => $this->catalogAndRegistrationGroup($request, $context),
            'storage' => $this->storageGroup($request, $context),
            'services' => $this->servicesGroup($request),
            'reports' => $this->reportsAndRetentionGroup($request, $context),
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
     * Resolusi konteks navigasi dari request, pengguna, dan unit aktif.
     *
     * @return array{user: User, unit_id: int|null, is_superadmin: bool, feature_enabled: bool}
     */
    private function resolveContext(Request $request, User $user, ?int $unitId): array
    {
        return [
            'user' => $user,
            'unit_id' => $unitId,
            'is_superadmin' => $user->role === UserRole::SUPERADMIN,
            'feature_enabled' => $this->features->isEnabled(),
        ];
    }

    /**
     * Kelompok 1: Dokumen Arsip (maks. 4 tautan).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function catalogAndRegistrationGroup(Request $request, array $context): array
    {
        $unitId = $context['unit_id'];
        $schema = app(ArchiveSchemaReadiness::class);

        $links = [
            $this->link(
                'Katalog Arsip',
                'bi-collection',
                'dynamic.catalog.index',
                $request->routeIs(
                    'elabel.dynamic.catalog.*',
                    'elabel.dynamic.categories.*',
                    'elabel.dynamic.register.*',
                    'elabel.dynamic.imports.*',
                    'elabel.dynamic.uploads.*',
                    'elabel.dynamic.batches.*'
                )
            ),
            $this->link(
                'Arsip Keluar',
                'bi-box-arrow-up-right',
                'dynamic.exits.index',
                $request->routeIs('elabel.dynamic.exits.*'),
                ['state' => 'open']
            ),
        ];

        if ($this->features->isDossierUnitEnabled($unitId) && $schema->isDossierReady()) {
            $links[] = $this->link(
                'Berkas Kegiatan',
                'bi-folder2-open',
                'dynamic.dossiers.index',
                $request->routeIs('elabel.dynamic.dossiers.*')
            );

            if ($this->features->isDossierTemplateUnitEnabled($unitId) && $schema->isDossierTemplateReady()) {
                $links[] = $this->link(
                    'Templat Berkas Kegiatan',
                    'bi-collection',
                    'dynamic.dossier-templates.index',
                    $request->routeIs('elabel.dynamic.dossier-templates.*')
                );
            }
        }

        return $this->group('Dokumen Arsip', 'bi-folder2-open', $links);
    }

    /**
     * Kelompok 2: Penyimpanan Fisik (maks. 3 tautan).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function storageGroup(Request $request, array $context): array
    {
        $unitId = $context['unit_id'];

        $links = [
            $this->link(
                'Lokasi & Box',
                'bi-box-seam',
                'dynamic.unit-boxes.index',
                $request->routeIs(
                    'elabel.dynamic.unit-boxes.*',
                    'elabel.dynamic.rooms.*',
                    'elabel.dynamic.racks.*',
                    'elabel.dynamic.folders.*',
                    'elabel.dynamic.labels.*'
                )
            ),
            $this->link(
                'Pemindahan Arsip',
                'bi-arrow-left-right',
                'dynamic.movements.index',
                $request->routeIs('elabel.dynamic.movements.*')
            ),
        ];

        if ($this->features->isInventoryUnitEnabled($unitId) && app(ArchiveSchemaReadiness::class)->isInventoryReady()) {
            $links[] = $this->link(
                'Cek Fisik Arsip',
                'bi-clipboard2-check',
                'dynamic.inventories.index',
                $request->routeIs('elabel.dynamic.inventories.*')
            );
        }

        return $this->group('Penyimpanan Fisik', 'bi-box-seam', $links);
    }

    /**
     * Kelompok 3: Layanan Arsip (1 tautan).
     *
     * @return array<string, mixed>
     */
    protected function servicesGroup(Request $request): array
    {
        $links = [
            $this->link(
                'Layanan & Peminjaman',
                'bi-inbox',
                'dynamic.services.index',
                $request->routeIs('elabel.dynamic.services.*', 'elabel.dynamic.returns.*')
            ),
        ];

        return $this->group('Layanan Arsip', 'bi-arrow-left-right', $links);
    }

    /**
     * Kelompok 4: Laporan & Retensi (maks. 3 tautan).
     * Menu Retensi (JRA) mengikuti sakelar retensi secara mandiri, termasuk saat laporan lanjutan mati.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function reportsAndRetentionGroup(Request $request, array $context): array
    {
        $unitId = $context['unit_id'];
        $schema = app(ArchiveSchemaReadiness::class);
        $links = [];

        if ($this->features->isReportsUnitEnabled($unitId) && $schema->isOperationalReady()) {
            $links[] = $this->link(
                'Laporan Arsip',
                'bi-file-earmark-bar-graph',
                'dynamic.reports.items',
                $request->routeIs(
                    'elabel.dynamic.reports.items*',
                    'elabel.dynamic.reports.storage*',
                    'elabel.dynamic.reports.loans*'
                )
            );
        }

        if ($this->features->isRetentionUnitEnabled($unitId) && $schema->isRetentionReady()) {
            $links[] = $this->link(
                'Retensi (JRA)',
                'bi-calendar-check',
                'dynamic.retention-reviews.index',
                $request->routeIs('elabel.dynamic.retention-reviews.*', 'elabel.dynamic.retention-rules.*')
            );
        }

        $links[] = $this->link(
            'Riwayat Aktivitas',
            'bi-activity',
            'dynamic.reports.activity',
            $request->routeIs('elabel.dynamic.reports.activity')
        );

        return $this->group('Laporan & Retensi', 'bi-bar-chart-line', $links);
    }

    /**
     * Kelompok 5: Pengaturan Arsip (4 tautan Superadmin, 2 tautan Admin / Admin Arsip).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function settingsGroup(Request $request, array $context): array
    {
        $links = [
            $this->link(
                'Kelola Jenis Arsip',
                'bi-sliders2-vertical',
                'dynamic.forms.index',
                $request->routeIs('elabel.dynamic.forms.*')
            ),
            $this->link(
                'Pengaturan Penyimpanan',
                'bi-hdd-stack',
                'dynamic.storage-settings.index',
                $request->routeIs('elabel.dynamic.storage-settings.*')
            ),
        ];

        if ($context['is_superadmin']) {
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

        return $this->group('Pengaturan Arsip', 'bi-sliders', $links);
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
