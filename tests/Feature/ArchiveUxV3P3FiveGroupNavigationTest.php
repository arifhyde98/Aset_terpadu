<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\ArchiveNavigation;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveUxV3P3FiveGroupNavigationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    public function test_p3_five_group_link_counts_stay_constant_with_0_1_and_15_types_across_three_navigations(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P3', 'singkatan' => 'BPKAD-P3']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P3',
            'nama' => 'Bidang Aset P3',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit->id]);
        config(['archives.features' => array_fill_keys(array_keys(config('archives.features')), true)]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$admin->id, $adminArsip->id], $superadmin);

        $assertCounts = function (int $typeCount) use ($superadmin, $admin, $adminArsip, $unit): void {
            foreach ([[$superadmin, 14], [$admin, 13], [$adminArsip, 13]] as [$user, $expectedMax]) {
                $res = $this->actingAs($user)
                    ->withHeader('X-Archive-Unit-Id', (string) $unit->id)
                    ->get(route('elabel.dynamic.catalog.index'))
                    ->assertOk();

                $groups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
                $this->assertSame(['catalog', 'storage', 'services', 'reports', 'settings'], array_keys($groups));

                $links = array_merge(...array_values(array_column($groups, 'links')));
                $this->assertCount($expectedMax, $links, "Role {$user->role->value} with {$typeCount} types must have exactly {$expectedMax} links");

                $active = array_values(array_filter($links, static fn (array $l): bool => (bool) $l['active']));
                $this->assertCount(1, $active);
                $this->assertSame('Katalog Arsip', $active[0]['label']);

                // Verifikasi sinkronisasi jumlah tautan di Classic sidebar, Horizontal topbar, dan Mobile bottom-nav
                $dom = new \DOMDocument;
                @$dom->loadHTML($res->getContent());
                $xpath = new \DOMXPath($dom);

                $sidebarLinks = $xpath->query('//*[@id="moduleElabel"]//ul[@class="submenu-list"]/li/a');
                $mobileLinks = $xpath->query('//*[@id="collapseMobileElabel"]//a[contains(@class,"list-group-item")]');
                $this->assertSame($expectedMax, $sidebarLinks->length, "Sidebar links mismatch for {$user->role->value}");
                $this->assertSame($expectedMax, $mobileLinks->length, "Mobile links mismatch for {$user->role->value}");
            }
        };

        // 0 jenis
        $assertCounts(0);

        // 1 jenis
        ArchiveType::create(['unit_id' => $unit->id, 'kode' => 'P3-1', 'nama' => 'Jenis Satu', 'is_active' => true]);
        $assertCounts(1);

        // 15 jenis
        for ($i = 2; $i <= 15; $i++) {
            ArchiveType::create(['unit_id' => $unit->id, 'kode' => 'P3-'.$i, 'nama' => 'Jenis '.$i, 'is_active' => true]);
        }
        $assertCounts(15);
    }

    public function test_p3_retention_menu_is_independent_of_reports_flag_and_feature_off_hides_dynamic_menu(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P3 Flag', 'singkatan' => 'BPKAD-P3F']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P3F',
            'nama' => 'Bidang Aset P3F',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        // 1. Laporan mati, Retensi aktif -> Retensi (JRA) dan Riwayat Aktivitas tetap tampil
        config()->set('archives.features.reports', false);
        config()->set('archives.features.retention', true);
        $this->actingAs($petugas)->withHeader('X-Archive-Unit-Id', (string) $unit->id)
            ->get(route('elabel.dynamic.retention-reviews.index'))
            ->assertOk();
        $groups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $reportLabels = array_column($groups['reports']['links'], 'label');
        $this->assertNotContains('Laporan Arsip', $reportLabels);
        $this->assertContains('Retensi (JRA)', $reportLabels);
        $this->assertContains('Riwayat Aktivitas', $reportLabels);

        // 2. Laporan aktif, Retensi mati -> Laporan Arsip dan Riwayat Aktivitas tampil, Retensi (JRA) tersembunyi
        config()->set('archives.features.reports', true);
        config()->set('archives.features.retention', false);
        $this->actingAs($petugas)->withHeader('X-Archive-Unit-Id', (string) $unit->id)
            ->get(route('elabel.dynamic.reports.items'))
            ->assertOk();
        $groups2 = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
        $reportLabels2 = array_column($groups2['reports']['links'], 'label');
        $this->assertContains('Laporan Arsip', $reportLabels2);
        $this->assertNotContains('Retensi (JRA)', $reportLabels2);
        $this->assertContains('Riwayat Aktivitas', $reportLabels2);

        // 3. Fitur mati -> 0 grup dinamis, 3 katalog khusus tetap utuh untuk Superadmin
        config()->set('archives.enabled', false);
        $this->actingAs($superadmin)->get(route('elabel.dashboard'))
            ->assertOk()
            ->assertSee('Katalog BPKB')
            ->assertSee('Katalog Sertifikat')
            ->assertSee('Surat Penyerahan')
            ->assertDontSee('id="moduleElabel"', false);
    }

    public function test_p3_unit_outside_pilot_hides_pilot_gated_links(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD NonPilot', 'singkatan' => 'BPKAD-NP']);
        $unitOutside = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-NP',
            'nama' => 'Bidang Non Pilot',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [999999]);
        config(['archives.features' => array_fill_keys(array_keys(config('archives.features')), true)]);

        $this->actingAs($superadmin)->withHeader('X-Archive-Unit-Id', (string) $unitOutside->id)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertRedirect();

        $groups = app(ArchiveNavigation::class)->groups(request(), [], $unitOutside->id);
        $labels = array_column(array_merge(...array_values(array_column($groups, 'links'))), 'label');
        $this->assertNotContains('Berkas Kegiatan', $labels);
        $this->assertNotContains('Templat Berkas Kegiatan', $labels);
        $this->assertNotContains('Cek Fisik Arsip', $labels);
        $this->assertNotContains('Stock Opname', $labels);
        $this->assertNotContains('Laporan Arsip', $labels);
        $this->assertNotContains('Retensi (JRA)', $labels);
    }
}
