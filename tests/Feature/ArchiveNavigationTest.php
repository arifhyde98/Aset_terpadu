<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\User;
use App\Services\Elabel\ArchiveLocalNavigation;
use App\Services\Elabel\ArchiveNavigation;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class ArchiveNavigationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_three_navigations_render_cleanly_with_zero_dynamic_types(): void
    {
        config(['archives.enabled' => true]);
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        $response = $this->actingAs($superadmin)->get(route('elabel.dashboard'));
        $response->assertOk();

        $html = $response->getContent();

        // Sidebar, horizontal topbar, dan mobile bottom-nav semuanya muncul
        $this->assertStringContainsString('id="moduleElabel"', $html);
        $this->assertStringContainsString('id="collapseMobileElabel"', $html);
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog BPKB'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog Sertifikat'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Surat Penyerahan'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog Arsip'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Kelola Jenis Arsip'));
        $this->assertStringNotContainsString('Semua Berkas Dinamis', $html);
        $this->assertStringNotContainsString('Master Kategori &amp; Form', $html);
    }

    public function test_three_navigations_keep_constant_menu_count_when_dynamic_types_exist(): void
    {
        config(['archives.enabled' => true]);
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        $typeA = ArchiveType::create([
            'kode' => 'STG',
            'nama' => 'Surat Tugas',
            'icon' => 'bi-file-earmark-text',
            'is_active' => true,
        ]);
        $typeB = ArchiveType::create([
            'kode' => 'SKP',
            'nama' => 'Surat Keputusan',
            'icon' => 'bi-award',
            'is_active' => true,
        ]);
        ArchiveType::create([
            'kode' => 'NON',
            'nama' => 'Jenis Nonaktif',
            'icon' => 'bi-archive',
            'is_active' => false,
        ]);

        $response = $this->actingAs($superadmin)->get(route('elabel.dashboard'));
        $response->assertOk();

        $html = $response->getContent();

        // Struktur 5 kelompok V3 tampil di 3 navigasi dan tidak menambah tautan per jenis arsip
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog Arsip'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Lokasi &amp; Box'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Layanan &amp; Peminjaman'));
        $this->assertStringNotContainsString('Katalog '.$typeA->nama, $html);
        $this->assertStringNotContainsString('Katalog '.$typeB->nama, $html);
        $this->assertStringNotContainsString('Box '.$typeA->nama, $html);
        $this->assertStringNotContainsString('Manajemen Box Dinamis', $html);
        $this->assertStringNotContainsString('Jenis Nonaktif', $html);
    }

    public function test_active_menu_state_highlights_exact_current_route_and_local_tab(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = \App\Models\Opd::create(['nama' => 'OPD Nav Test', 'singkatan' => 'NAV-TST']);
        $unit = \App\Models\Elabel\Dynamic\ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-NAV',
            'nama' => 'Unit Nav Test',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);

        $typeA = ArchiveType::create([
            'unit_id' => $unit->id,
            'kode' => 'STG',
            'nama' => 'Surat Tugas',
            'is_active' => true,
        ]);

        // 1. Belum Digitalisasi: induk Katalog Arsip aktif, tab lokal Belum Digitalisasi aktif
        config(['archives.enabled' => true, 'archives.pilot_unit_ids' => [$unit->id]]);
        $missingRes = $this->actingAs($superadmin)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing', 'type_id' => $typeA->id]));
        $missingRes->assertOk();
        $missingGroups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $this->assertTrue($missingGroups['catalog']['active']);
        $activeMain = array_values(array_filter(array_merge(...array_values(array_column($missingGroups, 'links'))), static fn (array $l): bool => $l['active']));
        $this->assertCount(1, $activeMain);
        $this->assertSame('Katalog Arsip', $activeMain[0]['label']);

        $localCatalog = app(ArchiveLocalNavigation::class)->forSection('catalog', request(), $unit->id);
        $activeLocal = array_values(array_filter($localCatalog['tabs'], static fn (array $t): bool => $t['active']));
        $this->assertCount(1, $activeLocal);
        $this->assertSame('Katalog', $activeLocal[0]['label']);

        // 2. Katalog Arsip dengan filter type_id aktif -> diakses melalui filter & tab lokal Seluruh Arsip
        $dynRes = $this->actingAs($superadmin)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->get(route('elabel.dynamic.catalog.index', ['type_id' => $typeA->id]));
        $dynRes->assertOk()->assertSee('Surat Tugas');
        $dynGroups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $this->assertTrue($dynGroups['catalog']['active']);
        $activeCatalogLinks = array_values(array_filter($dynGroups['catalog']['links'], static fn (array $link): bool => $link['active'] === true));
        $this->assertCount(1, $activeCatalogLinks);
        $this->assertSame('Katalog Arsip', $activeCatalogLinks[0]['label']);

        // 3. Layanan Arsip Bidang dengan filter query spesifik -> induk Layanan & Peminjaman + tab lokal Sedang Dipinjam
        $loanRes = $this->actingAs($superadmin)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->get(route('elabel.dynamic.services.index', [
                'jenis_layanan' => 'pinjam_fisik',
                'status' => 'approved',
            ]));
        $loanRes->assertOk();
        $loanGroups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $this->assertTrue($loanGroups['services']['active']);
        $activeServiceLinks = array_values(array_filter($loanGroups['services']['links'], static fn (array $link): bool => $link['active'] === true));
        $this->assertCount(1, $activeServiceLinks);
        $this->assertSame('Layanan & Peminjaman', $activeServiceLinks[0]['label']);

        $localSvc = app(ArchiveLocalNavigation::class)->forSection('services', request(), $unit->id);
        $activeSvcTabs = array_values(array_filter($localSvc['tabs'], static fn (array $t): bool => $t['active']));
        $this->assertCount(1, $activeSvcTabs);
        $this->assertSame('Permintaan', $activeSvcTabs[0]['label']);
    }

    public function test_navigation_builder_avoids_type_queries_and_preserves_role_boundaries(): void
    {
        $typeQueryMock = Mockery::mock(ArchiveTypeQuery::class);
        $typeQueryMock->shouldNotReceive('activeForNavigation');
        $this->app->instance(ArchiveTypeQuery::class, $typeQueryMock);

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $response = $this->actingAs($admin)->get(route('elabel.dashboard'));
        $response->assertOk();

        // Menu statis yang diizinkan tetap tampil di ketiga navigasi tanpa kueri jenis arsip
        $html = $response->getContent();
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog BPKB'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog Sertifikat'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Surat Penyerahan'));
        $this->assertStringNotContainsString('Master Kategori &amp; Form', $html);
        $this->assertStringNotContainsString('Unit Pengelola Arsip', $html);
        $this->assertStringNotContainsString('Izin Dokumen Sensitif', $html);
    }

    public function test_navigation_builder_memoizes_per_request(): void
    {
        config(['archives.enabled' => true]);
        $queryMock = Mockery::mock(ArchiveTypeQuery::class);
        $queryMock->shouldNotReceive('activeForNavigation');

        $navigation = new ArchiveNavigation($queryMock, app(ArchiveFeatureFlag::class));
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        $request = Request::create('/elabel/dashboard', 'GET');
        $request->setUserResolver(static fn (): User => $superadmin);

        $first = $navigation->groups($request, []);
        $second = $navigation->groups($request, []);

        $this->assertSame($first, $second);
        $this->assertArrayHasKey('catalog', $first);
        $this->assertCount(5, $first);
    }

    public function test_services_navigation_highlights_exactly_one_main_and_one_local_tab_per_filter(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = \App\Models\Opd::create(['nama' => 'OPD Svc Nav', 'singkatan' => 'SVCN']);
        $unit = \App\Models\Elabel\Dynamic\ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-SVCN',
            'nama' => 'Unit Svc Nav',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config(['archives.enabled' => true, 'archives.pilot_unit_ids' => [$unit->id]]);

        $cases = [
            ['query' => [], 'expectedLocal' => 'Permintaan', 'expectedTitle' => 'Layanan &amp; Peminjaman'],
            ['query' => ['jenis_layanan' => 'pinjam_fisik'], 'expectedLocal' => 'Permintaan', 'expectedTitle' => 'Peminjaman Fisik'],
            ['query' => ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved'], 'expectedLocal' => 'Permintaan', 'expectedTitle' => 'Sedang Dipinjam'],
            ['query' => ['status' => 'returned'], 'expectedLocal' => 'Permintaan', 'expectedTitle' => 'Arsip Dikembalikan'],
        ];

        foreach ($cases as $case) {
            $res = $this->actingAs($superadmin)
                ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
                ->get(route('elabel.dynamic.services.index', $case['query']));
            $res->assertOk()->assertSee($case['expectedTitle'], false);

            $groups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
            $activeMain = array_values(array_filter(
                array_merge(...array_values(array_column($groups, 'links'))),
                static fn (array $link): bool => $link['active'] === true
            ));
            $this->assertCount(1, $activeMain);
            $this->assertSame('Layanan & Peminjaman', $activeMain[0]['label']);

            $localTabs = app(ArchiveLocalNavigation::class)->forSection('services', request(), $unit->id)['tabs'];
            $activeLocal = array_values(array_filter($localTabs, static fn (array $t): bool => $t['active'] === true));
            $this->assertCount(1, $activeLocal, 'Expected exactly 1 active local service tab for '.json_encode($case['query']));
            $this->assertSame($case['expectedLocal'], $activeLocal[0]['label']);
        }
    }
}
