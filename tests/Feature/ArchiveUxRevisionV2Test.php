<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRetentionRule;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveUxRevisionV2Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.batch', true);
        config()->set('archives.features.retention', true);
        Storage::fake('local');
    }

    public function test_f01_f04_adaptive_panels_render_without_duplicate_forms_or_modals(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V2 Panel', 'singkatan' => 'BV2P']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'V2-PNL', 'nama' => 'Unit Panel V2', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'V2-RET',
            'nama' => 'Dokumen Retensi V2',
            'schema_fields' => [],
        ], $petugas);

        $rule = ArchiveRetentionRule::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'version' => 1,
            'basis' => 'Simulasi JRA V2',
            'trigger_event' => 'registered_at',
            'active_months' => 12,
            'inactive_months' => 24,
            'final_disposition' => 'permanen',
            'created_by' => $superadmin->id,
        ]);

        // F01: Layanan Arsip memakai panel adaptif berbasis container query & 1 modal keputusan
        $svcHtml = $this->actingAs($petugas)
            ->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->assertSee('data-adaptive-panel="services"', false)
            ->assertSee('arsip-panel-table', false)
            ->assertSee('arsip-panel-cards', false)
            ->getContent();
        $this->assertSame(1, substr_count($svcHtml, 'id="modalLoanDecision"'));

        // F04: Pemindahan memakai panel adaptif
        $this->actingAs($petugas)
            ->get(route('elabel.dynamic.movements.index'))
            ->assertOk()
            ->assertSee('data-adaptive-panel="movements"', false);

        // F04: Aturan Retensi memakai daftar adaptif tunggal tanpa duplikasi form pengesahan
        $rulesHtml = $this->actingAs($superadmin)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->get(route('elabel.dynamic.retention-rules.index'))
            ->assertOk()
            ->assertSee('data-adaptive-panel="retention-rules"', false)
            ->getContent();
        $approveUrl = route('elabel.dynamic.retention-rules.approve', $rule);
        $this->assertSame(1, substr_count($rulesHtml, $approveUrl));
    }

    public function test_f02_remote_search_pagination_reaches_41st_matching_item_across_125_documents(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V2 Paginate', 'singkatan' => 'BV2G']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'V2-PGA', 'nama' => 'Unit Paginate A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'V2-PGB', 'nama' => 'Unit Paginate B', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);
        app(ArchiveUnitService::class)->syncMembers($unitB, [$petugasB->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, ['kode' => 'V2PG', 'nama' => 'Jenis V2', 'schema_fields' => []], $petugasA);
        $boxA = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-V2-PG', 'kapasitas_maksimal' => 200, 'active' => true]);

        // 80 dokumen pengisi + 45 dokumen dengan kata pencarian sama "KONTRAK-SAMA" = 125 dokumen
        for ($i = 1; $i <= 80; $i++) {
            ArchiveItem::create([
                'unit_id' => $unitA->id,
                'register_no' => sprintf('REG-FILL-%04d', $i),
                'archive_type_id' => $typeA->id,
                'archive_box_id' => $boxA->id,
                'nomor_dokumen' => sprintf('FILL-%04d', $i),
                'nama_dokumen' => sprintf('Dokumen Pengisi %04d', $i),
                'tahun_dokumen' => 2024,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'lock_version' => 1,
                'status' => 'Tersedia',
            ]);
        }

        for ($j = 1; $j <= 45; $j++) {
            ArchiveItem::create([
                'unit_id' => $unitA->id,
                'register_no' => sprintf('REG-KS-%04d', $j),
                'archive_type_id' => $typeA->id,
                'archive_box_id' => $boxA->id,
                'nomor_dokumen' => sprintf('KS-%04d', $j),
                'nama_dokumen' => sprintf('KONTRAK-SAMA Paket %04d', $j),
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'lock_version' => 1,
                'status' => 'Tersedia',
            ]);
        }

        // Tambah 1 dokumen sensitif dengan kata kunci sama -> tidak boleh muncul tanpa grant
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'register_no' => 'REG-KS-SECRET',
            'archive_type_id' => $typeA->id,
            'archive_box_id' => $boxA->id,
            'nomor_dokumen' => 'KS-SECRET',
            'nama_dokumen' => 'KONTRAK-SAMA Rahasia Tanpa Izin',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'lock_version' => 1,
            'status' => 'Tersedia',
        ]);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        $p1 = $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'q' => 'KONTRAK-SAMA', 'per_page' => 20, 'page' => 1]))
            ->assertOk()
            ->assertJsonPath('meta.total', 45)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.has_more', true);

        $p2 = $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'q' => 'KONTRAK-SAMA', 'per_page' => 20, 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.has_more', true);

        $p3 = $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'q' => 'KONTRAK-SAMA', 'per_page' => 20, 'page' => 3]))
            ->assertOk()
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('meta.has_more', false);

        $allIds = array_merge(
            array_column($p1->json('data'), 'id'),
            array_column($p2->json('data'), 'id'),
            array_column($p3->json('data'), 'id')
        );
        $this->assertCount(45, $allIds);
        $this->assertCount(45, array_unique($allIds), 'Tidak boleh ada duplikasi hasil antar halaman.');

        // Hasil ke-41 berada di page 3 dan dapat dipilih tanpa mengganti kata kunci
        $this->assertCount(5, $p3->json('data'));

        // Dokumen di luar 100 pertama (REG-FILL-0001) tetap dapat ditemukan
        $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'upload', 'q' => 'REG-FILL-0001']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        // Unit B tidak melihat hasil Unit A
        $this->actingAs($petugasB)->withHeaders(['X-Archive-Unit-Id' => (string) $unitB->id])
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'q' => 'KONTRAK-SAMA']))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_f03_f05_search_filters_by_tahun_and_box_and_accessible_batch_filters(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V2 Filter', 'singkatan' => 'BV2F']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'V2-FLA', 'nama' => 'Unit Filter A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'V2-FLB', 'nama' => 'Unit Filter B', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, ['kode' => 'V2FL', 'nama' => 'Jenis Filter', 'schema_fields' => []], $petugasA);
        $box1 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-FL-1', 'kapasitas_maksimal' => 50, 'active' => true]);
        $box2 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-FL-2', 'kapasitas_maksimal' => 50, 'active' => true]);
        $boxUnitB = ArchiveBox::create(['unit_id' => $unitB->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-UNIT-B', 'kapasitas_maksimal' => 50, 'active' => true]);

        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'register_no' => 'REG-FL-2025-B1',
            'archive_type_id' => $typeA->id,
            'archive_box_id' => $box1->id,
            'nomor_dokumen' => 'FL-1',
            'nama_dokumen' => 'Dokumen Filter 2025 Box 1',
            'tahun_dokumen' => 2025,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'lock_version' => 1,
            'status' => 'Tersedia',
        ]);
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'register_no' => 'REG-FL-2026-B2',
            'archive_type_id' => $typeA->id,
            'archive_box_id' => $box2->id,
            'nomor_dokumen' => 'FL-2',
            'nama_dokumen' => 'Dokumen Filter 2026 Box 2',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'lock_version' => 1,
            'status' => 'Tersedia',
        ]);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // Filter tahun + box pada catalog.search
        $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'movement', 'tahun' => 2025, 'box_id' => $box1->id]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.register_no', 'REG-FL-2025-B1');

        // Box milik unit lain tidak mengembalikan hasil apa pun
        $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'box_id' => $boxUnitB->id]))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        // Kontrol filter Tahun & Box tampil di Layanan, Pemindahan, dan Unggah Massal
        $this->actingAs($petugasA)->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->assertSee('id="serviceSearchTahun"', false)
            ->assertSee('id="serviceSearchBox"', false)
            ->assertSee('id="serviceSearchFilterReset"', false);

        $this->actingAs($petugasA)->get(route('elabel.dynamic.movements.index'))
            ->assertOk()
            ->assertSee('id="movementSearchTahun"', false)
            ->assertSee('id="movementSearchBox"', false)
            ->assertSee('id="movementSearchFilterReset"', false);

        // F05: Label aksesibel pada filter impor dan unggah
        $this->actingAs($petugasA)->get(route('elabel.dynamic.imports.index'))
            ->assertOk()
            ->assertSee('for="filterImportBatchQ"', false)
            ->assertSee('id="filterImportBatchQ"', false)
            ->assertSee('for="filterImportBatchState"', false)
            ->assertSee('id="filterImportBatchState"', false);

        $this->actingAs($petugasA)->get(route('elabel.dynamic.uploads.index'))
            ->assertOk()
            ->assertSee('id="uploadSearchTahun"', false)
            ->assertSee('id="uploadSearchBox"', false)
            ->assertSee('for="filterUploadBatchQ"', false)
            ->assertSee('id="filterUploadBatchQ"', false)
            ->assertSee('for="filterUploadBatchKind"', false)
            ->assertSee('id="filterUploadBatchKind"', false);
    }

    public function test_f02_r1_repeated_search_alpha_beta_alpha_and_empty_queries_across_all_three_contexts(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V2.1', 'singkatan' => 'BV21']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'V21-A', 'nama' => 'Unit V2.1 A', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, ['kode' => 'V21T', 'nama' => 'Jenis V2.1', 'schema_fields' => []], $petugasA);
        $boxA = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-V21-1', 'kapasitas_maksimal' => 100, 'active' => true]);

        for ($i = 1; $i <= 45; $i++) {
            ArchiveItem::create([
                'unit_id' => $unitA->id,
                'register_no' => sprintf('REG-ALP-%04d', $i),
                'archive_type_id' => $typeA->id,
                'archive_box_id' => $boxA->id,
                'nomor_dokumen' => sprintf('ALP-%04d', $i),
                'nama_dokumen' => sprintf('Berkas alpha nomor %04d', $i),
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'lock_version' => 1,
                'status' => 'Tersedia',
            ]);
        }

        for ($j = 1; $j <= 3; $j++) {
            ArchiveItem::create([
                'unit_id' => $unitA->id,
                'register_no' => sprintf('REG-BET-%04d', $j),
                'archive_type_id' => $typeA->id,
                'archive_box_id' => $boxA->id,
                'nomor_dokumen' => sprintf('BET-%04d', $j),
                'nama_dokumen' => sprintf('Berkas beta nomor %04d', $j),
                'tahun_dokumen' => 2025,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'lock_version' => 1,
                'status' => 'Tersedia',
            ]);
        }

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        foreach (['service', 'movement', 'upload'] as $ctx) {
            // alpha -> beta -> alpha -> kosong -> alpha -> page 3
            $this->actingAs($petugasA)->withHeaders($headerA)
                ->getJson(route('elabel.dynamic.catalog.search', ['context' => $ctx, 'q' => 'alpha', 'per_page' => 20, 'page' => 1]))
                ->assertOk()
                ->assertJsonPath('meta.total', 45)
                ->assertJsonPath('meta.has_more', true);

            $this->actingAs($petugasA)->withHeaders($headerA)
                ->getJson(route('elabel.dynamic.catalog.search', ['context' => $ctx, 'q' => 'beta', 'per_page' => 20, 'page' => 1]))
                ->assertOk()
                ->assertJsonPath('meta.total', 3)
                ->assertJsonPath('meta.has_more', false);

            $this->actingAs($petugasA)->withHeaders($headerA)
                ->getJson(route('elabel.dynamic.catalog.search', ['context' => $ctx, 'q' => 'alpha', 'per_page' => 20, 'page' => 1]))
                ->assertOk()
                ->assertJsonPath('meta.total', 45)
                ->assertJsonPath('meta.has_more', true);

            $this->actingAs($petugasA)->withHeaders($headerA)
                ->getJson(route('elabel.dynamic.catalog.search', ['context' => $ctx, 'q' => '', 'per_page' => 20, 'page' => 1]))
                ->assertOk()
                ->assertJsonPath('meta.total', 48);

            $page3 = $this->actingAs($petugasA)->withHeaders($headerA)
                ->getJson(route('elabel.dynamic.catalog.search', ['context' => $ctx, 'q' => 'alpha', 'per_page' => 20, 'page' => 3]))
                ->assertOk()
                ->assertJsonPath('meta.current_page', 3)
                ->assertJsonPath('meta.has_more', false);

            $this->assertCount(5, $page3->json('data'));
        }
    }
}
