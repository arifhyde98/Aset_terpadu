<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveUxSimplificationP4BCatalogDetailTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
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

    private function seedTwoUnitsFixture(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Uji P4B', 'singkatan' => 'P4B']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P4B-A',
            'nama' => 'Bidang Aset P4B A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P4B-B',
            'nama' => 'Bidang Perbendaharaan P4B B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitSvc = app(ArchiveUnitService::class);
        $unitSvc->syncMembers($unitA, [$admin->id, $adminArsip->id], $superadmin);
        $unitSvc->syncMembers($unitB, [$admin->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'SK-P4B-A',
            'nama' => 'SK Pengadaan P4B',
            'schema_fields' => [
                ['name' => 'tujuan_kegiatan', 'label' => 'Tujuan Kegiatan', 'type' => 'text', 'required' => false],
            ],
        ], $superadmin);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'R-P4B', 'nama' => 'Ruang Arsip P4B', 'active' => true]);
        $rackA = ArchiveRack::create(['room_id' => $roomA->id, 'kode' => 'RAK-01', 'levels' => 4, 'active' => true]);
        $boxA = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => $rackA->id,
            'shelf_no' => 2,
            'nomor_box' => 'BOX-P4B-01',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);
        $folderA = ArchiveFolder::create([
            'archive_box_id' => $boxA->id,
            'kode' => 'MAP-01',
            'nama' => 'Semester I',
            'active' => true,
        ]);

        $typeB = app(ArchiveTypeVersionService::class)->createType($unitB, [
            'kode' => 'SK-P4B-B',
            'nama' => 'SP2D Unit B',
            'schema_json' => ['fields' => []],
        ], $superadmin);

        return compact('superadmin', 'admin', 'adminArsip', 'unitA', 'unitB', 'typeA', 'typeB', 'boxA', 'folderA');
    }

    public function test_p4b_catalog_prioritizes_clarity_avoids_false_availability_and_avoids_n_plus_1_queries(): void
    {
        $fx = $this->seedTwoUnitsFixture();
        $unitA = $fx['unitA'];
        $typeA = $fx['typeA'];
        $boxA = $fx['boxA'];
        $folderA = $fx['folderA'];

        // Buat 12 item campuran (fisik, elektronik, keluar)
        for ($i = 1; $i <= 10; $i++) {
            ArchiveItem::create([
                'unit_id' => $unitA->id,
                'archive_type_id' => $typeA->id,
                'archive_box_id' => $boxA->id,
                'folder_id' => $folderA->id,
                'register_no' => sprintf('REG-P4B-FIS-%02d', $i),
                'nomor_dokumen' => sprintf('FIS/P4B/%02d', $i),
                'nama_dokumen' => "Dokumen Fisik P4B #{$i}",
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'lifecycle' => 'aktif',
                'access_level' => 'internal',
            ]);
        }
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'register_no' => 'REG-P4B-EL-01',
            'nomor_dokumen' => 'EL/P4B/01',
            'nama_dokumen' => 'Dokumen Elektronik P4B',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'register_no' => 'REG-P4B-OUT-01',
            'nomor_dokumen' => 'OUT/P4B/01',
            'nama_dokumen' => 'Dokumen Keluar P4B',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'keluar',
            'access_level' => 'internal',
        ]);

        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // Ukur jumlah kueri saat 12 dokumen, lalu tambah 8 dokumen lagi -> jumlah kueri HARUS tetap sama (0 kueri per baris / no N+1)
        $measureQueries = function ($actor) use ($unitA, $headers): array {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $html = $this->actingAs($actor)
                ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
                ->withHeaders($headers)
                ->get(route('elabel.dynamic.catalog.index'))
                ->assertOk()
                ->getContent();

            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            return ['count' => count($queries), 'html' => $html];
        };

        $baselineCounts = [];
        foreach ([$fx['adminArsip'], $fx['admin'], $fx['superadmin']] as $actor) {
            $res = $measureQueries($actor);
            $baselineCounts[$actor->id] = $res['count'];
            $html = $res['html'];

            // Kolom & keterangan netral tanpa menyimpulkan "Tersedia" dari status aktif saja
            $this->assertStringContainsString('Perihal &amp; Nomor Dokumen', $html);
            $this->assertStringContainsString('Lokasi Penyimpanan', $html);
            $this->assertStringContainsString('Kondisi File', $html);
            $this->assertStringContainsString('Status pinjam: lihat detail', $html);
            $this->assertStringContainsString('Non-fisik (elektronik)', $html);
            $this->assertStringContainsString('Keluar dari penyimpanan', $html);
            $this->assertStringContainsString('MAP-01', $html);
            $this->assertStringNotContainsString('>Tersedia<', $html);
        }

        for ($i = 11; $i <= 18; $i++) {
            ArchiveItem::create([
                'unit_id' => $unitA->id,
                'archive_type_id' => $fx['typeA']->id,
                'archive_box_id' => $fx['boxA']->id,
                'folder_id' => $fx['folderA']->id,
                'register_no' => sprintf('REG-P4B-%03d', $i),
                'nomor_dokumen' => sprintf('ST/P4B/%03d', $i),
                'nama_dokumen' => "Dokumen Fisik Unit A #{$i}",
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'lifecycle' => 'aktif',
                'access_level' => 'internal',
            ]);
        }

        $afterRes = $measureQueries($fx['adminArsip']);
        $this->assertSame(
            $baselineCounts[$fx['adminArsip']->id],
            $afterRes['count'],
            'Catalog index must not run per-row N+1 queries when row count increases'
        );

        // Batas lintas unit: admin_arsip (hanya anggota Unit A) tidak bisa membuka katalog Unit B
        $this->actingAs($fx['adminArsip'])
            ->withSession([ArchiveUnitContext::SESSION_KEY => $fx['unitB']->id])
            ->withHeaders(['X-Archive-Unit-Id' => (string) $fx['unitB']->id])
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertForbidden();

        // Admin (anggota Unit A & B) dapat membuka Unit B
        $this->actingAs($fx['admin'])
            ->withSession([ArchiveUnitContext::SESSION_KEY => $fx['unitB']->id])
            ->withHeaders(['X-Archive-Unit-Id' => (string) $fx['unitB']->id])
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk();
    }

    public function test_p4b_detail_separates_exit_action_into_nojs_details_and_handles_loan_electronic_exited_and_errors(): void
    {
        $fx = $this->seedTwoUnitsFixture();
        $unitA = $fx['unitA'];
        $typeA = $fx['typeA'];
        $boxA = $fx['boxA'];
        $folderA = $fx['folderA'];
        $adminArsip = $fx['adminArsip'];
        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // 1. Dokumen fisik aktif dengan pinjaman fisik aktif
        $loanedItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'type_version_id' => $typeA->latestVersion?->id,
            'archive_box_id' => $boxA->id,
            'folder_id' => $folderA->id,
            'register_no' => 'REG-P4B-LOAN-01',
            'nomor_dokumen' => 'LN/P4B/01',
            'nama_dokumen' => 'Dokumen Sedang Dipinjam',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
            'metadata' => ['tujuan_kegiatan' => 'Audit Semester'],
        ]);
        ArchiveLoan::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $loanedItem->id,
            'jenis_layanan' => 'pinjam_fisik',
            'requester_user_id' => $adminArsip->id,
            'requester_name' => $adminArsip->name,
            'keperluan' => 'Pemeriksaan fisik',
            'status_persetujuan' => 'approved',
        ]);

        $loanedHtml = $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $loanedItem))
            ->assertOk()
            ->getContent();

        $xpLoaned = $this->createDomXPath($loanedHtml);

        // Istilah P4B wajib tampil
        $this->assertStringContainsString('Informasi Dokumen', $loanedHtml);
        $this->assertStringContainsString('Ubah Informasi', $loanedHtml);
        $this->assertStringContainsString('Riwayat File', $loanedHtml);
        $this->assertStringContainsString('Tujuan Kegiatan', $loanedHtml);
        $this->assertStringContainsString('Sedang dipinjam fisik', $loanedHtml);
        $this->assertStringContainsString('R-P4B / RAK-01', $loanedHtml);

        // Tindakan keluar dipisahkan di dalam <details> "Tindakan lain", bukan tombol utama langsung
        $this->assertSame(1, $xpLoaned->query('//details[contains(@class,"arsip-other-actions-menu")]/summary[contains(normalize-space(.), "Tindakan lain")]')->length);
        $this->assertSame(1, $xpLoaned->query('//details[contains(@class,"arsip-other-actions-menu")]//a[@href="#form-exit-arsip" and contains(normalize-space(.), "Keluarkan dari katalog aktif")]')->length);
        $this->assertSame(1, $xpLoaned->query('//details[@id="form-exit-arsip"]')->length);

        // Saat pinjaman fisik aktif, tombol submit keluar pada #form-exit-arsip dan modal dalam keadaan disabled
        $this->assertSame(1, $xpLoaned->query('//details[@id="form-exit-arsip"]//button[@type="submit" and @disabled]')->length);
        $this->assertSame(1, $xpLoaned->query('//*[@id="modalShowExitItem"]//button[@type="submit" and @disabled]')->length);

        // 2. Dokumen aktif tanpa pinjaman -> validasi error tanpa JS membuka <details id="form-exit-arsip" open>
        $activeItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'archive_box_id' => $boxA->id,
            'register_no' => 'REG-P4B-ACT-01',
            'nomor_dokumen' => 'ACT/P4B/01',
            'nama_dokumen' => 'Dokumen Aktif Uji Validasi Keluar',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->from(route('elabel.dynamic.catalog.show', $activeItem))
            ->post(route('elabel.dynamic.items.exit', $activeItem), [
                '_archive_unit_id' => $unitA->id,
                'modal_source' => 'show_exit',
                'reason' => '',
            ])
            ->assertRedirect(route('elabel.dynamic.catalog.show', $activeItem))
            ->assertSessionHasErrors('reason');

        $errorHtml = $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $activeItem))
            ->assertOk()
            ->getContent();
        $xpErr = $this->createDomXPath($errorHtml);
        $this->assertSame(1, $xpErr->query('//details[@id="form-exit-arsip" and @open]')->length, 'Exit disclosure must open automatically on validation error for no-JS');

        // 3. Dokumen elektronik -> tidak ada tombol Pindahkan, keterangan non-fisik
        $elecItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'register_no' => 'REG-P4B-EL-02',
            'nomor_dokumen' => 'EL/P4B/02',
            'nama_dokumen' => 'Dokumen Elektronik Detail',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);
        $elecHtml = $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $elecItem))
            ->assertOk()
            ->getContent();
        $xpElec = $this->createDomXPath($elecHtml);
        $this->assertStringContainsString('Non-fisik (elektronik)', $elecHtml);
        $this->assertSame(0, $xpElec->query('//*[contains(@class,"js-open-show-movement-modal")]')->length);
        $this->assertSame(0, $xpElec->query('//*[@id="modalShowMovement"]')->length);

        // 4. Dokumen keluar -> tidak ada tindakan keluar, ada tautan pemulihan ke Arsip Keluar
        $exitedItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'register_no' => 'REG-P4B-OUT-02',
            'nomor_dokumen' => 'OUT/P4B/02',
            'nama_dokumen' => 'Dokumen Keluar Detail',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'keluar',
            'access_level' => 'internal',
        ]);
        $exitedHtml = $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $exitedItem))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('href="#form-exit-arsip"', $exitedHtml);
        $this->assertStringContainsString('Pulihkan di Arsip Keluar', $exitedHtml);
        $this->assertStringContainsString('Keluar dari penyimpanan', $exitedHtml);
    }

    public function test_p4b_sensitive_partial_revoked_and_expired_grants_keep_neutral_loan_and_strict_access(): void
    {
        $fx = $this->seedTwoUnitsFixture();
        $superadmin = $fx['superadmin'];
        $adminArsip = $fx['adminArsip'];
        $unitA = $fx['unitA'];
        $typeA = $fx['typeA'];
        $boxA = $fx['boxA'];
        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];
        $grants = app(ArchiveGrantService::class);

        $sensItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'archive_box_id' => $boxA->id,
            'register_no' => 'REG-P4B-SENS-01',
            'nomor_dokumen' => 'SENS/P4B/01',
            'nama_dokumen' => 'Dokumen Sensitif Uji P4B',
            'tahun_dokumen' => 2026,
            'medium' => 'keduanya',
            'lifecycle' => 'aktif',
            'access_level' => 'rahasia',
        ]);

        // Izin parsial: hanya view_metadata (tanpa edit, loan, read_file, download)
        $grants->syncUserGrants($sensItem, $adminArsip, ['view_metadata'], $superadmin);

        $htmlPartial = $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $sensItem))
            ->assertOk()
            ->getContent();

        // Tidak boleh menyimpulkan "Tidak ada pinjaman fisik aktif" jika user tidak punya izin edit
        $this->assertStringContainsString('Status pinjaman belum ditampilkan', $htmlPartial);
        $this->assertStringNotContainsString('Tidak ada pinjaman fisik aktif', $htmlPartial);
        // Tindakan ubah/keluar/layanan tidak boleh tampil
        $this->assertStringNotContainsString('Ubah Informasi', $htmlPartial);
        $this->assertStringNotContainsString('Tindakan lain', $htmlPartial);
        $this->assertStringNotContainsString('Ajukan Layanan', $htmlPartial);

        // Izin kedaluwarsa -> akses detail ditolak 403
        ArchiveItemGrant::where('archive_item_id', $sensItem->id)
            ->where('user_id', $adminArsip->id)
            ->update(['expires_at' => now()->utc()->subMinutes(5)]);

        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $sensItem))
            ->assertForbidden();

        // Berikan izin kembali lalu cabut -> akses detail ditolak 403
        $grants->syncUserGrants($sensItem, $adminArsip, ['view_metadata'], $superadmin);
        $grants->syncUserGrants($sensItem, $adminArsip, [], $superadmin);

        $this->actingAs($adminArsip)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $sensItem))
            ->assertForbidden();
    }
}
