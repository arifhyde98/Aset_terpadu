<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\ArchiveLocalNavigation;
use App\Services\Elabel\ArchiveNavigation;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveUxSimplificationP1NavigationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    private function parseXPath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);

        return new \DOMXPath($dom);
    }

    private function assertLinkPair(\DOMXPath $xpath, string $query, string $expectedHref, string $expectedText, ?string $expectedAria = null): void
    {
        $nodes = $xpath->query($query);
        $this->assertGreaterThan(0, $nodes->length, "Expected element matching XPath: {$query}");

        $matched = false;
        foreach ($nodes as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }
            $href = trim($node->getAttribute('href'));
            $text = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
            $aria = trim($node->getAttribute('aria-label'));

            $hrefOk = $href === $expectedHref;
            $textOk = str_contains($text, $expectedText);
            $ariaOk = $expectedAria === null || $aria === $expectedAria;

            if ($hrefOk && $textOk && $ariaOk) {
                $matched = true;
                break;
            }
        }

        $this->assertTrue(
            $matched,
            "No element matched href='{$expectedHref}', text containing '{$expectedText}'".($expectedAria ? ", aria-label='{$expectedAria}'" : '')." for query: {$query}"
        );
    }

    public function test_p1_dashboard_labels_and_targets_differ_accurately_by_role_across_all_three_navigations(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $specialUrl = route('elabel.dashboard');
        $dynamicUrl = route('elabel.dynamic.dashboard');

        // 1. Superadmin & Admin saat Arsip Bidang AKTIF: Arsip Khusus -> elabel.dashboard, Beranda Arsip Bidang -> elabel.dynamic.dashboard
        foreach ([$superadmin, $admin] as $actor) {
            $html = $this->actingAs($actor)->get($dynamicUrl)->assertOk()->getContent();
            $xpath = $this->parseXPath($html);

            // Sidebar Classic
            $this->assertLinkPair($xpath, '//*[@id="moduleDashboardGroup"]//a', $specialUrl, 'Arsip Khusus');
            $this->assertLinkPair($xpath, '//*[@id="moduleDashboardGroup"]//a', $dynamicUrl, 'Beranda Arsip Bidang');

            // Horizontal Topbar
            $this->assertLinkPair($xpath, '//*[@id="horizontalNavbarCard"]//a', $specialUrl, 'Arsip Khusus');
            $this->assertLinkPair($xpath, '//*[@id="horizontalNavbarCard"]//a', $dynamicUrl, 'Beranda Arsip Bidang');

            // Mobile Bottom Bar + Offcanvas Cards
            $this->assertLinkPair($xpath, '//nav[contains(@class,"bottom-nav")]//a', $specialUrl, 'Arsip', 'Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan)');
            $this->assertLinkPair($xpath, '//*[@id="mobileMenuOffcanvas"]//a[contains(@class,"mobile-dash-btn")]', $specialUrl, 'Dokumen aset', 'Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan)');
            $this->assertLinkPair($xpath, '//*[@id="mobileMenuOffcanvas"]//a[contains(@class,"mobile-dash-btn")]', $dynamicUrl, 'Beranda Unit', 'Beranda Arsip Bidang');
        }

        // 2. Superadmin & Admin saat Arsip Bidang NONAKTIF: hanya Arsip Khusus, tidak ada Beranda Arsip Bidang
        config()->set('archives.enabled', false);
        foreach ([$superadmin, $admin] as $actor) {
            $htmlOff = $this->actingAs($actor)->get($specialUrl)->assertOk()->getContent();
            $xpathOff = $this->parseXPath($htmlOff);

            $this->assertLinkPair($xpathOff, '//*[@id="moduleDashboardGroup"]//a', $specialUrl, 'Arsip Khusus');
            $this->assertLinkPair($xpathOff, '//*[@id="horizontalNavbarCard"]//a', $specialUrl, 'Arsip Khusus');
            $this->assertSame(0, $xpathOff->query("//a[@href='{$dynamicUrl}']")->length);
            $this->assertStringNotContainsString('Beranda Arsip Bidang', $htmlOff);
        }

        // 3. Admin Arsip saat Arsip Bidang AKTIF: hanya Beranda Arsip Bidang -> elabel.dashboard, tanpa Arsip Khusus & tanpa "Dokumen & Box"
        config()->set('archives.enabled', true);
        $htmlArsip = $this->actingAs($adminArsip)->get($specialUrl)->assertOk()->getContent();
        $xpathArsip = $this->parseXPath($htmlArsip);

        $this->assertLinkPair($xpathArsip, '//*[@id="moduleDashboardGroup"]//a', $specialUrl, 'Beranda Arsip Bidang');
        $this->assertLinkPair($xpathArsip, '//*[@id="horizontalNavbarCard"]//a', $specialUrl, 'Beranda Arsip Bidang');
        $this->assertLinkPair($xpathArsip, '//nav[contains(@class,"bottom-nav")]//a', $specialUrl, 'Arsip', 'Beranda Arsip Bidang');
        $this->assertLinkPair($xpathArsip, '//*[@id="mobileMenuOffcanvas"]//a[contains(@class,"mobile-dash-btn")]', $specialUrl, 'Beranda Unit', 'Beranda Arsip Bidang');

        $this->assertStringNotContainsString('Arsip Khusus', $htmlArsip);
        $mobileDashText = '';
        foreach ($xpathArsip->query('//*[@id="mobileMenuOffcanvas"]//a[contains(@class,"mobile-dash-btn")]') as $card) {
            $mobileDashText .= ' '.$card->textContent;
        }
        $this->assertStringNotContainsString('Dokumen & Box', $mobileDashText);
        $this->assertSame(0, $xpathArsip->query("//*[@id='moduleDashboardGroup']//a[@href='{$dynamicUrl}']")->length);
    }

    public function test_p1_approved_five_group_and_local_navigation_labels_keep_14_13_13_limits_and_import_access(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P1 Nav', 'singkatan' => 'BPKAD-P1']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P1',
            'nama' => 'Bidang Aset P1',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit->id]);
        config(['archives.features' => array_fill_keys(array_keys(config('archives.features')), true)]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$admin->id, $adminArsip->id], $superadmin);

        foreach ([[$superadmin, 15], [$admin, 13], [$adminArsip, 13]] as [$user, $expectedCount]) {
            $res = $this->actingAs($user)
                ->withHeader('X-Archive-Unit-Id', (string) $unit->id)
                ->get(route('elabel.dynamic.register.create'))
                ->assertOk();

            $groups = app(ArchiveNavigation::class)->groups(request(), [], $unit->id);
            $this->assertSame(
                ['Dokumen Arsip', 'Penyimpanan Fisik', 'Layanan Arsip', 'Laporan & Retensi', 'Pengaturan Arsip'],
                array_values(array_column($groups, 'title'))
            );

            $links = array_merge(...array_values(array_column($groups, 'links')));
            $this->assertCount($expectedCount, $links);

            $labels = array_column($links, 'label');
            $this->assertNotContains('Tambah Arsip', $labels);
            $this->assertContains('Arsip Keluar', $labels);
            $this->assertContains('Cek Fisik Arsip', $labels);
            $this->assertContains('Pengaturan Penyimpanan', $labels);
            $this->assertNotContains('Registrasi & Impor', $labels);
            $this->assertNotContains('Stock Opname', $labels);
            $this->assertNotContains('Konfigurasi Penyimpanan', $labels);

            // Verifikasi pasangan label & href di DOM (termasuk akses Impor & Upload Massal di navigasi lokal)
            $xpath = $this->parseXPath($res->getContent());
            $this->assertLinkPair($xpath, '//*[@id="moduleElabel"]//a', route('elabel.dynamic.exits.index', ['state' => 'open']), 'Arsip Keluar');
            $this->assertLinkPair($xpath, '//*[@id="moduleElabel"]//a', route('elabel.dynamic.inventories.index'), 'Cek Fisik Arsip');
            $this->assertLinkPair($xpath, '//*[@id="moduleElabel"]//a', route('elabel.dynamic.storage-settings.index'), 'Pengaturan Penyimpanan');

            $regTabs = app(ArchiveLocalNavigation::class)->forSection('registration', request(), $unit->id)['tabs'];
            $regUrls = array_column($regTabs, 'url');
            $this->assertContains(route('elabel.dynamic.imports.index'), $regUrls);
            $this->assertContains(route('elabel.dynamic.uploads.index'), $regUrls);

            // Navigasi lokal penyimpanan & aksi kontekstual Cek Fisik di Box serta pengaturan ikut selaras
            $storageRes = $this->actingAs($user)
                ->withHeader('X-Archive-Unit-Id', (string) $unit->id)
                ->get(route('elabel.dynamic.unit-boxes.index'))
                ->assertOk();
            $storageXpath = $this->parseXPath($storageRes->getContent());
            $this->assertLinkPair($storageXpath, '//main//a', route('elabel.dynamic.inventories.index'), 'Cek Fisik Arsip');

            $settingsRes = $this->actingAs($user)
                ->withHeader('X-Archive-Unit-Id', (string) $unit->id)
                ->get(route('elabel.dynamic.storage-settings.index'))
                ->assertOk();
            $settingsXpath = $this->parseXPath($settingsRes->getContent());
            $this->assertLinkPair($settingsXpath, '//*[@id="archive-settings"]//a[@aria-current="page"]', route('elabel.dynamic.storage-settings.index'), 'Pengaturan Penyimpanan');
        }
    }

    public function test_p1_unit_header_home_link_is_outside_unit_switcher_form_and_matches_role_across_unit_counts(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsipSingle = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $adminArsipMulti = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $adminArsipNone = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD P1 Unit', 'singkatan' => 'BPKAD-P1U']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'P1-A', 'nama' => 'Unit P1 A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'P1-B', 'nama' => 'Unit P1 B', 'active' => true, 'activated_at' => now()->utc()]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$admin->id, $adminArsipSingle->id, $adminArsipMulti->id], $superadmin);
        $unitService->syncMembers($unitB, [$admin->id, $adminArsipMulti->id], $superadmin);

        // 1. Tanpa unit -> dashboard tidak merender unit-header-bar dan menampilkan status belum ada unit
        $noneHtml = $this->actingAs($adminArsipNone)->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-arsip-unit-header="1"', $noneHtml);

        // 2. Satu unit (adminArsipSingle) -> header di catalog.index punya tautan Beranda Arsip Bidang -> elabel.dashboard
        $singleHtml = $this->actingAs($adminArsipSingle)->get(route('elabel.dynamic.catalog.index'))->assertOk()->getContent();
        $singleXpath = $this->parseXPath($singleHtml);
        $this->assertLinkPair($singleXpath, '//*[@data-arsip-unit-header="1"]//a[@data-arsip-home-link="1"]', route('elabel.dashboard'), 'Beranda Arsip Bidang');
        $this->assertSame(0, $singleXpath->query('//form[contains(@class,"js-arsip-unit-switcher-form")]//a[@data-arsip-home-link="1"]')->length);

        // 3. Multi unit (adminArsipMulti & admin & superadmin) -> tautan di luar form switcher & sesuai tujuan peran
        foreach ([
            [$adminArsipMulti, route('elabel.dashboard')],
            [$admin, route('elabel.dynamic.dashboard')],
            [$superadmin, route('elabel.dynamic.dashboard')],
        ] as [$actor, $expectedHome]) {
            $multiHtml = $this->actingAs($actor)
                ->withSession(['archive_active_unit_by_user' => [$actor->id => $unitA->id]])
                ->get(route('elabel.dynamic.catalog.index'))
                ->assertOk()
                ->getContent();
            $xpath = $this->parseXPath($multiHtml);

            $this->assertLinkPair($xpath, '//*[@data-arsip-unit-header="1"]//a[@data-arsip-home-link="1"]', $expectedHome, 'Beranda Arsip Bidang');
            $this->assertSame(1, $xpath->query('//form[contains(@class,"js-arsip-unit-switcher-form")]')->length);
            $this->assertSame(0, $xpath->query('//form[contains(@class,"js-arsip-unit-switcher-form")]//a[@data-arsip-home-link="1"]')->length);

            // Halaman beranda sendiri tidak menampilkan unit-header-bar
            $homeHtml = $this->actingAs($actor)
                ->withSession(['archive_active_unit_by_user' => [$actor->id => $unitA->id]])
                ->get($expectedHome)
                ->assertOk()
                ->getContent();
            $this->assertStringNotContainsString('data-arsip-unit-header="1"', $homeHtml);
        }
    }

    public function test_p1_non_archive_roles_remain_blocked_and_other_modules_keep_navigation_intact(): void
    {
        $opd = Opd::create(['nama' => 'OPD Isolasi P1', 'singkatan' => 'OPD-ISO-P1']);
        $opdUser = User::factory()->create(['role' => UserRole::OPD, 'opd_id' => $opd->id]);
        $kpbUser = User::factory()->create(['role' => UserRole::KPB, 'opd_id' => $opd->id]);
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        // Tamu dialihkan ke login
        $this->get(route('elabel.dynamic.dashboard'))->assertRedirect(route('login'));

        // OPD & KPB tetap ditolak (dialihkan ke home oleh CheckRole)
        foreach ([$opdUser, $kpbUser] as $nonArchive) {
            $this->actingAs($nonArchive)->get(route('elabel.dashboard'))->assertRedirect(route('home'));
            $this->actingAs($nonArchive)->get(route('elabel.dynamic.dashboard'))->assertRedirect(route('home'));
        }

        // Modul lain (SIPAT, eRANDIS, Pemanfaatan, BPKB) tetap berjalan normal & menu utuh untuk Superadmin
        foreach (['sipat.dashboard', 'erandis.dashboard', 'pemanfaatan.index', 'elabel.bpkb.index'] as $routeName) {
            $html = $this->actingAs($superadmin)->get(route($routeName))->assertOk()->getContent();
            $this->assertStringContainsString(route('pemanfaatan.dashboard'), $html);
            $this->assertStringContainsString('Arsip Khusus', $html);
        }
    }

    public function test_p1_1_dashboard_cek_fisik_labels_follow_inventory_feature_flag(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P1.1', 'singkatan' => 'BPKAD-P11']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P11',
            'nama' => 'Bidang Aset P1.1',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        // 1. Fitur inventory AKTIF -> tombol Cek Fisik Arsip & tautan Cek Fisik Berjalan tampil
        config()->set('archives.features.inventory', true);
        $htmlOn = $this->actingAs($petugas)->get(route('elabel.dashboard'))->assertOk()->getContent();
        $xpathOn = $this->parseXPath($htmlOn);
        $this->assertLinkPair($xpathOn, '//main//a', route('elabel.dynamic.inventories.index'), 'Cek Fisik Arsip');
        $this->assertLinkPair($xpathOn, '//main//a', route('elabel.dynamic.inventories.index', ['state' => 'open']), 'Cek Fisik Berjalan');
        $this->assertStringNotContainsString('Stock Opname', $htmlOn);

        // 2. Fitur inventory NONAKTIF -> kedua tautan tidak tampil
        config()->set('archives.features.inventory', false);
        $htmlOff = $this->actingAs($petugas)->get(route('elabel.dashboard'))->assertOk()->getContent();
        $xpathOff = $this->parseXPath($htmlOff);
        $this->assertSame(0, $xpathOff->query("//main//a[@href='".route('elabel.dynamic.inventories.index')."']")->length);
        $this->assertSame(0, $xpathOff->query("//main//a[@href='".route('elabel.dynamic.inventories.index', ['state' => 'open'])."']")->length);
        $this->assertStringNotContainsString('Cek Fisik Arsip', $htmlOff);
        $this->assertStringNotContainsString('Cek Fisik Berjalan', $htmlOff);
    }
}
