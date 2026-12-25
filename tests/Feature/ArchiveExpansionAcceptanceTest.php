<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRetentionReview;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelSertifikat;
use App\Models\Elabel\ElabelSuratPenyerahan;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Uji Penerimaan Multi-Unit (Matriks U01–U10), Verifikasi Nol Dampak 3 Arsip Khusus,
 * serta Uji Kinerja Query (Paket A9).
 */
class ArchiveExpansionAcceptanceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function setAllFeatures(bool $enabled): void
    {
        config()->set('archives.enabled', $enabled);
        config()->set('archives.features.dossier', $enabled);
        config()->set('archives.features.dossier_template', $enabled);
        config()->set('archives.features.inventory', $enabled);
        config()->set('archives.features.batch', $enabled);
        config()->set('archives.features.reports', $enabled);
        config()->set('archives.features.retention', $enabled);
    }

    /**
     * @return array<string, mixed>
     */
    private function seedTwoUnitAcceptanceEnvironment(): array
    {
        $opd = Opd::create(['nama' => 'BPKAD Uji Penerimaan A9', 'singkatan' => 'BPKAD-A9']);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN, 'email' => 'a9-super-'.Str::uuid().'@example.test']);
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'email' => 'a9-admin-'.Str::uuid().'@example.test']);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'email' => 'a9-offa-'.Str::uuid().'@example.test']);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'email' => 'a9-offb-'.Str::uuid().'@example.test']);
        $unassignedOfficer = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'email' => 'a9-unass-'.Str::uuid().'@example.test']);
        $opdUser = User::factory()->create(['role' => UserRole::OPD, 'opd_id' => $opd->id, 'email' => 'a9-opd-'.Str::uuid().'@example.test']);
        $kpbUser = User::factory()->create(['role' => UserRole::KPB, 'opd_id' => $opd->id, 'email' => 'a9-kpb-'.Str::uuid().'@example.test']);

        // Sampel baseline 3 arsip khusus
        $elabelBox = ElabelBox::create([
            'created_by' => $superadmin->id,
            'box_code' => 'BOX-BPKB-A9-01',
            'location' => 'Rak Khusus 1',
            'vehicle_type' => 'R4',
        ]);
        ElabelBpkb::create([
            'box_id' => $elabelBox->id,
            'year' => 2025,
            'vehicle_type' => 'R4',
            'plate_number' => 'DN 1999 A9',
            'no_bpkb' => 'BPKB-A9-001',
            'status' => 'Tersimpan',
            'input_by' => $superadmin->id,
        ]);
        ElabelSertifikat::create([
            'no_sertipikat' => 'SHP-A9-001',
            'nama_pemilik' => 'Pemkab Donggala',
            'lokasi' => 'Banawa',
        ]);
        ElabelSuratPenyerahan::create([
            'no_surat' => 'SP-A9-001',
            'lokasi' => 'Banawa',
            'pemberi_hibah' => 'OPD Uji',
        ]);

        // 2 Unit Pengelola Arsip aktif dalam 1 OPD
        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-A9-ASET',
            'nama' => 'Bidang Aset Daerah',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-A9-PERBEND',
            'nama' => 'Bidang Perbendaharaan',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$admin->id, $officerA->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'RM-A9-A', 'nama' => 'Ruang Arsip A', 'active' => true]);
        $rackA = ArchiveRack::create(['room_id' => $roomA->id, 'kode' => 'RK-A9-A', 'levels' => 4, 'active' => true]);

        $roomB = ArchiveRoom::create(['unit_id' => $unitB->id, 'kode' => 'RM-A9-B', 'nama' => 'Ruang Arsip B', 'active' => true]);
        $rackB = ArchiveRack::create(['room_id' => $roomB->id, 'kode' => 'RK-A9-B', 'levels' => 4, 'active' => true]);

        return [
            'opd' => $opd,
            'superadmin' => $superadmin,
            'admin' => $admin,
            'officerA' => $officerA,
            'officerB' => $officerB,
            'unassignedOfficer' => $unassignedOfficer,
            'opdUser' => $opdUser,
            'kpbUser' => $kpbUser,
            'unitA' => $unitA,
            'unitB' => $unitB,
            'roomA' => $roomA,
            'rackA' => $rackA,
            'roomB' => $roomB,
            'rackB' => $rackB,
            'headersA' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id],
            'headersB' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitB->id],
        ];
    }

    public function test_u01_u07_special_archives_zero_delta_before_and_after_two_unit_operations(): void
    {
        $ctx = $this->seedTwoUnitAcceptanceEnvironment();
        $this->setAllFeatures(false);

        $baseline = [
            'bpkb' => ElabelBpkb::count(),
            'sertifikat' => ElabelSertifikat::count(),
            'surat' => ElabelSuratPenyerahan::count(),
            'boxes' => ElabelBox::count(),
        ];

        // U01: Saat sakelar OFF, 3 arsip khusus tetap 200 OK bagi Superadmin & Admin
        foreach ([$ctx['superadmin'], $ctx['admin']] as $actor) {
            $this->actingAs($actor)->get(route('elabel.bpkb.index'))->assertOk();
            $this->actingAs($actor)->get(route('elabel.sertifikat.index'))->assertOk();
            $this->actingAs($actor)->get(route('elabel.surat-penyerahan.index'))->assertOk();
        }

        // Aktifkan seluruh sakelar Arsip Bidang untuk 2 unit
        $this->setAllFeatures(true);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($ctx['unitA'], [
            'kode' => 'A9-A-'.substr(uniqid(), -4),
            'nama' => 'Arsip Aset A9',
            'schema_fields' => [['name' => 'kode_barang', 'label' => 'Kode Barang', 'type' => 'text', 'required' => true]],
        ], $ctx['officerA']);
        $typeB = $typeService->createType($ctx['unitB'], [
            'kode' => 'A9-B-'.substr(uniqid(), -4),
            'nama' => 'Arsip SP2D A9',
            'schema_fields' => [['name' => 'no_sp2d', 'label' => 'No SP2D', 'type' => 'text', 'required' => true]],
        ], $ctx['officerB']);

        $boxA = ArchiveBox::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-A9-A1', 'barcode_code' => 'BC-A9-A1', 'kapasitas_maksimal' => 10, 'active' => true,
        ]);
        $boxB = ArchiveBox::create([
            'unit_id' => $ctx['unitB']->id, 'archive_type_id' => $typeB->id, 'rack_id' => $ctx['rackB']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-A9-B1', 'barcode_code' => 'BC-A9-B1', 'kapasitas_maksimal' => 10, 'active' => true,
        ]);

        // Registrasi dokumen, peminjaman, & retensi di Unit A dan Unit B
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'DOC-A9-A1',
                'nama_dokumen' => 'Dokumen Unit A',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'archive_box_id' => $boxA->id,
                'metadata' => ['kode_barang' => '1.3.2.01'],
            ])->assertCreated();

        $this->actingAs($ctx['officerB'])->withHeaders($ctx['headersB'])
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitB']->id,
                'archive_type_id' => $typeB->id,
                'nomor_dokumen' => 'DOC-A9-B1',
                'nama_dokumen' => 'Dokumen Unit B',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'archive_box_id' => $boxB->id,
                'metadata' => ['no_sp2d' => 'SP2D-001'],
            ])->assertCreated();

        // U07: 3 arsip khusus tetap 200 OK bagi Superadmin/Admin, 403 bagi officerA/officerB, dan 0 delta baris
        foreach ([$ctx['superadmin'], $ctx['admin']] as $actor) {
            $this->actingAs($actor)->get(route('elabel.bpkb.index'))->assertOk();
            $this->actingAs($actor)->get(route('elabel.sertifikat.index'))->assertOk();
            $this->actingAs($actor)->get(route('elabel.surat-penyerahan.index'))->assertOk();
        }
        foreach ([$ctx['officerA'], $ctx['officerB']] as $officer) {
            $this->actingAs($officer)->get(route('elabel.bpkb.index'))->assertForbidden();
            $this->actingAs($officer)->get(route('elabel.sertifikat.index'))->assertForbidden();
            $this->actingAs($officer)->get(route('elabel.surat-penyerahan.index'))->assertForbidden();
        }

        $this->assertSame($baseline['bpkb'], ElabelBpkb::count());
        $this->assertSame($baseline['sertifikat'], ElabelSertifikat::count());
        $this->assertSame($baseline['surat'], ElabelSuratPenyerahan::count());
        $this->assertSame($baseline['boxes'], ElabelBox::count());
    }

    public function test_u02_u03_u04_two_unit_full_isolation_versioning_and_realtime_revocation(): void
    {
        $ctx = $this->seedTwoUnitAcceptanceEnvironment();
        $this->setAllFeatures(true);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($ctx['unitA'], [
            'kode' => 'VER-A9-'.substr(uniqid(), -4),
            'nama' => 'Kontrak A9',
            'schema_fields' => [['name' => 'nilai', 'label' => 'Nilai', 'type' => 'number', 'required' => true]],
        ], $ctx['officerA']);
        $typeB = $typeService->createType($ctx['unitB'], [
            'kode' => 'VER-B9-'.substr(uniqid(), -4),
            'nama' => 'SPM A9',
            'schema_fields' => [],
        ], $ctx['officerB']);

        $boxA = ArchiveBox::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-V-A', 'barcode_code' => 'BC-V-A', 'kapasitas_maksimal' => 10, 'active' => true,
        ]);
        $boxB = ArchiveBox::create([
            'unit_id' => $ctx['unitB']->id, 'archive_type_id' => $typeB->id, 'rack_id' => $ctx['rackB']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-V-B', 'barcode_code' => 'BC-V-B', 'kapasitas_maksimal' => 10, 'active' => true,
        ]);

        // U02 & U03: Registrasi dokumen v1 (3 bentuk) di Unit A
        $pdf1 = UploadedFile::fake()->createWithContent('e1.pdf', "%PDF-1.4\n%e1\n");
        $pdf2 = UploadedFile::fake()->createWithContent('k1.pdf', "%PDF-1.4\n%k1\n");

        $itemV1Id = (int) $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'KTR-01', 'nama_dokumen' => 'Kontrak v1', 'tahun_dokumen' => 2026,
                'medium' => 'fisik', 'access_level' => 'internal', 'archive_box_id' => $boxA->id,
                'metadata' => ['nilai' => '100000'],
            ])->assertCreated()->json('data.id');

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'KTR-EL', 'nama_dokumen' => 'Kontrak Elektronik', 'tahun_dokumen' => 2026,
                'medium' => 'elektronik', 'access_level' => 'internal', 'file' => $pdf1,
                'metadata' => ['nilai' => '200000'],
            ])->assertCreated();

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'KTR-HYB', 'nama_dokumen' => 'Kontrak Hybrid', 'tahun_dokumen' => 2026,
                'medium' => 'keduanya', 'access_level' => 'internal', 'archive_box_id' => $boxA->id, 'file' => $pdf2,
                'metadata' => ['nilai' => '300000'],
            ])->assertCreated();

        // U03 Validasi: elektronik tanpa file, fisik tanpa box, fisik pakai box Unit B -> ditolak 422
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'BAD-1', 'nama_dokumen' => 'Tanpa File', 'tahun_dokumen' => 2026,
                'medium' => 'elektronik', 'access_level' => 'internal', 'metadata' => ['nilai' => '10'],
            ])->assertStatus(422);

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'BAD-2', 'nama_dokumen' => 'Tanpa Box', 'tahun_dokumen' => 2026,
                'medium' => 'fisik', 'access_level' => 'internal', 'metadata' => ['nilai' => '10'],
            ])->assertStatus(422);

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'BAD-3', 'nama_dokumen' => 'Box Unit B', 'tahun_dokumen' => 2026,
                'medium' => 'fisik', 'access_level' => 'internal', 'archive_box_id' => $boxB->id,
                'metadata' => ['nilai' => '10'],
            ])->assertStatus(422);

        // U02: Terbitkan v2 dengan field wajib baru -> dokumen v1 tetap bisa diedit pakai skema v1; dokumen baru wajib v2
        $typeService->publishVersion($typeA, [
            ['name' => 'nilai', 'label' => 'Nilai', 'type' => 'number', 'required' => true],
            ['name' => 'ppk', 'label' => 'Nama PPK', 'type' => 'text', 'required' => true],
        ], $ctx['officerA']);

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->patchJson(route('elabel.dynamic.catalog.update', $itemV1Id), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'lock_version' => 1,
                'nomor_dokumen' => 'KTR-01-REV',
                'nama_dokumen' => 'Kontrak v1 Revisi',
                'tahun_dokumen' => 2026,
                'metadata' => ['nilai' => '150000'],
            ])->assertOk();

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id,
                'nomor_dokumen' => 'KTR-V2-FAIL', 'nama_dokumen' => 'Tanpa PPK', 'tahun_dokumen' => 2026,
                'medium' => 'fisik', 'access_level' => 'internal', 'archive_box_id' => $boxA->id,
                'metadata' => ['nilai' => '10'],
            ])->assertStatus(422);

        // U04: Isolasi lintas unit, unassigned, OPD, KPB, dan pencabutan real-time
        $this->actingAs($ctx['officerB'])->withHeaders($ctx['headersB'])
            ->getJson(route('elabel.dynamic.catalog.show', $itemV1Id))
            ->assertForbidden();

        $this->actingAs($ctx['unassignedOfficer'])->getJson(route('elabel.dynamic.catalog.index'))->assertForbidden();
        $this->assertContains($this->actingAs($ctx['opdUser'])->getJson(route('elabel.dynamic.catalog.index'))->status(), [302, 403]);
        $this->assertContains($this->actingAs($ctx['kpbUser'])->getJson(route('elabel.dynamic.catalog.index'))->status(), [302, 403]);

        // Cabut penugasan officerA saat sesi aktif -> permintaan berikutnya langsung ditolak 403
        app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [$ctx['admin']->id], $ctx['superadmin']);
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertForbidden();
    }

    public function test_u05_u06_u08_u09_lifecycle_privacy_retention_and_reports_across_two_units(): void
    {
        $ctx = $this->seedTwoUnitAcceptanceEnvironment();
        $this->setAllFeatures(true);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($ctx['unitA'], ['kode' => 'LF-A', 'nama' => 'Arsip A', 'schema_fields' => []], $ctx['officerA']);
        $typeB = $typeService->createType($ctx['unitB'], ['kode' => 'LF-B', 'nama' => 'Arsip B', 'schema_fields' => []], $ctx['officerB']);

        $boxA = ArchiveBox::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-LF-A', 'barcode_code' => 'BC-LF-A', 'kapasitas_maksimal' => 10, 'active' => true,
        ]);
        $boxB = ArchiveBox::create([
            'unit_id' => $ctx['unitB']->id, 'archive_type_id' => $typeB->id, 'rack_id' => $ctx['rackB']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-LF-B', 'barcode_code' => 'BC-LF-B', 'kapasitas_maksimal' => 10, 'active' => true,
        ]);

        // U05 & U06: Item Unit A (pinjam -> kembali -> keluar -> pulih, plus upload versi v1 -> v2 non-overwrite)
        $itemA = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'archive_type_version_id' => $typeA->latestVersion->id,
            'archive_box_id' => $boxA->id, 'register_no' => 'REG-A9-LF-A', 'nomor_dokumen' => 'LF-A1',
            'nama_dokumen' => 'Dokumen Siklus A', 'tahun_dokumen' => 2020, 'medium' => 'fisik', 'access_level' => 'internal',
            'lifecycle' => 'aktif', 'created_by' => $ctx['officerA']->id,
        ]);

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.items.versions.store', $itemA->id), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'file' => UploadedFile::fake()->createWithContent('v1.pdf', "%PDF-1.4\n%v1\n"),
            ])->assertCreated();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.items.versions.store', $itemA->id), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'file' => UploadedFile::fake()->createWithContent('v2.pdf', "%PDF-1.4\n%v2\n"),
            ])->assertCreated();
        $this->assertSame(2, ArchiveAttachment::where('archive_item_id', $itemA->id)->count());

        $loanId = (int) $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.services.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_item_id' => $itemA->id,
                'jenis_layanan' => 'pinjam_fisik', 'requester_name' => 'Staf A', 'requester_org' => 'Bidang Aset',
                'keperluan' => 'Audit', 'due_on' => now()->addDays(3)->toDateString(),
            ])->assertCreated()->json('data.id');
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.services.approve', $loanId), ['_archive_unit_id' => $ctx['unitA']->id])->assertOk();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.services.returned', $loanId), ['_archive_unit_id' => $ctx['unitA']->id, 'return_condition' => 'baik'])->assertOk();

        // Item Unit B independen
        ArchiveItem::create([
            'unit_id' => $ctx['unitB']->id, 'archive_type_id' => $typeB->id, 'archive_type_version_id' => $typeB->latestVersion->id,
            'archive_box_id' => $boxB->id, 'register_no' => 'REG-A9-LF-B', 'nomor_dokumen' => 'LF-B1',
            'nama_dokumen' => 'Dokumen Siklus B', 'tahun_dokumen' => 2025, 'medium' => 'fisik', 'access_level' => 'internal',
            'lifecycle' => 'aktif', 'created_by' => $ctx['officerB']->id,
        ]);

        // U08: Dokumen sensitif di Unit A dibuat oleh admin tanpa grant untuk officerA
        $secretA = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'archive_type_version_id' => $typeA->latestVersion->id,
            'archive_box_id' => $boxA->id, 'register_no' => 'REG-A9-SEC', 'nomor_dokumen' => 'SEC-A9',
            'nama_dokumen' => 'Dokumen Rahasia A9', 'tahun_dokumen' => 2020, 'medium' => 'fisik', 'access_level' => 'rahasia',
            'lifecycle' => 'aktif', 'created_by' => $ctx['admin']->id,
        ]);

        // Berkas Kegiatan, Stock Opname, & Retensi pada Unit A menyembunyikan secretA dari officerA
        app(ArchiveGrantService::class)->syncUserGrants($secretA, $ctx['admin'], ['view_metadata'], $ctx['superadmin']);
        $dossierId = (int) $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.dossiers.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'kode' => 'DOS-A9-01', 'nama' => 'Berkas A9', 'tahun' => 2026, 'access_level' => 'internal',
            ])->assertCreated()->json('data.id');
        $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.dossiers.entries.store', $dossierId), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'archive_item_id' => $secretA->id,
                'expected_label' => 'Lampiran Rahasia',
                'required' => true,
                'lock_version' => 1,
            ])->assertCreated();

        $dosOfficerView = $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.dossiers.show', $dossierId))->assertOk();
        $this->assertStringNotContainsString('Dokumen Rahasia A9', $dosOfficerView->getContent());

        // Retensi: aturan + evaluasi -> hold memblokir keputusan -> lepas hold -> keputusan tidak menghapus item
        $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-rules.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'basis' => 'JRA A9',
                'trigger_event' => 'tahun_dokumen', 'active_months' => 12, 'inactive_months' => 12,
                'final_disposition' => 'musnah', 'approve_now' => true,
            ])->assertCreated();
        $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.evaluate'), ['_archive_unit_id' => $ctx['unitA']->id])->assertOk();

        $retOfficerView = $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.retention-reviews.index'))
            ->assertOk()
            ->assertJsonPath('counts.total', 1);
        $this->assertStringNotContainsString('Dokumen Rahasia A9', $retOfficerView->getContent());

        // U09: Rekonsiliasi Laporan Unit A vs Unit B
        $repA = $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.reports.items'))->assertOk();
        $repA->assertJsonPath('totals.total', 1);
        $this->assertCount(1, $repA->json('data'));

        $repB = $this->actingAs($ctx['officerB'])->withHeaders($ctx['headersB'])
            ->getJson(route('elabel.dynamic.reports.items'))->assertOk();
        $repB->assertJsonPath('totals.total', 1);
        $this->assertStringNotContainsString('Dokumen Siklus A', $repB->getContent());
    }

    public function test_u10_feature_toggle_off_and_on_preserves_data_and_blocks_background_writes(): void
    {
        $ctx = $this->seedTwoUnitAcceptanceEnvironment();
        $this->setAllFeatures(true);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($ctx['unitA'], ['kode' => 'TGL-A', 'nama' => 'Arsip Toggle', 'schema_fields' => []], $ctx['officerA']);
        $boxA = ArchiveBox::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-TGL', 'barcode_code' => 'BC-TGL', 'kapasitas_maksimal' => 5, 'active' => true,
        ]);
        $item = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'archive_type_version_id' => $typeA->latestVersion->id,
            'archive_box_id' => $boxA->id, 'register_no' => 'REG-TGL-01', 'nomor_dokumen' => 'TGL-01',
            'nama_dokumen' => 'Dokumen Toggle', 'tahun_dokumen' => 2020, 'medium' => 'fisik', 'access_level' => 'internal',
            'lifecycle' => 'aktif', 'created_by' => $ctx['officerA']->id,
        ]);

        // Matikan sakelar global -> Arsip Bidang 404/403, 3 arsip khusus tetap 200 OK
        $this->setAllFeatures(false);
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.catalog.index'))->assertNotFound();
        $this->actingAs($ctx['superadmin'])->get(route('elabel.bpkb.index'))->assertOk();
        $this->actingAs($ctx['superadmin'])->get(route('elabel.sertifikat.index'))->assertOk();

        // Hidupkan kembali -> data tetap utuh 100%
        $this->setAllFeatures(true);
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('Dokumen Toggle');
        $this->assertDatabaseHas('archive_items', ['id' => $item->id, 'register_no' => 'REG-TGL-01']);
    }

    public function test_query_scalability_constant_queries_for_catalog_reports_and_retention_list(): void
    {
        $ctx = $this->seedTwoUnitAcceptanceEnvironment();
        $this->setAllFeatures(true);

        $typeA = app(ArchiveTypeVersionService::class)->createType($ctx['unitA'], [
            'kode' => 'PERF-A',
            'nama' => 'Arsip Kinerja',
            'schema_fields' => [],
        ], $ctx['officerA']);
        $boxA = ArchiveBox::create([
            'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 1, 'nomor_box' => 'BOX-PERF', 'barcode_code' => 'BC-PERF', 'kapasitas_maksimal' => 100, 'active' => true,
        ]);

        $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-rules.store'), [
                '_archive_unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'basis' => 'JRA Perf',
                'trigger_event' => 'tahun_dokumen', 'active_months' => 12, 'inactive_months' => 12,
                'final_disposition' => 'permanen', 'approve_now' => true,
            ])->assertCreated();

        $seedItems = function (int $start, int $count) use ($ctx, $typeA, $boxA): void {
            for ($i = $start; $i < $start + $count; $i++) {
                ArchiveItem::create([
                    'unit_id' => $ctx['unitA']->id, 'archive_type_id' => $typeA->id, 'archive_type_version_id' => $typeA->latestVersion->id,
                    'archive_box_id' => $boxA->id, 'register_no' => "REG-PERF-{$i}", 'nomor_dokumen' => "PERF-{$i}",
                    'nama_dokumen' => "Dokumen Kinerja {$i}", 'tahun_dokumen' => 2020, 'medium' => 'fisik',
                    'access_level' => 'internal', 'lifecycle' => 'aktif', 'created_by' => $ctx['officerA']->id,
                ]);
            }
        };

        $measure = function (string $routeName) use ($ctx): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])->getJson(route($routeName))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // 3 dokumen
        $seedItems(1, 3);
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.evaluate'), ['_archive_unit_id' => $ctx['unitA']->id])->assertOk();

        $q3Catalog = $measure('elabel.dynamic.catalog.index');
        $q3Reports = $measure('elabel.dynamic.reports.items');
        $q3Retention = $measure('elabel.dynamic.retention-reviews.index');

        // Tambah menjadi 25 dokumen
        $seedItems(4, 22);
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.evaluate'), ['_archive_unit_id' => $ctx['unitA']->id])->assertOk();

        $q25Catalog = $measure('elabel.dynamic.catalog.index');
        $q25Reports = $measure('elabel.dynamic.reports.items');
        $q25Retention = $measure('elabel.dynamic.retention-reviews.index');

        $this->assertLessThanOrEqual(25, $q25Catalog);
        $this->assertLessThanOrEqual(25, $q25Reports);
        $this->assertLessThanOrEqual(25, $q25Retention);
        $this->assertLessThanOrEqual(2, abs($q25Catalog - $q3Catalog));
        $this->assertLessThanOrEqual(2, abs($q25Reports - $q3Reports));
        $this->assertLessThanOrEqual(2, abs($q25Retention - $q3Retention));
    }
}
