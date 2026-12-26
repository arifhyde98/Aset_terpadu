<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveExitService;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveUxV3P4OperatorConvenienceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    private function fakePdf(string $name = 'scan.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
    }

    public function test_p4_quick_scan_visibility_success_filter_preservation_and_conflicts(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P4', 'singkatan' => 'BPKAD-P4']);
        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P4',
            'nama' => 'Bidang Aset P4',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id, $petugasB->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'P4-ST',
            'nama' => 'Surat Tugas P4',
            'schema_fields' => [],
        ], $petugasA);
        $box = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-P4-1', 'kapasitas_maksimal' => 10, 'active' => true]);

        // Item 1: internal fisik tanpa scan -> boleh Unggah Scan
        $itemEditable = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-P4-EDIT',
            'nomor_dokumen' => 'P4-001',
            'nama_dokumen' => 'Dokumen Siap Scan',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        // Item 2: terbatas dengan grant view_metadata saja (tanpa edit) -> TIDAK boleh tampil tombol Unggah Scan
        $itemReadOnly = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-P4-RO',
            'nomor_dokumen' => 'P4-002',
            'nama_dokumen' => 'Dokumen Sensitif Hanya Lihat',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'terbatas',
        ]);
        app(ArchiveGrantService::class)->syncUserGrants($itemReadOnly, $petugasA, ['view_metadata'], $superadmin);

        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // Cek tombol Unggah Scan pada Belum Digitalisasi
        $missingHtml = $this->actingAs($petugasA)->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing', 'type_id' => $type->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="modalQuickScanUpload"', $missingHtml);
        $this->assertStringContainsString('data-register-no="REG-P4-EDIT"', $missingHtml);
        $this->assertStringNotContainsString('data-register-no="REG-P4-RO"', $missingHtml);

        // Pencabutan izin / tanpa izin edit ditolak 403 di server saat quick_scan
        $this->actingAs($petugasA)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $itemReadOnly), [
                '_archive_unit_id' => $unitA->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('denied.pdf'),
            ])->assertForbidden();
        $this->assertSame(0, ArchiveAttachment::where('archive_item_id', $itemReadOnly->id)->count());

        // Unggah cepat berhasil oleh petugas A, menjaga filter type_id & digital=missing, dan clamp page kosong ke valid
        $uploadRes = $this->actingAs($petugasA)->withHeaders($headers)
            ->post(route('elabel.dynamic.items.versions.store', $itemEditable), [
                '_archive_unit_id' => $unitA->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'return_type_id' => $type->id,
                'return_digital' => 'missing',
                'return_page' => 2,
                'file' => $this->fakePdf('first.pdf'),
            ]);

        $uploadRes->assertRedirect(route('elabel.dynamic.catalog.index', [
            'type_id' => $type->id,
            'digital' => 'missing',
        ]));
        $uploadRes->assertSessionHas('success');
        $this->assertSame(1, ArchiveAttachment::where('archive_item_id', $itemEditable->id)->count());

        // Konflik unggah bersamaan: petugas B mencoba quick_scan dokumen yang sudah diunggah petugas A -> 409, tanpa versi ganda & tanpa file yatim
        $filesBefore = Storage::disk('local')->allFiles("dynamic/{$unitA->id}");
        $this->actingAs($petugasB)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $itemEditable), [
                '_archive_unit_id' => $unitA->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('duplicate.pdf'),
            ])->assertStatus(409);

        $this->assertSame(1, ArchiveAttachment::where('archive_item_id', $itemEditable->id)->count());
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles("dynamic/{$unitA->id}"));

        // Jalur unggah versi disengaja di detail (tanpa quick_scan) tetap bisa membuat v2
        $this->actingAs($petugasB)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $itemEditable), [
                '_archive_unit_id' => $unitA->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'file' => $this->fakePdf('v2.pdf'),
            ])->assertCreated();
        $this->assertSame(2, ArchiveAttachment::where('archive_item_id', $itemEditable->id)->count());

        // Konflik status keluar: dokumen dikeluarkan lebih dulu -> quick_scan ditolak 409 tanpa file yatim
        $itemExited = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-P4-EX',
            'nomor_dokumen' => 'P4-003',
            'nama_dokumen' => 'Dokumen Keluar Sebelum Scan',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);
        app(ArchiveExitService::class)->exitItem($unitA, $itemExited, 'Diserahkan keluar', $petugasB);

        $filesBeforeExitUpload = Storage::disk('local')->allFiles("dynamic/{$unitA->id}");
        $this->actingAs($petugasA)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $itemExited), [
                '_archive_unit_id' => $unitA->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('exited.pdf'),
            ])->assertStatus(409);
        $this->assertSame(0, ArchiveAttachment::where('archive_item_id', $itemExited->id)->count());
        $this->assertSame($filesBeforeExitUpload, Storage::disk('local')->allFiles("dynamic/{$unitA->id}"));
    }

    public function test_p4_unit_header_bar_single_vs_multi_unit_and_revoked_unit_switch(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasSingle = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasMulti = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD P4 Unit', 'singkatan' => 'BPKAD-P4U']);
        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P4A',
            'nama' => 'Bidang Aset A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P4B',
            'nama' => 'Bidang Perbendaharaan B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasSingle->id, $petugasMulti->id], $superadmin);
        app(ArchiveUnitService::class)->syncMembers($unitB, [$petugasMulti->id], $superadmin);

        // 1. Petugas dengan 1 unit sah: hanya tampilkan nama unit, TANPA dropdown pemilih
        $singleHtml = $this->actingAs($petugasSingle)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-arsip-unit-header="1"', $singleHtml);
        $this->assertStringContainsString('UNIT-P4A — Bidang Aset A', $singleHtml);
        $this->assertStringNotContainsString('id="headerArchiveUnitSelect"', $singleHtml);

        // 2. Petugas dengan >1 unit sah: tampilkan pemilih unit di header Arsip Bidang
        $multiHtml = $this->actingAs($petugasMulti)
            ->withSession(['archive_active_unit_id' => $unitA->id])
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-arsip-unit-header="1"', $multiHtml);
        $this->assertStringContainsString('id="headerArchiveUnitSelect"', $multiHtml);
        $this->assertStringContainsString('UNIT-P4B — Bidang Perbendaharaan B', $multiHtml);

        // Pergantian unit mengarahkan ke dashboard unit tanpa membawa ID objek / filter sensitif
        $switchRes = $this->actingAs($petugasMulti)
            ->post(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id]);
        $switchRes->assertRedirect(route('elabel.dashboard'));
        $switchRes->assertSessionHas('success');

        // 3. Pencabutan akses unit B -> tab lama mencoba pindah ke unit B ditolak 403 (JSON) / error (web)
        app(ArchiveUnitService::class)->syncMembers($unitB, [], $superadmin);
        $this->actingAs($petugasMulti)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id])
            ->assertForbidden();

        // 4. Halaman non-Arsip Bidang (BPKB) tidak menampilkan header unit Arsip Bidang
        $bpkbHtml = $this->actingAs($superadmin)
            ->get(route('elabel.bpkb.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('data-arsip-unit-header="1"', $bpkbHtml);
    }
}
