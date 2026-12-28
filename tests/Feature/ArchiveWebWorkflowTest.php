<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveWebWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF_V1 = "%PDF-1.4\nWEB V1\n%%EOF\n";

    protected const PDF_V2 = "%PDF-1.4\nWEB V2\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_admin_arsip_navigation_renders_archive_menu_without_special_catalogs_or_other_modules(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opdUser = User::factory()->create(['role' => UserRole::OPD]);
        $opd = Opd::create(['nama' => 'BPKAD Nav', 'singkatan' => 'BNV']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'NAV-ASET',
            'nama' => 'Bidang Aset Nav',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        // Admin Arsip melihat grup Manajemen Arsip & tautan cepat tanpa katalog khusus / modul non-arsip
        $html = $this->actingAs($petugas)
            ->get(route('elabel.dashboard'))
            ->assertOk()
            ->assertSee('MANAJEMEN ARSIP')
            ->assertSee('Cari &amp; Tambah Arsip', false)
            ->assertSee('Katalog Arsip')
            ->assertSee('Tambah Arsip')
            ->assertSee('Lokasi &amp; Box', false)
            ->assertSee('Layanan &amp; Peminjaman', false)
            ->assertSee('Layanan Arsip')
            ->assertSee('Pengaturan Penyimpanan')
            ->assertDontSee('Katalog BPKB')
            ->assertDontSee('Katalog Sertifikat')
            ->assertDontSee('Surat Penyerahan')
            ->assertDontSee('Data Aset Tanah')
            ->assertDontSee('Data Kendaraan Dinas')
            ->assertDontSee('Data Gedung &amp; Bangunan', false)
            ->assertDontSee('MASTER DATA')
            ->getContent();

        $this->assertStringContainsString(route('elabel.dynamic.register.create'), $html);

        // OPD tidak melihat menu Manajemen Arsip
        $this->actingAs($opdUser)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('MANAJEMEN ARSIP');
    }

    public function test_full_end_to_end_web_workflow_from_form_builder_to_restore_without_model_injection(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Web', 'singkatan' => 'BWB']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'WEB-ASET',
            'nama' => 'Bidang Aset Web',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        // 1. Buka Form Builder & buat jenis Surat Tugas (kolom wajib: tujuan) via HTML form
        $this->actingAs($petugas)->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertSee('Tambah Jenis Arsip Baru');

        $this->actingAs($petugas)->post(route('elabel.dynamic.forms.types.store'), [
            '_archive_unit_id' => $unit->id,
            'kode' => 'STG-WEB',
            'nama' => 'Surat Tugas Web',
            'schema_fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan', 'type' => 'text', 'required' => '1'],
            ],
        ])->assertRedirect(route('elabel.dynamic.forms.index'));

        $type = ArchiveType::where('unit_id', $unit->id)->where('kode', 'STG-WEB')->firstOrFail();

        // 2. Terbitkan versi v2 lewat Form Builder
        $this->actingAs($petugas)->post(route('elabel.dynamic.types.versions.store', $type), [
            '_archive_unit_id' => $unit->id,
            'schema_fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan', 'type' => 'text', 'required' => '1'],
                ['name' => 'kota', 'label' => 'Kota Tujuan', 'type' => 'text', 'required' => '0'],
            ],
        ])->assertRedirect(route('elabel.dynamic.forms.index'));

        // 3. Buat Ruangan -> Rak -> Box (pada Unit & Rak) -> Map lewat HTML form
        $this->actingAs($petugas)->post(route('elabel.dynamic.rooms.store'), [
            '_archive_unit_id' => $unit->id,
            'kode' => 'R-WEB',
            'nama' => 'Ruang Web',
        ])->assertRedirect(route('elabel.dynamic.rooms.index'));
        $room = ArchiveRoom::where('unit_id', $unit->id)->where('kode', 'R-WEB')->firstOrFail();

        $this->actingAs($petugas)->post(route('elabel.dynamic.racks.store'), [
            '_archive_unit_id' => $unit->id,
            'room_id' => $room->id,
            'kode' => 'RAK-WEB',
            'levels' => 4,
        ])->assertRedirect(route('elabel.dynamic.racks.index'));
        $rack = ArchiveRack::where('room_id', $room->id)->where('kode', 'RAK-WEB')->firstOrFail();

        $this->actingAs($petugas)->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertSee('Tambah Box Baru');

        $this->actingAs($petugas)->post(route('elabel.dynamic.unit-boxes.store'), [
            '_archive_unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'rack_id' => $rack->id,
            'shelf_no' => 2,
            'nomor_box' => 'BOX-WEB-001',
            'kapasitas_maksimal' => 20,
        ])->assertRedirect(route('elabel.dynamic.unit-boxes.index'));
        $box = ArchiveBox::where('unit_id', $unit->id)->where('nomor_box', 'BOX-WEB-001')->firstOrFail();

        $this->actingAs($petugas)->post(route('elabel.dynamic.folders.store'), [
            '_archive_unit_id' => $unit->id,
            'archive_box_id' => $box->id,
            'kode' => 'MAP-WEB',
            'nama' => 'Map Web',
        ])->assertRedirect(route('elabel.dynamic.folders.index'));
        $folder = ArchiveFolder::where('archive_box_id', $box->id)->where('kode', 'MAP-WEB')->firstOrFail();

        // 4. Buka halaman registrasi -> pastikan input metadata[tujuan], folder_id, dan _archive_unit_id hadir di HTML
        $this->actingAs($petugas)->get(route('elabel.dynamic.register.create', ['type_id' => $type->id]))
            ->assertOk()
            ->assertSee('name="metadata[tujuan]"', false)
            ->assertSee('name="folder_id"', false)
            ->assertSee('name="_archive_unit_id" value="'.$unit->id.'"', false);

        // Submit registrasi tanpa kolom wajib metadata[tujuan] -> gagal validasi
        $this->actingAs($petugas)->post(route('elabel.dynamic.register.store'), [
            '_archive_unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'medium' => 'keduanya',
            'archive_box_id' => $box->id,
            'folder_id' => $folder->id,
            'nomor_dokumen' => 'ST-WEB-FAIL',
            'nama_dokumen' => 'Gagal Tanpa Tujuan',
            'file' => UploadedFile::fake()->createWithContent('v1.pdf', self::PDF_V1),
        ])->assertSessionHasErrors('metadata.tujuan');

        // Submit registrasi valid dengan metadata[tujuan]
        $this->actingAs($petugas)->post(route('elabel.dynamic.register.store'), [
            '_archive_unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'medium' => 'keduanya',
            'archive_box_id' => $box->id,
            'folder_id' => $folder->id,
            'nomor_dokumen' => 'ST-WEB-001',
            'nama_dokumen' => 'Surat Tugas Web Satu',
            'tahun_dokumen' => 2026,
            'metadata' => ['tujuan' => 'Kunjungan Kerja', 'kota' => 'Palu'],
            'file' => UploadedFile::fake()->createWithContent('v1.pdf', self::PDF_V1),
        ])->assertRedirect();

        $item = ArchiveItem::where('unit_id', $unit->id)->where('nomor_dokumen', 'ST-WEB-001')->firstOrFail();

        // 5. Buka halaman detail -> pastikan form ubah informasi, upload versi, dan pintu tindakan lain (keluarkan) tampil
        $this->actingAs($petugas)->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->assertSee('Informasi Dokumen')
            ->assertSee('Ubah Informasi')
            ->assertSee('Riwayat File')
            ->assertSee('Unggah Versi Berkas Baru')
            ->assertSee('Tindakan lain')
            ->assertSee('Keluarkan dari katalog aktif');

        // Edit metadata & unggah versi v2 via form web
        $this->actingAs($petugas)->patch(route('elabel.dynamic.catalog.update', $item), [
            '_archive_unit_id' => $unit->id,
            'lock_version' => 1,
            'nomor_dokumen' => 'ST-WEB-001',
            'nama_dokumen' => 'Surat Tugas Web Revisi',
            'metadata' => ['tujuan' => 'Audit Lapangan', 'kota' => 'Donggala'],
        ])->assertRedirect(route('elabel.dynamic.catalog.show', $item));

        $this->actingAs($petugas)->post(route('elabel.dynamic.items.versions.store', $item), [
            '_archive_unit_id' => $unit->id,
            'kind' => 'primary',
            'logical_key' => 'main',
            'file' => UploadedFile::fake()->createWithContent('v2.pdf', self::PDF_V2),
        ])->assertRedirect(route('elabel.dynamic.catalog.show', $item));

        // 6. Ajukan layanan -> Setujui -> Kembalikan -> Keluarkan -> Pulihkan via form web
        $this->actingAs($petugas)->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->assertSee('Ajukan Permohonan Layanan');

        $this->actingAs($petugas)->post(route('elabel.dynamic.services.store'), [
            '_archive_unit_id' => $unit->id,
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'pinjam_fisik',
            'requester_name' => 'Petugas Uji',
            'keperluan' => 'Pemeriksaan fisik',
        ])->assertRedirect(route('elabel.dynamic.services.index'));

        $loan = ArchiveLoan::where('archive_item_id', $item->id)->firstOrFail();

        $this->assertSame(2, $item->fresh()->lock_version);
        $this->actingAs($petugas)->post(route('elabel.dynamic.services.approve', $loan), [
            '_archive_unit_id' => $unit->id,
        ])->assertRedirect();

        $this->assertSame(3, $item->fresh()->lock_version);
        $this->actingAs($petugas)->post(route('elabel.dynamic.services.returned', $loan), [
            '_archive_unit_id' => $unit->id,
            'return_condition' => 'baik',
        ])->assertRedirect(route('elabel.dynamic.returns.index'));

        $this->assertSame(4, $item->fresh()->lock_version);
        $this->actingAs($petugas)->post(route('elabel.dynamic.items.exit', $item), [
            '_archive_unit_id' => $unit->id,
            'reason' => 'Diserahkan sementara',
        ])->assertRedirect(route('elabel.dynamic.exits.index'));

        $exit = ArchiveExit::where('archive_item_id', $item->id)->firstOrFail();

        $this->assertSame(5, $item->fresh()->lock_version);
        $this->actingAs($petugas)->post(route('elabel.dynamic.exits.restore', $exit), [
            '_archive_unit_id' => $unit->id,
            'archive_box_id' => $box->id,
        ])->assertRedirect(route('elabel.dynamic.exits.index', ['state' => 'open']));

        $this->assertSame('aktif', $item->fresh()->lifecycle);
        $this->assertSame($box->id, $item->fresh()->archive_box_id);
        $this->assertSame(6, $item->fresh()->lock_version);
    }

    public function test_detail_page_lists_only_active_unit_members_excluding_revoked_and_other_unit_members(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $memberAktif = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'name' => 'Petugas Aktif Unit A']);
        $memberDicabut = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'name' => 'Petugas Dicabut Unit A']);
        $memberUnitB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'name' => 'Petugas Aktif Unit B']);

        $opd = Opd::create(['nama' => 'BPKAD Member', 'singkatan' => 'BMB']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'MEM-A', 'nama' => 'Unit Member A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'MEM-B', 'nama' => 'Unit Member B', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$memberAktif->id, $memberDicabut->id], $superadmin);
        $unitService->syncMembers($unitA, [$memberAktif->id], $superadmin); // Cabut memberDicabut (revoked_at terisi)
        $unitService->syncMembers($unitB, [$memberUnitB->id], $superadmin);

        $this->actingAs($superadmin)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])->assertOk();
        $this->actingAs($superadmin)->post(route('elabel.dynamic.forms.types.store'), [
            '_archive_unit_id' => $unitA->id,
            'kode' => 'MEM-DOC',
            'nama' => 'Dokumen Anggota',
            'schema_fields' => [],
        ])->assertRedirect();

        $type = ArchiveType::where('unit_id', $unitA->id)->where('kode', 'MEM-DOC')->firstOrFail();

        $this->actingAs($superadmin)->post(route('elabel.dynamic.register.store'), [
            '_archive_unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'MEM-001',
            'nama_dokumen' => 'Dokumen Uji Daftar Anggota',
            'file' => UploadedFile::fake()->createWithContent('mem.pdf', self::PDF_V1),
        ])->assertRedirect();

        $item = ArchiveItem::where('unit_id', $unitA->id)->where('nomor_dokumen', 'MEM-001')->firstOrFail();

        $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->assertSee('Petugas Aktif Unit A')
            ->assertDontSee('Petugas Dicabut Unit A')
            ->assertDontSee('Petugas Aktif Unit B');
    }

    public function test_form_builder_supports_multi_column_select_options_republish_and_safe_textcontent_rendering(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD FB', 'singkatan' => 'BFB']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'FB-ASET', 'nama' => 'Unit FB', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        // Buat jenis multi-kolom dengan select + options + baris opsional kosong
        $this->actingAs($petugas)->post(route('elabel.dynamic.forms.types.store'), [
            '_archive_unit_id' => $unit->id,
            'kode' => 'FB-SEL',
            'nama' => 'Surat Keputusan',
            'schema_fields' => [
                ['name' => 'prioritas', 'label' => 'Prioritas', 'type' => 'select', 'required' => '1', 'options' => 'Biasa, Penting, Segera'],
                ['name' => 'catatan', 'label' => 'Catatan', 'type' => 'textarea', 'required' => '0'],
                ['name' => '', 'label' => '', 'type' => 'text'], // baris kosong opsional diabaikan
            ],
        ])->assertRedirect(route('elabel.dynamic.forms.index'));

        $type = ArchiveType::where('unit_id', $unit->id)->where('kode', 'FB-SEL')->firstOrFail();
        $v1Fields = $type->latestVersion->schema_fields;
        $this->assertCount(2, $v1Fields);
        $this->assertSame(['Biasa', 'Penting', 'Segera'], $v1Fields[0]['options']);

        // Form Builder HTML menampilkan options tersimpan, tombol Tambah Kolom, dan pratinjau
        $this->actingAs($petugas)->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertSee('Biasa, Penting, Segera')
            ->assertSee('Tambah Kolom')
            ->assertSee('Pratinjau Skema');

        // Terbitkan v2 sambil mempertahankan opsi select & menambah kolom baru + 1 baris ekstra kosong
        $this->actingAs($petugas)->post(route('elabel.dynamic.types.versions.store', $type), [
            '_archive_unit_id' => $unit->id,
            'schema_fields' => [
                ['name' => 'prioritas', 'label' => 'Prioritas', 'type' => 'select', 'required' => '1', 'options' => 'Biasa, Penting, Segera'],
                ['name' => 'catatan', 'label' => 'Catatan', 'type' => 'textarea', 'required' => '0'],
                ['name' => 'tanggal_sk', 'label' => 'Tanggal SK', 'type' => 'date', 'required' => '0'],
                ['name' => '', 'label' => '', 'type' => 'text'],
            ],
        ])->assertRedirect(route('elabel.dynamic.forms.index'));

        $v2Fields = $type->fresh('latestVersion')->latestVersion->schema_fields;
        $this->assertCount(3, $v2Fields);
        $this->assertSame(['Biasa', 'Penting', 'Segera'], $v2Fields[0]['options']);

        // Halaman registrasi merender opsi select dan memakai textContent (bukan innerHTML) pada JS
        $registerHtml = $this->actingAs($petugas)
            ->get(route('elabel.dynamic.register.create', ['type_id' => $type->id]))
            ->assertOk()
            ->assertSee('Biasa')
            ->assertSee('Penting')
            ->assertSee('Segera')
            ->getContent();

        $this->assertStringContainsString('label.textContent = f.label || f.name;', $registerHtml);
        $this->assertStringNotContainsString('label.innerHTML', $registerHtml);
    }

    public function test_form_builder_preserves_zero_option_across_create_republish_and_metadata_registration(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Zero', 'singkatan' => 'BZR']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'ZR-ASET', 'nama' => 'Unit Zero', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        // 1. Pembuatan jenis dengan opsi " 0 , 1 , 0 ,  " mempertahankan "0", merapikan spasi, dan menghapus duplikasi
        $this->actingAs($petugas)->post(route('elabel.dynamic.forms.types.store'), [
            '_archive_unit_id' => $unit->id,
            'kode' => 'ZR-OPT',
            'nama' => 'Uji Opsi Nol',
            'schema_fields' => [
                ['name' => 'status_kode', 'label' => 'Status Kode', 'type' => 'select', 'required' => '1', 'options' => ' 0 , 1 , 0 ,  '],
            ],
        ])->assertRedirect(route('elabel.dynamic.forms.index'));

        $type = ArchiveType::where('unit_id', $unit->id)->where('kode', 'ZR-OPT')->firstOrFail();
        $this->assertSame(['0', '1'], $type->latestVersion->schema_fields[0]['options']);

        // 2. Halaman Form Builder menampilkan "0, 1"
        $this->actingAs($petugas)->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertSee('value="0, 1"', false);

        // 3. Publikasi ulang v2 tetap mempertahankan opsi ["0", "1"]
        $this->actingAs($petugas)->post(route('elabel.dynamic.types.versions.store', $type), [
            '_archive_unit_id' => $unit->id,
            'schema_fields' => [
                ['name' => 'status_kode', 'label' => 'Status Kode', 'type' => 'select', 'required' => '1', 'options' => ' 0 , 1 , 0 '],
            ],
        ])->assertRedirect(route('elabel.dynamic.forms.index'));

        $this->assertSame(['0', '1'], $type->fresh('latestVersion')->latestVersion->schema_fields[0]['options']);

        // 4. Registrasi dokumen dengan metadata bernilai "0" berhasil tersimpan sebagai "0"
        $this->actingAs($petugas)->post(route('elabel.dynamic.register.store'), [
            '_archive_unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'ZR-001',
            'nama_dokumen' => 'Dokumen Nilai Nol',
            'metadata' => ['status_kode' => '0'],
            'file' => UploadedFile::fake()->createWithContent('zr.pdf', self::PDF_V1),
        ])->assertRedirect();

        $savedItem = ArchiveItem::where('unit_id', $unit->id)->where('nomor_dokumen', 'ZR-001')->firstOrFail();
        $this->assertSame('0', $savedItem->metadata['status_kode'] ?? null);
    }

    public function test_services_page_displays_request_summary_decision_modal_and_success_auto_dismiss_only(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Svc', 'singkatan' => 'BSV']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'SV-ASET', 'nama' => 'Unit Svc', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(\App\Services\Elabel\Dynamic\ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'SV-DOC',
            'nama' => 'Surat Layanan',
            'schema_fields' => [],
        ], $petugas);
        $box = ArchiveBox::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-SV-1',
            'kapasitas_maksimal' => 10,
            'active' => true,
        ]);

        $item = ArchiveItem::findOrFail((int) $this->actingAs($petugas)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->postJson(route('elabel.dynamic.register.store'), [
                'archive_type_id' => $type->id,
                'medium' => 'fisik',
                'archive_box_id' => $box->id,
                'nomor_dokumen' => 'SV-001',
                'nama_dokumen' => 'Dokumen Uji Layanan',
            ])->assertCreated()->json('data.id'));

        $response = $this->actingAs($petugas)
            ->followingRedirects()
            ->post(route('elabel.dynamic.services.store'), [
                '_archive_unit_id' => $unit->id,
                'archive_item_id' => $item->id,
                'jenis_layanan' => 'pinjam_fisik',
                'requester_name' => 'Budi Pemohon',
                'due_on' => now('Asia/Makassar')->addDays(5)->toDateString(),
                'keperluan' => 'Audit dokumen <script>alert(1)</script>',
            ]);

        $response->assertOk()
            ->assertSee('data-auto-dismiss="true"', false)
            ->assertSee('Layanan &amp; Peminjaman', false)
            ->assertSee($item->register_no)
            ->assertSee('Dokumen Uji Layanan')
            ->assertSee('Budi Pemohon')
            ->assertSee('Audit dokumen &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('Audit dokumen <script>alert(1)</script>', false)
            ->assertSee('id="modalLoanDecision"', false)
            ->assertSee('js-loan-decision-btn', false);
    }

    public function test_p2_six_dynamic_pages_render_mobile_cards_without_duplicate_ids_or_modals(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Mobile', 'singkatan' => 'BMB']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'MB-ASET', 'nama' => 'Unit Mobile', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(\App\Services\Elabel\Dynamic\ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'MB-DOC',
            'nama' => 'Dokumen Mobile Uji',
            'schema_fields' => [],
        ], $petugas);
        $box1 = ArchiveBox::create(['unit_id' => $unit->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-MB-1', 'kapasitas_maksimal' => 10, 'active' => true]);
        $box2 = ArchiveBox::create(['unit_id' => $unit->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-MB-2', 'kapasitas_maksimal' => 10, 'active' => true]);

        $item = ArchiveItem::findOrFail((int) $this->actingAs($petugas)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unit->id])
            ->postJson(route('elabel.dynamic.register.store'), [
                'archive_type_id' => $type->id,
                'medium' => 'fisik',
                'archive_box_id' => $box1->id,
                'nomor_dokumen' => 'MB-001',
                'nama_dokumen' => 'Dokumen Dengan Nama Sangat Panjang Untuk Menguji Kartu Mobile Tanpa Geser Horizontal',
            ])->assertCreated()->json('data.id'));

        $this->actingAs($petugas)->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('data-mobile-list="catalog"', false)
            ->assertSee('arsip-touch-btn', false);

        $this->actingAs($petugas)->get(route('elabel.dynamic.movements.index'))
            ->assertOk()
            ->assertSee('data-mobile-list="movements"', false);

        $servicesHtml = $this->actingAs($petugas)->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->assertSee('data-mobile-list="services"', false)
            ->getContent();
        $this->assertSame(1, substr_count($servicesHtml, 'id="modalLoanDecision"'));

        $this->actingAs($petugas)->get(route('elabel.dynamic.returns.index'))
            ->assertOk()
            ->assertSee('data-responsive-list="returns"', false);

        $this->actingAs($petugas)->get(route('elabel.dynamic.exits.index'))
            ->assertOk()
            ->assertSee('data-responsive-list="exits"', false);

        $formsHtml = $this->actingAs($petugas)->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertSee('data-responsive-list="forms"', false)
            ->getContent();
        $this->assertSame(1, substr_count($formsHtml, 'id="publishVersion-'.$type->id.'"'));
        $this->assertSame(1, substr_count($formsHtml, 'id="previewType-'.$type->id.'"'));
    }

    public function test_p6_accessible_labels_and_consistent_indonesian_terminology(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD A11y', 'singkatan' => 'BA11']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'A11-ASET', 'nama' => 'Unit A11y', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        config()->set('archives.features.reports', true);
        config()->set('archives.features.retention', true);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $this->actingAs($petugas)->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('for="filterCatalogQ"', false)
            ->assertSee('id="filterCatalogQ"', false)
            ->assertSee('Nomor Register');

        $this->actingAs($petugas)->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->assertSee('Pinjam Fisik')
            ->assertSee('Permintaan Scan Digital')
            ->assertSee('Menunggu Persetujuan');

        $this->actingAs($petugas)->get(route('elabel.dynamic.reports.loans'))
            ->assertOk()
            ->assertSee('for="reportLoansJenis"', false)
            ->assertSee('Permintaan Scan Digital')
            ->assertSee('Menunggu Persetujuan')
            ->assertSee('Dikembalikan');

        $this->actingAs($petugas)->get(route('elabel.dynamic.retention-rules.index'))
            ->assertOk()
            ->assertSee('for="retentionRuleType"', false)
            ->assertSee('id="retentionRuleType"', false);

        $this->actingAs($petugas)->get(route('elabel.dynamic.retention-reviews.index'))
            ->assertOk()
            ->assertSee('for="retentionReviewQ"', false)
            ->assertSee('for="holdReasonTextarea"', false)
            ->assertSee('for="retentionDecisionSelect"', false);
    }
}
