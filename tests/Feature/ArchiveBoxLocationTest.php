<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveStorageService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArchiveBoxLocationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'archives.enabled' => true,
            'archives.features.inventory' => true,
        ]);
    }

    /**
     * @return array{unit1: ArchiveUnit, unit2: ArchiveUnit, superadmin: User, adminArsip: User, room1: ArchiveRoom, rack16: ArchiveRack, type1: ArchiveType, box1: ArchiveBox}
     */
    private function seedTwoUnitFixture(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create([
            'nama' => 'BPKAD Kabupaten Donggala (Uji Lokasi)',
            'singkatan' => 'BPKAD-LOC',
        ]);

        $unit1 = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-LOC-1',
            'nama' => 'Bidang Aset Unit 1',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unit2 = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-LOC-2',
            'nama' => 'Bidang Lain Unit 2',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit1->id, $unit2->id]);
        app(ArchiveUnitService::class)->syncMembers($unit1, [$adminArsip->id], $superadmin);

        $room1 = ArchiveRoom::create([
            'unit_id' => $unit1->id,
            'kode' => 'R-03',
            'nama' => 'Ruang Arsip 03',
            'active' => true,
        ]);

        $rack16 = ArchiveRack::create([
            'room_id' => $room1->id,
            'kode' => 'LOKER_1',
            'levels' => 16,
            'active' => true,
        ]);

        $type1 = ArchiveType::create([
            'unit_id' => $unit1->id,
            'kode' => 'SKP',
            'nama' => 'SK Penghapusan',
            'icon' => 'bi-file-earmark-text',
            'is_active' => true,
        ]);

        $box1 = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $type1->id,
            'rack_id' => null,
            'shelf_no' => null,
            'nomor_box' => 'BOX-LAMA-01',
            'barcode_code' => 'BOX-LAMA-01',
            'lokasi_rak' => 'Lemari Lama',
            'tahun' => 2026,
            'kapasitas_maksimal' => 100,
            'active' => true,
            'created_by' => $superadmin->id,
        ]);

        return compact('unit1', 'unit2', 'superadmin', 'adminArsip', 'room1', 'rack16', 'type1', 'box1');
    }

    public function test_place_move_and_detach_box_with_audit_and_no_item_mutation(): void
    {
        $fx = $this->seedTwoUnitFixture();
        $actor = $fx['adminArsip'];
        $unit = $fx['unit1'];
        $room = $fx['room1'];
        $rack = $fx['rack16'];
        $box = $fx['box1'];

        $folder = ArchiveFolder::create([
            'archive_box_id' => $box->id,
            'kode' => 'MAP-01',
            'nama' => 'Map SK',
            'active' => true,
        ]);

        // Masukkan 1 dokumen internal + 1 dokumen rahasia ke box untuk memastikan tidak berubah & tidak bocor
        $internalItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'register_no' => 'REG-LOC-001',
            'archive_type_id' => $fx['type1']->id,
            'archive_box_id' => $box->id,
            'folder_id' => $folder->id,
            'nomor_dokumen' => 'DOC-001',
            'nama_dokumen' => 'SK Penghapusan 001',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'status' => 'Tersedia',
            'input_by' => $fx['superadmin']->id,
        ]);
        $secretItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'register_no' => 'REG-LOC-002',
            'archive_type_id' => $fx['type1']->id,
            'archive_box_id' => $box->id,
            'folder_id' => $folder->id,
            'nomor_dokumen' => 'DOC-SECRET',
            'nama_dokumen' => 'Dokumen Rahasia Tersembunyi',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'status' => 'Tersedia',
            'input_by' => $fx['superadmin']->id,
        ]);

        // 1. Tempatkan box lama pada tingkat 1 (batas bawah valid)
        $res1 = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 1,
                'expected_rack_id' => null,
                'expected_shelf_no' => null,
                'expected_lokasi_rak' => 'Lemari Lama',
            ]);

        $res1->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('mode', 'placed')
            ->assertJsonPath('data.barcode_code', 'BOX-LAMA-01')
            ->assertJsonPath('data.visible_items_count', 1)
            ->assertJsonPath('data.location.summary', 'R-03 / LOKER_1 / T1');

        $box->refresh();
        $this->assertSame($rack->id, (int) $box->rack_id);
        $this->assertSame(1, (int) $box->shelf_no);
        $this->assertSame('R-03 / LOKER_1 / T1', $box->lokasi_rak);
        $this->assertSame('BOX-LAMA-01', $box->nomor_box);
        $this->assertSame('BOX-LAMA-01', $box->barcode_code);
        $this->assertSame(100, (int) $box->kapasitas_maksimal);
        $this->assertSame(0, ArchiveMovement::count());

        // 2. Pindah ke tingkat 16 (batas atas valid untuk rak 16 tingkat)
        $res2 = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 16,
                'expected_rack_id' => $rack->id,
                'expected_shelf_no' => 1,
                'expected_lokasi_rak' => 'R-03 / LOKER_1 / T1',
            ]);

        $res2->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('mode', 'moved')
            ->assertJsonPath('data.location.summary', 'R-03 / LOKER_1 / T16');

        // 3. Pengiriman ulang (no-op) tidak membuat audit ganda
        $auditCountBefore = ArchiveEvent::where('action', 'box_location_updated')->where('subject_id', $box->id)->count();
        $this->assertSame(2, $auditCountBefore);

        $resNoop = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 16,
                'expected_rack_id' => $rack->id,
                'expected_shelf_no' => 16,
                'expected_lokasi_rak' => 'R-03 / LOKER_1 / T16',
            ]);

        $resNoop->assertOk()
            ->assertJsonPath('changed', false)
            ->assertJsonPath('mode', 'unchanged')
            ->assertJsonPath('data.visible_items_count', 1);
        $this->assertSame($auditCountBefore, ArchiveEvent::where('action', 'box_location_updated')->where('subject_id', $box->id)->count());

        // 4. Konsistensi tampilan Daftar Box, Detail/Lihat Ringkas, Label cetak, dan privasi (dokumen rahasia tidak bocor)
        $boxesPage = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->get(route('elabel.dynamic.unit-boxes.index'));
        $boxesPage->assertOk()
            ->assertSee('R-03 / LOKER_1 / T16')
            ->assertSee('Atur Lokasi')
            ->assertSee('1 dokumen')
            ->assertDontSee('Dokumen Rahasia Tersembunyi')
            ->assertDontSee('2 dokumen');

        $quickViewRes = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->get(route('elabel.dynamic.catalog.show', ['item' => $internalItem->id, 'format' => 'quick_view']));
        $quickViewRes->assertOk()
            ->assertSee('R-03')
            ->assertSee('LOKER_1')
            ->assertSee('Tingkat 16');

        $labelRes = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->getJson(route('elabel.dynamic.labels.print-single', $box));
        $labelRes->assertOk()
            ->assertJsonPath('data.0.barcode_code', 'BOX-LAMA-01')
            ->assertJsonPath('data.0.lokasi_ringkas', 'R-03 / LOKER_1 / T16');

        // 4b. Penurunan tingkat rak di bawah tingkat 16 dan penonaktifan rak ditolak saat box aktif berada di sana
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.racks.update', $rack), [
                '_archive_unit_id' => $unit->id,
                'levels' => 15,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['levels']);

        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.racks.update', $rack), [
                '_archive_unit_id' => $unit->id,
                'active' => false,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['active']);

        // 5. Lepas penempatan ke Tanpa rak (wajib konfirmasi eksplisit)
        $resDetachNoConfirm = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'detach',
                'expected_rack_id' => $rack->id,
                'expected_shelf_no' => 16,
                'expected_lokasi_rak' => 'R-03 / LOKER_1 / T16',
            ]);
        $resDetachNoConfirm->assertStatus(422)->assertJsonValidationErrors(['confirm_detach']);

        $resDetach = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'detach',
                'confirm_detach' => '1',
                'expected_rack_id' => $rack->id,
                'expected_shelf_no' => 16,
                'expected_lokasi_rak' => 'R-03 / LOKER_1 / T16',
            ]);
        $resDetach->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('mode', 'detached')
            ->assertJsonPath('data.location.summary', 'Belum ditempatkan');

        $box->refresh();
        $this->assertNull($box->rack_id);
        $this->assertNull($box->shelf_no);
        $this->assertNull($box->lokasi_rak);

        // Pastikan item & map tidak berubah sama sekali
        $internalItem->refresh();
        $secretItem->refresh();
        $this->assertSame($box->id, (int) $internalItem->archive_box_id);
        $this->assertSame($folder->id, (int) $internalItem->folder_id);
        $this->assertSame($box->id, (int) $secretItem->archive_box_id);
        $this->assertSame(0, ArchiveMovement::count());
    }

    public function test_rejects_invalid_shelves_inactive_targets_prohibited_fields_and_cross_unit(): void
    {
        $fx = $this->seedTwoUnitFixture();
        $actor = $fx['adminArsip'];
        $unit1 = $fx['unit1'];
        $unit2 = $fx['unit2'];
        $room1 = $fx['room1'];
        $rack16 = $fx['rack16'];
        $box1 = $fx['box1'];

        $inactiveRoom = ArchiveRoom::create([
            'unit_id' => $unit1->id,
            'kode' => 'R-OFF',
            'nama' => 'Ruangan Nonaktif',
            'active' => false,
        ]);
        $rackInInactiveRoom = ArchiveRack::create([
            'room_id' => $inactiveRoom->id,
            'kode' => 'RAK-OFF-RM',
            'levels' => 4,
            'active' => true,
        ]);
        $inactiveRack = ArchiveRack::create([
            'room_id' => $room1->id,
            'kode' => 'RAK-NONAKTIF',
            'levels' => 4,
            'active' => false,
        ]);
        $roomUnit2 = ArchiveRoom::create([
            'unit_id' => $unit2->id,
            'kode' => 'R-U2',
            'nama' => 'Ruangan Unit 2',
            'active' => true,
        ]);
        $rackUnit2 = ArchiveRack::create([
            'room_id' => $roomUnit2->id,
            'kode' => 'RAK-U2',
            'levels' => 5,
            'active' => true,
        ]);

        $basePayload = [
            '_archive_unit_id' => $unit1->id,
            'placement_mode' => 'rack',
            'room_id' => $room1->id,
            'rack_id' => $rack16->id,
            'expected_rack_id' => null,
            'expected_shelf_no' => null,
            'expected_lokasi_rak' => 'Lemari Lama',
        ];

        // Tingkat 0 & tingkat 17 ditolak, tingkat kosong ditolak (tidak auto-pilih tingkat 1)
        foreach ([0, 17, null] as $badShelf) {
            $this->actingAs($actor)
                ->withSession(['active_archive_unit_id' => $unit1->id])
                ->patchJson(route('elabel.dynamic.unit-boxes.location', $box1), array_merge($basePayload, ['shelf_no' => $badShelf]))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['shelf_no']);
        }

        // Rak nonaktif ditolak
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box1), array_merge($basePayload, [
                'rack_id' => $inactiveRack->id,
                'shelf_no' => 1,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rack_id']);

        // Ruangan nonaktif ditolak
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box1), array_merge($basePayload, [
                'room_id' => $inactiveRoom->id,
                'rack_id' => $rackInInactiveRoom->id,
                'shelf_no' => 1,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['room_id']);

        // Rak lintas unit ditolak
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box1), array_merge($basePayload, [
                'room_id' => $roomUnit2->id,
                'rack_id' => $rackUnit2->id,
                'shelf_no' => 1,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rack_id']);

        // Manipulasi field lain (nomor_box, barcode_code, kapasitas_maksimal) ditolak
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box1), array_merge($basePayload, [
                'shelf_no' => 2,
                'nomor_box' => 'HACKED-BOX',
                'kapasitas_maksimal' => 9999,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nomor_box', 'kapasitas_maksimal']);

        // Buat box baru di rak nonaktif juga ditolak
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->postJson(route('elabel.dynamic.unit-boxes.store'), [
                '_archive_unit_id' => $unit1->id,
                'archive_type_id' => $fx['type1']->id,
                'rack_id' => $inactiveRack->id,
                'shelf_no' => 1,
                'nomor_box' => 'BOX-NEW-OFF',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rack_id']);

        // Box di unit lain ditolak 403
        $typeUnit2 = ArchiveType::create([
            'unit_id' => $unit2->id,
            'kode' => 'T2',
            'nama' => 'Jenis Unit 2',
            'is_active' => true,
        ]);
        $boxUnit2 = ArchiveBox::create([
            'unit_id' => $unit2->id,
            'archive_type_id' => $typeUnit2->id,
            'nomor_box' => 'BOX-UNIT-2',
            'barcode_code' => 'BOX-UNIT-2',
            'kapasitas_maksimal' => 50,
            'active' => true,
            'created_by' => $fx['superadmin']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $boxUnit2), array_merge($basePayload, ['shelf_no' => 1]))
            ->assertStatus(403);

        // Pastikan keterangan lama box1 tetap utuh
        $box1->refresh();
        $this->assertNull($box1->rack_id);
        $this->assertSame('Lemari Lama', $box1->lokasi_rak);
    }

    public function test_stale_snapshot_and_open_stock_opname_block_update_even_when_inventory_flag_off(): void
    {
        $fx = $this->seedTwoUnitFixture();
        $actor = $fx['adminArsip'];
        $unit = $fx['unit1'];
        $room = $fx['room1'];
        $rack = $fx['rack16'];
        $box = $fx['box1'];

        // Petugas A menempatkan ke tingkat 3
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 3,
                'expected_rack_id' => null,
                'expected_shelf_no' => null,
                'expected_lokasi_rak' => 'Lemari Lama',
            ])
            ->assertOk();

        // Petugas B mengirim formulir usang (masih membawa snapshot lama Lemari Lama) -> 409 Conflict
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 8,
                'expected_rack_id' => null,
                'expected_shelf_no' => null,
                'expected_lokasi_rak' => 'Lemari Lama',
            ])
            ->assertStatus(409);

        $box->refresh();
        $this->assertSame(3, (int) $box->shelf_no);

        // Buka sesi Stock Opname pada box ini: uji saat sakelar inventory ON dan OFF (F07)
        $inventory = ArchiveInventory::create([
            'unit_id' => $unit->id,
            'archive_box_id' => $box->id,
            'kode' => 'SO-TEST-001',
            'state' => ArchiveInventory::STATE_OPEN,
            'active_box_id' => $box->id,
            'expected_box_snapshot' => ['nomor_box' => $box->nomor_box],
            'started_by' => $actor->id,
            'started_at' => now()->utc(),
            'lock_version' => 1,
        ]);

        $flag = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class);
        config(['archives.features.inventory' => true]);
        $this->assertTrue($flag->isInventoryEnabled());

        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 5,
                'expected_rack_id' => $rack->id,
                'expected_shelf_no' => 3,
                'expected_lokasi_rak' => 'R-03 / LOKER_1 / T3',
            ])
            ->assertStatus(409);

        config(['archives.features.inventory' => false]);
        $this->assertFalse($flag->isInventoryEnabled());

        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 5,
                'expected_rack_id' => $rack->id,
                'expected_shelf_no' => 3,
                'expected_lokasi_rak' => 'R-03 / LOKER_1 / T3',
            ])
            ->assertStatus(409);

        // Setelah sesi Stock Opname ditutup, perubahan lokasi diperbolehkan lagi
        $inventory->update([
            'state' => ArchiveInventory::STATE_CLOSED,
            'active_box_id' => null,
            'closed_by' => $actor->id,
            'closed_at' => now()->utc(),
        ]);

        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 5,
                'expected_rack_id' => $rack->id,
                'expected_shelf_no' => 3,
                'expected_lokasi_rak' => 'R-03 / LOKER_1 / T3',
            ])
            ->assertOk()
            ->assertJsonPath('data.location.summary', 'R-03 / LOKER_1 / T5');
    }

    public function test_audit_failure_rolls_back_box_location_update_and_revoked_actor_is_denied(): void
    {
        $fx = $this->seedTwoUnitFixture();
        $unit = $fx['unit1'];
        $room = $fx['room1'];
        $rack = $fx['rack16'];
        $box = $fx['box1'];

        $failingLogger = $this->createMock(ArchiveEventLogger::class);
        $failingLogger->method('log')->willThrowException(new \RuntimeException('Audit storage unavailable'));

        $service = new ArchiveStorageService($failingLogger);

        try {
            $service->updateBoxLocation($unit, $box, [
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 4,
                'expected_rack_id' => null,
                'expected_shelf_no' => null,
                'expected_lokasi_rak' => 'Lemari Lama',
            ], $fx['adminArsip']);
            $this->fail('Seharusnya melempar pengecualian saat audit gagal.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Audit storage unavailable', $e->getMessage());
        }

        // Transaksi dibatalkan: box tetap pada lokasi lama
        $box->refresh();
        $this->assertNull($box->rack_id);
        $this->assertNull($box->shelf_no);
        $this->assertSame('Lemari Lama', $box->lokasi_rak);

        // Cabut penugasan Admin Arsip -> 403
        DB::table('archive_unit_users')
            ->where('unit_id', $unit->id)
            ->where('user_id', $fx['adminArsip']->id)
            ->delete();

        $this->actingAs($fx['adminArsip'])
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 4,
                'expected_rack_id' => null,
                'expected_shelf_no' => null,
                'expected_lokasi_rak' => 'Lemari Lama',
            ])
            ->assertStatus(403);

        // Pengguna OPD tanpa hak -> ditolak oleh middleware role (redirect home) dan policy updateLocation=false
        $opdUser = User::factory()->create(['role' => UserRole::OPD]);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($opdUser)->allows('updateLocation', $box));
        $this->actingAs($opdUser)
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => 4,
                'expected_rack_id' => null,
                'expected_shelf_no' => null,
                'expected_lokasi_rak' => 'Lemari Lama',
            ])
            ->assertRedirect(route('home'));
    }

    public function test_web_validation_error_reopens_box_location_modal_with_old_input(): void
    {
        $fx = $this->seedTwoUnitFixture();
        $actor = $fx['adminArsip'];
        $unit = $fx['unit1'];
        $room = $fx['room1'];
        $rack = $fx['rack16'];
        $box = $fx['box1'];

        $response = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->from(route('elabel.dynamic.unit-boxes.index'))
            ->patch(route('elabel.dynamic.unit-boxes.location', $box), [
                '_archive_unit_id' => $unit->id,
                'placement_mode' => 'rack',
                'room_id' => $room->id,
                'rack_id' => $rack->id,
                'shelf_no' => '',
                'expected_rack_id' => '',
                'expected_shelf_no' => '',
                'expected_lokasi_rak' => 'Lemari Lama',
            ]);

        $response->assertRedirect(route('elabel.dynamic.unit-boxes.index'))
            ->assertSessionHas('location_edit_box_id', $box->id)
            ->assertSessionHasErrors(['shelf_no'], null, 'boxLocation');

        // F03: Setelah redirect, formulir Tambah Box tidak boleh mewarisi rack_id dari Atur Lokasi
        $page = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->get(route('elabel.dynamic.unit-boxes.index'));
        $page->assertOk();
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/id="boxRackSelect"[^>]*>.*?<option value=""[^>]*>-- Tanpa Rak --<\/option>/s', $html);
        $this->assertDoesNotMatchRegularExpression('/id="boxRackSelect"[\s\S]*?<option value="'.$rack->id.'"[^>]*selected/i', $html);

        // F03: Tambah Box dengan rack_id tanpa shelf_no ditolak (tidak diam-diam memakai tingkat 1)
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit->id])
            ->postJson(route('elabel.dynamic.unit-boxes.store'), [
                '_archive_unit_id' => $unit->id,
                'archive_type_id' => $fx['type1']->id,
                'rack_id' => $rack->id,
                'shelf_no' => '',
                'nomor_box' => 'BOX-NO-SHELF',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['shelf_no']);
    }

    public function test_f01_inconsistent_cross_unit_rack_and_f04_trimmed_legacy_text_and_token(): void
    {
        $fx = $this->seedTwoUnitFixture();
        $actor = $fx['adminArsip'];
        $unit1 = $fx['unit1'];
        $unit2 = $fx['unit2'];
        $room1 = $fx['room1'];
        $rack16 = $fx['rack16'];

        // F04: Keterangan lama berspasi tepi tidak memicu 409 palsu saat TrimStrings berjalan
        $spacedBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $fx['type1']->id,
            'rack_id' => null,
            'shelf_no' => null,
            'nomor_box' => 'BOX-SPASI-01',
            'barcode_code' => 'BOX-SPASI-01',
            'lokasi_rak' => ' Lemari Lama ',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $spacedBox), [
                '_archive_unit_id' => $unit1->id,
                'placement_mode' => 'rack',
                'room_id' => $room1->id,
                'rack_id' => $rack16->id,
                'shelf_no' => 2,
                'expected_rack_id' => null,
                'expected_shelf_no' => null,
                'expected_lokasi_rak' => ' Lemari Lama ',
            ])
            ->assertOk()
            ->assertJsonPath('data.location.summary', 'R-03 / LOKER_1 / T2');

        // F01: Relasi lintas unit tidak boleh membocorkan kode ruangan/rak asing ke HTML atau JSON
        $foreignRoom = ArchiveRoom::create([
            'unit_id' => $unit2->id,
            'kode' => 'R-ASING-99',
            'nama' => 'Ruangan Unit Asing',
            'active' => true,
        ]);
        $foreignRack = ArchiveRack::create([
            'room_id' => $foreignRoom->id,
            'kode' => 'RAK-ASING-99',
            'levels' => 4,
            'active' => true,
        ]);

        $corruptBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $fx['type1']->id,
            'rack_id' => $foreignRack->id,
            'shelf_no' => 1,
            'nomor_box' => 'BOX-CORRUPT-U1',
            'barcode_code' => 'BOX-CORRUPT-U1',
            'lokasi_rak' => 'R-ASING-99 / RAK-ASING-99 / T1',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $htmlRes = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->get(route('elabel.dynamic.unit-boxes.index'));
        $htmlRes->assertOk()
            ->assertSee('Lokasi perlu diatur ulang')
            ->assertDontSee('R-ASING-99')
            ->assertDontSee('RAK-ASING-99')
            ->assertDontSee('Ruangan Unit Asing');

        $jsonRes = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->getJson(route('elabel.dynamic.unit-boxes.index'));
        $jsonRes->assertOk();
        $corruptJson = collect($jsonRes->json('data'))->firstWhere('id', $corruptBox->id);
        $this->assertSame('Lokasi perlu diatur ulang', $corruptJson['location']['summary']);

        // Box dengan relasi rusak tetap bisa diperbaiki menggunakan expected_location_token
        $token = app(ArchiveStorageService::class)->locationSnapshotToken($corruptBox);
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $corruptBox), [
                '_archive_unit_id' => $unit1->id,
                'placement_mode' => 'rack',
                'room_id' => $room1->id,
                'rack_id' => $rack16->id,
                'shelf_no' => 4,
                'expected_location_token' => $token,
            ])
            ->assertOk()
            ->assertJsonPath('data.location.summary', 'R-03 / LOKER_1 / T4');

        // Token usang ditolak 409 walau pada detik yang sama
        $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $corruptBox), [
                '_archive_unit_id' => $unit1->id,
                'placement_mode' => 'rack',
                'room_id' => $room1->id,
                'rack_id' => $rack16->id,
                'shelf_no' => 6,
                'expected_location_token' => $token,
            ])
            ->assertStatus(409);

        // F01-R1 (Bagian 1): Riwayat Aktivitas JSON tidak membocorkan kode ruangan/rak asing pada old_data
        $activityRes = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->getJson(route('elabel.dynamic.reports.activity', ['action' => 'box_location_updated']));
        $activityRes->assertOk();
        $activityBody = $activityRes->getContent();
        $this->assertStringNotContainsString('R-ASING-99', $activityBody);
        $this->assertStringNotContainsString('RAK-ASING-99', $activityBody);
        $latestEv = collect($activityRes->json('data'))->firstWhere('subject_id', $corruptBox->id);
        $this->assertNotNull($latestEv);
        $this->assertTrue((bool) ($latestEv['old_data']['location_inconsistent'] ?? false));
        $this->assertNull($latestEv['old_data']['room_id']);
        $this->assertNull($latestEv['old_data']['rack_id']);
        $this->assertSame('R-03 / LOKER_1 / T4', $latestEv['new_data']['lokasi_rak']);

        // F01-R1: Event historis lama dengan payload lintas unit juga disaring saat dibaca tanpa mengubah baris DB
        $legacyForeignEvent = ArchiveEvent::create([
            'unit_id' => $unit1->id,
            'actor_id' => $actor->id,
            'action' => 'box_location_updated',
            'subject_type' => ArchiveBox::class,
            'subject_id' => $corruptBox->id,
            'old_data' => [
                'room_id' => $foreignRoom->id,
                'rack_id' => $foreignRack->id,
                'room_kode' => 'R-ASING-99',
                'rack_kode' => 'RAK-ASING-99',
                'shelf_no' => 1,
                'lokasi_rak' => 'R-ASING-99 / RAK-ASING-99 / T1',
            ],
            'new_data' => [
                'room_id' => $room1->id,
                'rack_id' => $rack16->id,
                'room_kode' => 'R-03',
                'rack_kode' => 'LOKER_1',
                'shelf_no' => 4,
                'lokasi_rak' => 'R-03 / LOKER_1 / T4',
            ],
            'occurred_at' => now()->utc(),
        ]);

        $activityAfterLegacy = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->getJson(route('elabel.dynamic.reports.activity', ['action' => 'box_location_updated']));
        $activityAfterLegacy->assertOk();
        $this->assertStringNotContainsString('R-ASING-99', $activityAfterLegacy->getContent());
        $this->assertStringNotContainsString('RAK-ASING-99', $activityAfterLegacy->getContent());
        // Baris DB asli tetap utuh (tidak dimodifikasi massal)
        $legacyForeignEvent->refresh();
        $this->assertSame('R-ASING-99', $legacyForeignEvent->old_data['room_kode']);
    }

    public function test_f01_r1_cross_unit_archive_type_is_neutralized_and_f03_r1_create_box_shelf_starts_empty(): void
    {
        $fx = $this->seedTwoUnitFixture();
        $actor = $fx['adminArsip'];
        $unit1 = $fx['unit1'];
        $unit2 = $fx['unit2'];
        $room1 = $fx['room1'];
        $rack16 = $fx['rack16'];

        $foreignType = ArchiveType::create([
            'unit_id' => $unit2->id,
            'kode' => 'ASING-TYPE-99',
            'nama' => 'Jenis Arsip Unit Asing',
            'is_active' => true,
        ]);

        $boxWithForeignType = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $foreignType->id,
            'rack_id' => $rack16->id,
            'shelf_no' => 2,
            'nomor_box' => 'BOX-TYPE-ASING',
            'barcode_code' => 'BOX-TYPE-ASING',
            'lokasi_rak' => 'R-03 / LOKER_1 / T2',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        // 1. HTML Daftar Box + F03-R1: tingkat awal Tambah Box harus kosong (tidak otomatis 1)
        $htmlRes = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->get(route('elabel.dynamic.unit-boxes.index'));
        $htmlRes->assertOk()
            ->assertSee('Jenis arsip perlu ditinjau')
            ->assertDontSee('ASING-TYPE-99')
            ->assertDontSee('Jenis Arsip Unit Asing');
        $this->assertMatchesRegularExpression('/id="boxShelfNoInput"[^>]*value=""/s', $htmlRes->getContent());

        // 2. JSON Daftar Box
        $listJson = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->getJson(route('elabel.dynamic.unit-boxes.index'));
        $listJson->assertOk();
        $this->assertStringNotContainsString('ASING-TYPE-99', $listJson->getContent());
        $this->assertStringNotContainsString('Jenis Arsip Unit Asing', $listJson->getContent());
        $row = collect($listJson->json('data'))->firstWhere('id', $boxWithForeignType->id);
        $this->assertNull($row['archive_type']['id']);
        $this->assertNull($row['archive_type']['kode']);
        $this->assertSame('Jenis arsip perlu ditinjau', $row['archive_type']['nama']);

        // 3. PATCH berubah & PATCH tanpa perubahan (no-op) tetap netral
        $token = app(ArchiveStorageService::class)->locationSnapshotToken($boxWithForeignType);
        $patchChanged = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $boxWithForeignType), [
                '_archive_unit_id' => $unit1->id,
                'placement_mode' => 'rack',
                'room_id' => $room1->id,
                'rack_id' => $rack16->id,
                'shelf_no' => 16,
                'expected_location_token' => $token,
            ]);
        $patchChanged->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('data.archive_type.id', null)
            ->assertJsonPath('data.archive_type.nama', 'Jenis arsip perlu ditinjau');
        $this->assertStringNotContainsString('Jenis Arsip Unit Asing', $patchChanged->getContent());

        $token2 = app(ArchiveStorageService::class)->locationSnapshotToken($boxWithForeignType->fresh());
        $patchNoop = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->patchJson(route('elabel.dynamic.unit-boxes.location', $boxWithForeignType), [
                '_archive_unit_id' => $unit1->id,
                'placement_mode' => 'rack',
                'room_id' => $room1->id,
                'rack_id' => $rack16->id,
                'shelf_no' => 16,
                'expected_location_token' => $token2,
            ]);
        $patchNoop->assertOk()
            ->assertJsonPath('changed', false)
            ->assertJsonPath('data.archive_type.id', null)
            ->assertJsonPath('data.archive_type.nama', 'Jenis arsip perlu ditinjau');

        // 4. Halaman Label & JSON cetak label tunggal juga netral
        $labelsHtml = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->get(route('elabel.dynamic.labels.index'));
        $labelsHtml->assertOk()
            ->assertDontSee('ASING-TYPE-99')
            ->assertDontSee('Jenis Arsip Unit Asing')
            ->assertSee('Jenis arsip perlu ditinjau');

        $printJson = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->getJson(route('elabel.dynamic.labels.print-single', $boxWithForeignType));
        $printJson->assertOk()
            ->assertJsonPath('data.0.archive_type_kode', '-')
            ->assertJsonPath('data.0.archive_type_nama', 'Jenis arsip perlu ditinjau');
        $this->assertStringNotContainsString('ASING-TYPE-99', $printJson->getContent());

        // 5. F03-R1: Tambah Box tanpa rak menyimpan shelf_no=null & save_and_add mempertahankan shelf_no=null
        $createNoRack = $this->actingAs($actor)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->post(route('elabel.dynamic.unit-boxes.store'), [
                '_archive_unit_id' => $unit1->id,
                'archive_type_id' => $fx['type1']->id,
                'rack_id' => '',
                'shelf_no' => '',
                'nomor_box' => 'BOX-TANPA-RAK-R2',
                'save_and_add' => '1',
            ]);
        $createNoRack->assertRedirect(route('elabel.dynamic.unit-boxes.index'))
            ->assertSessionHas('location_modal_preserve', static fn (array $p): bool => array_key_exists('shelf_no', $p) && $p['shelf_no'] === null && $p['rack_id'] === null);
        $createdBox = ArchiveBox::where('nomor_box', 'BOX-TANPA-RAK-R2')->firstOrFail();
        $this->assertNull($createdBox->rack_id);
        $this->assertNull($createdBox->shelf_no);
    }
}
