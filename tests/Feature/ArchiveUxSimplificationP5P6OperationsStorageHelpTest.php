<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveUxSimplificationP5P6OperationsStorageHelpTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    private function createDomXPath(string $html): \DOMXPath
    {
        $withoutScripts = preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $html) ?? $html;
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$withoutScripts);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    private function seedTwoUnits(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P5P6', 'singkatan' => 'P5P6']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P56-A',
            'nama' => 'Bidang Aset P56 A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P56-B',
            'nama' => 'Bidang Keuangan P56 B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        $unitSvc = app(ArchiveUnitService::class);
        $unitSvc->syncMembers($unitA, [$admin->id, $adminArsip->id], $superadmin);
        $unitSvc->syncMembers($unitB, [$admin->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'ST-P56-A',
            'nama' => 'Surat Tugas P56 A',
            'schema_fields' => [],
        ], $superadmin);
        $typeB = app(ArchiveTypeVersionService::class)->createType($unitB, [
            'kode' => 'ST-P56-B',
            'nama' => 'Surat Tugas P56 B',
            'schema_fields' => [],
        ], $superadmin);

        $boxA1 = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'nomor_box' => 'BOX-P56-A1',
            'kapasitas_maksimal' => 10,
            'active' => true,
        ]);
        $boxA2Full = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'nomor_box' => 'BOX-P56-FULL',
            'kapasitas_maksimal' => 1,
            'active' => true,
        ]);
        $boxA3 = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'nomor_box' => 'BOX-P56-A3',
            'kapasitas_maksimal' => 10,
            'active' => true,
        ]);
        $folderA3 = ArchiveFolder::create([
            'unit_id' => $unitA->id,
            'archive_box_id' => $boxA3->id,
            'kode' => 'MAP-A3',
            'nama' => 'Map Tujuan A3',
            'active' => true,
        ]);
        $boxB1 = ArchiveBox::create([
            'unit_id' => $unitB->id,
            'archive_type_id' => $typeB->id,
            'nomor_box' => 'BOX-P56-B1',
            'kapasitas_maksimal' => 10,
            'active' => true,
        ]);

        return compact('superadmin', 'admin', 'adminArsip', 'unitA', 'unitB', 'typeA', 'typeB', 'boxA1', 'boxA2Full', 'boxA3', 'folderA3', 'boxB1');
    }

    public function test_p5_2_services_returns_distinguish_actions_respect_permissions_and_enforce_loan_and_exit_guards(): void
    {
        $fx = $this->seedTwoUnits();
        $unitA = $fx['unitA'];
        $adminArsip = $fx['adminArsip'];
        $superadmin = $fx['superadmin'];
        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        $physItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $fx['typeA']->id,
            'archive_box_id' => $fx['boxA1']->id,
            'register_no' => 'REG-P52-PHYS',
            'nomor_dokumen' => 'P52-001',
            'nama_dokumen' => 'Dokumen Fisik Layanan P5.2',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        $sensItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $fx['typeA']->id,
            'archive_box_id' => $fx['boxA1']->id,
            'register_no' => 'REG-P52-SENS',
            'nomor_dokumen' => 'P52-SENS',
            'nama_dokumen' => 'Dokumen Sensitif Tanpa Izin Pinjam',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'rahasia',
        ]);
        app(ArchiveGrantService::class)->syncUserGrants($sensItem, $adminArsip, ['view_metadata'], $superadmin);

        // Buat 2 pengajuan pinjam fisik (simulasi 2 permintaan) + 1 permintaan scan + 1 pinjaman sensitif
        $loanPhys1 = ArchiveLoan::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $physItem->id,
            'jenis_layanan' => 'pinjam_fisik',
            'requester_name' => 'Pemohon Satu',
            'keperluan' => 'Audit A',
            'status_persetujuan' => 'pending',
        ]);
        $loanPhys2 = ArchiveLoan::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $physItem->id,
            'jenis_layanan' => 'pinjam_fisik',
            'requester_name' => 'Pemohon Dua',
            'keperluan' => 'Audit B',
            'status_persetujuan' => 'pending',
        ]);
        $loanScan = ArchiveLoan::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $physItem->id,
            'jenis_layanan' => 'scan_digital',
            'requester_name' => 'Pemohon Scan',
            'keperluan' => 'Salinan digital',
            'status_persetujuan' => 'pending',
        ]);
        ArchiveLoan::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $sensItem->id,
            'jenis_layanan' => 'pinjam_fisik',
            'requester_name' => 'Pemohon Sensitif',
            'keperluan' => 'Audit Sensitif',
            'status_persetujuan' => 'pending',
        ]);

        $svcHtml = $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->assertSee('Semua')
            ->assertSee('Menunggu')
            ->assertSee('Dipinjam')
            ->assertSee('Terlambat')
            ->assertSee('Filter lainnya')
            ->assertSee('Setujui Pinjam')
            ->assertSee('Selesaikan Scan')
            ->assertSee('Tidak berlaku (scan)')
            ->getContent();

        // Petugas hanya punya view_metadata pada sensItem -> tidak boleh ada tombol keputusan atau form noscript untuk REG-P52-SENS
        $xpSvc = $this->createDomXPath($svcHtml);
        $this->assertSame(
            0,
            $xpSvc->query('//button[@data-register="REG-P52-SENS"]')->length,
            'User without loan permission must not see approve/reject buttons for sensitive item'
        );

        // Periksa kontrol keputusan pada KEDUA tampilan (tabel dan kartu):
        // 1. Grup tombol modal JS memiliki d-none secara default (tidak tampil sebagai tombol mati saat JS nonaktif)
        foreach (['arsip-panel-table', 'arsip-panel-cards'] as $containerClass) {
            $base = '//*[contains(@class,"'.$containerClass.'")]';
            $this->assertGreaterThanOrEqual(
                2,
                $xpSvc->query($base.'//*[contains(@class,"js-loan-decision-js-group") and contains(@class,"d-none")]')->length,
                "{$containerClass} must hide JS modal buttons by default with d-none"
            );

            // 2. Jalur <noscript> menyediakan konfirmasi <details> + form POST + Batal untuk pinjam fisik & scan
            foreach ([$loanPhys1, $loanScan] as $pendingLoan) {
                $approveAction = route('elabel.dynamic.services.approve', $pendingLoan);
                $rejectAction = route('elabel.dynamic.services.reject', $pendingLoan);
                $this->assertSame(
                    1,
                    $xpSvc->query($base.'//noscript//details//form[@method="POST" and @action="'.$approveAction.'"]')->length,
                    "{$containerClass} must render noscript POST approve form for loan #{$pendingLoan->id}"
                );
                $this->assertSame(
                    1,
                    $xpSvc->query($base.'//noscript//details//form[@method="POST" and @action="'.$rejectAction.'"]')->length,
                    "{$containerClass} must render noscript POST reject form for loan #{$pendingLoan->id}"
                );
                $this->assertGreaterThanOrEqual(
                    2,
                    $xpSvc->query($base.'//noscript//*[@data-nojs-loan-decision="'.$pendingLoan->id.'"]//a[normalize-space(.)="Batal"]')->length,
                    "{$containerClass} must provide cancel link inside noscript decision forms for loan #{$pendingLoan->id}"
                );
                $this->assertGreaterThanOrEqual(
                    2,
                    $xpSvc->query($base.'//noscript//*[@data-nojs-loan-decision="'.$pendingLoan->id.'"]//textarea[@name="catatan_admin"]')->length,
                    "{$containerClass} must provide catatan_admin textarea inside noscript decision forms"
                );
            }

            // 3. Akun tanpa izin loan (sensItem) tidak memiliki form noscript keputusan sama sekali
            $sensLoanId = ArchiveLoan::where('archive_item_id', $sensItem->id)->value('id');
            $this->assertSame(
                0,
                $xpSvc->query($base.'//noscript//*[@data-nojs-loan-decision="'.$sensLoanId.'"]')->length,
                "{$containerClass} must not render noscript decision controls for unauthorized sensitive item"
            );
        }

        // 4. Tanpa item terpilih: petunjuk noscript menuju Katalog Arsip tampil, dan tenggat menjelaskan diabaikan untuk scan
        $catalogUrl = route('elabel.dynamic.catalog.index');
        $this->assertSame(
            1,
            $xpSvc->query('//noscript//*[@data-nojs-catalog-hint="1"]//a[@href="'.$catalogUrl.'"]')->length,
            'No-JS catalog guidance link must appear when no item is preselected'
        );
        $this->assertStringContainsString('tenggat diabaikan oleh server', $svcHtml);
        $this->assertSame(0, $xpSvc->query('//input[@id="serviceDueOn" and @disabled]')->length);

        // Setujui pinjam fisik pertama -> sukses
        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->post(route('elabel.dynamic.services.approve', $loanPhys1), ['_archive_unit_id' => $unitA->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Larangan pinjaman fisik ganda: menyetujui pinjam fisik kedua saat yang pertama masih aktif ditolak 409/error
        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->postJson(route('elabel.dynamic.services.approve', $loanPhys2), ['_archive_unit_id' => $unitA->id])
            ->assertStatus(409);

        // Larangan pengeluaran saat dipinjam fisik aktif
        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.exit', $physItem), [
                '_archive_unit_id' => $unitA->id,
                'reason' => 'Mencoba keluar saat dipinjam',
            ])
            ->assertStatus(409);

        // Selesaikan scan digital tetap berhasil meski fisik sedang dipinjam
        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->post(route('elabel.dynamic.services.approve', $loanScan), ['_archive_unit_id' => $unitA->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Halaman pengembalian menampilkan pinjaman aktif & mencatat pengembalian
        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.returns.index'))
            ->assertOk()
            ->assertSee('REG-P52-PHYS')
            ->assertSee('Terima Kembali')
            ->assertSee('Panduan pengembalian arsip fisik');

        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->post(route('elabel.dynamic.services.returned', $loanPhys1), [
                '_archive_unit_id' => $unitA->id,
                'return_condition' => 'baik',
            ])
            ->assertRedirect(route('elabel.dynamic.returns.index'));

        $this->assertSame('returned', $loanPhys1->fresh()->status_persetujuan);
    }

    public function test_p5_3_storage_search_movement_consistency_and_edge_cases(): void
    {
        $fx = $this->seedTwoUnits();
        $unitA = $fx['unitA'];
        $admin = $fx['admin'];
        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // Isi boxA2Full sampai penuh (kapasitas 1)
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $fx['typeA']->id,
            'archive_box_id' => $fx['boxA2Full']->id,
            'register_no' => 'REG-P53-FILLER',
            'nomor_dokumen' => 'P53-FILL',
            'nama_dokumen' => 'Pengisi Box Penuh',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        $movableItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $fx['typeA']->id,
            'archive_box_id' => $fx['boxA1']->id,
            'register_no' => 'REG-P53-MOVE',
            'nomor_dokumen' => 'P53-MOVE',
            'nama_dokumen' => 'Dokumen Pindah P5.3',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        $electronicItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $fx['typeA']->id,
            'register_no' => 'REG-P53-EL',
            'nomor_dokumen' => 'P53-EL',
            'nama_dokumen' => 'Dokumen Elektronik P5.3',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        // Cek pencarian cepat pada halaman Box, Map, dan Pemindahan
        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertSee('id="boxListSearchInput"', false)
            ->assertSee('BOX-P56-A1');

        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.folders.index'))
            ->assertOk()
            ->assertSee('id="folderListSearchInput"', false)
            ->assertSee('MAP-A3');

        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.movements.index'))
            ->assertOk()
            ->assertSee('id="movementSummaryPreview"', false)
            ->assertSee('Prasyarat &amp; hasil pemindahan', false);

        $historyBefore = ArchiveMovement::where('archive_item_id', $movableItem->id)->count();

        // 1. Gagal pindah ke box penuh -> lokasi & riwayat tetap utuh
        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->postJson(route('elabel.dynamic.movements.store'), [
                '_archive_unit_id' => $unitA->id,
                'archive_item_id' => $movableItem->id,
                'to_box_id' => $fx['boxA2Full']->id,
                'reason' => 'Uji pindah ke box penuh',
            ])
            ->assertStatus(422);
        $this->assertSame($fx['boxA1']->id, $movableItem->fresh()->archive_box_id);
        $this->assertSame($historyBefore, ArchiveMovement::where('archive_item_id', $movableItem->id)->count());

        // 2. Gagal pindah ke box beda unit -> lokasi & riwayat tetap utuh
        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->postJson(route('elabel.dynamic.movements.store'), [
                '_archive_unit_id' => $unitA->id,
                'archive_item_id' => $movableItem->id,
                'to_box_id' => $fx['boxB1']->id,
                'reason' => 'Uji pindah lintas unit',
            ])
            ->assertStatus(422);
        $this->assertSame($fx['boxA1']->id, $movableItem->fresh()->archive_box_id);

        // 3. Gagal pindah dokumen elektronik -> ditolak & tanpa riwayat
        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->postJson(route('elabel.dynamic.movements.store'), [
                '_archive_unit_id' => $unitA->id,
                'archive_item_id' => $electronicItem->id,
                'to_box_id' => $fx['boxA3']->id,
                'reason' => 'Uji pindah elektronik',
            ])
            ->assertStatus(422);
        $this->assertNull($electronicItem->fresh()->archive_box_id);

        // 4. Berhasil pindah ke boxA3 + folderA3 -> lokasi & riwayat konsisten
        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->post(route('elabel.dynamic.movements.store'), [
                '_archive_unit_id' => $unitA->id,
                'archive_item_id' => $movableItem->id,
                'to_box_id' => $fx['boxA3']->id,
                'to_folder_id' => $fx['folderA3']->id,
                'reason' => 'Penataan ulang rak 2026',
            ])
            ->assertRedirect(route('elabel.dynamic.movements.index'))
            ->assertSessionHas('success');

        $moved = $movableItem->fresh();
        $this->assertSame($fx['boxA3']->id, $moved->archive_box_id);
        $this->assertSame($fx['folderA3']->id, $moved->folder_id);
        $this->assertSame($historyBefore + 1, ArchiveMovement::where('archive_item_id', $movableItem->id)->count());
    }

    public function test_p6_contextual_help_respects_feature_flags_and_p4_polish_renders_single_tindakan_lain_door(): void
    {
        $fx = $this->seedTwoUnits();
        $unitA = $fx['unitA'];
        $adminArsip = $fx['adminArsip'];
        $admin = $fx['admin'];
        $superadmin = $fx['superadmin'];
        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        $item = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $fx['typeA']->id,
            'archive_box_id' => $fx['boxA1']->id,
            'register_no' => 'REG-P6-001',
            'nomor_dokumen' => 'P6-001',
            'nama_dokumen' => 'Dokumen Uji P6 dan P4 Polish',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        // Fitur opsional mati -> panduan beranda TIDAK boleh menyebut Cek Fisik Arsip
        config()->set('archives.features.inventory', false);
        config()->set('archives.features.batch', false);
        config()->set('archives.features.dossier', false);
        config()->set('archives.features.reports', false);

        foreach ([$adminArsip, $admin, $superadmin] as $actor) {
            $homeRoute = $actor->role === UserRole::ADMIN_ARSIP ? 'elabel.dashboard' : 'elabel.dynamic.dashboard';
            $homeHtml = $this->actingAs($actor)
                ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
                ->withHeaders($headers)
                ->get(route($homeRoute))
                ->assertOk()
                ->assertSee('Panduan singkat alur kerja')
                ->assertDontSee('Cek Fisik Arsip')
                ->getContent();

            $xpHome = $this->createDomXPath($homeHtml);
            $this->assertSame(1, $xpHome->query('//details[contains(@class,"arsip-help-details")]')->length);
        }

        // Cek panduan P6 di Registrasi & Katalog
        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.register.create'))
            ->assertOk()
            ->assertSee('Contoh isian, hak akses')
            ->assertSee('090/123/BPKAD/2026');

        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('Tips pencarian');

        // Penyelesaian P4: tepat SATU ringkasan "Tindakan lain" pada halaman detail
        $detailHtml = $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->getContent();
        $xpDetail = $this->createDomXPath($detailHtml);

        $this->assertSame(
            1,
            $xpDetail->query('//summary[contains(normalize-space(.), "Tindakan lain")]')->length,
            'Detail page must render exactly one "Tindakan lain" summary door'
        );
        $this->assertSame(1, $xpDetail->query('//details[@id="form-exit-arsip"]')->length);
        $this->assertSame(1, $xpDetail->query('//details[contains(@class,"arsip-other-actions-menu")]//a[@href="#form-exit-arsip"]')->length);
    }
}
