<?php

namespace Tests\Feature;

use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveInventoryCommandTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_inventory_handles_empty_tables_and_empty_disks(): void
    {
        $exitCode = Artisan::call('archive:inventory', ['--json' => true]);

        $this->assertSame(0, $exitCode);

        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([
            'archive_types' => 0,
            'archive_boxes' => 0,
            'archive_items' => 0,
            'archive_attachments' => 0,
            'archive_loans' => 0,
        ], $report['table_counts']);
        $this->assertSame(0, $report['reference_count']);
        $this->assertSame(0, $report['local_file_count']);
        $this->assertSame(0, $report['public_file_count']);
        $this->assertFalse($report['summary']['has_issues']);
    }

    public function test_inventory_detects_sample_files_missing_shared_orphans_and_disk_conflicts(): void
    {
        $type = ArchiveType::create([
            'kode' => 'STG',
            'nama' => 'Surat Tugas',
            'is_active' => true,
        ]);

        $box = ArchiveBox::create([
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-STG-001',
            'kapasitas_maksimal' => 50,
        ]);

        // 1. Valid private file
        Storage::disk('local')->put('dynamic/stg/valid-001.pdf', '%PDF-1.4 valid');
        // 2. Shared file referenced by two items
        Storage::disk('local')->put('dynamic/stg/shared-001.pdf', '%PDF-1.4 shared');
        // 3. Conflict: exists on both local and public
        Storage::disk('local')->put('dynamic/stg/conflict-both.pdf', '%PDF-1.4 local');
        Storage::disk('public')->put('dynamic/stg/conflict-both.pdf', '%PDF-1.4 public');
        // 4. Public-only referenced file
        Storage::disk('public')->put('dynamic/stg/public-only.pdf', '%PDF-1.4 pub');
        // 5. Orphan files (unreferenced) on local and public
        Storage::disk('local')->put('dynamic/stg/orphan-local.pdf', '%PDF-1.4 orphan-l');
        Storage::disk('public')->put('dynamic/skp/orphan-public.pdf', '%PDF-1.4 orphan-p');
        // 6. Files outside dynamic/ must be ignored by disk scan
        Storage::disk('local')->put('elabel/bpkb/other.pdf', '%PDF-1.4 bpkb');
        Storage::disk('public')->put('other/outside.pdf', '%PDF-1.4 outside');

        $item1 = ArchiveItem::create([
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'ST-001',
            'nama_dokumen' => 'Contoh Valid',
            'file_scan_pdf' => 'dynamic/stg/valid-001.pdf',
            'status' => 'Tersedia',
        ]);

        ArchiveItem::create([
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'ST-002',
            'nama_dokumen' => 'Contoh Shared A',
            'file_scan_pdf' => 'dynamic/stg/shared-001.pdf',
            'status' => 'Tersedia',
        ]);

        ArchiveItem::create([
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'ST-003',
            'nama_dokumen' => 'Contoh Shared B',
            'file_scan_pdf' => 'dynamic/stg/shared-001.pdf',
            'status' => 'Tersedia',
        ]);

        ArchiveItem::create([
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'ST-004',
            'nama_dokumen' => 'Contoh Missing',
            'file_scan_pdf' => 'dynamic/stg/missing-file.pdf',
            'status' => 'Tersedia',
        ]);

        ArchiveAttachment::create([
            'archive_item_id' => $item1->id,
            'field_name' => 'lampiran_konflik',
            'file_title' => 'Konflik.pdf',
            'file_path' => 'dynamic/stg/conflict-both.pdf',
            'file_type' => 'pdf',
            'file_size' => 14,
        ]);

        ArchiveAttachment::create([
            'archive_item_id' => $item1->id,
            'field_name' => 'lampiran_publik',
            'file_title' => 'Publik.pdf',
            'file_path' => 'dynamic/stg/public-only.pdf',
            'file_type' => 'pdf',
            'file_size' => 12,
        ]);

        $exitCode = Artisan::call('archive:inventory', ['--json' => true]);
        $this->assertSame(0, $exitCode);

        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $report['table_counts']['archive_types']);
        $this->assertSame(1, $report['table_counts']['archive_boxes']);
        $this->assertSame(4, $report['table_counts']['archive_items']);
        $this->assertSame(2, $report['table_counts']['archive_attachments']);
        $this->assertSame(0, $report['table_counts']['archive_loans']);

        // Scan restricted strictly to dynamic/
        $this->assertSame(4, $report['local_file_count']);
        $this->assertSame(3, $report['public_file_count']);

        // Missing reference
        $this->assertCount(1, $report['missing_references']);
        $this->assertSame('dynamic/stg/missing-file.pdf', $report['missing_references'][0]['path']);

        // Shared reference
        $this->assertCount(1, $report['shared_references']);
        $this->assertSame('dynamic/stg/shared-001.pdf', $report['shared_references'][0]['path']);
        $this->assertSame(2, $report['shared_references'][0]['count']);

        // Orphan files (local + public)
        $orphanPaths = array_column($report['unreferenced_files'], 'path');
        $this->assertContains('dynamic/stg/orphan-local.pdf', $orphanPaths);
        $this->assertContains('dynamic/skp/orphan-public.pdf', $orphanPaths);
        $this->assertNotContains('elabel/bpkb/other.pdf', $orphanPaths);
        $this->assertNotContains('other/outside.pdf', $orphanPaths);

        // Disk conflicts
        $this->assertCount(1, $report['disk_conflicts']['both_disks']);
        $this->assertSame('dynamic/stg/conflict-both.pdf', $report['disk_conflicts']['both_disks'][0]['path']);
        $this->assertCount(1, $report['disk_conflicts']['public_only_referenced']);
        $this->assertSame('dynamic/stg/public-only.pdf', $report['disk_conflicts']['public_only_referenced'][0]['path']);

        // Read-only guarantee: orphan and public files remain untouched
        $this->assertTrue(Storage::disk('public')->exists('dynamic/skp/orphan-public.pdf'));
        $this->assertTrue(Storage::disk('local')->exists('dynamic/stg/orphan-local.pdf'));
    }

    public function test_inventory_flags_ambiguous_and_outside_archive_paths(): void
    {
        $type = ArchiveType::create([
            'kode' => 'AMB',
            'nama' => 'Uji Path Ambigu',
            'is_active' => true,
        ]);

        $item = ArchiveItem::create([
            'archive_type_id' => $type->id,
            'nomor_dokumen' => 'AMB-001',
            'nama_dokumen' => 'Traversal',
            'file_scan_pdf' => 'dynamic/../elabel/bpkb/secret.pdf',
            'status' => 'Tersedia',
        ]);

        ArchiveAttachment::create([
            'archive_item_id' => $item->id,
            'field_name' => 'outside',
            'file_title' => 'Outside.pdf',
            'file_path' => 'elabel/bpkb/outside.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
        ]);

        ArchiveAttachment::create([
            'archive_item_id' => $item->id,
            'field_name' => 'absolute',
            'file_title' => 'Absolute.pdf',
            'file_path' => '/var/www/secret.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
        ]);

        ArchiveAttachment::create([
            'archive_item_id' => $item->id,
            'field_name' => 'backslash',
            'file_title' => 'Backslash.pdf',
            'file_path' => 'dynamic\\amb\\win.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
        ]);

        $exitCode = Artisan::call('archive:inventory', ['--json' => true]);
        $this->assertSame(0, $exitCode);

        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertCount(4, $report['ambiguous_paths']);
        $reasons = array_column($report['ambiguous_paths'], 'reason');
        $this->assertContains('path_traversal', $reasons);
        $this->assertContains('outside_archive_directory', $reasons);
        $this->assertContains('absolute_path', $reasons);
        $this->assertContains('contains_backslash', $reasons);
        $this->assertTrue($report['summary']['has_issues']);
    }

    public function test_inventory_distinguishes_same_item_compatibility_mirror_from_cross_item_shared_references(): void
    {
        $type = ArchiveType::create([
            'kode' => 'MIR',
            'nama' => 'Uji Mirror A4',
            'is_active' => true,
        ]);

        // 1. Pasangan sah A4: satu dokumen dirujuk oleh archive_items.file_scan_pdf & archive_attachments.file_path
        Storage::disk('local')->put('dynamic/1/v2-main.pdf', '%PDF-1.4 v2');
        $item1 = ArchiveItem::create([
            'archive_type_id' => $type->id,
            'nomor_dokumen' => 'MIR-001',
            'nama_dokumen' => 'Dokumen A4 Sah',
            'file_scan_pdf' => 'dynamic/1/v2-main.pdf',
            'status' => 'Tersedia',
        ]);
        ArchiveAttachment::create([
            'archive_item_id' => $item1->id,
            'kind' => 'primary',
            'logical_key' => 'main',
            'version' => 2,
            'file_title' => 'v2-main.pdf',
            'file_path' => 'dynamic/1/v2-main.pdf',
            'file_type' => 'pdf',
            'file_size' => 11,
            'verified_at' => now()->utc(),
        ]);

        Artisan::call('archive:inventory', ['--json' => true]);
        $cleanReport = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $cleanReport['summary']['shared_references']);
        $this->assertSame(1, $cleanReport['summary']['compatibility_mirrored_references']);
        $this->assertFalse($cleanReport['summary']['has_issues']);

        // 2. Dokumen berbeda merujuk file yang sama -> tetap terdeteksi sebagai shared_references & has_issues=true
        ArchiveItem::create([
            'archive_type_id' => $type->id,
            'nomor_dokumen' => 'MIR-002',
            'nama_dokumen' => 'Dokumen Lintas Item',
            'file_scan_pdf' => 'dynamic/1/v2-main.pdf',
            'status' => 'Tersedia',
        ]);

        Artisan::call('archive:inventory', ['--json' => true]);
        $conflictReport = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $conflictReport['summary']['shared_references']);
        $this->assertTrue($conflictReport['summary']['has_issues']);
    }
}
