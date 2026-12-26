<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveFileService;
use App\Services\Elabel\Dynamic\ArchiveStorageService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ArchiveFileVersionTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF_V1 = "%PDF-1.4\nVERSION 1\n%%EOF\n";

    protected const PDF_V2 = "%PDF-1.4\nVERSION 2 UPDATED\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_file_versioning_download_spoof_rejection_and_cross_item_reference_block(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'VER-A4',
            'nama' => 'Uji Versi',
            'schema_fields' => [],
        ], $petugasA);

        // Daftar item 1 & item 2 elektronik (v1)
        $headers = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id];

        $res1 = $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'VER-001',
            'nama_dokumen' => 'Dokumen Satu',
            'file' => UploadedFile::fake()->createWithContent('dok1-v1.pdf', self::PDF_V1),
        ], $headers)->assertCreated();

        $res2 = $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'VER-002',
            'nama_dokumen' => 'Dokumen Dua',
            'file' => UploadedFile::fake()->createWithContent('dok2-v1.pdf', self::PDF_V1),
        ], $headers)->assertCreated();

        $item1 = ArchiveItem::findOrFail((int) $res1->json('data.id'));
        $item2 = ArchiveItem::findOrFail((int) $res2->json('data.id'));

        // Unggah v2 untuk item 1
        $v2Res = $this->actingAs($petugasA)->post(route('elabel.dynamic.items.versions.store', $item1), [
            'file' => UploadedFile::fake()->createWithContent('dok1-v2.pdf', self::PDF_V2),
        ], $headers)->assertCreated();

        $this->assertSame(2, $v2Res->json('data.version'));
        $this->assertSame(hash('sha256', self::PDF_V2), $v2Res->json('data.checksum'));

        // Daftar versi mengembalikan v2 & v1
        $versionsRes = $this->actingAs($petugasA)
            ->getJson(route('elabel.dynamic.items.versions.index', $item1))
            ->assertOk();
        $this->assertCount(2, $versionsRes->json('data'));

        // Kedua versi dapat diunduh melalui controller terotorisasi
        $v1 = ArchiveAttachment::where('archive_item_id', $item1->id)->where('version', 1)->firstOrFail();
        $v2 = ArchiveAttachment::where('archive_item_id', $item1->id)->where('version', 2)->firstOrFail();

        $this->actingAs($petugasA)->get(route('elabel.dynamic.items.versions.download', [$item1, $v1]))->assertOk();
        $this->actingAs($petugasA)->get(route('elabel.dynamic.items.versions.download', [$item1, $v2]))->assertOk();

        // Tolak file palsu (ekstensi .pdf tapi magic bytes bukan PDF)
        $filesBefore = Storage::disk('local')->allFiles("dynamic/{$unitA->id}");
        $this->actingAs($petugasA)->post(route('elabel.dynamic.items.versions.store', $item1), [
            'file' => UploadedFile::fake()->createWithContent('spoofed.pdf', '<?php echo "evil";'),
        ], $headers)->assertStatus(422);
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles("dynamic/{$unitA->id}"));

        // Referensi lampiran silang (mencoba unduh lampiran item2 lewat URL item1) -> 404
        $item2V1 = ArchiveAttachment::where('archive_item_id', $item2->id)->firstOrFail();
        $this->actingAs($petugasA)
            ->get(route('elabel.dynamic.items.versions.download', [$item1, $item2V1]))
            ->assertNotFound();
    }

    public function test_failed_transaction_cleans_only_new_file_and_keeps_original_version_intact(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'RBK-A4',
            'nama' => 'Uji Rollback',
            'schema_fields' => [],
        ], $petugasA);

        $res = $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'RBK-001',
            'nama_dokumen' => 'Dokumen Rollback',
            'file' => UploadedFile::fake()->createWithContent('v1.pdf', self::PDF_V1),
        ], ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id])->assertCreated();

        $item = ArchiveItem::findOrFail((int) $res->json('data.id'));
        $v1 = ArchiveAttachment::where('archive_item_id', $item->id)->firstOrFail();
        $filesBefore = Storage::disk('local')->allFiles("dynamic/{$unitA->id}");

        // Simulasikan kegagalan di tengah transaksi (ArchiveEventLogger melempar exception)
        $failingLogger = Mockery::mock(ArchiveEventLogger::class);
        $failingLogger->shouldReceive('log')->once()->andThrow(new RuntimeException('Simulasi kegagalan commit DB'));

        $fileService = new ArchiveFileService(app(ArchiveStorageService::class), $failingLogger);

        try {
            $fileService->uploadVersion(
                $item,
                $unitA,
                UploadedFile::fake()->createWithContent('v2-fail.pdf', self::PDF_V2),
                $petugasA
            );
            $this->fail('Seharusnya melempar RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulasi kegagalan commit DB', $e->getMessage());
        }

        // File percobaan gagal sudah dibersihkan; file v1 asli tetap utuh & terbaca
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles("dynamic/{$unitA->id}"));
        $this->assertTrue(Storage::disk('local')->exists($v1->file_path));
        $this->assertSame(1, ArchiveAttachment::where('archive_item_id', $item->id)->count());
    }

    public function test_p5b_private_preview_enforces_triple_ability_cross_item_unit_revocation_and_missing_file(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Preview', 'singkatan' => 'BPV']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-PVA', 'nama' => 'Bidang PV A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-PVB', 'nama' => 'Bidang PV B', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);
        app(ArchiveUnitService::class)->syncMembers($unitB, [$petugasB->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, ['kode' => 'PV-DOC', 'nama' => 'Jenis PV', 'schema_fields' => []], $petugasA);
        $headersA = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id];

        // 1. Dokumen internal PDF -> pratinjau sah (200, inline, private/no-store, audit tercatat)
        $item1 = ArchiveItem::findOrFail((int) $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'PV-001',
            'nama_dokumen' => 'Dokumen Internal PDF',
            'file' => UploadedFile::fake()->createWithContent('internal.pdf', self::PDF_V1),
        ], $headersA)->assertCreated()->json('data.id'));
        $ver1 = ArchiveAttachment::where('archive_item_id', $item1->id)->firstOrFail();

        $item2 = ArchiveItem::findOrFail((int) $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'PV-002',
            'nama_dokumen' => 'Dokumen Kedua PDF',
            'file' => UploadedFile::fake()->createWithContent('second.pdf', self::PDF_V2),
        ], $headersA)->assertCreated()->json('data.id'));

        $previewRes = $this->actingAs($petugasA)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unitA->id])
            ->get(route('elabel.dynamic.items.versions.preview', [$item1, $ver1]))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewRes->headers->get('content-type'));
        $this->assertStringContainsString('inline;', (string) $previewRes->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', (string) $previewRes->headers->get('cache-control'));
        $this->assertDatabaseHas('archive_events', [
            'action' => 'file_version_previewed',
            'subject_id' => $ver1->id,
            'unit_id' => $unitA->id,
        ]);

        // 2. Versi lintas dokumen -> 404
        $this->actingAs($petugasA)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unitA->id])
            ->get(route('elabel.dynamic.items.versions.preview', [$item2, $ver1]))
            ->assertNotFound();

        // 3. Unit lain -> 403
        $this->actingAs($petugasB)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unitB->id])
            ->get(route('elabel.dynamic.items.versions.preview', [$item1, $ver1]))
            ->assertForbidden();

        // 4. Dokumen sensitif: hanya view_metadata + read_file (tanpa download) -> pratinjau ditolak 403
        $secretItem = ArchiveItem::findOrFail((int) $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeA->id,
            'medium' => 'elektronik',
            'access_level' => 'rahasia',
            'nomor_dokumen' => 'PV-SEC',
            'nama_dokumen' => 'Dokumen Sensitif Preview',
            'file' => UploadedFile::fake()->createWithContent('secret.pdf', self::PDF_V1),
        ], $headersA)->assertCreated()->json('data.id'));
        $secretVer = ArchiveAttachment::where('archive_item_id', $secretItem->id)->firstOrFail();

        app(\App\Services\Elabel\Dynamic\ArchiveGrantService::class)->syncUserGrants(
            $secretItem,
            $petugasA,
            ['view_metadata', 'read_file'],
            $superadmin
        );

        $this->actingAs($petugasA)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unitA->id])
            ->get(route('elabel.dynamic.items.versions.preview', [$secretItem, $secretVer]))
            ->assertForbidden();

        // 5. Setelah diberi ketiganya (view_metadata, read_file, download) -> pratinjau 200; setelah dicabut -> 403
        app(\App\Services\Elabel\Dynamic\ArchiveGrantService::class)->syncUserGrants(
            $secretItem,
            $petugasA,
            ['view_metadata', 'read_file', 'download'],
            $superadmin
        );
        $this->actingAs($petugasA)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unitA->id])
            ->get(route('elabel.dynamic.items.versions.preview', [$secretItem, $secretVer]))
            ->assertOk();

        app(\App\Services\Elabel\Dynamic\ArchiveGrantService::class)->syncUserGrants($secretItem, $petugasA, [], $superadmin);
        $this->actingAs($petugasA)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unitA->id])
            ->get(route('elabel.dynamic.items.versions.preview', [$secretItem, $secretVer]))
            ->assertForbidden();

        // 6. Berkas fisik hilang -> 404
        Storage::disk('local')->delete($ver1->file_path);
        $this->actingAs($petugasA)
            ->withHeaders(['X-Archive-Unit-Id' => (string) $unitA->id])
            ->get(route('elabel.dynamic.items.versions.preview', [$item1, $ver1]))
            ->assertNotFound();
    }
}
