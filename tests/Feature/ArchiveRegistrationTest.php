<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveRegistrationTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_register_three_valid_mediums_rejects_invalid_and_filters_missing_digital(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-B', 'nama' => 'Bidang Lain', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'STG-A4',
            'nama' => 'Surat Tugas',
            'schema_fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan', 'type' => 'text', 'required' => true],
            ],
        ], $petugasA);

        $boxA = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'nomor_box' => 'BOX-A4-001',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);
        $boxB = ArchiveBox::create([
            'unit_id' => $unitB->id,
            'archive_type_id' => $typeA->id,
            'nomor_box' => 'BOX-B4-001',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];
        $multipartHeaders = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id];

        // 1. Valid: Fisik (box wajib, file opsional)
        $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'fisik',
            'archive_box_id' => $boxA->id,
            'nomor_dokumen' => 'ST-FISIK-001',
            'nama_dokumen' => 'Dokumen Fisik Saja',
            'tahun_dokumen' => 2026,
            'metadata' => ['tujuan' => 'Inspeksi Aset'],
        ])->assertCreated();

        // 2. Valid: Elektronik (file wajib, tanpa box)
        $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'ST-ELEK-001',
            'nama_dokumen' => 'Dokumen Elektronik',
            'tahun_dokumen' => 2026,
            'metadata' => ['tujuan' => 'Rapat Daring'],
            'file' => UploadedFile::fake()->createWithContent('elektronik.pdf', self::PDF),
        ], $multipartHeaders)->assertCreated();

        // 3. Valid: Keduanya (box dan file wajib)
        $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'keduanya',
            'archive_box_id' => $boxA->id,
            'nomor_dokumen' => 'ST-DUAL-001',
            'nama_dokumen' => 'Dokumen Fisik dan Digital',
            'tahun_dokumen' => 2026,
            'metadata' => ['tujuan' => 'Audit Lapangan'],
            'file' => UploadedFile::fake()->createWithContent('dual.pdf', self::PDF),
        ], $multipartHeaders)->assertCreated();

        $this->assertSame(3, ArchiveItem::forUnit($unitA->id)->count());
        $this->assertCount(2, Storage::disk('local')->allFiles("dynamic/{$unitA->id}"));

        // 4. Tiga contoh tidak sah ditolak tanpa sisa dokumen atau file
        $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'ERR-001',
            'nama_dokumen' => 'Elektronik Tanpa File',
            'metadata' => ['tujuan' => 'Gagal'],
        ])->assertStatus(422);

        $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'fisik',
            'nomor_dokumen' => 'ERR-002',
            'nama_dokumen' => 'Fisik Tanpa Box',
            'metadata' => ['tujuan' => 'Gagal'],
        ])->assertStatus(422);

        $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'keduanya',
            'archive_box_id' => $boxB->id, // box milik Unit B!
            'nomor_dokumen' => 'ERR-003',
            'nama_dokumen' => 'Fisik Box Unit Lain',
            'metadata' => ['tujuan' => 'Gagal'],
            'file' => UploadedFile::fake()->createWithContent('should-cleanup.pdf', self::PDF),
        ], $multipartHeaders)->assertStatus(422);

        // Tetap 3 dokumen dan 2 file (file dari percobaan box Unit B bersih dihapus)
        $this->assertSame(3, ArchiveItem::forUnit($unitA->id)->count());
        $this->assertCount(2, Storage::disk('local')->allFiles("dynamic/{$unitA->id}"));

        // 5. Menu 24 Belum Digitalisasi hanya menampilkan dokumen fisik tanpa file
        $this->actingAs($petugasA)
            ->getJson(route('elabel.dynamic.catalog.index', ['digital' => 'missing']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.nomor_dokumen', 'ST-FISIK-001')
            ->assertJsonPath('data.0.digital_condition', 'belum_dipindai');
    }

    public function test_v1_document_remains_editable_with_v1_schema_after_v2_and_enforces_lock_version(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $versionService = app(ArchiveTypeVersionService::class);
        $type = $versionService->createType($unitA, [
            'kode' => 'STG-V1V2',
            'nama' => 'Surat Tugas',
            'schema_fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan', 'type' => 'text', 'required' => true],
            ],
        ], $petugasA);

        $box = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-V1V2-001',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $headerA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // Daftar ST-001 pada v1
        $res = $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'fisik',
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'ST-001',
            'nama_dokumen' => 'Surat Tugas Lama',
            'metadata' => ['tujuan' => 'Palu'],
        ])->assertCreated();

        $itemId = (int) $res->json('data.id');

        // Terbitkan v2 dengan kolom wajib tambahan 'tanggal_mulai'
        $versionService->publishVersion($type, [
            ['name' => 'tujuan', 'label' => 'Tujuan', 'type' => 'text', 'required' => true],
            ['name' => 'tanggal_mulai', 'label' => 'Tanggal Mulai', 'type' => 'date', 'required' => true],
        ], $petugasA);

        // Tolak kunci asing pada metadata
        $this->actingAs($petugasA)->withHeaders($headerA)->patchJson(route('elabel.dynamic.catalog.update', $itemId), [
            'lock_version' => 1,
            'metadata' => ['tujuan' => 'Donggala', 'kolom_liar' => 'hack'],
        ])->assertStatus(422);

        // ST-001 (v1) tetap bisa diperbarui tanpa mengisi tanggal_mulai (field baru v2)
        $this->actingAs($petugasA)->withHeaders($headerA)->patchJson(route('elabel.dynamic.catalog.update', $itemId), [
            'lock_version' => 1,
            'nama_dokumen' => 'Surat Tugas Lama Revisi',
            'metadata' => ['tujuan' => 'Donggala'],
        ])->assertOk()->assertJsonPath('data.lock_version', 2);

        // Optimistic lock: mencoba update lagi dengan lock_version lama (1) harus 409 Conflict
        $this->actingAs($petugasA)->withHeaders($headerA)->patchJson(route('elabel.dynamic.catalog.update', $itemId), [
            'lock_version' => 1,
            'nama_dokumen' => 'Konflik Suntingan',
            'metadata' => ['tujuan' => 'Konflik'],
        ])->assertStatus(409);

        // Dokumen baru ST-002 wajib memenuhi v2 (tanggal_mulai wajib)
        $this->actingAs($petugasA)->withHeaders($headerA)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'fisik',
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'ST-002',
            'nama_dokumen' => 'Surat Tugas Baru Tanpa Tanggal',
            'metadata' => ['tujuan' => 'Donggala'],
        ])->assertStatus(422);
    }

    public function test_web_registration_validation_errors_preserve_input_and_render_non_auto_dismiss_summary(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P1', 'singkatan' => 'BP1']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-P1', 'nama' => 'Bidang P1', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'P1-DOC',
            'nama' => 'Dokumen P1',
            'schema_fields' => [
                ['name' => 'asal_surat', 'label' => 'Asal Surat', 'type' => 'text', 'required' => true],
            ],
        ], $petugasA);

        $box = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-P1-01',
            'kapasitas_maksimal' => 20,
            'active' => true,
        ]);

        // Kirim form web dengan medium elektronik tanpa berkas -> redirect back dengan error & old input
        $response = $this->actingAs($petugasA)
            ->from(route('elabel.dynamic.register.create'))
            ->followingRedirects()
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $unitA->id,
                'archive_type_id' => $type->id,
                'medium' => 'elektronik',
                'nomor_dokumen' => 'P1-ELEK-01',
                'nama_dokumen' => 'Dokumen Uji P1',
                'metadata' => ['asal_surat' => 'Bagian Umum'],
            ]);

        $response->assertOk()
            ->assertSee('data-archive-bidang="1"', false)
            ->assertSee('id="validationErrorSummary"', false)
            ->assertSee('data-auto-dismiss="false"', false)
            ->assertSee('aria-describedby="help-archive-file err-file"', false)
            ->assertSee('P1-ELEK-01')
            ->assertSee('Bagian Umum')
            ->assertSee('pilih ulang berkas');
    }
}
