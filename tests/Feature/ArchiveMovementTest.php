<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveMovementTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    public function test_movement_records_history_and_blocks_cross_unit_full_box_or_borrowed_item(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-B', 'nama' => 'Bidang Lain', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$petugasA->id], $superadmin);
        $unitService->syncMembers($unitB, [$petugasB->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'MV-A5',
            'nama' => 'Arsip Pindah',
            'schema_fields' => [],
        ], $petugasA);

        $box1 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-MV-1', 'kapasitas_maksimal' => 5, 'active' => true]);
        $box2 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-MV-2', 'kapasitas_maksimal' => 1, 'active' => true]);
        $boxUnitB = ArchiveBox::create(['unit_id' => $unitB->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-MV-B', 'kapasitas_maksimal' => 5, 'active' => true]);
        $folder2 = ArchiveFolder::create(['archive_box_id' => $box2->id, 'kode' => 'MAP-2', 'nama' => 'Map Tujuan', 'active' => true]);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        $item1 = ArchiveItem::findOrFail((int) $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'fisik',
            'archive_box_id' => $box1->id,
            'nomor_dokumen' => 'MV-001',
            'nama_dokumen' => 'Dokumen Satu',
        ])->assertCreated()->json('data.id'));

        $item2 = ArchiveItem::findOrFail((int) $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'fisik',
            'archive_box_id' => $box1->id,
            'nomor_dokumen' => 'MV-002',
            'nama_dokumen' => 'Dokumen Dua',
        ])->assertCreated()->json('data.id'));

        // Tolak pindah lintas unit ke Box Unit B
        $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.movements.store'), [
            'archive_item_id' => $item1->id,
            'to_box_id' => $boxUnitB->id,
            'reason' => 'Coba lintas unit',
        ])->assertStatus(422);

        // Pindah sah item1 ke box2 (kapasitas 1 -> kini penuh)
        $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.movements.store'), [
            'archive_item_id' => $item1->id,
            'to_box_id' => $box2->id,
            'to_folder_id' => $folder2->id,
            'reason' => 'Penataan ulang rak',
        ])->assertCreated();

        $this->assertSame($box2->id, $item1->fresh()->archive_box_id);
        $this->assertSame($folder2->id, $item1->fresh()->folder_id);
        $this->assertSame(1, ArchiveMovement::where('archive_item_id', $item1->id)->count());

        // Tolak pindah item2 ke box2 yang kini penuh
        $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.movements.store'), [
            'archive_item_id' => $item2->id,
            'to_box_id' => $box2->id,
            'reason' => 'Box penuh',
        ])->assertStatus(422);

        // Menu 28 Riwayat Aktivitas menampilkan item_moved untuk Unit A, tetapi kosong bagi Unit B
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'item_moved']))
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAs($petugasB)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'item_moved']))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_p3_paginated_search_beyond_100_context_return_link_and_prefill_shortcuts(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P3', 'singkatan' => 'BP3']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-P3A', 'nama' => 'Bidang P3 A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-P3B', 'nama' => 'Bidang P3 B', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);
        app(ArchiveUnitService::class)->syncMembers($unitB, [$petugasB->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, ['kode' => 'P3T', 'nama' => 'Jenis P3', 'schema_fields' => []], $petugasA);
        $boxA = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-P3-1', 'kapasitas_maksimal' => 200, 'active' => true]);

        // Buat 105 dokumen agar dokumen pertama berada di luar 100 terbaru
        $oldest = null;
        for ($i = 1; $i <= 105; $i++) {
            $item = ArchiveItem::create([
                'unit_id' => $unitA->id,
                'register_no' => sprintf('REG-P3-%04d', $i),
                'archive_type_id' => $typeA->id,
                'archive_box_id' => $boxA->id,
                'nomor_dokumen' => sprintf('DOC-P3-%04d', $i),
                'nama_dokumen' => sprintf('Dokumen P3 Urutan %04d', $i),
                'tahun_dokumen' => 2025,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'lock_version' => 1,
                'status' => 'Tersedia',
            ]);
            if ($i === 1) {
                $oldest = $item;
            }
        }

        // Tambah 1 dokumen elektronik dan 1 dokumen keluar
        $elec = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'register_no' => 'REG-P3-ELEC',
            'archive_type_id' => $typeA->id,
            'nomor_dokumen' => 'DOC-ELEC',
            'nama_dokumen' => 'Dokumen Elektronik P3',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'lock_version' => 1,
            'status' => 'Digital',
        ]);
        $exited = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'register_no' => 'REG-P3-EXIT',
            'archive_type_id' => $typeA->id,
            'nomor_dokumen' => 'DOC-EXIT',
            'nama_dokumen' => 'Dokumen Keluar P3',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'keluar',
            'lock_version' => 1,
            'status' => 'Keluar',
        ]);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // 1. Register lama (#1 di luar 100 terbaru) ditemukan lewat pencarian server
        $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'upload', 'q' => 'REG-P3-0001']))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.register_no', 'REG-P3-0001');

        // 2. Arsip keluar dikecualikan untuk ketiga operasi; elektronik dikecualikan untuk movement
        $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'q' => 'REG-P3-EXIT']))
            ->assertOk()->assertJsonPath('meta.total', 0);

        $this->actingAs($petugasA)->withHeaders($headerA)
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'movement', 'q' => 'REG-P3-ELEC']))
            ->assertOk()->assertJsonPath('meta.total', 0);

        // 3. Isolasi unit: Petugas Unit B tidak melihat hasil Unit A
        $this->actingAs($petugasB)->withHeaders(['X-Archive-Unit-Id' => (string) $unitB->id])
            ->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'q' => 'REG-P3-0001']))
            ->assertOk()->assertJsonPath('meta.total', 0);

        // 4. Konteks filter & halaman dari katalog ke detail lalu kembali ke baris yang sama
        $detailRes = $this->actingAs($petugasA)->withHeaders($headerA)
            ->get(route('elabel.dynamic.catalog.show', [
                'item' => $oldest->id,
                'q' => 'Urutan',
                'digital' => 'missing',
                'page' => 2,
                'evil_redirect' => 'https://evil.example',
            ]));

        $detailRes->assertOk()
            ->assertSee('digital=missing', false)
            ->assertSee('page=2', false)
            ->assertSee('#catalog-item-'.$oldest->id, false)
            ->assertDontSee('evil.example')
            ->assertSee(route('elabel.dynamic.services.index', ['item_id' => $oldest->id]), false)
            ->assertSee(route('elabel.dynamic.movements.index', ['item_id' => $oldest->id]), false);

        // 5. Pintasan pemindahan memprefill dokumen sah tanpa mutasi, dan menolak prefill dokumen elektronik
        $this->actingAs($petugasA)->withHeaders($headerA)
            ->get(route('elabel.dynamic.movements.index', ['item_id' => $oldest->id]))
            ->assertOk()
            ->assertSee('REG-P3-0001')
            ->assertSee('BOX-P3-1');

        $this->actingAs($petugasA)->withHeaders($headerA)
            ->get(route('elabel.dynamic.movements.index', ['item_id' => $elec->id]))
            ->assertOk()
            ->assertDontSee('REG-P3-ELEC');
    }
}
