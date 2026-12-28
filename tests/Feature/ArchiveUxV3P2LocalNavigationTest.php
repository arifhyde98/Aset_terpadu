<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveUxV3P2LocalNavigationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    private function seedUnitAndUsers(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P2', 'singkatan' => 'BPKAD-P2']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P2',
            'nama' => 'Bidang Aset P2',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit->id]);
        config(['archives.features' => array_fill_keys(array_keys(config('archives.features')), true)]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        return [$superadmin, $petugas, $unit];
    }

    private function createXPath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);

        return new \DOMXPath($dom);
    }

    private function assertSingleActiveLocalNav(string $html, string $section, string $expectedActiveLabel, ?int $expectedTabCount = null): void
    {
        $xpath = $this->createXPath($html);

        $navs = $xpath->query('//nav[@data-arsip-local-nav="'.$section.'"]');
        $this->assertSame(1, $navs->length, "Expected 1 local nav for section {$section}");

        if ($expectedTabCount !== null) {
            $allLinks = $xpath->query('//nav[@data-arsip-local-nav="'.$section.'"]//ul//a');
            $this->assertSame($expectedTabCount, $allLinks->length, "Expected {$expectedTabCount} tabs in section {$section}");
        }

        $activeLinks = $xpath->query('//nav[@data-arsip-local-nav="'.$section.'"]//a[@aria-current="page"]');
        $this->assertSame(1, $activeLinks->length, "Expected exactly 1 active page tab in section {$section}");
        $this->assertStringContainsString($expectedActiveLabel, trim($activeLinks->item(0)->textContent));
    }

    private function assertDocumentMenu(string $html, string $label): void
    {
        $xpath = $this->createXPath($html);
        $this->assertSame(0, $xpath->query('//main//*[@data-arsip-local-nav]')->length);
        foreach (['archive-catalog', 'collapseMobileElabel'] as $id) {
            $active = $xpath->query('//*[@id="'.$id.'"]//a[@aria-current="page"]');
            $this->assertSame(1, $active->length);
            $this->assertSame($label, trim($active->item(0)->textContent));
        }
    }

    private function assertSingleActiveQuickFilter(string $html, string $expectedLabel): void
    {
        $xpath = $this->createXPath($html);
        $activeFilters = $xpath->query('//a[@data-filter-active="1"]');
        $this->assertSame(1, $activeFilters->length, "Expected exactly 1 active quick filter ({$expectedLabel})");
        $this->assertStringContainsString($expectedLabel, trim($activeFilters->item(0)->textContent));
    }

    public function test_p2_all_sibling_sections_render_accessible_get_local_navigation(): void
    {
        [$superadmin, $petugas, $unit] = $this->seedUnitAndUsers();
        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        $type = ArchiveType::create(['unit_id' => $unit->id, 'kode' => 'P2-ST', 'nama' => 'Surat Tugas', 'is_active' => true]);

        // 1. Katalog & Arsip Keluar: submenu dan filter cepat terpisah
        $catHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.index', [
                'q' => 'SK-2026',
                'type_id' => $type->id,
                'medium' => 'fisik',
                'tahun' => 2026,
                'access_level' => 'internal',
                'page' => 2,
            ]))
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($catHtml, 'Katalog Arsip');
        $catalog = $this->createXPath($catHtml);
        $register = route('elabel.dynamic.register.create');
        $exit = route('elabel.dynamic.exits.index', ['state' => 'open']);
        $this->assertSame(1, $catalog->query('//main//a[@href="'.$register.'" and normalize-space(.)="Tambah Arsip"]')->length);
        $this->assertSame(0, $catalog->query('//*[@id="archive-catalog" or @id="collapseMobileElabel"]//a[@href="'.$register.'"]')->length);
        $this->assertSame(1, $catalog->query('//main//noscript//a[@href="'.$exit.'"]')->length);
        $this->assertSingleActiveQuickFilter($catHtml, 'Semua Dokumen');
        $expectedMissingUrl = route('elabel.dynamic.catalog.index', [
            'q' => 'SK-2026',
            'type_id' => $type->id,
            'medium' => 'fisik',
            'tahun' => 2026,
            'access_level' => 'internal',
            'digital' => 'missing',
        ]);
        $this->assertStringContainsString(htmlspecialchars($expectedMissingUrl, ENT_QUOTES), $catHtml);
        $this->assertStringNotContainsString('page=2', $catHtml);

        $missingHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get($expectedMissingUrl)
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($missingHtml, 'Katalog Arsip');
        $this->assertSingleActiveQuickFilter($missingHtml, 'Belum Digitalisasi');

        $missingXPath = $this->createXPath($missingHtml);
        $this->assertSame(1, $missingXPath->query('//form[.//input[@name="q"]]//input[@name="access_level" and @value="internal"]')->length);
        $this->assertSame(
            str_replace('&digital=missing', '', $expectedMissingUrl),
            $missingXPath->evaluate('string(//a[normalize-space(.)="Semua Dokumen"]/@href)')
        );

        $categoriesHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.categories.index'))
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($categoriesHtml, 'Katalog Arsip');
        $this->assertStringContainsString('Kembali ke Katalog', $categoriesHtml);

        $exitsOpenHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.exits.index', ['state' => 'open']))
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($exitsOpenHtml, 'Arsip Keluar');
        $this->assertSingleActiveQuickFilter($exitsOpenHtml, 'Masih keluar');

        $exitsAllHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.exits.index'))
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($exitsAllHtml, 'Arsip Keluar');
        $this->assertSingleActiveQuickFilter($exitsAllHtml, 'Semua riwayat');

        // 2. Berkas & Templat: submenu dan tautan kembali ke Katalog
        $dossiersHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($dossiersHtml, 'Berkas Kegiatan');
        $this->assertStringContainsString('Templat Berkas Kegiatan', $dossiersHtml);
        $this->assertStringContainsString('Kembali ke Katalog', $dossiersHtml);

        $templatesHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.dossier-templates.index'))
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($templatesHtml, 'Templat Berkas Kegiatan');
        $this->assertStringContainsString('Kembali ke Katalog', $templatesHtml);

        // 3. Registrasi & Impor: Tambah Arsip memakai menu Proses massal (bukan 3 tab); halaman massal & batch mempertahankan 3 tab
        $regHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.register.create'))
            ->assertOk()
            ->getContent();
        $this->assertDocumentMenu($regHtml, 'Katalog Arsip');
        $regXpath = $this->createXPath($regHtml);
        $this->assertSame(0, $regXpath->query('//nav[@data-arsip-local-nav="registration"]')->length);
        $this->assertSame(1, $regXpath->query('//details[@data-arsip-mass-actions="1"]')->length);
        $this->assertStringContainsString(route('elabel.dynamic.imports.index'), $regHtml);
        $this->assertStringContainsString(route('elabel.dynamic.uploads.index'), $regHtml);

        $impHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.imports.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($impHtml, 'registration', 'Import Massal', 3);

        $uplHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.uploads.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($uplHtml, 'registration', 'Upload Massal', 3);

        $importBatch = ArchiveBatch::create([
            'unit_id' => $unit->id,
            'kind' => ArchiveBatch::KIND_IMPORT_ITEMS,
            'kode' => 'IMP-P2-001',
            'idempotency_key' => 'p2-imp-001',
            'state' => ArchiveBatch::STATE_PREVIEWED,
            'actor_id' => $petugas->id,
            'archive_type_id' => $type->id,
            'total_rows' => 0,
            'valid_rows' => 0,
            'invalid_rows' => 0,
            'created_count' => 0,
            'skipped_count' => 0,
            'failed_count' => 0,
        ]);
        $uploadBatch = ArchiveBatch::create([
            'unit_id' => $unit->id,
            'kind' => ArchiveBatch::KIND_UPLOAD_FILES,
            'kode' => 'UPL-P2-001',
            'idempotency_key' => 'p2-upl-001',
            'state' => ArchiveBatch::STATE_COMPLETED,
            'actor_id' => $petugas->id,
            'total_rows' => 0,
            'valid_rows' => 0,
            'invalid_rows' => 0,
            'created_count' => 0,
            'skipped_count' => 0,
            'failed_count' => 0,
        ]);

        $this->assertSingleActiveLocalNav(
            $this->actingAs($petugas)->withHeaders($headers)->get(route('elabel.dynamic.batches.show', $importBatch))->assertOk()->getContent(),
            'registration',
            'Import Massal',
            3
        );
        $this->assertSingleActiveLocalNav(
            $this->actingAs($petugas)->withHeaders($headers)->get(route('elabel.dynamic.batches.show', $uploadBatch))->assertOk()->getContent(),
            'registration',
            'Upload Massal',
            3
        );

        // 4. Penyimpanan Fisik (5 tab halaman: Box, Map, Ruangan, Rak, Cetak Label; Cek Fisik kontekstual di Box)
        foreach ([
            ['elabel.dynamic.unit-boxes.index', 'Daftar Box'],
            ['elabel.dynamic.folders.index', 'Map'],
            ['elabel.dynamic.rooms.index', 'Ruangan'],
            ['elabel.dynamic.racks.index', 'Rak'],
            ['elabel.dynamic.labels.index', 'Cetak Label'],
        ] as [$routeName, $activeLabel]) {
            $html = $this->actingAs($petugas)->withHeaders($headers)->get(route($routeName))->assertOk()->getContent();
            $this->assertSingleActiveLocalNav($html, 'storage', $activeLabel, 5);
            foreach (['Daftar Box', 'Map', 'Ruangan', 'Rak', 'Cetak Label'] as $sibling) {
                $this->assertStringContainsString($sibling, $html);
            }
        }

        // 5. Layanan & Peminjaman (2 tab halaman: Permintaan & Pengembalian; filter cepat terpisah)
        foreach ([
            ['elabel.dynamic.services.index', [], 'Permintaan', 'Semua'],
            ['elabel.dynamic.services.index', ['status' => 'pending'], 'Permintaan', 'Menunggu'],
            ['elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved'], 'Permintaan', 'Dipinjam'],
            ['elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved', 'overdue' => 1], 'Permintaan', 'Terlambat'],
            ['elabel.dynamic.returns.index', [], 'Pengembalian', null],
        ] as [$routeName, $query, $activeLabel, $expectedQuickFilter]) {
            $html = $this->actingAs($petugas)->withHeaders($headers)->get(route($routeName, $query))->assertOk()->getContent();
            $this->assertSingleActiveLocalNav($html, 'services', $activeLabel, 2);
            if ($expectedQuickFilter !== null) {
                $this->assertSingleActiveQuickFilter($html, $expectedQuickFilter);
            }
        }

        // 6. Laporan (4 tab) & Retensi JRA (2 tab)
        foreach ([
            ['elabel.dynamic.reports.items', 'reports', 'Rekapitulasi Arsip', 4],
            ['elabel.dynamic.reports.storage', 'reports', 'Laporan Penyimpanan', 4],
            ['elabel.dynamic.reports.loans', 'reports', 'Laporan Peminjaman', 4],
            ['elabel.dynamic.reports.activity', 'reports', 'Riwayat Aktivitas', 4],
            ['elabel.dynamic.retention-reviews.index', 'retention', 'Tinjauan Retensi', 2],
            ['elabel.dynamic.retention-rules.index', 'retention', 'Aturan Retensi (JRA)', 2],
        ] as [$routeName, $section, $activeLabel, $tabCount]) {
            $html = $this->actingAs($petugas)->withHeaders($headers)->get(route($routeName))->assertOk()->getContent();
            $this->assertSingleActiveLocalNav($html, $section, $activeLabel, $tabCount);
        }

        // Pengaturan menggunakan submenu yang sama untuk desktop, ponsel dan akses tanpa JS.
        $common = ['forms', 'storage-settings'];
        $restricted = ['units', 'sensitive-grants'];
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id, $admin->id], $superadmin);
        foreach ([$petugas, $admin, $superadmin] as $user) {
            $allowed = $user === $superadmin ? array_merge($common, $restricted) : $common;
            foreach ($allowed as $page) {
                $url = route("elabel.dynamic.{$page}.index");
                $html = $this->actingAs($user)->withHeaders($headers)->get($url)->assertOk()->getContent();
                $xpath = $this->createXPath($html);
                $this->assertSame(0, $xpath->query('//main//*[@data-arsip-local-nav]')->length);
                foreach (['archive-settings', 'collapseMobileElabel'] as $id) {
                    $this->assertSame(1, $xpath->query('//*[@id="'.$id.'"]//a[@aria-current="page" and @href="'.$url.'"]')->length);
                }
                $fallback = '//main//noscript//nav[@aria-label="Pengaturan arsip lainnya"]//a';
                $this->assertSame(count($allowed) - 1, $xpath->query($fallback)->length);
                foreach (array_diff($allowed, [$page]) as $other) {
                    $target = route("elabel.dynamic.{$other}.index");
                    $this->assertSame(1, $xpath->query($fallback.'[@href="'.$target.'"]')->length);
                }
                foreach (array_diff($restricted, $allowed) as $hidden) {
                    $this->assertStringNotContainsString(route("elabel.dynamic.{$hidden}.index"), $html);
                }
            }
        }
    }

    public function test_p2_retention_and_activity_remain_available_when_reports_disabled(): void
    {
        [, $petugas, $unit] = $this->seedUnitAndUsers();
        config()->set('archives.features.reports', false);
        config()->set('archives.features.retention', true);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        // Ketika hanya 1 tujuan (Riwayat Aktivitas) tersedia, cukup judul halaman tanpa baris tab tunggal
        $activityHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.reports.activity'))
            ->assertOk()
            ->assertSee('Riwayat Aktivitas Arsip Unit')
            ->getContent();
        $activityXpath = $this->createXPath($activityHtml);
        $this->assertSame(0, $activityXpath->query('//nav[@data-arsip-local-nav="reports"]')->length);
        $this->assertStringNotContainsString('Rekapitulasi Arsip', $activityHtml);

        $retHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.retention-reviews.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($retHtml, 'retention', 'Tinjauan Retensi', 2);
        $this->assertStringContainsString('Aturan Retensi (JRA)', $retHtml);
    }
}
