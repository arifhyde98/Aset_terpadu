<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Elabel\ArchiveNavigation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

class ArchiveMenuSeparationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_superadmin_and_admin_see_special_archives_under_sipat_and_erandis_and_not_in_archive_navigation(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $navigation = app(ArchiveNavigation::class);

        foreach ([$superadmin, $admin] as $actor) {
            $req = Request::create('/elabel/dashboard', 'GET');
            $req->setUserResolver(static fn (): User => $actor);
            $groups = $navigation->groups($req, []);

            $allArchiveLabels = collect($groups)
                ->flatMap(static fn (array $g): array => array_column($g['links'], 'label'))
                ->all();

            foreach ([
                'Katalog BPKB',
                'Katalog Sertifikat',
                'Surat Penyerahan',
                'Box BPKB',
                'Box Sertifikat Tanah',
                'Box Surat Penyerahan',
                'Request Scan & Pinjam BPKB',
                'BPKB Keluar',
                'Smart Folder Scanner',
                'Verifikasi OCR BPKB',
                'Semua Berkas Dinamis',
                'Manajemen Box Dinamis',
                'Peminjaman Arsip Dinamis',
                'Master Kategori & Form',
            ] as $removedLabel) {
                $this->assertNotContains($removedLabel, $allArchiveLabels);
            }

            $html = $this->actingAs($actor)->get(route('elabel.dashboard'))->assertOk()->getContent();
            $this->assertStringContainsString('ARSIP PERTANAHAN', $html);
            $this->assertStringContainsString('sipatSubArsip', $html);
            $this->assertStringContainsString('ARSIP BPKB', $html);
            $this->assertStringContainsString('erandisSubBpkb', $html);
            $this->assertStringContainsString(route('elabel.sertifikat.index'), $html);
            $this->assertStringContainsString(route('elabel.surat-penyerahan.index'), $html);
            $this->assertStringContainsString(route('elabel.bpkb.index'), $html);
            $this->assertStringContainsString(route('elabel.peminjaman.index'), $html);
        }
    }

    public function test_admin_arsip_does_not_see_sipat_erandis_or_special_archives_and_receives_403_on_direct_access(): void
    {
        config()->set('archives.enabled', true);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $html = $this->actingAs($adminArsip)->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('ARSIP PERTANAHAN', $html);
        $this->assertStringNotContainsString('ARSIP BPKB', $html);
        $this->assertStringNotContainsString('sipatSubArsip', $html);
        $this->assertStringNotContainsString('erandisSubBpkb', $html);

        foreach ([
            'elabel.bpkb.index',
            'elabel.sertifikat.index',
            'elabel.surat-penyerahan.index',
            'elabel.boxes.index',
            'elabel.peminjaman.index',
            'elabel.bpkb-deleted.index',
        ] as $routeName) {
            $this->actingAs($adminArsip)->get(route($routeName))->assertForbidden();
        }
    }

    public function test_legacy_special_archive_routes_remain_200_ok_and_do_not_activate_archive_module(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        foreach ([$superadmin, $admin] as $actor) {
            foreach ([
                'elabel.bpkb.index',
                'elabel.sertifikat.index',
                'elabel.surat-penyerahan.index',
                'elabel.boxes.index',
                'elabel.peminjaman.index',
                'elabel.bpkb-deleted.index',
            ] as $routeName) {
                $this->actingAs($actor)->get(route($routeName))->assertOk();
            }
        }

        // Memastikan #moduleElabel tidak terbuka aktif saat mengakses halaman BPKB
        $bpkbHtml = $this->actingAs($superadmin)->get(route('elabel.bpkb.index'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="moduleElabel"\s+class="collapse\s+show"/', $bpkbHtml);
    }

    public function test_dynamic_archive_dashboard_menu_and_route_coexist_with_legacy_elabel_dashboard(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        // 1. Saat fitur arsip bidang OFF, rute /elabel/dynamic/dashboard 404 dan menu tidak muncul
        config()->set('archives.enabled', false);
        $this->actingAs($superadmin)->get(route('elabel.dynamic.dashboard'))->assertNotFound();
        $offHtml = $this->actingAs($superadmin)->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('elabel.dynamic.dashboard'), $offHtml);

        // 2. Saat fitur arsip bidang ON, Superadmin & Admin tetap melihat dashboard eLABEL lama di /elabel/dashboard (Arsip Khusus)
        //    sekaligus memiliki menu Beranda Arsip Bidang di /elabel/dynamic/dashboard
        config()->set('archives.enabled', true);

        foreach ([$superadmin, $admin] as $actor) {
            $legacyHtml = $this->actingAs($actor)->get(route('elabel.dashboard'))->assertOk()->getContent();
            $this->assertStringContainsString('Katalog BPKB', $legacyHtml);
            $this->assertStringContainsString('Arsip Khusus', $legacyHtml);
            $this->assertStringContainsString('Beranda Arsip Bidang', $legacyHtml);
            $this->assertStringContainsString(route('elabel.dynamic.dashboard'), $legacyHtml);

            $dynamicDashHtml = $this->actingAs($actor)->get(route('elabel.dynamic.dashboard'))->assertOk()->getContent();
            $this->assertStringContainsString('Beranda Arsip Bidang', $dynamicDashHtml);
            $this->assertStringContainsString('id="moduleDashboardGroup" class="collapse show"', $dynamicDashHtml);
            $this->assertDoesNotMatchRegularExpression('/id="moduleElabel"\s+class="collapse\s+show"/', $dynamicDashHtml);
        }

        // 3. Admin Arsip juga dapat mengakses /elabel/dynamic/dashboard secara langsung tanpa 403
        $this->actingAs($adminArsip)->get(route('elabel.dynamic.dashboard'))
            ->assertOk()
            ->assertSee('Beranda Arsip Bidang')
            ->assertDontSee('Arsip Khusus');
    }
}
