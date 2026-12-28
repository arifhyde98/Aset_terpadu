<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\User;
use App\Services\Elabel\ArchiveNavigation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ArchiveBaselineNavigationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dynamic_archive_baseline_route_contract_has_27_protected_routes(): void
    {
        $dynamicRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn ($route): bool => str_starts_with((string) $route->getName(), 'elabel.dynamic.'))
            ->keyBy(static fn ($route): string => (string) $route->getName());

        $expectedLegacyNames = [
            'elabel.dynamic.types.index',
            'elabel.dynamic.types.create',
            'elabel.dynamic.types.store',
            'elabel.dynamic.types.edit',
            'elabel.dynamic.types.update',
            'elabel.dynamic.types.destroy',
            'elabel.dynamic.boxes.index',
            'elabel.dynamic.boxes.store',
            'elabel.dynamic.boxes.show',
            'elabel.dynamic.boxes.label',
            'elabel.dynamic.boxes.destroy',
            'elabel.dynamic.items.index',
            'elabel.dynamic.items.create',
            'elabel.dynamic.items.store',
            'elabel.dynamic.items.export',
            'elabel.dynamic.items.show',
            'elabel.dynamic.items.edit',
            'elabel.dynamic.items.update',
            'elabel.dynamic.items.destroy',
            'elabel.dynamic.items.view-pdf',
            'elabel.dynamic.items.download-attachment',
            'elabel.dynamic.loans.index',
            'elabel.dynamic.loans.store',
            'elabel.dynamic.loans.approve',
            'elabel.dynamic.loans.reject',
            'elabel.dynamic.loans.returned',
            'elabel.dynamic.loans.destroy',
        ];

        $this->assertCount(27, $expectedLegacyNames);

        foreach ($expectedLegacyNames as $name) {
            $this->assertTrue($dynamicRoutes->has($name), "Rute lama {$name} wajib tetap ada.");
            $route = $dynamicRoutes->get($name);
            $this->assertStringStartsWith('elabel/dynamic/', $route->uri());
            $middlewares = $route->gatherMiddleware();
            $this->assertContains('web', $middlewares);
            $this->assertContains('auth', $middlewares);
            $this->assertContains('role:superadmin,admin', $middlewares);
        }
    }

    public function test_navigation_groups_follow_role_boundaries(): void
    {
        config(['archives.enabled' => true]);
        $navigation = app(ArchiveNavigation::class);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $opd = User::factory()->create(['role' => UserRole::OPD]);
        $kpb = User::factory()->create(['role' => UserRole::KPB]);

        $makeRequest = static function (User $user): Request {
            $request = Request::create('/elabel/dashboard', 'GET');
            $request->setUserResolver(static fn (): User => $user);

            return $request;
        };

        $superGroups = $navigation->groups($makeRequest($superadmin), []);
        $this->assertSame(['catalog', 'storage', 'services', 'reports', 'settings'], array_keys($superGroups));
        $superSettingsLabels = array_column($superGroups['settings']['links'], 'label');
        $this->assertContains('Unit Pengelola Arsip', $superSettingsLabels);
        $this->assertContains('Izin Dokumen Sensitif', $superSettingsLabels);

        $adminGroups = $navigation->groups($makeRequest($admin), []);
        $this->assertSame(['catalog', 'storage', 'services', 'reports', 'settings'], array_keys($adminGroups));
        $adminSettingsLabels = array_column($adminGroups['settings']['links'], 'label');
        $this->assertNotContains('Master Kategori & Form', $adminSettingsLabels);
        $this->assertNotContains('Unit Pengelola Arsip', $adminSettingsLabels);
        $this->assertNotContains('Izin Dokumen Sensitif', $adminSettingsLabels);
        $this->assertNotContains('Unit & Izin Sensitif', $adminSettingsLabels);

        $this->assertSame([], $navigation->groups($makeRequest($opd), []));
        $this->assertSame([], $navigation->groups($makeRequest($kpb), []));
    }

    public function test_dashboard_renders_archive_navigation_in_sidebar_topbar_and_mobile(): void
    {
        config(['archives.enabled' => true]);
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        $type = ArchiveType::create([
            'kode' => 'STG',
            'nama' => 'Surat Tugas',
            'icon' => 'bi-file-earmark-text',
            'is_active' => true,
        ]);

        $response = $this->actingAs($superadmin)->get(route('elabel.dashboard'));
        $response->assertOk();

        // Sidebar, horizontal topbar, dan mobile bottom-nav semuanya merender grup arsip V3 (5 kelompok)
        $response->assertSee('Katalog BPKB');
        $response->assertSee('Katalog Sertifikat');
        $response->assertSee('Surat Penyerahan');
        $response->assertSee('Katalog Arsip');
        $response->assertSee('Kelola Jenis Arsip', false);
        $response->assertSee('Smart Folder Scanner');
        $response->assertSee('Verifikasi OCR BPKB');
        $response->assertDontSee('Katalog '.$type->nama);
        $response->assertDontSee('Master Kategori &amp; Form', false);
    }

    public function test_admin_does_not_see_dynamic_type_settings_in_rendered_navigation(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $response = $this->actingAs($admin)->get(route('elabel.dashboard'));
        $response->assertOk();
        $response->assertSee('Katalog BPKB');
        $response->assertSee('Katalog Sertifikat');
        $response->assertSee('Surat Penyerahan');
        $response->assertDontSee('Master Kategori &amp; Form', false);
    }
}
