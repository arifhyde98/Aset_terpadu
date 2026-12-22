<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveLocationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    public function test_location_hierarchy_uniqueness_occupied_guards_and_cross_unit_isolation(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);

        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-B', 'nama' => 'Bidang Anggaran', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$petugasA->id], $superadmin);
        $unitService->syncMembers($unitB, [$petugasB->id], $superadmin);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];
        $headerB = ['X-Archive-Unit-Id' => (string) $unitB->id];

        // 1. Tambah Ruangan di Unit A & cek kode unik per unit
        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->postJson(route('elabel.dynamic.rooms.store'), ['kode' => 'R-01', 'nama' => 'Ruang Aset'])
            ->assertCreated();

        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->postJson(route('elabel.dynamic.rooms.store'), ['kode' => 'R-01', 'nama' => 'Duplikat'])
            ->assertStatus(422);

        // Kode sama di Unit B tetap boleh
        $this->actingAs($petugasB)
            ->withHeaders($headerB)
            ->postJson(route('elabel.dynamic.rooms.store'), ['kode' => 'R-01', 'nama' => 'Ruang Anggaran'])
            ->assertCreated();

        $roomA = ArchiveRoom::where('unit_id', $unitA->id)->where('kode', 'R-01')->firstOrFail();

        // 2. Tambah Rak di Ruangan Unit A
        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->postJson(route('elabel.dynamic.racks.store'), ['room_id' => $roomA->id, 'kode' => 'RAK-A', 'levels' => 4])
            ->assertCreated();

        $rackA = ArchiveRack::where('room_id', $roomA->id)->where('kode', 'RAK-A')->firstOrFail();

        // Ruangan yang masih berisi rak aktif tidak dapat dinonaktifkan atau dihapus
        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->patchJson(route('elabel.dynamic.rooms.update', $roomA), ['active' => false])
            ->assertStatus(422);

        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->deleteJson(route('elabel.dynamic.rooms.destroy', $roomA))
            ->assertStatus(422);

        // 3. Buat Box pada Rak A tingkat 3 & Map di dalamnya
        $typeA = ArchiveType::create(['unit_id' => $unitA->id, 'kode' => 'LOC-A', 'nama' => 'Arsip A', 'is_active' => true]);
        $boxA = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => $rackA->id,
            'shelf_no' => 3,
            'nomor_box' => 'BOX-LOC-001',
            'barcode_code' => 'BOX-LOC-001',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        // Rak yang ditempati box tingkat 3 tidak boleh diturunkan menjadi 2 tingkat atau dinonaktifkan
        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->patchJson(route('elabel.dynamic.racks.update', $rackA), ['levels' => 2])
            ->assertStatus(422);

        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->patchJson(route('elabel.dynamic.racks.update', $rackA), ['active' => false])
            ->assertStatus(422);

        // Tambah Map pada Box A & uji kode unik dalam box
        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->postJson(route('elabel.dynamic.folders.store'), ['archive_box_id' => $boxA->id, 'kode' => 'MAP-01', 'nama' => 'Map Satu'])
            ->assertCreated();

        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->postJson(route('elabel.dynamic.folders.store'), ['archive_box_id' => $boxA->id, 'kode' => 'MAP-01', 'nama' => 'Map Duplikat'])
            ->assertStatus(422);

        $folderA = ArchiveFolder::where('archive_box_id', $boxA->id)->where('kode', 'MAP-01')->firstOrFail();

        // 4. Isolasi lintas unit: Petugas Unit B tidak dapat membuat/mengubah lokasi milik Unit A
        $this->actingAs($petugasB)
            ->withHeaders($headerB)
            ->postJson(route('elabel.dynamic.racks.store'), ['room_id' => $roomA->id, 'kode' => 'RAK-B', 'levels' => 3])
            ->assertStatus(422);

        $this->actingAs($petugasB)
            ->withHeaders($headerB)
            ->patchJson(route('elabel.dynamic.folders.update', $folderA), ['nama' => 'Dibajak B'])
            ->assertStatus(422);

        // Menu 13 Label hanya menampilkan box milik unit masing-masing
        $this->actingAs($petugasA)->get(route('elabel.dynamic.labels.index'))->assertOk()->assertSee('BOX-LOC-001');
        $this->actingAs($petugasB)->get(route('elabel.dynamic.labels.index'))->assertOk()->assertDontSee('BOX-LOC-001');
    }

    public function test_storage_settings_enforces_system_upload_cap_and_feature_flag_blocks_when_off(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $systemMax = (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // Melebihi batas sistem -> ditolak 422
        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->putJson(route('elabel.dynamic.storage-settings.update'), [
                'capacity_default' => 80,
                'label_format' => 'standard',
                'max_upload_bytes' => $systemMax + 1024,
            ])
            ->assertStatus(422);

        // Di bawah batas sistem -> berhasil
        $this->actingAs($petugasA)
            ->withHeaders($headerA)
            ->putJson(route('elabel.dynamic.storage-settings.update'), [
                'capacity_default' => 80,
                'label_format' => 'compact',
                'max_upload_bytes' => 5 * 1024 * 1024,
            ])
            ->assertOk()
            ->assertJsonPath('data.capacity_default', 80)
            ->assertJsonPath('data.label_format', 'compact');

        // Saat sakelar fitur mati, seluruh rute baru A3 mengembalikan 404
        config()->set('archives.enabled', false);
        foreach ([
            'elabel.dynamic.categories.index',
            'elabel.dynamic.rooms.index',
            'elabel.dynamic.racks.index',
            'elabel.dynamic.folders.index',
            'elabel.dynamic.labels.index',
            'elabel.dynamic.forms.index',
            'elabel.dynamic.storage-settings.index',
        ] as $routeName) {
            $this->actingAs($superadmin)->get(route($routeName))->assertNotFound();
        }
    }
}
