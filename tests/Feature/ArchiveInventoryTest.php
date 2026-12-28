<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveInventoryLine;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveExitService;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveInventoryQuery;
use App\Services\Elabel\Dynamic\ArchiveLoanService;
use App\Services\Elabel\Dynamic\ArchiveMovementService;
use App\Services\Elabel\Dynamic\ArchiveReportQuery;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveInventoryTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.dossier', true);
        config()->set('archives.features.dossier_template', true);
        config()->set('archives.features.inventory', true);
        Storage::fake('local');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedTwoUnits(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $unassigned = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opdUser = User::factory()->create(['role' => UserRole::OPD]);

        $opd = Opd::create(['nama' => 'BPKAD Uji Stock Opname', 'singkatan' => 'BPKAD-SO']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-SO-A',
            'nama' => 'Bidang Aset Uji SO',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-SO-B',
            'nama' => 'Bidang Keuangan Uji SO',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$admin->id, $officerA->id, $officerA2->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($unitA, [
            'kode' => 'SO-A-'.substr(uniqid(), -4),
            'nama' => 'Arsip Aset Uji SO',
            'schema_fields' => [],
        ], $officerA);
        $typeB = $typeService->createType($unitB, [
            'kode' => 'SO-B-'.substr(uniqid(), -4),
            'nama' => 'Arsip Keuangan Uji SO',
            'schema_fields' => [],
        ], $officerB);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'R-SO-01', 'nama' => 'Ruang Arsip SO', 'active' => true]);
        $rackA = ArchiveRack::create(['room_id' => $roomA->id, 'kode' => 'RK-SO-01', 'levels' => 5, 'active' => true]);

        $roomB = ArchiveRoom::create(['unit_id' => $unitB->id, 'kode' => 'R-SO-02', 'nama' => 'Ruang Keuangan SO', 'active' => true]);
        $rackB = ArchiveRack::create(['room_id' => $roomB->id, 'kode' => 'RK-SO-02', 'levels' => 4, 'active' => true]);

        return [
            'superadmin' => $superadmin,
            'admin' => $admin,
            'officerA' => $officerA,
            'officerA2' => $officerA2,
            'officerB' => $officerB,
            'unassigned' => $unassigned,
            'opdUser' => $opdUser,
            'unitA' => $unitA,
            'unitB' => $unitB,
            'typeA' => $typeA,
            'typeB' => $typeB,
            'roomA' => $roomA,
            'rackA' => $rackA,
            'roomB' => $roomB,
            'rackB' => $rackB,
            'typeVerA' => (int) $typeA->versions()->latest('version')->value('id'),
            'typeVerB' => (int) $typeB->versions()->latest('version')->value('id'),
            'headersA' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id],
            'headersB' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitB->id],
        ];
    }

    private function createBox(ArchiveUnit $unit, int $typeId, ArchiveRack $rack, string $nomor, bool $active = true, ?string $barcode = null): ArchiveBox
    {
        return ArchiveBox::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $typeId,
            'rack_id' => $rack->id,
            'shelf_no' => 2,
            'nomor_box' => $nomor,
            'barcode_code' => $barcode ?? $nomor,
            'lokasi_rak' => "{$rack->room->kode} / {$rack->kode} / T2",
            'tahun' => 2026,
            'kapasitas_maksimal' => 50,
            'active' => $active,
        ]);
    }

    private function createItem(
        ArchiveUnit $unit,
        int $typeId,
        int $typeVerId,
        ?ArchiveBox $box,
        User $creator,
        string $regNo,
        string $medium = 'fisik',
        string $access = 'internal',
        string $lifecycle = 'aktif',
        ?ArchiveFolder $folder = null
    ): ArchiveItem {
        return ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $typeId,
            'type_version_id' => $typeVerId,
            'archive_box_id' => $box?->id,
            'folder_id' => $folder?->id,
            'register_no' => $regNo,
            'nomor_dokumen' => 'ND-'.$regNo,
            'nama_dokumen' => 'Dokumen '.$regNo,
            'tahun_dokumen' => 2026,
            'medium' => $medium,
            'access_level' => $access,
            'lifecycle' => $lifecycle,
            'registered_at' => now()->utc(),
            'created_by' => $creator->id,
        ]);
    }

    public function test_feature_flag_off_and_on_and_menu_11_tab_integration(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $headersA = $ctx['headersA'];

        // Saat sakelar ON -> Tab Cek Fisik Arsip (Stock Opname) tampil pada Menu 11 Manajemen Box & halaman Stock Opname dapat diakses
        $this->actingAs($officerA)->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertSee('Cek Fisik Arsip')
            ->assertSee(route('elabel.dynamic.inventories.index'));

        $this->actingAs($officerA)->get(route('elabel.dynamic.inventories.index'))
            ->assertOk()
            ->assertSee('Stock Opname Arsip Bidang')
            ->assertSee('Panduan Penggunaan')
            ->assertSee('Belum Ada Sesi Stock Opname');

        // Saat sakelar A6.3 OFF -> rute Stock Opname 404, Menu 11 Manajemen Box tetap 200 OK tanpa tab Stock Opname
        config()->set('archives.features.inventory', false);

        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.index'))
            ->assertNotFound();

        $this->flushHeaders();
        $this->actingAs($officerA)->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertDontSee(route('elabel.dynamic.inventories.index'));
    }

    public function test_qr_validation_rejects_invalid_ambiguous_inactive_cross_unit_and_unauthorized_users(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $unassigned = $ctx['unassigned'];
        $opdUser = $ctx['opdUser'];
        $unitA = $ctx['unitA'];
        $unitB = $ctx['unitB'];
        $headersA = $ctx['headersA'];

        $validBox = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-VALID-01');
        $inactiveBox = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-INACTIVE', false);
        $unitBBox = $this->createBox($unitB, $ctx['typeB']->id, $ctx['rackB'], 'BOX-SO-UNIT-B');

        // Duplikat kode QR lintas unit untuk uji ambiguitas global
        $ambigA = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-AMBIG-A', true, 'DUP-SO-QR-99');
        $this->createBox($unitB, $ctx['typeB']->id, $ctx['rackB'], 'BOX-SO-AMBIG-B-SECRET', true, 'DUP-SO-QR-99');

        // 1. QR valid terverifikasi
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.resolve-box'), ['qr_code' => 'BOX-SO-VALID-01'])
            ->assertOk()
            ->assertJsonPath('data.id', $validBox->id)
            ->assertJsonPath('data.has_open_session', false);

        // 2. QR tidak ditemukan -> 422
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.resolve-box'), ['qr_code' => 'TIDAK-ADA-999'])
            ->assertUnprocessable();

        // 3. QR karakter kontrol -> 422
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.resolve-box'), ['qr_code' => "BOX\nBAD"])
            ->assertUnprocessable();

        // 4. QR ambigu global -> 409 netral (tidak membocorkan Unit B)
        $ambigResp = $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.resolve-box'), ['qr_code' => 'DUP-SO-QR-99'])
            ->assertStatus(409);
        $this->assertStringNotContainsString('BOX-SO-AMBIG-B-SECRET', (string) $ambigResp->json('message'));
        $this->assertStringNotContainsString('UNIT-SO-B', (string) $ambigResp->json('message'));

        // Mulai via archive_box_id pada box ambigu juga ditolak 409
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $ambigA->id])
            ->assertStatus(409);

        // 5. Box nonaktif -> 422
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $inactiveBox->id])
            ->assertUnprocessable();

        // 6. Box lintas unit (via QR dan via ID) -> 403
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['qr_code' => 'BOX-SO-UNIT-B'])
            ->assertForbidden();
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $unitBBox->id])
            ->assertForbidden();

        // 7. Pengguna tanpa penugasan (403) & OPD (redirect home)
        $this->actingAs($unassigned)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.index'))
            ->assertForbidden();
        $this->flushHeaders();
        $this->actingAs($opdUser)->get(route('elabel.dynamic.inventories.index'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');
    }

    public function test_snapshot_excludes_digital_and_exited_items_and_records_all_results_with_discrepancy_close_and_parent_immutability(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        $box1 = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-MAIN-01');
        $box2 = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-OTHER-02');
        $emptyBox = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-EMPTY-03');
        $folder1 = ArchiveFolder::create(['archive_box_id' => $box1->id, 'kode' => 'MAP-01', 'nama' => 'Map Utama', 'active' => true]);

        $itemFisik = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'SO-FISIK-1', 'fisik', 'internal', 'aktif', $folder1);
        $itemHybrid = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'SO-HYB-2', 'keduanya', 'internal', 'aktif');
        $itemLoaned = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'SO-LOAN-3', 'fisik', 'internal', 'aktif');
        $itemRusak = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'SO-RUSAK-4', 'fisik', 'internal', 'aktif');
        $itemMissing = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'SO-MISS-5', 'fisik', 'internal', 'aktif');
        $itemDigital = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'SO-DIG-6', 'elektronik', 'internal', 'aktif');
        $itemExited = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'SO-EXIT-7', 'fisik', 'internal', 'keluar');
        $itemOtherBox = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box2, $officerA, 'SO-BOX2-8', 'fisik', 'internal', 'aktif');

        // Buat peminjaman fisik aktif yang sah untuk $itemLoaned
        $loanSvc = app(ArchiveLoanService::class);
        $loanReq = $loanSvc->requestLoan($unitA, $itemLoaned, [
            'jenis_layanan' => 'pinjam_fisik',
            'keperluan' => 'Pemeriksaan fisik uji SO',
            'due_on' => now('Asia/Makassar')->addDays(7)->toDateString(),
        ], $officerA);
        $activeLoan = $loanSvc->approve($unitA, $loanReq, $officerA);

        // 1. Uji box kosong dapat dimulai dan langsung ditutup
        $emptyStart = $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $emptyBox->id])
            ->assertCreated()
            ->assertJsonPath('data.summary.total_visible', 0)
            ->assertJsonPath('data.summary.has_no_visible_items', true);
        $emptyInvId = (int) $emptyStart->json('data.id');
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.close', $emptyInvId), ['lock_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.state', 'closed');

        // 2. Mulai sesi untuk box1 menggunakan QR code
        $startResp = $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['qr_code' => 'BOX-SO-MAIN-01'])
            ->assertCreated()
            ->assertJsonPath('data.summary.total_visible', 5)
            ->assertJsonPath('data.summary.unchecked', 5);
        $invId = (int) $startResp->json('data.id');

        // Pastikan digital & keluar TIDAK masuk snapshot
        $lineItemIds = ArchiveInventoryLine::where('inventory_id', $invId)->pluck('archive_item_id')->all();
        $this->assertNotContains($itemDigital->id, $lineItemIds);
        $this->assertNotContains($itemExited->id, $lineItemIds);
        $this->assertCount(5, $lineItemIds);

        // 3. Sesi aktif ganda untuk box yang sama ditolak 409
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $box1->id])
            ->assertStatus(409);

        // 4. Penutupan prematur saat masih ada dokumen belum diperiksa -> 422
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.close', $invId), ['lock_version' => 1])
            ->assertUnprocessable();

        // 5. Status Dipinjam ditolak 422 untuk dokumen tanpa pinjaman aktif
        $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemFisik->id]), [
                'review_token' => $this->lineToken($invId, $itemFisik->id),
                'lock_version' => 1,
                'result' => 'dipinjam',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['result']);

        // 6. Status Salah Lokasi ditolak 422 bila tidak menyertakan actual_box_id atau actual_location_note
        $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemHybrid->id]), [
                'review_token' => $this->lineToken($invId, $itemHybrid->id),
                'lock_version' => 1,
                'result' => 'salah_lokasi',
            ])
            ->assertUnprocessable();

        // 7. Catat 5 hasil berbeda (lengkap, salah_lokasi, dipinjam, rusak, tidak_ditemukan) sambil memeriksa lock_version
        $ver = 1;
        $r1 = $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemFisik->id]), [
                'review_token' => $this->lineToken($invId, $itemFisik->id),
                'lock_version' => $ver,
                'result' => 'lengkap',
                'notes' => 'Fisik utuh di map 01',
            ])->assertOk();
        $ver = (int) $r1->json('lock_version');

        // Stale lock_version ditolak 409
        $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemHybrid->id]), [
                'review_token' => $this->lineToken($invId, $itemHybrid->id),
                'lock_version' => 1,
                'result' => 'lengkap',
            ])->assertStatus(409);

        $r2 = $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemHybrid->id]), [
                'review_token' => $this->lineToken($invId, $itemHybrid->id),
                'lock_version' => $ver,
                'result' => 'salah_lokasi',
                'actual_box_id' => $box2->id,
                'actual_location_note' => 'Terselip di box 2',
            ])->assertOk();
        $ver = (int) $r2->json('lock_version');

        $r3 = $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemLoaned->id]), [
                'review_token' => $this->lineToken($invId, $itemLoaned->id),
                'lock_version' => $ver,
                'result' => 'dipinjam',
                'notes' => 'Terverifikasi pinjaman aktif',
            ])->assertOk()
            ->assertJsonPath('data.active_loan_id', $activeLoan->id);
        $ver = (int) $r3->json('lock_version');

        $r4 = $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemRusak->id]), [
                'review_token' => $this->lineToken($invId, $itemRusak->id),
                'lock_version' => $ver,
                'result' => 'rusak',
                'notes' => 'Sampul robek ringan',
            ])->assertOk();
        $ver = (int) $r4->json('lock_version');

        $r5 = $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemMissing->id]), [
                'review_token' => $this->lineToken($invId, $itemMissing->id),
                'lock_version' => $ver,
                'result' => 'tidak_ditemukan',
                'notes' => 'Tidak ada di box saat pengecekan',
            ])->assertOk();
        $ver = (int) $r5->json('lock_version');

        // 8. Catat temuan dokumen dari box lain yang ditemukan di box ini (tanpa mengubah lokasi asli!)
        $r6 = $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.unexpected-found', $invId), [
                'lock_version' => $ver,
                'archive_item_id' => $itemOtherBox->id,
                'notes' => 'Ditemukan di bagian belakang box 1',
            ])->assertCreated()
            ->assertJsonPath('data.line_type', 'unexpected_found')
            ->assertJsonPath('data.result', 'salah_lokasi');
        $ver = (int) $r6->json('lock_version');

        // Pastikan lokasi asli $itemHybrid dan $itemOtherBox TIDAK berubah otomatis!
        $this->assertSame($box1->id, (int) $itemHybrid->fresh()->archive_box_id);
        $this->assertSame($box2->id, (int) $itemOtherBox->fresh()->archive_box_id);
        $this->assertSame('approved', (string) $activeLoan->fresh()->status_persetujuan);
        $this->assertNull($activeLoan->fresh()->returned_at);

        // 9. Verifikasi progres 100% dibedakan dari kondisi lengkap (ada 5 selisih!)
        $detail = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.show', $invId))
            ->assertOk()
            ->assertJsonPath('data.summary.total_visible', 6)
            ->assertJsonPath('data.summary.checked', 6)
            ->assertJsonPath('data.summary.unchecked', 0)
            ->assertJsonPath('data.summary.progress_percent', 100)
            ->assertJsonPath('data.summary.lengkap', 1)
            ->assertJsonPath('data.summary.dipinjam', 1)
            ->assertJsonPath('data.summary.salah_lokasi', 2)
            ->assertJsonPath('data.summary.rusak', 1)
            ->assertJsonPath('data.summary.tidak_ditemukan', 1)
            ->assertJsonPath('data.summary.discrepancy_count', 5)
            ->assertJsonPath('data.summary.all_checked', true)
            ->assertJsonPath('data.summary.has_discrepancies', true)
            ->assertJsonPath('data.summary.all_complete', false);

        // 10. Tutup sesi dengan selisih (diizinkan karena seluruh dokumen sudah diperiksa)
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.close', $invId), [
                'lock_version' => $ver,
                'notes' => 'Ditutup dengan 5 selisih untuk tindak lanjut resmi.',
            ])->assertOk()
            ->assertJsonPath('data.state', 'closed');

        // 11. Sesi tertutup terkunci: tidak dapat ubah hasil, tambah temuan, atau tutup ulang
        $closedVer = (int) ArchiveInventory::find($invId)->lock_version;
        $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $itemFisik->id]), [
                'review_token' => str_repeat('0', 64),
                'lock_version' => $closedVer,
                'result' => 'rusak',
            ])->assertStatus(409);

        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.close', $invId), [
                'lock_version' => $closedVer,
            ])->assertStatus(409);

        // 12. Setelah ditutup, sesi baru pada box yang sama boleh dimulai kembali
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $box1->id])
            ->assertCreated();
    }

    public function test_live_drift_detection_when_item_moves_exits_restores_or_returns_mid_session_without_overwriting_snapshot(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        $box1 = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-DRIFT-1');
        $box2 = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-DRIFT-2');

        $itemMove = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'DRIFT-MOVE-1');
        $itemExit = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box1, $officerA, 'DRIFT-EXIT-2');

        $start = $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $box1->id])
            ->assertCreated();
        $invId = (int) $start->json('data.id');

        // Pindahkan $itemMove ke $box2 dan keluarkan $itemExit saat sesi sedang berjalan
        app(ArchiveMovementService::class)->move($unitA, $itemMove, $box2->id, null, 'Pindah saat SO berjalan', $officerA);
        $exit = app(ArchiveExitService::class)->exitItem($unitA, $itemExit, 'Keluar saat SO berjalan', $officerA);

        $detail = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.show', $invId))
            ->assertOk();

        $linesByItem = collect($detail->json('data.lines'))->keyBy('archive_item_id');

        // Snapshot awal tetap mencatat $box1, namun has_drift = true!
        $this->assertSame($box1->id, (int) $linesByItem[$itemMove->id]['expected_location']['archive_box_id']);
        $this->assertTrue((bool) $linesByItem[$itemMove->id]['has_drift']);
        $this->assertSame($box1->id, (int) $linesByItem[$itemExit->id]['expected_location']['archive_box_id']);
        $this->assertTrue((bool) $linesByItem[$itemExit->id]['has_drift']);

        // Pulihkan $itemExit ke box2 -> tetap terdeteksi drift box karena snapshot awal adalah box1
        app(ArchiveExitService::class)->restoreExit($unitA, $exit, $officerA, $box2->id, null);
        $detailAfterRestore = $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.show', $invId))
            ->assertOk();
        $linesAfter = collect($detailAfterRestore->json('data.lines'))->keyBy('archive_item_id');
        $this->assertTrue((bool) $linesAfter[$itemExit->id]['has_drift']);
    }

    public function test_sensitive_document_privacy_grant_revocation_close_coverage_and_audit_trail_filtering(): void
    {
        $ctx = $this->seedTwoUnits();
        $superadmin = $ctx['superadmin'];
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];
        $grants = app(ArchiveGrantService::class);

        $box = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-PRIV-01');
        $box2 = $this->createBox($unitA, $ctx['typeA']->id, $ctx['rackA'], 'BOX-SO-PRIV-02');

        $internalItem = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box, $officerA, 'SO-INT-01', 'fisik', 'internal');
        $secretItem = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box, $officerA, 'SO-SEC-02', 'fisik', 'rahasia');
        $secretOtherBox = $this->createItem($unitA, $ctx['typeA']->id, $ctx['typeVerA'], $box2, $officerA, 'SO-SEC-03', 'fisik', 'sangat_rahasia');

        // Hanya officerA punya grant view_metadata
        $grants->syncUserGrants($secretItem, $officerA, ['view_metadata'], $superadmin);

        // officerA memulai sesi -> melihat 2 dokumen
        $start = $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.store'), ['archive_box_id' => $box->id])
            ->assertCreated()
            ->assertJsonPath('data.summary.total_visible', 2);
        $invId = (int) $start->json('data.id');

        // officerA2 (tanpa grant) hanya melihat 1 dokumen pada index & show (HTML & JSON)
        $this->actingAs($officerA2)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.index'))
            ->assertOk()
            ->assertJsonPath('data.0.summary.total_visible', 1);

        $this->actingAs($officerA2)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.show', $invId))
            ->assertOk()
            ->assertJsonPath('data.summary.total_visible', 1)
            ->assertJsonPath('data.can_close', false);

        $this->flushHeaders();
        $this->actingAs($officerA2)->get(route('elabel.dynamic.inventories.show', $invId))
            ->assertOk()
            ->assertSee('SO-INT-01')
            ->assertDontSee('SO-SEC-02')
            ->assertDontSee('Dokumen SO-SEC-02');

        // officerA2 tidak boleh mencari atau mencatat dokumen sensitif box lain
        $this->actingAs($officerA2)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.search-misplaced', ['inventory' => $invId, 'q' => 'SO-SEC-03']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // officerA2 tidak boleh mencatat hasil pada dokumen sensitif -> 403 netral
        $this->actingAs($officerA2)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $secretItem->id]), [
                'review_token' => str_repeat('0', 64),
                'lock_version' => 1,
                'result' => 'lengkap',
            ])->assertForbidden();

        // officerA memeriksa kedua dokumen (termasuk dokumen rahasia) -> mencatat audit event
        $r1 = $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $internalItem->id]), [
                'review_token' => $this->lineToken($invId, $internalItem->id),
                'lock_version' => 1,
                'result' => 'lengkap',
            ])->assertOk();
        $ver = (int) $r1->json('lock_version');

        $r2 = $this->actingAs($officerA)->withHeaders($headersA)
            ->putJson(route('elabel.dynamic.inventories.lines.update', [$invId, $secretItem->id]), [
                'review_token' => $this->lineToken($invId, $secretItem->id),
                'lock_version' => $ver,
                'result' => 'lengkap',
            ])->assertOk();
        $ver = (int) $r2->json('lock_version');

        // Menu 28 (reports.activity) bagi officerA2 TIDAK boleh membocorkan event dokumen rahasia!
        $actA2 = $this->actingAs($officerA2)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.reports.activity'))
            ->assertOk();
        $recordedItemIds = collect($actA2->json('data'))
            ->where('action', 'inventory_line_recorded')
            ->pluck('new_data.archive_item_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
        $this->assertContains($internalItem->id, $recordedItemIds);
        $this->assertNotContains($secretItem->id, $recordedItemIds);

        // Meskipun kedua dokumen sudah diperiksa, officerA2 (tanpa cakupan penuh) DILARANG menutup sesi -> 403 netral
        $this->actingAs($officerA2)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.close', $invId), ['lock_version' => $ver])
            ->assertForbidden();

        // Beri grant ke officerA2 -> langsung melihat 2 dokumen (1 -> 2)
        $grants->syncUserGrants($secretItem, $officerA2, ['view_metadata'], $superadmin);
        $this->actingAs($officerA2)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.show', $invId))
            ->assertOk()
            ->assertJsonPath('data.summary.total_visible', 2)
            ->assertJsonPath('data.can_close', true);

        // Cabut grant dari officerA2 -> langsung turun kembali ke 1 dokumen (2 -> 1) dan gagal menutup 403
        $grants->syncUserGrants($secretItem, $officerA2, [], $superadmin);
        $this->actingAs($officerA2)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.show', $invId))
            ->assertOk()
            ->assertJsonPath('data.summary.total_visible', 1)
            ->assertJsonPath('data.can_close', false);

        $this->actingAs($officerA2)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.close', $invId), ['lock_version' => $ver])
            ->assertForbidden();

        // officerA (punya cakupan penuh) dapat menutup sesi
        $this->actingAs($officerA)->withHeaders($headersA)
            ->postJson(route('elabel.dynamic.inventories.close', $invId), ['lock_version' => $ver])
            ->assertOk()
            ->assertJsonPath('data.state', 'closed');
    }

    public function test_schema_readiness_blocks_inventory_cleanly_when_tables_missing_without_breaking_a0_to_a62(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $headersA = $ctx['headersA'];

        // Simulasikan kondisi sebelum migrasi A6.3 hanya pada SQLite (MySQL DDL auto-commit tidak cocok di dalam DatabaseTransactions)
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $readiness = app(ArchiveSchemaReadiness::class);
            $this->assertTrue($readiness->isInventoryReady());
            $this->assertSame([], $readiness->missingForInventory());

            return;
        }

        Schema::dropIfExists('archive_inventory_lines');
        Schema::dropIfExists('archive_inventories');
        app(ArchiveSchemaReadiness::class)->flushMemoized();

        $this->actingAs($officerA)->withHeaders($headersA)
            ->getJson(route('elabel.dynamic.inventories.index'))
            ->assertStatus(503)
            ->assertJsonPath('missing.0', 'archive_inventories');

        // Menu 11 Manajemen Box tetap berjalan 200 OK
        $this->flushHeaders();
        $this->actingAs($officerA)->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk();

        // Pulihkan tabel agar pengujian lain dalam sesi SQLite tetap sehat
        $migration = require database_path('migrations/2026_12_24_000001_create_archive_inventories_tables.php');
        $migration->up();
        app(ArchiveSchemaReadiness::class)->flushMemoized();
    }

    private function inventoryScenario(): array
    {
        $ctx = $this->seedTwoUnits();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA']);
        $a = $this->createBox($ctx['unitA'], $ctx['typeA']->id, $ctx['rackA'], 'SO-A');
        $b = $this->createBox($ctx['unitA'], $ctx['typeA']->id, $ctx['rackA'], 'SO-B');
        $make = fn ($code, $privacy = 'internal') => $this->createItem(
            $ctx['unitA'], $ctx['typeA']->id, $ctx['typeVerA'], $a, $ctx['officerA'], $code, 'fisik', $privacy
        );

        return [$ctx, $a, $b, $make, 'elabel.dynamic.inventories.'];
    }

    public function test_conflicting_box_inputs_and_move_after_review_block_closure(): void
    {
        [$ctx, $a, $b, $make, $name] = $this->inventoryScenario();
        $item = $make('SO-MOVE');
        $this->postJson(route($name.'store'), ['qr_code' => $a->nomor_box, 'archive_box_id' => $b->id])->assertStatus(422);
        $this->assertFalse(ArchiveInventory::where('unit_id', $ctx['unitA']->id)->exists());
        $id = $this->postJson(route($name.'store'), ['qr_code' => $a->nomor_box, 'archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $line = route($name.'lines.update', [$id, $item->id]);
        $this->putJson($line, ['review_token' => $this->lineToken($id, $item->id), 'lock_version' => 1, 'result' => 'lengkap'])->assertOk();
        app(ArchiveMovementService::class)->move($ctx['unitA'], $item, $b->id, null, 'Pindah saat SO', $ctx['officerA']);
        $this->getJson(route($name.'show', $id))->assertJsonPath('data.lines.0.needs_review', true)
            ->assertJsonPath('data.can_close', false)->assertJsonPath('data.summary.all_complete', false);
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertStatus(409);
        $this->putJson($line, ['review_token' => $this->lineToken($id, $item->id), 'lock_version' => 2, 'result' => 'salah_lokasi', 'actual_box_id' => $b->id])->assertOk();
        app(ArchiveMovementService::class)->move($ctx['unitA'], $item->fresh(), $a->id, null, 'Kembali setelah tinjauan', $ctx['officerA']);
        $this->postJson(route($name.'close', $id), ['lock_version' => 3])->assertStatus(409);
        $this->putJson($line, ['review_token' => $this->lineToken($id, $item->id), 'lock_version' => 3, 'result' => 'lengkap'])->assertOk();
        $this->postJson(route($name.'close', $id), ['lock_version' => 4])->assertOk();
        app(ArchiveMovementService::class)->move($ctx['unitA'], $item->fresh(), $b->id, null, 'Setelah tutup', $ctx['officerA']);
        $this->getJson(route($name.'show', $id))->assertJsonPath('data.lines.0.has_drift', false)
            ->assertJsonPath('data.lines.0.expected_location.archive_box_id', $a->id)
            ->assertJsonPath('data.lines.0.result', 'lengkap')->assertJsonCount(3, 'data.lines.0.result_history');
    }

    public function test_return_after_review_requires_new_result(): void
    {
        [$ctx, $a, , $make, $name] = $this->inventoryScenario();
        $item = $make('SO-LOAN');
        $user = $ctx['officerA'];
        $unit = $ctx['unitA'];
        $svc = app(ArchiveLoanService::class);
        $loan = $svc->approve($unit, $svc->requestLoan($unit, $item, [
            'jenis_layanan' => 'pinjam_fisik', 'keperluan' => 'Uji pinjam', 'due_on' => now()->addDays(7)->toDateString(),
        ], $user), $user);
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $line = route($name.'lines.update', [$id, $item->id]);
        $this->putJson($line, ['review_token' => $this->lineToken($id, $item->id), 'lock_version' => 1, 'result' => 'dipinjam'])->assertOk();
        $svc->markReturned($unit, $loan, $user);
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertStatus(409);
        $this->putJson($line, ['review_token' => $this->lineToken($id, $item->id), 'lock_version' => 2, 'result' => 'lengkap'])->assertOk();
        $this->postJson(route($name.'close', $id), ['lock_version' => 3])->assertOk();
    }

    public function test_incoming_review_bound_to_displayed_scope_and_notes_protected_after_revocation(): void
    {
        [$ctx, $a, , $make, $name] = $this->inventoryScenario();
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id, 'notes' => 'PrivateBefore'])->assertCreated()->json('data.id');
        $show = route($name.'show', $id);
        $close = route($name.'close', $id);
        $ack = route($name.'acknowledge-box-drift', $id);
        $make('SO-FIRST');
        $this->postJson($close, ['lock_version' => 1])->assertStatus(409);
        $token = $this->getJson($show)->assertJsonPath('data.can_close', false)->json('data.scope_token');
        $secret = $make('SO-HIDDEN', 'rahasia');
        $grants = app(ArchiveGrantService::class);
        $this->getJson($show)->assertJsonPath('data.scope_token', null)->assertDontSee('PrivateBefore')->assertDontSee('SO-HIDDEN');
        $grants->syncUserGrants($secret, $ctx['officerA'], ['view_metadata'], $ctx['superadmin']);
        $this->postJson($ack, ['lock_version' => 1, 'scope_token' => $token])->assertStatus(409);
        $fresh = $this->getJson($show)->assertJsonCount(2, 'data.incoming')->json('data.scope_token');
        $this->postJson($ack, ['lock_version' => 1, 'scope_token' => $fresh])->assertOk();
        $this->postJson($close, ['lock_version' => 2, 'notes' => 'PrivateAfter'])->assertOk();
        $this->getJson($show)->assertJsonPath('data.notes', 'PrivateBefore')->assertJsonPath('data.closing_notes', 'PrivateAfter')->assertJsonCount(0, 'data.lines');
        $grants->syncUserGrants($secret, $ctx['officerA'], [], $ctx['superadmin']);
        $this->getJson($show)->assertJsonPath('data.notes', null)->assertJsonPath('data.closing_notes', null)->assertDontSee('SO-HIDDEN');
        $this->getJson(route($name.'index', ['q' => 'PrivateBefore']))->assertJsonPath('total', 0);
        $this->flushHeaders();
        $this->get($show)->assertOk()->assertDontSee('PrivateBefore')->assertDontSee('PrivateAfter')->assertDontSee('SO-HIDDEN');
    }

    public function test_hidden_snapshot_never_discloses_notes_or_claims_box_is_empty(): void
    {
        [$ctx, $a, , $make, $name] = $this->inventoryScenario();
        $make('SO-SECRET', 'rahasia');
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id, 'notes' => 'HiddenMemo'])->assertCreated()->json('data.id');
        $this->actingAs($ctx['officerA2'])->getJson(route($name.'show', $id))->assertOk()
            ->assertJsonPath('data.summary.has_no_visible_items', true)->assertJsonPath('data.summary.all_complete', false)
            ->assertJsonPath('data.can_close', false)->assertDontSee('HiddenMemo')->assertDontSee('SO-SECRET');
        $this->postJson(route($name.'close', $id), ['lock_version' => 1])->assertForbidden();
    }

    public function test_failed_snapshot_rolls_back_the_entire_session(): void
    {
        [$ctx, $a, , $make, $name] = $this->inventoryScenario();
        $make('SO-ROLLBACK');
        $dispatcher = ArchiveInventoryLine::getEventDispatcher();
        ArchiveInventoryLine::setEventDispatcher(clone $dispatcher);
        try {
            ArchiveInventoryLine::creating(static function () {
                throw new \RuntimeException('Simulasi gagal membuat baris');
            });
            $this->withoutExceptionHandling()->postJson(route($name.'store'), ['archive_box_id' => $a->id]);
            $this->fail('Snapshot harus gagal.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulasi gagal membuat baris', $e->getMessage());
        } finally {
            ArchiveInventoryLine::setEventDispatcher($dispatcher);
        }
        $this->assertFalse(ArchiveInventory::where('archive_box_id', $a->id)->exists());
    }

    private function lineToken(int $id, int $itemId): string
    {
        $lines = $this->getJson(route('elabel.dynamic.inventories.show', $id))->assertOk()->json('data.lines');

        return collect($lines)->firstWhere('archive_item_id', $itemId)['review_token'];
    }

    public function test_old_form_after_move_cannot_mark_complete_or_close_without_review(): void
    {
        [$ctx, $a, $b, $make, $name] = $this->inventoryScenario();
        $item = $make('SO-STALE');
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $show = route($name.'show', $id);
        $line = route($name.'lines.update', [$id, $item->id]);
        $form = ['lock_version' => 1, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'lengkap'];
        $before = ArchiveInventoryLine::where('inventory_id', $id)->sole()->getAttributes();
        app(ArchiveMovementService::class)->move($ctx['unitA'], $item, $b->id, null, 'Pindah sebelum simpan', $ctx['officerA']);
        $this->putJson($line, $form)->assertStatus(409);
        $this->postJson(route($name.'close', $id), ['lock_version' => 1])->assertUnprocessable();
        $this->getJson($show)->assertJsonPath('data.lock_version', 1)->assertJsonPath('data.can_close', false)
            ->assertJsonPath('data.lines.0.has_drift', true)->assertJsonPath('data.summary.all_complete', false);
        $this->flushHeaders();
        $this->put($line, $form + ['_archive_unit_id' => $ctx['unitA']->id])->assertRedirect($show)->assertSessionHas('error');
        $this->get($show)->assertOk()->assertSee('Lokasi box dokumen di sistem berubah')->assertSee('name="review_token"', false);
        $this->assertSame($before, ArchiveInventoryLine::where('inventory_id', $id)->sole()->getAttributes());
        $this->withHeaders($ctx['headersA']);
        $this->putJson($line, [
            'lock_version' => 1, 'review_token' => $this->lineToken($id, $item->id),
            'result' => 'salah_lokasi', 'actual_box_id' => $b->id,
        ])->assertOk();
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertOk();
        $this->getJson($show)->assertJsonPath('data.lines.0.review_token', null);
    }

    public function test_loan_approval_and_return_invalidate_pending_edits(): void
    {
        [$ctx, $a, , $make, $name] = $this->inventoryScenario();
        $item = $make('SO-PENDING');
        $user = $ctx['officerA'];
        $unit = $ctx['unitA'];
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $line = route($name.'lines.update', [$id, $item->id]);
        $form = ['lock_version' => 1, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'lengkap'];
        $svc = app(ArchiveLoanService::class);
        $loan = $svc->approve($unit, $svc->requestLoan($unit, $item, [
            'jenis_layanan' => 'pinjam_fisik', 'keperluan' => 'Uji perubahan', 'due_on' => now()->addDays(7)->toDateString(),
        ], $user), $user);
        $this->putJson($line, $form)->assertStatus(409);
        $this->putJson($line, ['lock_version' => 1, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'dipinjam'])->assertOk();
        $correction = ['lock_version' => 2, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'rusak'];
        $svc->markReturned($unit, $loan, $user);
        $this->putJson($line, $correction)->assertStatus(409);
        $this->getJson(route($name.'show', $id))->assertJsonPath('data.lock_version', 2)
            ->assertJsonPath('data.lines.0.result', 'dipinjam')->assertJsonCount(1, 'data.lines.0.result_history');
        $this->putJson($line, ['lock_version' => 2, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'lengkap'])->assertOk();
        $this->postJson(route($name.'close', $id), ['lock_version' => 3])->assertOk();
    }

    public function test_review_token_is_required_and_bound_to_document_actor_and_version(): void
    {
        [$ctx, $a, , $make, $name] = $this->inventoryScenario();
        $first = $make('SO-ONE');
        $second = $make('SO-TWO');
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $line = route($name.'lines.update', [$id, $first->id]);
        $base = ['lock_version' => 1, 'result' => 'lengkap'];
        $this->putJson($line, $base)->assertJsonValidationErrors('review_token');
        $this->putJson($line, $base + ['review_token' => $this->lineToken($id, $second->id)])->assertStatus(409);
        $form = $base + ['review_token' => $this->lineToken($id, $first->id)];
        $this->actingAs($ctx['officerA2'])->putJson($line, $form)->assertStatus(409);
        $this->actingAs($ctx['officerA'])->putJson($line, $form)->assertOk();
        $form['lock_version'] = 2;
        $this->putJson($line, $form)->assertStatus(409);
    }

    public function test_open_inventory_page_renders_record_line_warning_without_alert_class(): void
    {
        [, $a, , $make, $name] = $this->inventoryScenario();
        $make('SO-WARN');
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');

        $this->flushHeaders();
        $response = $this->get(route($name.'show', $id))->assertOk();
        $html = $response->getContent();

        $this->assertMatchesRegularExpression('/<[^>]*\bid="recordLineWarning"[^>]*>/', $html);
        preg_match('/<[^>]*\bid="recordLineWarning"[^>]*>/', $html, $matches);
        $this->assertNotEmpty($matches);

        if (preg_match('/\bclass="([^"]*)"/', $matches[0], $classMatch)) {
            $this->assertDoesNotMatchRegularExpression('/(?:^|\s)alert(?:\s|$)/', $classMatch[1]);
        }
    }

    public function test_inventory_timestamps_are_stored_in_utc_and_formatted_accurately_in_wita(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);
        $frozenWita = Carbon::create(2026, 12, 25, 10, 30, 0, 'Asia/Makassar');
        Carbon::setTestNow($frozenWita);

        try {
            [, $a, , $make, $name] = $this->inventoryScenario();
            $item = $make('SO-WITA');

            $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])
                ->assertCreated()
                ->json('data.id');

            $this->putJson(route($name.'lines.update', [$id, $item->id]), [
                'lock_version' => 1,
                'review_token' => $this->lineToken($id, $item->id),
                'result' => 'lengkap',
            ])->assertOk();

            $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertOk();

            $rawInv = DB::table('archive_inventories')->where('id', $id)->first();
            $rawLine = DB::table('archive_inventory_lines')->where('inventory_id', $id)->first();

            $this->assertSame('2026-12-25 02:30:00', $rawInv->started_at);
            $this->assertSame('2026-12-25 02:30:00', $rawInv->closed_at);
            $this->assertSame('2026-12-25 02:30:00', $rawLine->observed_at);
            $this->assertSame('2026-12-25 02:30:00', $rawLine->review_acknowledged_at);

            $inv = ArchiveInventory::findOrFail($id)->fresh();
            $line = ArchiveInventoryLine::where('inventory_id', $id)->firstOrFail()->fresh();

            $this->assertSame('UTC', $inv->started_at->timezoneName);
            $this->assertSame('UTC', $inv->closed_at->timezoneName);
            $this->assertSame('UTC', $line->observed_at->timezoneName);
            $this->assertSame('UTC', $line->review_acknowledged_at->timezoneName);

            $this->getJson(route($name.'index'))
                ->assertOk()
                ->assertJsonPath('data.0.started_at_wita', '2026-12-25 10:30:00')
                ->assertJsonPath('data.0.closed_at_wita', '2026-12-25 10:30:00');

            $this->getJson(route($name.'show', $id))
                ->assertOk()
                ->assertJsonPath('data.started_at_wita', '2026-12-25 10:30:00')
                ->assertJsonPath('data.closed_at_wita', '2026-12-25 10:30:00')
                ->assertJsonPath('data.lines.0.observed_at_wita', '2026-12-25 10:30:00');

            $this->flushHeaders();
            $this->get(route($name.'show', $id))
                ->assertOk()
                ->assertSee('25/12/2026 10:30 WITA');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_summarize_many_matches_single_summary_and_avoids_n_plus_one_queries(): void
    {
        $ctx = $this->seedTwoUnits();
        $unit = $ctx['unitA'];
        $officerFull = $ctx['officerA'];
        $officerLimited = $ctx['officerA2'];
        $name = 'elabel.dynamic.inventories.';

        $boxes = [];
        for ($i = 1; $i <= 6; $i++) {
            $boxes[$i] = ArchiveBox::create([
                'unit_id' => $unit->id,
                'archive_type_id' => $ctx['typeA']->id,
                'rack_id' => $ctx['rackA']->id,
                'shelf_no' => 1,
                'nomor_box' => "BOX-BATCH-{$i}",
                'barcode_code' => "BC-BATCH-{$i}",
                'active' => true,
            ]);
        }

        $makeItem = function (string $reg, ArchiveBox $box, string $access = 'internal') use ($ctx, $unit, $officerFull): ArchiveItem {
            return ArchiveItem::create([
                'unit_id' => $unit->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeVerA'],
                'archive_box_id' => $box->id,
                'register_no' => $reg,
                'nomor_dokumen' => "DOC-{$reg}",
                'nama_dokumen' => "Dokumen {$reg}",
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => $access,
                'lifecycle' => 'aktif',
                'created_by' => $officerFull->id,
            ]);
        };

        $items = [];
        for ($i = 1; $i <= 6; $i++) {
            $items[$i] = $makeItem("BATCH-INT-{$i}", $boxes[$i], 'internal');
        }
        // Dokumen sensitif tanpa grant pada box 1 & 2 (officerLimited tidak boleh melihat/menghitungnya)
        $makeItem('BATCH-SENS-1', $boxes[1], 'rahasia');
        $makeItem('BATCH-SENS-2', $boxes[2], 'rahasia');

        $this->actingAs($officerFull)->withHeaders($ctx['headersA']);
        $invIds = [];
        for ($i = 1; $i <= 6; $i++) {
            $invIds[$i] = (int) $this->postJson(route($name.'store'), ['archive_box_id' => $boxes[$i]->id])
                ->assertCreated()
                ->json('data.id');
        }

        // Periksa dan tutup sesi 5 & 6 agar ada campuran open & closed
        foreach ([5, 6] as $closedIdx) {
            $this->putJson(route($name.'lines.update', [$invIds[$closedIdx], $items[$closedIdx]->id]), [
                'lock_version' => 1,
                'review_token' => $this->lineToken($invIds[$closedIdx], $items[$closedIdx]->id),
                'result' => 'lengkap',
            ])->assertOk();
            $this->postJson(route($name.'close', $invIds[$closedIdx]), ['lock_version' => 2])->assertOk();
        }

        // Periksa baris pada sesi 1 lalu buat drift lokasi box
        $this->putJson(route($name.'lines.update', [$invIds[1], $items[1]->id]), [
            'lock_version' => 1,
            'review_token' => $this->lineToken($invIds[1], $items[1]->id),
            'result' => 'lengkap',
        ])->assertOk();
        app(ArchiveMovementService::class)->move($unit, $items[1], $boxes[2]->id, null, 'Pindah ke box 2', $officerFull);

        // Tambahkan 1 dokumen baru masuk ke box 3 selama sesi 3 open (scope drift)
        $makeItem('BATCH-NEW-3', $boxes[3], 'internal');

        $inventories = ArchiveInventory::whereIn('id', $invIds)->orderBy('id')->get();
        $queryService = app(ArchiveInventoryQuery::class);

        foreach ([$officerFull, $officerLimited] as $actor) {
            $batchSummaries = $queryService->summarizeManyForUser($inventories, $actor, $unit);
            foreach ($inventories as $inv) {
                $singleSummary = $queryService->summarizeForUser($inv, $actor, $unit);
                $this->assertSame($singleSummary, $batchSummaries[$inv->id]);
            }
        }

        // Pastikan dokumen sensitif pada box 1 & 2 tidak terhitung untuk officerLimited
        $limitedSummaries = $queryService->summarizeManyForUser($inventories, $officerLimited, $unit);
        $this->assertSame(1, $limitedSummaries[$invIds[1]]['total_visible']);
        $this->assertSame(1, $limitedSummaries[$invIds[2]]['total_visible']);

        // Ukur jumlah query untuk 1 sesi vs 6 sesi (konstan / O(1))
        DB::enableQueryLog();
        DB::flushQueryLog();
        $queryService->summarizeManyForUser($inventories->take(1), $officerFull, $unit);
        $queriesForOne = count(DB::getQueryLog());

        DB::flushQueryLog();
        $queryService->summarizeManyForUser($inventories, $officerFull, $unit);
        $queriesForSix = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(10, $queriesForSix);
        $this->assertSame($queriesForOne, $queriesForSix);
    }

    public function test_medium_change_after_review_triggers_drift_and_blocks_closure(): void
    {
        [$ctx, $a, , $make, $name] = $this->inventoryScenario();
        $item = $make('SO-MEDIUM');
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $line = route($name.'lines.update', [$id, $item->id]);

        $this->putJson($line, [
            'lock_version' => 1,
            'review_token' => $this->lineToken($id, $item->id),
            'result' => 'lengkap',
        ])->assertOk();

        DB::table('archive_items')->where('id', $item->id)->update(['medium' => 'elektronik']);

        $showJson = $this->getJson(route($name.'show', $id))->assertOk();
        $showJson->assertJsonPath('data.lines.0.needs_review', true);
        $reasons = $showJson->json('data.lines.0.review_reasons');
        $this->assertNotEmpty($reasons);
        $this->assertStringContainsString('Bentuk dokumen berubah dari fisik menjadi elektronik', implode(' ', $reasons));

        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertStatus(409);

        // Tinjau ulang setelah perubahan medium agar sesi dapat ditutup
        $this->putJson($line, [
            'lock_version' => 2,
            'review_token' => $this->lineToken($id, $item->id),
            'result' => 'tidak_ditemukan',
            'notes' => 'Dialihmediakan ke elektronik',
        ])->assertOk();

        $this->postJson(route($name.'close', $id), ['lock_version' => 3])->assertOk();
    }

    public function test_round_trip_move_invalidates_form_and_returned_loan_requires_recheck(): void
    {
        [$ctx, $a, $b, $make, $name] = $this->inventoryScenario();
        $item = $make('QA-001');
        $user = $ctx['officerA'];
        $unit = $ctx['unitA'];
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $line = route($name.'lines.update', [$id, $item->id]);
        $form = ['lock_version' => 1, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'lengkap'];
        $move = app(ArchiveMovementService::class);
        foreach ([$b, $a] as $box) {
            $move->move($unit, $item->fresh(), $box->id, null, 'Relokasi simulasi', $user);
        }
        $this->putJson($line, $form)->assertStatus(409);
        $form['review_token'] = $this->lineToken($id, $item->id);
        $this->putJson($line, $form)->assertOk();
        $loans = app(ArchiveLoanService::class);
        $loan = $loans->approve($unit, $loans->requestLoan($unit, $item->fresh(), ['jenis_layanan' => 'pinjam_fisik', 'keperluan' => 'QA', 'due_on' => now()->addDays(4)->toDateString()], $user), $user);
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertStatus(409);
        $loans->markReturned($unit, $loan, $user);
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertStatus(409);
        $this->getJson(route($name.'show', $id))->assertJsonPath('data.lines.0.needs_review', true);
    }

    public function test_unresolved_unexpected_item_remains_a_discrepancy_in_storage_report(): void
    {
        [$ctx, $a, $b, $make, $name] = $this->inventoryScenario();
        $item = $make('QA-002');
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $b->id])->assertCreated()->json('data.id');
        $this->postJson(route($name.'unexpected-found', $id), ['archive_item_id' => $item->id, 'lock_version' => 1])->assertCreated();
        $this->putJson(route($name.'lines.update', [$id, $item->id]), ['lock_version' => 2, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'lengkap'])->assertUnprocessable();
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertOk();
        $this->getJson(route($name.'show', $id))->assertJsonPath('data.summary.all_complete', false)->assertJsonPath('data.summary.expected_visible', 0)->assertJsonPath('data.summary.unexpected_visible', 1)->assertJsonPath('data.summary.discrepancy_count', 1);

        $report = app(ArchiveReportQuery::class)->storageReport($ctx['officerA'], $ctx['unitA']);
        $this->assertSame(1, $report['rows']->firstWhere('id', $b->id)['last_inventory']['discrepancy_count']);
        $this->assertEquals($a->id, $item->fresh()->archive_box_id);
    }

    public function test_round_trip_move_after_review_prevents_closure(): void
    {
        [$ctx, $a, $b, $make, $name] = $this->inventoryScenario();
        $item = $make('QA-003');
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $this->putJson(route($name.'lines.update', [$id, $item->id]), ['lock_version' => 1, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'lengkap'])->assertOk();
        $move = app(ArchiveMovementService::class);
        $move->move($ctx['unitA'], $item->fresh(), $b->id, null, 'Simulasi keluar', $ctx['officerA']);
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertStatus(409);
        $move->move($ctx['unitA'], $item->fresh(), $a->id, null, 'Simulasi kembali', $ctx['officerA']);
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertStatus(409);
        $this->getJson(route($name.'show', $id))->assertJsonPath('data.summary.all_complete', false)->assertJsonCount(1, 'data.lines.0.result_history');
    }

    public function test_catalog_counts_and_partial_inventory_summary_follow_metadata_grants(): void
    {
        [$ctx, $a, $b, $make, $name] = $this->inventoryScenario();
        $item = $make('QA-004');
        $make('QA-005', 'rahasia');
        foreach (['forms', 'categories'] as $page) {
            $types = $this->getJson(route("elabel.dynamic.$page.index"))->assertOk()->json('data');
            $this->assertEquals(1, collect($types)->firstWhere('id', $ctx['typeA']->id)['items_count']);
        }
        $id = $this->postJson(route($name.'store'), ['archive_box_id' => $a->id])->assertCreated()->json('data.id');
        $this->putJson(route($name.'lines.update', [$id, $item->id]), ['lock_version' => 1, 'review_token' => $this->lineToken($id, $item->id), 'result' => 'lengkap'])->assertOk();
        $this->getJson(route($name.'show', $id))->assertJsonPath('data.summary.all_complete', true)->assertJsonPath('data.can_close', false)->assertJsonCount(1, 'data.lines');
        $this->postJson(route($name.'close', $id), ['lock_version' => 2])->assertForbidden();
        $this->flushHeaders();
        $this->get(route($name.'index'))->assertOk()->assertSee('Tanpa selisih dalam cakupan akses Anda')->assertDontSee('QA-005');
    }

    public function test_direct_archive_shortcuts_and_manual_require_the_correct_context(): void
    {
        $ctx = $this->seedTwoUnits();
        $page = $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.unit-boxes.index'))->assertOk();
        foreach (['dossiers', 'dossier-templates', 'inventories'] as $feature) {
            $this->assertGreaterThanOrEqual(3, substr_count($page->getContent(), route("elabel.dynamic.$feature.index")));
        }
        $this->actingAs($ctx['admin'])->getJson(route('elabel.dynamic.manual.superadmin'))->assertRedirect(route('home'));
        $this->actingAs($ctx['superadmin'])->get(route('elabel.dynamic.manual.superadmin'))->assertOk();
        $this->assertFileDoesNotExist(public_path('docs/panduan-pengguna-superadmin.pdf'));
    }
}
