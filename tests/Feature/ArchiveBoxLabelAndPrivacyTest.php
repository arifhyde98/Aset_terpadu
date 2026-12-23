<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveExitService;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveQrCodeService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveBoxLabelAndPrivacyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.dossier', true);
        config()->set('archives.features.dossier_template', true);
        Storage::fake('local');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedTwoUnitsWithLocations(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $unassigned = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opdUser = User::factory()->create(['role' => UserRole::OPD]);

        $opd = Opd::create(['nama' => 'BPKAD Kabupaten Donggala (Uji QR)', 'singkatan' => 'BPKAD-QR']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-QR-A',
            'nama' => 'Bidang Aset Uji QR',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-QR-B',
            'nama' => 'Bidang Keuangan Uji QR',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$admin->id, $officerA->id, $officerA2->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($unitA, [
            'kode' => 'QR-A-'.substr(uniqid(), -4),
            'nama' => 'Surat Aset Uji',
            'schema_fields' => [],
        ], $officerA);
        $typeB = $typeService->createType($unitB, [
            'kode' => 'QR-B-'.substr(uniqid(), -4),
            'nama' => 'Surat Keuangan Uji',
            'schema_fields' => [],
        ], $officerB);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'R-ASET-01', 'nama' => 'Ruang Arsip Aset', 'active' => true]);
        $rackA = ArchiveRack::create(['room_id' => $roomA->id, 'kode' => 'RK-01', 'levels' => 5, 'active' => true]);

        $roomB = ArchiveRoom::create(['unit_id' => $unitB->id, 'kode' => 'R-KEU-01', 'nama' => 'Ruang Arsip Keuangan', 'active' => true]);
        $rackB = ArchiveRack::create(['room_id' => $roomB->id, 'kode' => 'RK-02', 'levels' => 4, 'active' => true]);

        return [
            'superadmin' => $superadmin,
            'admin' => $admin,
            'officerA' => $officerA,
            'officerA2' => $officerA2,
            'officerB' => $officerB,
            'unassigned' => $unassigned,
            'opdUser' => $opdUser,
            'opd' => $opd,
            'unitA' => $unitA,
            'unitB' => $unitB,
            'typeA' => $typeA,
            'typeB' => $typeB,
            'roomA' => $roomA,
            'rackA' => $rackA,
            'roomB' => $roomB,
            'rackB' => $rackB,
            'headersA' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id],
            'headersB' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitB->id],
        ];
    }

    private function createBox(ArchiveUnit $unit, int $typeId, ArchiveRack $rack, string $nomor, int $capacity = 20, int $shelf = 2): ArchiveBox
    {
        return ArchiveBox::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $typeId,
            'rack_id' => $rack->id,
            'shelf_no' => $shelf,
            'nomor_box' => $nomor,
            'barcode_code' => $nomor,
            'lokasi_rak' => "{$rack->room->kode} / {$rack->kode} / T{$shelf}",
            'tahun' => 2026,
            'kapasitas_maksimal' => $capacity,
            'active' => true,
        ]);
    }

    public function test_local_qr_code_encodes_and_decodes_box_identities_across_versions_without_external_service(): void
    {
        $qr = app(ArchiveQrCodeService::class);

        $payloads = [
            'BOX-001',
            'BOX-ASET-2026-001',
            'BPKAD-BIDANG-ASET/R01/RK02/T03/BOX-2026-000123',
        ];

        foreach ($payloads as $code) {
            $svg = $qr->toSvg($code, 140);
            $this->assertStringContainsString('<svg xmlns="http://www.w3.org/2000/svg"', $svg);
            $this->assertStringContainsString('fill="#000000"', $svg);
            $this->assertStringNotContainsString('api.qrserver.com', $svg);
            $this->assertStringNotContainsString('https://', $svg);
            $this->assertSame($code, $qr->decodeSvg($svg));
        }
    }

    public function test_print_single_and_batch_box_labels_with_unit_isolation_role_authorization_and_legacy_guard(): void
    {
        $ctx = $this->seedTwoUnitsWithLocations();
        $officerA = $ctx['officerA'];
        $officerB = $ctx['officerB'];
        $admin = $ctx['admin'];
        $unassigned = $ctx['unassigned'];
        $opdUser = $ctx['opdUser'];
        $unitA = $ctx['unitA'];
        $unitB = $ctx['unitB'];
        $headersA = $ctx['headersA'];
        $qr = app(ArchiveQrCodeService::class);

        $boxEmpty = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-ASET-QR-001', 50, 2);
        $boxFilled = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-ASET-QR-002', 50, 3);
        $boxUnitB = $this->createBox($unitB, $ctx['typeB']->id, $ctx['rackB'], 'BOX-KEU-QR-009', 50, 1);

        // 1. Cetak individual oleh admin_arsip (HTML + dekode SVG aktual)
        $singleHtml = (string) $this->actingAs($officerA)
            ->get(route('elabel.dynamic.labels.print-single', $boxEmpty))
            ->assertOk()
            ->assertSee('BPKAD Kabupaten Donggala (Uji QR)')
            ->assertSee('UNIT-QR-A — Bidang Aset Uji QR')
            ->assertSee('BOX-ASET-QR-001')
            ->assertSee('R-ASET-01 — Ruang Arsip Aset')
            ->assertSee('RK-01 / Tingkat 2')
            ->assertSee('<svg xmlns="http://www.w3.org/2000/svg"', false)
            ->assertDontSee('api.qrserver.com')
            ->getContent();

        $this->assertMatchesRegularExpression('/<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg"[^>]*>.*?<\/svg>/s', $singleHtml, 'SVG QR wajib ada pada halaman cetak');
        preg_match('/<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg"[^>]*>.*?<\/svg>/s', $singleHtml, $svgMatch);
        $this->assertSame('BOX-ASET-QR-001', $qr->decodeSvg($svgMatch[0]));

        // 2. Cetak beberapa label terpilih sekaligus (JSON & HTML)
        $batchJson = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-batch', ['box_ids' => [$boxEmpty->id, $boxFilled->id]]))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('data.0.barcode_code', 'BOX-ASET-QR-001')
            ->assertJsonPath('data.1.barcode_code', 'BOX-ASET-QR-002');
        $this->assertSame('BOX-ASET-QR-001', $qr->decodeSvg((string) $batchJson->json('data.0.qr_svg')));
        $this->assertSame('BOX-ASET-QR-002', $qr->decodeSvg((string) $batchJson->json('data.1.qr_svg')));

        // 3. Penolakan lintas unit (single & batch campuran) -> 403
        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-single', $boxUnitB))
            ->assertForbidden();
        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-batch', ['box_ids' => [$boxEmpty->id, $boxUnitB->id]]))
            ->assertForbidden();
        $this->actingAs($officerB)->withHeaders($ctx['headersB'])
            ->getJson(route('elabel.dynamic.labels.print-single', $boxEmpty))
            ->assertForbidden();

        // 4. Penolakan pengguna tanpa penugasan (403) & OPD (redirect home)
        $this->actingAs($unassigned)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-single', $boxEmpty))
            ->assertForbidden();
        $this->flushHeaders();
        $this->actingAs($opdUser)->get(route('elabel.dynamic.labels.print-single', $boxEmpty))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        // 5. ArchiveLegacyGuard TIDAK dilemahkan: rute lama boxes.label tetap menolak box milik unit Arsip Bidang
        $this->actingAs($admin)->get(route('elabel.dynamic.boxes.label', $boxEmpty->id))
            ->assertStatus(403);

        // 6. Audit event cetak label tercatat
        $this->assertTrue(
            ArchiveEvent::where('unit_id', $unitA->id)
                ->where('action', 'box_label_printed')
                ->where('subject_type', ArchiveBox::class)
                ->exists()
        );
    }

    public function test_box_privacy_filters_hidden_sensitive_counts_and_respects_grant_and_revocation(): void
    {
        $ctx = $this->seedTwoUnitsWithLocations();
        $superadmin = $ctx['superadmin'];
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];
        $grants = app(ArchiveGrantService::class);

        $box = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-PRIV-001', 10, 1);

        // 1 dokumen internal + 1 dokumen rahasia di dalam box yang sama
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'type_version_id' => $ctx['typeA']->versions()->latest('version')->value('id'),
            'archive_box_id' => $box->id,
            'register_no' => 'REG-INT-BX1',
            'nomor_dokumen' => 'ND-INT-BX1',
            'nama_dokumen' => 'Surat Internal Box',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'registered_at' => now()->utc(),
            'created_by' => $officerA->id,
        ]);

        $secretItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'type_version_id' => $ctx['typeA']->versions()->latest('version')->value('id'),
            'archive_box_id' => $box->id,
            'register_no' => 'REG-RHS-BX1',
            'nomor_dokumen' => 'ND-RHS-BX1',
            'nama_dokumen' => 'Dokumen Rahasia Sangat Sensitif',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'registered_at' => now()->utc(),
            'created_by' => $officerA->id,
        ]);

        $grants->syncUserGrants($secretItem, $officerA, ['view_metadata'], $superadmin);

        // officerA (punya grant) melihat 2 dokumen pada boxes & labels
        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertJsonPath('data.0.visible_items_count', 2)
            ->assertJsonMissingPath('data.0.items_count')
            ->assertJsonMissingPath('data.0.kapasitas_maksimal');

        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.labels.index'))
            ->assertOk()
            ->assertJsonPath('data.0.visible_items_count', 2)
            ->assertJsonMissingPath('data.0.items_count');

        // officerA2 (tanpa grant) hanya melihat 1 dokumen (tidak bocor 2!)
        $this->actingAs($officerA2)->withHeaders($headersA)->getJson(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertJsonPath('data.0.visible_items_count', 1)
            ->assertJsonMissingPath('data.0.items_count');

        $this->actingAs($officerA2)->withHeaders($headersA)->getJson(route('elabel.dynamic.labels.index'))
            ->assertOk()
            ->assertJsonPath('data.0.visible_items_count', 1);

        $this->flushHeaders();
        $this->actingAs($officerA2)->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertSee('1 dokumen')
            ->assertDontSee('2 / 10')
            ->assertDontSee('2 dokumen')
            ->assertDontSee('ND-RHS-BX1')
            ->assertDontSee('Dokumen Rahasia Sangat Sensitif');

        $this->actingAs($officerA2)->get(route('elabel.dynamic.labels.index'))
            ->assertOk()
            ->assertSee('1 dokumen')
            ->assertDontSee('2 / 10')
            ->assertDontSee('2 dokumen');

        // Label cetak fisik TIDAK boleh memuat jumlah dokumen maupun nama/nomor dokumen
        $this->actingAs($officerA)->get(route('elabel.dynamic.labels.print-single', $box))
            ->assertOk()
            ->assertDontSee('ND-INT-BX1')
            ->assertDontSee('ND-RHS-BX1')
            ->assertDontSee('Dokumen Rahasia Sangat Sensitif')
            ->assertDontSee('Surat Internal Box')
            ->assertDontSee('Total:');

        // Beri grant ke officerA2 -> langsung melihat 2 dokumen
        $grants->syncUserGrants($secretItem, $officerA2, ['view_metadata'], $superadmin);
        $this->actingAs($officerA2)->withHeaders($headersA)->getJson(route('elabel.dynamic.labels.index'))
            ->assertOk()
            ->assertJsonPath('data.0.visible_items_count', 2);

        // Cabut grant dari officerA2 -> langsung turun kembali ke 1 dokumen
        $grants->syncUserGrants($secretItem, $officerA2, [], $superadmin);
        $this->actingAs($officerA2)->withHeaders($headersA)->getJson(route('elabel.dynamic.labels.index'))
            ->assertOk()
            ->assertJsonPath('data.0.visible_items_count', 1);
    }

    public function test_actual_physical_capacity_validation_uses_all_items_with_neutral_error_message(): void
    {
        $ctx = $this->seedTwoUnitsWithLocations();
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        // Box kapasitas maksimal 2, diisi 1 internal + 1 rahasia (fisik penuh 2/2, tapi officerA2 hanya melihat 1)
        $fullBox = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-CAP-FULL', 2, 1);
        $otherBox = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-CAP-OTHER', 10, 2);

        $typeVerId = $ctx['typeA']->versions()->latest('version')->value('id');

        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'type_version_id' => $typeVerId,
            'archive_box_id' => $fullBox->id,
            'register_no' => 'REG-CAP-1',
            'nomor_dokumen' => 'ND-CAP-1',
            'nama_dokumen' => 'Internal Slot 1',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'registered_at' => now()->utc(),
            'created_by' => $officerA->id,
        ]);
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'type_version_id' => $typeVerId,
            'archive_box_id' => $fullBox->id,
            'register_no' => 'REG-CAP-2',
            'nomor_dokumen' => 'ND-CAP-2',
            'nama_dokumen' => 'Rahasia Slot 2',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'registered_at' => now()->utc(),
            'created_by' => $officerA->id,
        ]);

        // 1. Registrasi fisik oleh officerA2 ke fullBox ditolak 422 dengan pesan netral (tanpa angka 2/2)
        $regResp = $this->actingAs($officerA2)->withHeaders($headersA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $ctx['typeA']->id,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'archive_box_id' => $fullBox->id,
            'nomor_dokumen' => 'ND-NEW-3',
            'nama_dokumen' => 'Dokumen Baru Melebihi Kapasitas',
            'tahun_dokumen' => 2026,
        ])->assertUnprocessable();
        $regMsg = (string) ($regResp->json('errors.archive_box_id.0') ?? '');
        $this->assertStringContainsString('batas penyimpanan', $regMsg);
        $this->assertStringNotContainsString('(2)', $regMsg);
        $this->assertStringNotContainsString('2/2', $regMsg);

        // 2. Pemindahan dari otherBox ke fullBox ditolak 422 dengan pesan netral
        $movableItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'type_version_id' => $typeVerId,
            'archive_box_id' => $otherBox->id,
            'register_no' => 'REG-MOV-1',
            'nomor_dokumen' => 'ND-MOV-1',
            'nama_dokumen' => 'Dokumen Pindah',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'registered_at' => now()->utc(),
            'created_by' => $officerA2->id,
        ]);

        $movResp = $this->actingAs($officerA2)->withHeaders($headersA)->postJson(route('elabel.dynamic.movements.store'), [
            'archive_item_id' => $movableItem->id,
            'to_box_id' => $fullBox->id,
            'reason' => 'Uji kapasitas penuh netral',
        ])->assertUnprocessable();
        $movMsg = (string) ($movResp->json('errors.to_box_id.0') ?? '');
        $this->assertStringContainsString('batas penyimpanan', $movMsg);
        $this->assertStringNotContainsString('2/2', $movMsg);

        // 3. Pemulihan dokumen keluar ke fullBox ditolak 422 dengan pesan netral
        $exit = app(ArchiveExitService::class)->exitItem($unitA, $movableItem, 'Uji keluar sementara', $officerA2);

        $restoreResp = $this->actingAs($officerA2)->withHeaders($headersA)->postJson(route('elabel.dynamic.exits.restore', $exit), [
            'archive_box_id' => $fullBox->id,
        ])->assertUnprocessable();
        $restoreMsg = (string) ($restoreResp->json('errors.archive_box_id.0') ?? '');
        $this->assertStringContainsString('batas penyimpanan', $restoreMsg);
        $this->assertStringNotContainsString('2/2', $restoreMsg);
    }

    public function test_feature_flag_off_and_ui_guidance_empty_states_on_labels_and_boxes(): void
    {
        $ctx = $this->seedTwoUnitsWithLocations();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        // Empty State A pada Cetak Label & panduan UX
        $this->actingAs($officerA)->get(route('elabel.dynamic.labels.index'))
            ->assertOk()
            ->assertSee('Cetak Label QR Box')
            ->assertSee('Panduan Cetak Label')
            ->assertSee('Belum Ada Box pada Unit Ini')
            ->assertSee('Buka Manajemen Box');

        // Empty State B saat pencarian kosong
        $this->actingAs($officerA)->get(route('elabel.dynamic.labels.index', ['q' => 'TIDAK-ADA']))
            ->assertOk()
            ->assertSee('Tidak Ditemukan Box Arsip')
            ->assertSee('Atur Ulang Filter');

        $box = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-FLAG-01', 20, 1);

        // Saat sakelar utama Arsip Bidang OFF -> rute cetak label 404
        config()->set('archives.enabled', false);
        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-single', $box))
            ->assertNotFound();
        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-batch', ['box_ids' => [$box->id]]))
            ->assertNotFound();
    }

    public function test_print_layout_and_qr_decoding_for_long_codes_and_batches_of_1_2_10_and_50_labels(): void
    {
        $ctx = $this->seedTwoUnitsWithLocations();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];
        $qr = app(ArchiveQrCodeService::class);

        // Perpanjang nama OPD, unit, dan ruangan untuk menguji pembungkusan teks di kartu A4
        $ctx['opd']->update(['nama' => 'Badan Pengelolaan Keuangan dan Aset Daerah Kabupaten Donggala']);
        $unitA->update(['nama' => 'Bidang Pengelolaan Barang Milik Daerah dan Aset Tetap']);
        $ctx['roomA']->update(['nama' => 'Ruang Penyimpanan Arsip Permanen Lantai Dua Gedung Utama']);

        // 10 variasi panjang kode identik dengan skenario audit Codex (7, 17, 32, 48, 75, 100, 12, 14, 19, 22)
        $tenCodes = [
            'BOX-001', // 7
            'BOX-ASET-2026-001', // 17
            'BOX-ASET-2026-002-LONG-CODE-0001', // 32
            'BPKAD-DONGGALA/ASET/R01/RK01/T02/BOX-2026-000123', // 48
            'BPKAD-DONGGALA-BIDANG-ASET/RUANG-ARSIP-01/RAK-01/TINGKAT-02/BOX-2026-000075', // 75
            'BPKAD-DONGGALA-BIDANG-ASET/RUANG-ARSIP-UTAMA-01/RAK-01/TINGKAT-02/PERJADIN-DAMPELAS/BOX-2026-0000100', // 100
            'BOX-SHORT-12', // 12
            'BOX-ASET-14-01', // 14
            'BOX-ASET-2026-00019', // 19
            'BOX-ASET-2026-00000022', // 22
        ];

        $tenBoxes = [];
        foreach ($tenCodes as $idx => $code) {
            $tenBoxes[] = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], $code, 20, ($idx % 5) + 1);
        }

        // Batch 1 (single), Batch 2, Batch 10
        $htmlSingle = (string) $this->actingAs($officerA)
            ->get(route('elabel.dynamic.labels.print-single', $tenBoxes[5]))
            ->assertOk()
            ->assertSee('minmax(0, 1fr) 34mm', false)
            ->assertSee('table-layout: fixed', false)
            ->assertSee('overflow-wrap: anywhere', false)
            ->getContent();
        preg_match_all('/<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg"[^>]*>.*?<\/svg>/s', $htmlSingle, $singleSvgs);
        $this->assertCount(1, $singleSvgs[0]);
        $this->assertSame($tenCodes[5], $qr->decodeSvg($singleSvgs[0][0]));

        $htmlBatch2 = (string) $this->actingAs($officerA)
            ->get(route('elabel.dynamic.labels.print-batch', ['box_ids' => [$tenBoxes[5]->id, $tenBoxes[4]->id]]))
            ->assertOk()
            ->assertSee('repeat(2, minmax(0, 1fr))', false)
            ->getContent();
        preg_match_all('/<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg"[^>]*>.*?<\/svg>/s', $htmlBatch2, $batch2Svgs);
        $this->assertCount(2, $batch2Svgs[0]);
        $this->assertSame([$tenCodes[5], $tenCodes[4]], array_map(fn ($svg) => $qr->decodeSvg($svg), $batch2Svgs[0]));

        $tenIds = array_map(fn (ArchiveBox $b) => $b->id, $tenBoxes);
        $htmlBatch10 = (string) $this->actingAs($officerA)
            ->get(route('elabel.dynamic.labels.print-batch', ['box_ids' => $tenIds]))
            ->assertOk()
            ->assertSee('repeat(2, minmax(0, 1fr))', false)
            ->getContent();
        preg_match_all('/<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg"[^>]*>.*?<\/svg>/s', $htmlBatch10, $batch10Svgs);
        $this->assertCount(10, $batch10Svgs[0]);
        $this->assertSame($tenCodes, array_map(fn ($svg) => $qr->decodeSvg($svg), $batch10Svgs[0]));

        // Tambah 40 box lagi untuk uji batch maksimum 50 label
        $allFiftyIds = $tenIds;
        $allFiftyCodes = $tenCodes;
        for ($i = 11; $i <= 50; $i++) {
            $code = sprintf('BOX-ASET-BATCH50-%03d', $i);
            $box = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], $code, 20, ($i % 5) + 1);
            $allFiftyIds[] = $box->id;
            $allFiftyCodes[] = $code;
        }

        $batch50Json = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-batch', ['box_ids' => $allFiftyIds]))
            ->assertOk()
            ->assertJsonPath('count', 50);

        $decoded50 = array_map(
            fn (array $row) => $qr->decodeSvg((string) $row['qr_svg']),
            (array) $batch50Json->json('data')
        );
        $this->assertSame($allFiftyCodes, $decoded50);
    }

    public function test_ambiguous_qr_identities_are_blocked_globally_with_neutral_409_and_zero_audit_event(): void
    {
        $ctx = $this->seedTwoUnitsWithLocations();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $unitB = $ctx['unitB'];
        $headersA = $ctx['headersA'];
        $qr = app(ArchiveQrCodeService::class);

        $validBox = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-VALID-UNIQUE', 20, 1);

        // 1. Duplikat barcode_code pada unit yang sama (bypassing controller via Eloquent untuk simulasi data eksisting)
        $dupA1 = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-DUP-UNIT-A-1', 20, 1);
        $dupA1->update(['barcode_code' => 'SAME-QR-001']);
        $dupA2 = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-DUP-UNIT-A-2', 20, 2);
        $dupA2->update(['barcode_code' => 'SAME-QR-001']);

        // 2. Duplikat lintas unit (box Unit B TIDAK dipilih dalam batch, namun tetap memblokir box Unit A)
        $crossA = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-CROSS-A', 20, 1);
        $crossA->update(['barcode_code' => 'CROSS-QR-999']);
        $crossB = $this->createBox($unitB, $ctx['typeB']->id, $ctx['rackB'], 'BOX-CROSS-B-RAHASIA', 20, 1);
        $crossB->update(['barcode_code' => 'CROSS-QR-999']);

        // 3. Tabrakan fallback nomor_box vs barcode_code + spasi tepi
        $fallback1 = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 1,
            'nomor_box' => 'FALLBACK-COLLIDE',
            'barcode_code' => null,
            'tahun' => 2026,
            'kapasitas_maksimal' => 20,
            'active' => true,
        ]);
        $fallback2 = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 2,
            'nomor_box' => 'BOX-OTHER-TRIM',
            'barcode_code' => ' FALLBACK-COLLIDE ',
            'tahun' => 2026,
            'kapasitas_maksimal' => 20,
            'active' => true,
        ]);

        // 4. Nilai "0" harus dipertahankan sebagai identitas valid "0" (bukan dianggap kosong)
        $zeroBox = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 3,
            'nomor_box' => 'BOX-ZERO-LABEL',
            'barcode_code' => '0',
            'tahun' => 2026,
            'kapasitas_maksimal' => 20,
            'active' => true,
        ]);

        $eventsBefore = ArchiveEvent::where('unit_id', $unitA->id)
            ->where('action', 'box_label_printed')
            ->count();

        // Daftar box & daftar label tetap 200 OK, menandai hanya box bermasalah
        $labelsResp = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.index'))
            ->assertOk();
        $rowsById = collect($labelsResp->json('data'))->keyBy('id');

        $this->assertTrue((bool) $rowsById[$validBox->id]['qr_printable']);
        $this->assertSame('0', $rowsById[$zeroBox->id]['barcode_code']);
        $this->assertTrue((bool) $rowsById[$zeroBox->id]['qr_printable']);
        $this->assertFalse((bool) $rowsById[$dupA1->id]['qr_printable']);
        $this->assertFalse((bool) $rowsById[$crossA->id]['qr_printable']);
        $this->assertFalse((bool) $rowsById[$fallback1->id]['qr_printable']);
        $this->assertFalse((bool) $rowsById[$fallback2->id]['qr_printable']);
        $this->assertStringNotContainsString('BOX-CROSS-B-RAHASIA', (string) $rowsById[$crossA->id]['qr_issue']);
        $this->assertStringNotContainsString('UNIT-QR-B', (string) $rowsById[$crossA->id]['qr_issue']);

        // Cetak single pada box duplikat lintas unit -> 409 netral, tidak membocorkan Unit B
        $conflictSingle = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-single', $crossA))
            ->assertStatus(409);
        $this->assertStringNotContainsString('BOX-CROSS-B-RAHASIA', (string) $conflictSingle->json('message'));
        $this->assertStringNotContainsString('UNIT-QR-B', (string) $conflictSingle->json('message'));

        // Cetak batch yang mencampur box valid + box fallback tabrakan -> 409 netral
        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-batch', ['box_ids' => [$validBox->id, $fallback1->id]]))
            ->assertStatus(409);

        // Cetak web (HTML) pada box duplikat -> redirect dengan flash error netral
        $this->flushHeaders();
        $this->actingAs($officerA)
            ->get(route('elabel.dynamic.labels.print-single', $dupA1))
            ->assertRedirect(route('elabel.dynamic.labels.index'))
            ->assertSessionHas('error');

        // Tidak boleh ada event box_label_printed yang tercatat dari percobaan gagal
        $eventsAfterFailed = ArchiveEvent::where('unit_id', $unitA->id)
            ->where('action', 'box_label_printed')
            ->count();
        $this->assertSame($eventsBefore, $eventsAfterFailed);

        // Box valid dan box "0" tetap dapat dicetak dan didekode dengan tepat
        $zeroJson = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-single', $zeroBox))
            ->assertOk()
            ->assertJsonPath('data.0.barcode_code', '0');
        $this->assertSame('0', $qr->decodeSvg((string) $zeroJson->json('data.0.qr_svg')));
    }

    public function test_save_and_read_qr_validation_alignment_utf8_bytes_control_chars_and_legacy_graceful_handling(): void
    {
        $ctx = $this->seedTwoUnitsWithLocations();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        $createdBefore = ArchiveEvent::where('unit_id', $unitA->id)
            ->where('action', 'box_created')
            ->count();

        // 1. 70 karakter 'é' = 140 byte UTF-8 (> 128 byte) wajib ditolak 422 saat simpan
        $seventyAcuteE = str_repeat('é', 70);
        $this->assertSame(70, mb_strlen($seventyAcuteE, 'UTF-8'));
        $this->assertSame(140, strlen($seventyAcuteE));

        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.unit-boxes.store'), [
                'archive_type_id' => $ctx['typeA']->id,
                'rack_id' => $ctx['rackA']->id,
                'shelf_no' => 1,
                'nomor_box' => $seventyAcuteE,
                'kapasitas_maksimal' => 20,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nomor_box']);

        // 2. Karakter kontrol (\n, \t) & spasi saja wajib ditolak 422 saat simpan
        foreach (["BOX\nCTRL", "BOX\tCTRL", '   '] as $badCode) {
            $this->actingAs($officerA)->withHeaders($headersA)
                ->postJson(route('elabel.dynamic.unit-boxes.store'), [
                    'archive_type_id' => $ctx['typeA']->id,
                    'rack_id' => $ctx['rackA']->id,
                    'shelf_no' => 1,
                    'nomor_box' => $badCode,
                    'kapasitas_maksimal' => 20,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['nomor_box']);
        }

        // Tidak ada event box_created dari percobaan simpan gagal
        $this->assertSame(
            $createdBefore,
            ArchiveEvent::where('unit_id', $unitA->id)->where('action', 'box_created')->count()
        );

        // 3. 64 karakter 'é' = tepat 128 byte UTF-8 diterima, dan duplikatnya ditolak 422
        $exact128Bytes = str_repeat('é', 64);
        $this->assertSame(128, strlen($exact128Bytes));

        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.unit-boxes.store'), [
                'archive_type_id' => $ctx['typeA']->id,
                'rack_id' => $ctx['rackA']->id,
                'shelf_no' => 1,
                'nomor_box' => $exact128Bytes,
                'kapasitas_maksimal' => 20,
            ])
            ->assertCreated();

        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.unit-boxes.store'), [
                'archive_type_id' => $ctx['typeA']->id,
                'rack_id' => $ctx['rackA']->id,
                'shelf_no' => 1,
                'nomor_box' => $exact128Bytes,
                'kapasitas_maksimal' => 20,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nomor_box']);

        // 4. Data eksisting tak valid langsung di DB (140 byte & karakter kontrol) tidak membuat halaman daftar 500
        $legacyLong = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 2,
            'nomor_box' => $seventyAcuteE,
            'barcode_code' => $seventyAcuteE,
            'tahun' => 2026,
            'kapasitas_maksimal' => 20,
            'active' => true,
        ]);
        $legacyCtrl = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'rack_id' => $ctx['rackA']->id,
            'shelf_no' => 2,
            'nomor_box' => "LEGACY\nBAD",
            'barcode_code' => null,
            'tahun' => 2026,
            'kapasitas_maksimal' => 20,
            'active' => true,
        ]);
        $siblingValid = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SIBLING-OK', 20, 3);

        // Halaman daftar (JSON & HTML) tetap 200 OK, menandai baris bermasalah, dan box sehat tetap bisa dicetak
        $boxesJson = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk();
        $byId = collect($boxesJson->json('data'))->keyBy('id');
        $this->assertFalse((bool) $byId[$legacyLong->id]['qr_printable']);
        $this->assertFalse((bool) $byId[$legacyCtrl->id]['qr_printable']);
        $this->assertTrue((bool) $byId[$siblingValid->id]['qr_printable']);

        $this->flushHeaders();
        $this->actingAs($officerA)->get(route('elabel.dynamic.unit-boxes.index'))->assertOk();
        $this->actingAs($officerA)->get(route('elabel.dynamic.labels.index'))
            ->assertOk()
            ->assertSee('Perlu Perbaikan Kode')
            ->assertSee('BOX-SIBLING-OK');

        // Mencetak box legacy tak valid -> 422 (JSON) / redirect error (HTML), tanpa event box_label_printed
        $printEventsBefore = ArchiveEvent::where('unit_id', $unitA->id)
            ->where('action', 'box_label_printed')
            ->count();

        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-single', $legacyLong))
            ->assertUnprocessable();
        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.labels.print-batch', ['box_ids' => [$siblingValid->id, $legacyCtrl->id]]))
            ->assertUnprocessable();

        $this->flushHeaders();
        $this->actingAs($officerA)
            ->get(route('elabel.dynamic.labels.print-single', $legacyLong))
            ->assertRedirect(route('elabel.dynamic.labels.index'))
            ->assertSessionHas('error');

        $this->assertSame(
            $printEventsBefore,
            ArchiveEvent::where('unit_id', $unitA->id)->where('action', 'box_label_printed')->count()
        );

        // Box sehat pada unit yang sama tetap dapat dicetak
        $this->actingAs($officerA)
            ->get(route('elabel.dynamic.labels.print-single', $siblingValid))
            ->assertOk()
            ->assertSee('BOX-SIBLING-OK');
    }
}
