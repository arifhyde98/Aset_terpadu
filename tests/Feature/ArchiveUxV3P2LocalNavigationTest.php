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

    private function assertSingleActiveLocalNav(string $html, string $section, string $expectedActiveLabel): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $navs = $xpath->query('//nav[@data-arsip-local-nav="'.$section.'"]');
        $this->assertSame(1, $navs->length, "Expected 1 local nav for section {$section}");

        $activeLinks = $xpath->query('//nav[@data-arsip-local-nav="'.$section.'"]//a[@aria-current="page"]');
        $this->assertSame(1, $activeLinks->length, "Expected exactly 1 active link in section {$section}");
        $this->assertStringContainsString($expectedActiveLabel, trim($activeLinks->item(0)->textContent));
    }

    public function test_p2_all_sibling_sections_render_accessible_get_local_navigation(): void
    {
        [$superadmin, $petugas, $unit] = $this->seedUnitAndUsers();
        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        $type = ArchiveType::create(['unit_id' => $unit->id, 'kode' => 'P2-ST', 'nama' => 'Surat Tugas', 'is_active' => true]);

        // 1. Katalog & Arsip Keluar (pertahankan type_id antara Seluruh Arsip & Belum Digitalisasi)
        $catHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.index', ['type_id' => $type->id, 'page' => 2]))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($catHtml, 'catalog', 'Seluruh Arsip');
        $this->assertStringContainsString(htmlspecialchars(route('elabel.dynamic.catalog.index', ['type_id' => $type->id, 'digital' => 'missing']), ENT_QUOTES), $catHtml);
        $this->assertStringNotContainsString('page=2', $catHtml);

        $missingHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing', 'type_id' => $type->id]))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($missingHtml, 'catalog', 'Belum Digitalisasi');

        $categoriesHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.categories.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($categoriesHtml, 'catalog', 'Kategori Dinamis');

        $exitsOpenHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.exits.index', ['state' => 'open']))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($exitsOpenHtml, 'catalog', 'Masih keluar');

        $exitsAllHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.exits.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($exitsAllHtml, 'catalog', 'Semua riwayat');

        // 2. Berkas & Templat
        $dossiersHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($dossiersHtml, 'dossiers', 'Berkas Kegiatan');
        $this->assertStringContainsString('Templat Berkas Kegiatan', $dossiersHtml);
        $this->assertStringContainsString('Kelola Templat', $dossiersHtml);

        $templatesHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.dossier-templates.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($templatesHtml, 'dossiers', 'Templat Berkas Kegiatan');

        // 3. Registrasi & Impor (+ detail batch sorot asal yang benar)
        $regHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.register.create'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($regHtml, 'registration', 'Tambah Arsip');

        $impHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.imports.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($impHtml, 'registration', 'Import Massal');

        $uplHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.uploads.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($uplHtml, 'registration', 'Upload Massal');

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
            'Import Massal'
        );
        $this->assertSingleActiveLocalNav(
            $this->actingAs($petugas)->withHeaders($headers)->get(route('elabel.dynamic.batches.show', $uploadBatch))->assertOk()->getContent(),
            'registration',
            'Upload Massal'
        );

        // 4. Penyimpanan Fisik (5 halaman saudara)
        foreach ([
            ['elabel.dynamic.unit-boxes.index', 'Daftar Box'],
            ['elabel.dynamic.rooms.index', 'Ruangan'],
            ['elabel.dynamic.racks.index', 'Rak'],
            ['elabel.dynamic.folders.index', 'Map'],
            ['elabel.dynamic.labels.index', 'Cetak Label'],
        ] as [$routeName, $activeLabel]) {
            $html = $this->actingAs($petugas)->withHeaders($headers)->get(route($routeName))->assertOk()->getContent();
            $this->assertSingleActiveLocalNav($html, 'storage', $activeLabel);
            foreach (['Daftar Box', 'Ruangan', 'Rak', 'Map', 'Cetak Label'] as $sibling) {
                $this->assertStringContainsString($sibling, $html);
            }
        }

        // 5. Layanan & Peminjaman (5 tab termasuk Pengembalian & Dikembalikan)
        foreach ([
            ['elabel.dynamic.services.index', [], 'Semua Permintaan'],
            ['elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik'], 'Peminjaman Fisik'],
            ['elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved'], 'Sedang Dipinjam'],
            ['elabel.dynamic.services.index', ['status' => 'returned'], 'Dikembalikan'],
            ['elabel.dynamic.returns.index', [], 'Pengembalian'],
        ] as [$routeName, $query, $activeLabel]) {
            $html = $this->actingAs($petugas)->withHeaders($headers)->get(route($routeName, $query))->assertOk()->getContent();
            $this->assertSingleActiveLocalNav($html, 'services', $activeLabel);
        }

        // 6. Laporan & Retensi JRA
        foreach ([
            ['elabel.dynamic.reports.items', 'reports', 'Rekapitulasi Arsip'],
            ['elabel.dynamic.reports.storage', 'reports', 'Laporan Penyimpanan'],
            ['elabel.dynamic.reports.loans', 'reports', 'Laporan Peminjaman'],
            ['elabel.dynamic.reports.activity', 'reports', 'Riwayat Aktivitas'],
            ['elabel.dynamic.retention-reviews.index', 'retention', 'Tinjauan Retensi'],
            ['elabel.dynamic.retention-rules.index', 'retention', 'Aturan Retensi (JRA)'],
        ] as [$routeName, $section, $activeLabel]) {
            $html = $this->actingAs($petugas)->withHeaders($headers)->get(route($routeName))->assertOk()->getContent();
            $this->assertSingleActiveLocalNav($html, $section, $activeLabel);
        }

        // 7. Pengaturan Arsip — non-superadmin TIDAK melihat Unit & Izin Sensitif; superadmin melihatnya
        $formsPetugasHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($formsPetugasHtml, 'settings', 'Jenis & Form Builder');
        $this->assertStringNotContainsString(route('elabel.dynamic.units.index'), $formsPetugasHtml);
        $this->assertStringNotContainsString(route('elabel.dynamic.sensitive-grants.index'), $formsPetugasHtml);

        $unitsSuperHtml = $this->actingAs($superadmin)->withHeaders($headers)
            ->get(route('elabel.dynamic.units.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($unitsSuperHtml, 'settings', 'Unit Pengelola Arsip');
        $this->assertStringContainsString(route('elabel.dynamic.sensitive-grants.index'), $unitsSuperHtml);

        $grantsSuperHtml = $this->actingAs($superadmin)->withHeaders($headers)
            ->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($grantsSuperHtml, 'settings', 'Izin Dokumen Sensitif');
    }

    public function test_p2_retention_and_activity_remain_available_when_reports_disabled(): void
    {
        [, $petugas, $unit] = $this->seedUnitAndUsers();
        config()->set('archives.features.reports', false);
        config()->set('archives.features.retention', true);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        $activityHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.reports.activity'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($activityHtml, 'reports', 'Riwayat Aktivitas');
        $this->assertStringNotContainsString('Rekapitulasi Arsip', $activityHtml);

        $retHtml = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.retention-reviews.index'))
            ->assertOk()
            ->getContent();
        $this->assertSingleActiveLocalNav($retHtml, 'retention', 'Tinjauan Retensi');
        $this->assertStringContainsString('Aturan Retensi (JRA)', $retHtml);
    }
}
