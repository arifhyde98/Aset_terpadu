<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\User;
use App\Services\Elabel\ArchiveNavigation;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Seluruh Arsip'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Form Builder'));
        $this->assertStringNotContainsString('Semua Berkas Dinamis', $html);
        $this->assertStringNotContainsString('Master Kategori &amp; Form', $html);
    }

    public function test_three_navigations_render_two_active_dynamic_types_and_hide_inactive(): void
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

        // Muncul di 3 tampilan navigasi (sidebar, topbar, mobile)
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog '.$typeA->nama));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog '.$typeB->nama));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Box Arsip Unit'));
        $this->assertStringNotContainsString('Box '.$typeA->nama, $html);
        $this->assertStringNotContainsString('Manajemen Box Dinamis', $html);

        // Jenis nonaktif tidak muncul di mana pun
        $this->assertStringNotContainsString('Jenis Nonaktif', $html);
    }

    public function test_active_menu_state_highlights_exact_current_route_and_query(): void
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

        // 1. Belum Digitalisasi vs Katalog Dinamis
        config(['archives.enabled' => true, 'archives.pilot_unit_ids' => [$unit->id]]);
        $missingRes = $this->actingAs($superadmin)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing']));
        $missingRes->assertOk();
        $missingGroups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $this->assertTrue($missingGroups['digital']['active']);
        $this->assertFalse($missingGroups['catalog']['active']);

        // 2. Katalog Arsip Bidang dengan type_id aktif
        $dynRes = $this->actingAs($superadmin)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->get(route('elabel.dynamic.catalog.index', ['type_id' => $typeA->id]));
        $dynRes->assertOk();
        $dynGroups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $this->assertTrue($dynGroups['catalog']['active']);

        $activeCatalogLinks = array_values(array_filter(
            $dynGroups['catalog']['links'],
            static fn (array $link): bool => $link['active'] === true
        ));
        $this->assertCount(1, $activeCatalogLinks);
        $this->assertSame('Katalog Surat Tugas', $activeCatalogLinks[0]['label']);

        // 3. Layanan Arsip Bidang dengan filter query spesifik
        $loanRes = $this->actingAs($superadmin)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->get(route('elabel.dynamic.services.index', [
                'jenis_layanan' => 'pinjam_fisik',
                'status' => 'approved',
            ]));
        $loanRes->assertOk();
        $loanGroups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $this->assertTrue($loanGroups['services']['active']);
        $activeServiceLinks = array_values(array_filter(
            $loanGroups['services']['links'],
            static fn (array $link): bool => $link['active'] === true
        ));
        $this->assertCount(1, $activeServiceLinks);
        $this->assertSame('Sedang Dipinjam', $activeServiceLinks[0]['label']);
    }

    public function test_category_loading_failure_logs_warning_and_falls_back_to_static_permitted_menus(): void
    {
        Log::spy();

        $failingQuery = Mockery::mock(ArchiveTypeQuery::class);
        $failingQuery->shouldReceive('activeForNavigation')
            ->once()
            ->andThrow(new \RuntimeException('Simulasi kegagalan query kategori'));

        $this->app->instance(ArchiveTypeQuery::class, $failingQuery);

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $response = $this->actingAs($admin)->get(route('elabel.dashboard'));
        $response->assertOk();

        // Menu statis yang diizinkan tetap tampil di ketiga navigasi
        $html = $response->getContent();
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog BPKB'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Katalog Sertifikat'));
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'Surat Penyerahan'));

        // Kegagalan tidak pernah memberi izin tambahan ke Admin
        $this->assertStringNotContainsString('Master Kategori &amp; Form', $html);

        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_navigation_builder_memoizes_per_request(): void
    {
        config(['archives.enabled' => true]);
        $queryMock = Mockery::mock(ArchiveTypeQuery::class);
        $queryMock->shouldReceive('activeForNavigation')
            ->once()
            ->andReturn(collect());

        $navigation = new ArchiveNavigation($queryMock, app(ArchiveFeatureFlag::class));
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        $request = Request::create('/elabel/dashboard', 'GET');
        $request->setUserResolver(static fn (): User => $superadmin);

        $first = $navigation->groups($request, []);
        $second = $navigation->groups($request, []);

        $this->assertSame($first, $second);
        $this->assertArrayHasKey('catalog', $first);
    }

    public function test_services_navigation_highlights_exactly_one_menu_per_filter_including_history(): void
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
            ['query' => [], 'expected' => 'Permintaan Dokumen'],
            ['query' => ['jenis_layanan' => 'pinjam_fisik'], 'expected' => 'Peminjaman Fisik'],
            ['query' => ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved'], 'expected' => 'Sedang Dipinjam'],
            ['query' => ['status' => 'returned'], 'expected' => 'Riwayat Layanan'],
        ];

        foreach ($cases as $case) {
            $res = $this->actingAs($superadmin)
                ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
                ->get(route('elabel.dynamic.services.index', $case['query']));
            $res->assertOk()->assertSee($case['expected']);

            $groups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
            $activeLinks = array_values(array_filter(
                $groups['services']['links'],
                static fn (array $link): bool => $link['active'] === true
            ));

            $this->assertCount(1, $activeLinks, 'Expected exactly 1 active service link for '.json_encode($case['query']));
            $this->assertSame($case['expected'], $activeLinks[0]['label']);
        }
    }
}
