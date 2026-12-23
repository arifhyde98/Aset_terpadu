<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveFileService;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use App\Services\Elabel\DynamicArchiveService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ArchiveLegacyIsolationTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\nLEGACY ISOLATION\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_legacy_routes_block_unit_managed_objects_and_cross_references_whether_feature_on_or_off(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD Legacy', 'singkatan' => 'BLG']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-ISO',
            'nama' => 'Unit Isolasi',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        // Data lama (non-unit)
        $legacyType = ArchiveType::create(['kode' => 'LEG-01', 'nama' => 'Jenis Lama', 'is_active' => true]);
        $legacyBox = ArchiveBox::create(['archive_type_id' => $legacyType->id, 'nomor_box' => 'BOX-LEG-01', 'kapasitas_maksimal' => 50]);
        $legacyItem = ArchiveItem::create([
            'archive_type_id' => $legacyType->id,
            'archive_box_id' => $legacyBox->id,
            'nomor_dokumen' => 'DOC-LEG-01',
            'nama_dokumen' => 'Dokumen Lama Sah',
            'status' => 'Tersedia',
        ]);

        // Data baru milik unit pilot
        $unitType = ArchiveType::create(['unit_id' => $unit->id, 'kode' => 'UNT-01', 'nama' => 'Jenis Unit Pilot', 'is_active' => true]);
        $unitBox = ArchiveBox::create(['unit_id' => $unit->id, 'archive_type_id' => $unitType->id, 'nomor_box' => 'BOX-UNT-01', 'kapasitas_maksimal' => 50]);
        Storage::disk('local')->put('dynamic/unit-secret.pdf', self::PDF);
        $unitItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $unitType->id,
            'archive_box_id' => $unitBox->id,
            'nomor_dokumen' => 'DOC-UNT-01',
            'nama_dokumen' => 'Dokumen Unit Pilot Rahasia',
            'file_scan_pdf' => 'dynamic/unit-secret.pdf',
            'status' => 'Tersedia',
        ]);
        $unitAttachment = ArchiveAttachment::create([
            'archive_item_id' => $unitItem->id,
            'file_title' => 'secret.pdf',
            'file_path' => 'dynamic/unit-secret.pdf',
            'file_type' => 'pdf',
            'file_size' => strlen(self::PDF),
        ]);
        $unitLoan = ArchiveLoan::create([
            'archive_item_id' => $unitItem->id,
            'user_id' => $superadmin->id,
            'requester_name' => 'Pemohon Unit',
            'jenis_layanan' => 'pinjam_fisik',
            'status_persetujuan' => 'pending',
            'keperluan' => 'Audit',
        ]);

        foreach ([false, true] as $featureEnabled) {
            config()->set('archives.enabled', $featureEnabled);

            // ArchiveTypeQuery mode global mengecualikan jenis milik unit
            app(ArchiveTypeQuery::class)->invalidateCache();
            $globalTypes = app(ArchiveTypeQuery::class)->activeForNavigation($superadmin, null);
            $this->assertTrue($globalTypes->contains('id', $legacyType->id));
            $this->assertFalse($globalTypes->contains('id', $unitType->id));

            // Index lama hanya menampilkan data non-unit
            $this->actingAs($superadmin)->get(route('elabel.dynamic.types.index'))
                ->assertOk()->assertSee('Jenis Lama')->assertDontSee('Jenis Unit Pilot');
            $this->actingAs($superadmin)->get(route('elabel.dynamic.boxes.index'))
                ->assertOk()->assertSee('BOX-LEG-01')->assertDontSee('BOX-UNT-01');
            $this->actingAs($superadmin)->get(route('elabel.dynamic.items.index'))
                ->assertOk()->assertSee('Dokumen Lama Sah')->assertDontSee('Dokumen Unit Pilot Rahasia');
            $this->actingAs($superadmin)->get(route('elabel.dynamic.loans.index'))
                ->assertOk()->assertDontSee('Pemohon Unit');

            // Types lama menolak edit, update, destroy objek unit
            $this->actingAs($superadmin)->get(route('elabel.dynamic.types.edit', $unitType->id))->assertForbidden();
            $this->actingAs($superadmin)->put(route('elabel.dynamic.types.update', $unitType->id), ['kode' => 'UNT-01', 'nama' => 'Hack'])->assertForbidden();
            $this->actingAs($superadmin)->delete(route('elabel.dynamic.types.destroy', $unitType->id))->assertForbidden();

            // Boxes lama menolak store dengan type unit, show, label, destroy box unit
            $this->actingAs($superadmin)->post(route('elabel.dynamic.boxes.store'), ['archive_type_id' => $unitType->id])->assertForbidden();
            $this->actingAs($superadmin)->get(route('elabel.dynamic.boxes.show', $unitBox->id))->assertForbidden();
            $this->actingAs($superadmin)->get(route('elabel.dynamic.boxes.label', $unitBox->id))->assertForbidden();
            $this->actingAs($superadmin)->delete(route('elabel.dynamic.boxes.destroy', $unitBox->id))->assertForbidden();

            // Items lama menolak create?type_id=unit, store lintas referensi, show, edit, update, destroy, viewPdf, downloadAttachment
            $this->actingAs($superadmin)->get(route('elabel.dynamic.items.create', ['type_id' => $unitType->id]))->assertForbidden();
            $this->actingAs($superadmin)->post(route('elabel.dynamic.items.store'), [
                'archive_type_id' => $unitType->id,
                'nomor_dokumen' => 'X-1',
                'nama_dokumen' => 'Cross Type',
            ])->assertForbidden();
            $this->actingAs($superadmin)->post(route('elabel.dynamic.items.store'), [
                'archive_type_id' => $legacyType->id,
                'archive_box_id' => $unitBox->id,
                'nomor_dokumen' => 'X-2',
                'nama_dokumen' => 'Cross Box',
            ])->assertForbidden();
            $this->actingAs($superadmin)->get(route('elabel.dynamic.items.show', $unitItem->id))->assertForbidden();
            $this->actingAs($superadmin)->get(route('elabel.dynamic.items.edit', $unitItem->id))->assertForbidden();
            $this->actingAs($superadmin)->put(route('elabel.dynamic.items.update', $unitItem->id), [
                'nomor_dokumen' => 'DOC-UNT-01',
                'nama_dokumen' => 'Dibajak',
            ])->assertForbidden();
            $this->actingAs($superadmin)->put(route('elabel.dynamic.items.update', $legacyItem->id), [
                'archive_box_id' => $unitBox->id,
                'nomor_dokumen' => 'DOC-LEG-01',
                'nama_dokumen' => 'Cross Box Update',
            ])->assertForbidden();
            $this->actingAs($superadmin)->delete(route('elabel.dynamic.items.destroy', $unitItem->id))->assertForbidden();
            $this->actingAs($superadmin)->get(route('elabel.dynamic.items.view-pdf', $unitItem->id))->assertForbidden();
            $this->actingAs($superadmin)->get(route('elabel.dynamic.items.download-attachment', [$unitItem->id, $unitAttachment->id]))->assertForbidden();

            // Loans lama menolak store, approve, reject, markReturned pada item/loan unit
            $this->actingAs($superadmin)->post(route('elabel.dynamic.loans.store'), [
                'archive_item_id' => $unitItem->id,
                'jenis_layanan' => 'pinjam_fisik',
                'requester_name' => 'Bypass',
                'keperluan' => 'Bypass',
            ])->assertForbidden();
            $this->actingAs($superadmin)->post(route('elabel.dynamic.loans.approve', $unitLoan->id))->assertForbidden();
            $this->actingAs($superadmin)->post(route('elabel.dynamic.loans.reject', $unitLoan->id))->assertForbidden();
            $this->actingAs($superadmin)->post(route('elabel.dynamic.loans.returned', $unitLoan->id))->assertForbidden();

            // Data lama tetap dapat diakses normal
            $this->actingAs($superadmin)->get(route('elabel.dynamic.items.show', $legacyItem->id))->assertOk();
        }
    }

    public function test_rollback_keeps_original_files_intact_and_safe_delete_protects_referenced_files(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $this->actingAs($superadmin);

        $type = ArchiveType::create(['kode' => 'FILE-SAFE', 'nama' => 'Uji Aman File', 'is_active' => true]);

        Storage::disk('local')->put('dynamic/file-safe/orig.pdf', self::PDF);
        Storage::disk('local')->put('dynamic/file-safe/shared.pdf', self::PDF);

        $item1 = ArchiveItem::create([
            'archive_type_id' => $type->id,
            'nomor_dokumen' => 'FS-01',
            'nama_dokumen' => 'Item Satu',
            'file_scan_pdf' => 'dynamic/file-safe/orig.pdf',
            'status' => 'Tersedia',
        ]);
        $item2 = ArchiveItem::create([
            'archive_type_id' => $type->id,
            'nomor_dokumen' => 'FS-02',
            'nama_dokumen' => 'Item Dua Shared',
            'file_scan_pdf' => 'dynamic/file-safe/shared.pdf',
            'status' => 'Tersedia',
        ]);
        ArchiveAttachment::create([
            'archive_item_id' => $item2->id,
            'file_title' => 'shared.pdf',
            'file_path' => 'dynamic/file-safe/shared.pdf',
            'file_type' => 'pdf',
            'file_size' => strlen(self::PDF),
        ]);

        // 1. safeDeleteUnreferencedFile tidak menghapus file yang masih direferensikan
        $fileService = app(ArchiveFileService::class);
        $this->assertFalse($fileService->safeDeleteUnreferencedFile('local', 'dynamic/file-safe/shared.pdf'));
        $this->assertTrue(Storage::disk('local')->exists('dynamic/file-safe/shared.pdf'));

        // 2. Simulasikan rollback di tengah updateItem -> file asli tetap utuh & file baru gagal dibersihkan
        $failingService = new class extends DynamicArchiveService
        {
            public function logActivity(string $action, string $module, string $description, ?string $refType = null, ?int $refId = null): void
            {
                throw new RuntimeException('Simulasi gagal transaksi');
            }
        };

        $filesBefore = Storage::disk('local')->allFiles('dynamic/file-safe');
        try {
            $failingService->updateItem(
                $item1,
                ['nomor_dokumen' => 'FS-01', 'nama_dokumen' => 'Item Satu Gagal'],
                UploadedFile::fake()->createWithContent('new-fail.pdf', self::PDF)
            );
            $this->fail('Seharusnya melempar RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulasi gagal transaksi', $e->getMessage());
        }

        $this->assertTrue(Storage::disk('local')->exists('dynamic/file-safe/orig.pdf'));
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles('dynamic/file-safe'));

        // 3. Jika file benar-benar tidak direferensikan lagi, safeDeleteUnreferencedFile membersihkannya
        $item1->update(['file_scan_pdf' => null]);
        $this->assertTrue($fileService->safeDeleteUnreferencedFile('local', 'dynamic/file-safe/orig.pdf'));
        $this->assertFalse(Storage::disk('local')->exists('dynamic/file-safe/orig.pdf'));
    }
}
