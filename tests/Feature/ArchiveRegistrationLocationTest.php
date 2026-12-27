<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveRegistrationLocationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedRegistrationFixture(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $officer = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Uji P2', 'singkatan' => 'BPKAD-P2']);

        $unit1 = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P2-1',
            'nama' => 'Bidang Aset P2',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unit2 = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P2-2',
            'nama' => 'Bidang Lain P2',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit1->id, $unit2->id]);
        app(ArchiveUnitService::class)->syncMembers($unit1, [$officer->id], $superadmin);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($unit1, [
            'kode' => 'SKP-P2',
            'nama' => 'SK Penghapusan',
            'schema_fields' => [],
        ], $officer);
        $typeB = $typeService->createType($unit1, [
            'kode' => 'BAP-P2',
            'nama' => 'Berita Acara Pemeriksaan',
            'schema_fields' => [],
        ], $officer);
        $typeUnit2 = $typeService->createType($unit2, [
            'kode' => 'U2-P2',
            'nama' => 'Jenis Unit 2',
            'schema_fields' => [],
        ], $superadmin);

        $room = ArchiveRoom::create([
            'unit_id' => $unit1->id,
            'kode' => 'R-03',
            'nama' => 'Ruang Arsip 03',
            'active' => true,
        ]);
        $rack = ArchiveRack::create([
            'room_id' => $room->id,
            'kode' => 'LOKER_1',
            'levels' => 16,
            'active' => true,
        ]);

        $placedBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => $rack->id,
            'shelf_no' => 5,
            'nomor_box' => 'BOX-P2-RAK',
            'barcode_code' => 'BOX-P2-RAK',
            'lokasi_rak' => 'R-03 / LOKER_1 / T5',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $legacyBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => null,
            'shelf_no' => null,
            'nomor_box' => 'BOX-P2-LAMA',
            'barcode_code' => 'BOX-P2-LAMA',
            'lokasi_rak' => 'Lemari Besi Lama',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $unplacedBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => null,
            'shelf_no' => null,
            'nomor_box' => 'BOX-P2-KOSONG',
            'barcode_code' => 'BOX-P2-KOSONG',
            'lokasi_rak' => null,
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $inactiveBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $typeA->id,
            'nomor_box' => 'BOX-P2-NONAKTIF',
            'barcode_code' => 'BOX-P2-NONAKTIF',
            'kapasitas_maksimal' => 50,
            'active' => false,
        ]);

        $otherUnitBox = ArchiveBox::create([
            'unit_id' => $unit2->id,
            'archive_type_id' => $typeUnit2->id,
            'nomor_box' => 'BOX-UNIT-LAIN',
            'barcode_code' => 'BOX-UNIT-LAIN',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $activeFolder = ArchiveFolder::create([
            'archive_box_id' => $placedBox->id,
            'kode' => 'MAP-AKTIF',
            'nama' => 'Map Aktif',
            'active' => true,
        ]);
        $inactiveFolder = ArchiveFolder::create([
            'archive_box_id' => $placedBox->id,
            'kode' => 'MAP-NONAKTIF',
            'nama' => 'Map Nonaktif',
            'active' => false,
        ]);

        // Dokumen rahasia di dalam box tidak boleh membocorkan isi/kapasitas pada payload registrasi
        ArchiveItem::create([
            'unit_id' => $unit1->id,
            'register_no' => 'REG-P2-SEC',
            'archive_type_id' => $typeA->id,
            'archive_box_id' => $placedBox->id,
            'nomor_dokumen' => 'DOC-RAHASIA-P2',
            'nama_dokumen' => 'Dokumen Sensitif P2',
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'status' => 'Tersedia',
            'input_by' => $superadmin->id,
        ]);

        return compact(
            'superadmin',
            'officer',
            'unit1',
            'unit2',
            'typeA',
            'typeB',
            'room',
            'rack',
            'placedBox',
            'legacyBox',
            'unplacedBox',
            'inactiveBox',
            'otherUnitBox',
            'activeFolder',
            'inactiveFolder'
        );
    }

    public function test_register_create_renders_verified_legacy_and_unplaced_locations_without_privacy_leaks(): void
    {
        $fx = $this->seedRegistrationFixture();
        $officer = $fx['officer'];
        $unit1 = $fx['unit1'];

        $res = $this->actingAs($officer)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->get(route('elabel.dynamic.register.create'));

        $res->assertOk()
            ->assertSee('Penyimpanan Fisik')
            ->assertSee('Semua lokasi')
            ->assertSee('Belum ditempatkan')
            ->assertSee('BOX-P2-RAK')
            ->assertSee('R-03 / LOKER_1 / T5')
            ->assertSee('BOX-P2-LAMA')
            ->assertSee('Keterangan lama: Lemari Besi Lama (belum di rak)')
            ->assertSee('BOX-P2-KOSONG')
            ->assertDontSee('BOX-P2-NONAKTIF')
            ->assertDontSee('BOX-UNIT-LAIN')
            ->assertDontSee('MAP-NONAKTIF')
            ->assertDontSee('Dokumen Sensitif P2');

        // Endpoint refresh JSON menggunakan rute register.create tanpa rute baru
        $jsonRes = $this->actingAs($officer)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit1->id])
            ->getJson(route('elabel.dynamic.register.create', ['format' => 'location_options']));

        $jsonRes->assertOk()
            ->assertJsonPath('unit_id', $unit1->id);

        $boxes = collect($jsonRes->json('boxes'));
        $this->assertCount(3, $boxes);

        $placed = $boxes->firstWhere('id', $fx['placedBox']->id);
        $this->assertTrue($placed['has_verified_rack']);
        $this->assertSame('R-03 → LOKER_1 → Tingkat 5 → BOX-P2-RAK', $placed['location_path']);
        $this->assertCount(1, $placed['folders']);
        $this->assertSame('MAP-AKTIF', $placed['folders'][0]['kode']);
        $this->assertArrayNotHasKey('items_count', $placed);
        $this->assertArrayNotHasKey('kapasitas_maksimal', $placed);

        $legacy = $boxes->firstWhere('id', $fx['legacyBox']->id);
        $this->assertFalse($legacy['has_verified_rack']);
        $this->assertSame('Lemari Besi Lama', $legacy['legacy_location']);
    }

    public function test_register_create_query_count_stays_constant_between_1_and_25_boxes(): void
    {
        $fx = $this->seedRegistrationFixture();
        $officer = $fx['officer'];
        $unit1 = $fx['unit1'];

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($officer)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->get(route('elabel.dynamic.register.create'))
            ->assertOk();
        $baselineQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Tambahkan 25 box aktif dengan map masing-masing
        for ($i = 1; $i <= 25; $i++) {
            $b = ArchiveBox::create([
                'unit_id' => $unit1->id,
                'archive_type_id' => $fx['typeA']->id,
                'rack_id' => $fx['rack']->id,
                'shelf_no' => (($i - 1) % 16) + 1,
                'nomor_box' => sprintf('BOX-SCALE-%02d', $i),
                'barcode_code' => sprintf('BOX-SCALE-%02d', $i),
                'lokasi_rak' => 'R-03 / LOKER_1 / T'.((($i - 1) % 16) + 1),
                'kapasitas_maksimal' => 50,
                'active' => true,
            ]);
            ArchiveFolder::create([
                'archive_box_id' => $b->id,
                'kode' => sprintf('M-%02d', $i),
                'nama' => "Map {$i}",
                'active' => true,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($officer)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->get(route('elabel.dynamic.register.create'))
            ->assertOk();
        $scaledQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($baselineQueries, $scaledQueries, 'Jumlah kueri register.create tidak boleh bertambah per baris box.');
    }

    public function test_register_accepts_unplaced_box_rejects_wrong_type_or_folder_and_recovers_old_input(): void
    {
        $fx = $this->seedRegistrationFixture();
        $officer = $fx['officer'];
        $unit1 = $fx['unit1'];
        $headers = ['X-Archive-Unit-Id' => (string) $unit1->id];

        // 1. Box lama tanpa rak tetap sah digunakan bila jenis & unit cocok
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $fx['typeA']->id,
            'medium' => 'fisik',
            'archive_box_id' => $fx['legacyBox']->id,
            'nomor_dokumen' => 'SKP-LEGACY-01',
            'nama_dokumen' => 'Arsip di Box Tanpa Rak',
            'tahun_dokumen' => 2026,
        ])->assertCreated();

        // 2. Box milik jenis lain ditolak di server
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $fx['typeB']->id,
            'medium' => 'fisik',
            'archive_box_id' => $fx['placedBox']->id,
            'nomor_dokumen' => 'BAP-WRONG-BOX',
            'nama_dokumen' => 'Salah Jenis Box',
            'tahun_dokumen' => 2026,
        ])->assertStatus(422)->assertJsonValidationErrors(['archive_box_id']);

        // 3. Map milik box lain atau map nonaktif ditolak di server
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $fx['typeA']->id,
            'medium' => 'fisik',
            'archive_box_id' => $fx['legacyBox']->id,
            'folder_id' => $fx['activeFolder']->id,
            'nomor_dokumen' => 'SKP-WRONG-MAP',
            'nama_dokumen' => 'Map Milik Box Lain',
            'tahun_dokumen' => 2026,
        ])->assertStatus(422)->assertJsonValidationErrors(['folder_id']);

        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $fx['typeA']->id,
            'medium' => 'fisik',
            'archive_box_id' => $fx['placedBox']->id,
            'folder_id' => $fx['inactiveFolder']->id,
            'nomor_dokumen' => 'SKP-INACTIVE-MAP',
            'nama_dokumen' => 'Map Nonaktif',
            'tahun_dokumen' => 2026,
        ])->assertStatus(422)->assertJsonValidationErrors(['folder_id']);

        // 4. Kegagalan validasi web memulihkan old() yang cocok dan menampilkan peringatan pilih berkas ulang
        $failRes = $this->actingAs($officer)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->from(route('elabel.dynamic.register.create'))
            ->followingRedirects()
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $unit1->id,
                'archive_type_id' => $fx['typeA']->id,
                'medium' => 'fisik',
                'archive_box_id' => $fx['placedBox']->id,
                'folder_id' => $fx['activeFolder']->id,
                'nomor_dokumen' => 'SKP-DRAFT-01',
                'nama_dokumen' => '',
            ]);

        $failRes->assertOk()
            ->assertSee('SKP-DRAFT-01')
            ->assertSee('R-03 → LOKER_1 → Tingkat 5 → BOX-P2-RAK → MAP-AKTIF')
            ->assertSee('pilih ulang berkas tersebut sebelum menyimpan');
    }

    public function test_f01_inconsistent_relations_hidden_and_f06_nojs_folder_and_elektronik_recovery(): void
    {
        $fx = $this->seedRegistrationFixture();
        $officer = $fx['officer'];
        $unit1 = $fx['unit1'];
        $unit2 = $fx['unit2'];

        $foreignRoom = ArchiveRoom::create([
            'unit_id' => $unit2->id,
            'kode' => 'R-FOREIGN-P2',
            'nama' => 'Ruangan Asing P2',
            'active' => true,
        ]);
        $foreignRack = ArchiveRack::create([
            'room_id' => $foreignRoom->id,
            'kode' => 'RAK-FOREIGN-P2',
            'levels' => 4,
            'active' => true,
        ]);
        $inactiveRack = ArchiveRack::create([
            'room_id' => $fx['room']->id,
            'kode' => 'RAK-OFF-P2',
            'levels' => 4,
            'active' => false,
        ]);
        $shortRack = ArchiveRack::create([
            'room_id' => $fx['room']->id,
            'kode' => 'RAK-4T',
            'levels' => 4,
            'active' => true,
        ]);

        $crossUnitBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $fx['typeA']->id,
            'rack_id' => $foreignRack->id,
            'shelf_no' => 1,
            'nomor_box' => 'BOX-XUNIT-P2',
            'barcode_code' => 'BOX-XUNIT-P2',
            'lokasi_rak' => 'R-FOREIGN-P2 / RAK-FOREIGN-P2 / T1',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);
        $outOfRangeBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $fx['typeA']->id,
            'rack_id' => $shortRack->id,
            'shelf_no' => 5,
            'nomor_box' => 'BOX-OVER-T5',
            'barcode_code' => 'BOX-OVER-T5',
            'lokasi_rak' => 'R-03 / RAK-4T / T5',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);
        $inactiveRackBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $fx['typeA']->id,
            'rack_id' => $inactiveRack->id,
            'shelf_no' => 1,
            'nomor_box' => 'BOX-INACTIVE-RACK',
            'barcode_code' => 'BOX-INACTIVE-RACK',
            'lokasi_rak' => 'R-03 / RAK-OFF-P2 / T1',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);
        $nullShelfBox = ArchiveBox::create([
            'unit_id' => $unit1->id,
            'archive_type_id' => $fx['typeA']->id,
            'rack_id' => $shortRack->id,
            'shelf_no' => null,
            'nomor_box' => 'BOX-NULL-SHELF',
            'barcode_code' => 'BOX-NULL-SHELF',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        // F01: Tidak ada detail lintas unit maupun status terverifikasi palsu di HTML dan JSON
        $htmlRes = $this->actingAs($officer)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->get(route('elabel.dynamic.register.create'));

        $htmlRes->assertOk()
            ->assertDontSee('R-FOREIGN-P2')
            ->assertDontSee('RAK-FOREIGN-P2')
            ->assertDontSee('Ruangan Asing P2')
            ->assertSee('Lokasi perlu diatur ulang')
            // F06: Map aktif tersedia di HTML awal tanpa JS berlabel box & jenis
            ->assertSee('MAP-AKTIF — Map Aktif (Box: BOX-P2-RAK · SK Penghapusan)')
            // F02 & F02-R1: Gate konfirmasi kehilangan map & pelindung muat ulang berulang tersedia
            ->assertSee('archiveLostFolderGate')
            ->assertSee('confirmContinueWithoutLostFolder')
            ->assertSee('pendingLostFolderBoxId')
            ->assertSee('stillMissingPendingFolder');

        $jsonRes = $this->actingAs($officer)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit1->id])
            ->getJson(route('elabel.dynamic.register.create', ['format' => 'location_options']));
        $jsonRes->assertOk();

        $boxesById = collect($jsonRes->json('boxes'))->keyBy('id');
        foreach ([$crossUnitBox->id, $outOfRangeBox->id, $inactiveRackBox->id, $nullShelfBox->id] as $badId) {
            $row = $boxesById->get($badId);
            $this->assertFalse($row['has_verified_rack']);
            $this->assertTrue($row['has_inconsistent_location']);
            $this->assertNull($row['room_kode']);
            $this->assertNull($row['rack_kode']);
            $this->assertSame('Lokasi perlu diatur ulang', $row['location_short']);
        }

        // F06: Setelah validasi Elektronik gagal (tanpa file), kontrol box & map tetap tidak tersembunyi/nonaktif di HTML server
        $elekFail = $this->actingAs($officer)
            ->withSession(['active_archive_unit_id' => $unit1->id])
            ->from(route('elabel.dynamic.register.create'))
            ->followingRedirects()
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $unit1->id,
                'archive_type_id' => $fx['typeA']->id,
                'medium' => 'elektronik',
                'nomor_dokumen' => 'ELEK-NOJS-01',
                'nama_dokumen' => 'Dokumen Elektronik Gagal File',
            ]);

        $elekFail->assertOk();
        $elekHtml = $elekFail->getContent();
        $this->assertMatchesRegularExpression('/id="archivePhysicalStorageSection"[^>]*class="col-12"/', $elekHtml);
        $this->assertDoesNotMatchRegularExpression('/id="archiveBoxSelect"[^>]*\bdisabled\b/', $elekHtml);
        $this->assertDoesNotMatchRegularExpression('/id="archiveFolderSelect"[^>]*\bdisabled\b/', $elekHtml);
    }
}
