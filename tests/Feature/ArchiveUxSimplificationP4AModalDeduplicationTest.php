<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveUxSimplificationP4AModalDeduplicationTest extends TestCase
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
        // Hapus isi <script> agar parser HTML4 libxml tidak salah membaca string literal JS sebagai elemen DOM
        $withoutScripts = preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $html) ?? $html;
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$withoutScripts);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    private function seedUnitFixture(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Uji P4A', 'singkatan' => 'P4A']);

        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P4A',
            'nama' => 'Bidang Aset P4A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'ST-P4A',
            'nama' => 'Surat Tugas P4A',
            'schema_json' => ['fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan', 'type' => 'text', 'required' => false],
            ]],
        ], $superadmin);

        $box = ArchiveBox::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-P4A-01',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        return compact('superadmin', 'petugas', 'unit', 'type', 'box');
    }

    private function attachVerifiedVersions(ArchiveItem $item, ArchiveUnit $unit, int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $path = "dynamic/{$unit->id}/p4a-item-{$item->id}-v{$i}.pdf";
            Storage::disk('local')->put($path, "%PDF-1.4\n%P4A v{$i}");
            ArchiveAttachment::create([
                'archive_item_id' => $item->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'version' => $i,
                'file_title' => "berkas-v{$i}.pdf",
                'file_path' => $path,
                'disk' => 'local',
                'file_type' => 'pdf',
                'mime' => 'application/pdf',
                'file_size' => 128,
                'checksum' => hash('sha256', "p4a-{$item->id}-{$i}"),
                'verified_at' => now()->utc(),
            ]);
            $item->update(['file_scan_pdf' => $path]);
        }
    }

    public function test_ux_p0_011_catalog_quick_view_modal_renders_once_outside_filter_form(): void
    {
        $fx = $this->seedUnitFixture();
        $unit = $fx['unit'];
        $petugas = $fx['petugas'];
        $type = $fx['type'];
        $box = $fx['box'];

        // Buat 27 dokumen untuk menguji paginasi + filter digital=missing
        $firstItem = null;
        for ($i = 1; $i <= 27; $i++) {
            $created = ArchiveItem::create([
                'unit_id' => $unit->id,
                'archive_type_id' => $type->id,
                'archive_box_id' => $box->id,
                'register_no' => sprintf('REG-P4A-%03d', $i),
                'nomor_dokumen' => sprintf('DOC-P4A-%03d', $i),
                'nama_dokumen' => "Dokumen Katalog P4A #{$i}",
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'lifecycle' => 'aktif',
                'access_level' => 'internal',
            ]);
            $firstItem ??= $created;
        }

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        foreach ([[], ['digital' => 'missing']] as $query) {
            $html = $this->actingAs($petugas)
                ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
                ->withHeaders($headers)
                ->get(route('elabel.dynamic.catalog.index', $query))
                ->assertOk()
                ->getContent();

            $xpath = $this->createDomXPath($html);

            // UX-P0-011: tepat 1 salinan modal quick view, konten, dan judul di seluruh DOM
            $this->assertSame(1, $xpath->query('//*[@id="modalCatalogQuickView"]')->length, 'modalCatalogQuickView must render exactly once');
            $this->assertSame(1, $xpath->query('//*[@id="catalogQuickViewContent"]')->length, 'catalogQuickViewContent must render exactly once');
            $this->assertSame(1, $xpath->query('//*[@id="modalCatalogQuickViewTitle"]')->length, 'modalCatalogQuickViewTitle must render exactly once');

            // Tidak boleh ada modalCatalogQuickView di dalam form filter GET
            $this->assertSame(
                0,
                $xpath->query('//form[@method="GET"]//*[@id="modalCatalogQuickView"]')->length,
                'modalCatalogQuickView must not be nested inside GET filter form'
            );

            // Filter, tombol Terapkan, Reset, dan paginasi tetap utuh
            $this->assertSame(1, $xpath->query('//form[@method="GET"]//button[@type="submit"]')->length);
            $this->assertGreaterThanOrEqual(1, $xpath->query('//form[@method="GET"]//a[normalize-space(.)="Reset"]')->length);
            $this->assertGreaterThanOrEqual(1, $xpath->query('//*[contains(@class,"pagination")]')->length);

            if (($query['digital'] ?? null) === 'missing') {
                $this->assertSame(1, $xpath->query('//form[@method="GET"]//input[@name="digital" and @value="missing"]')->length);
                $this->assertSame(1, $xpath->query('//*[@id="modalQuickScanUpload"]')->length);
                $this->assertSame(1, $xpath->query('//*[@id="quickScanUploadForm"]')->length);
            } else {
                $this->assertSame(0, $xpath->query('//*[@id="modalQuickScanUpload"]')->length);
            }
        }

        // Quick view fragment memuat empat tab untuk pengguna berhak
        $qvHtml = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', ['item' => $firstItem, 'format' => 'quick_view']))
            ->assertOk()
            ->getContent();

        $qvXpath = $this->createDomXPath($qvHtml);
        $this->assertSame(4, $qvXpath->query('//*[@role="tab"]')->length);
        $this->assertSame(4, $qvXpath->query('//*[@role="tabpanel"]')->length);
    }

    public function test_ux_p0_010_show_operation_modals_render_once_across_zero_one_and_multiple_versions(): void
    {
        $fx = $this->seedUnitFixture();
        $unit = $fx['unit'];
        $petugas = $fx['petugas'];
        $type = $fx['type'];
        $box = $fx['box'];
        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        foreach ([0, 1, 3] as $versionCount) {
            $item = ArchiveItem::create([
                'unit_id' => $unit->id,
                'archive_type_id' => $type->id,
                'archive_box_id' => $box->id,
                'register_no' => "REG-P4A-V{$versionCount}",
                'nomor_dokumen' => "DOC-P4A-V{$versionCount}",
                'nama_dokumen' => "Dokumen {$versionCount} Versi",
                'tahun_dokumen' => 2026,
                'medium' => 'keduanya',
                'lifecycle' => 'aktif',
                'access_level' => 'internal',
            ]);

            if ($versionCount > 0) {
                $this->attachVerifiedVersions($item, $unit, $versionCount);
            }

            $html = $this->actingAs($petugas)
                ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
                ->withHeaders($headers)
                ->get(route('elabel.dynamic.catalog.show', $item))
                ->assertOk()
                ->getContent();

            $xpath = $this->createDomXPath($html);

            // Setiap modal operasi, judul, dan formulirnya tepat muncul 1 kali meski ada 0, 1, atau 3 versi berkas
            foreach ([
                'modalShowServiceRequest',
                'modalShowServiceRequestTitle',
                'showServiceRequestForm',
                'modalShowMovement',
                'modalShowMovementTitle',
                'showMovementForm',
                'modalShowExitItem',
                'modalShowExitItemTitle',
                'showExitItemForm',
                'modalArchivePreview',
                'modalArchivePreviewTitle',
            ] as $domId) {
                $this->assertSame(
                    1,
                    $xpath->query('//*[@id="'.$domId.'"]')->length,
                    "ID #{$domId} must appear exactly once for {$versionCount} versions"
                );
            }

            // Tombol pratinjau & tautan unduh per versi tetap sejumlah $versionCount
            $this->assertSame(
                $versionCount,
                $xpath->query('//button[contains(@class,"js-archive-preview-btn")]')->length,
                "Preview trigger count must equal {$versionCount}"
            );
            $this->assertSame(
                $versionCount,
                $xpath->query('//a[contains(@href,"/versions/") and contains(@href,"/download") and not(@id="archivePreviewDownloadLink")]')->length,
                "Download link count must equal {$versionCount}"
            );
        }
    }

    public function test_ux_p0_010_show_operation_modals_respect_permissions_medium_and_lifecycle(): void
    {
        $fx = $this->seedUnitFixture();
        $superadmin = $fx['superadmin'];
        $petugas = $fx['petugas'];
        $unit = $fx['unit'];
        $type = $fx['type'];
        $box = $fx['box'];
        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];
        $grants = app(ArchiveGrantService::class);

        $sensitiveItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-P4A-SENS-01',
            'nomor_dokumen' => 'SENS-P4A-01',
            'nama_dokumen' => 'Dokumen Sensitif P4A',
            'tahun_dokumen' => 2026,
            'medium' => 'keduanya',
            'lifecycle' => 'aktif',
            'access_level' => 'rahasia',
        ]);
        $this->attachVerifiedVersions($sensitiveItem, $unit, 2);

        // 1. Hanya view_metadata -> semua modal operasi dan pratinjau dilarang (0)
        $grants->syncUserGrants($sensitiveItem, $petugas, ['view_metadata'], $superadmin);
        $htmlViewOnly = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $sensitiveItem))
            ->assertOk()
            ->getContent();
        $xpViewOnly = $this->createDomXPath($htmlViewOnly);
        $this->assertSame(0, $xpViewOnly->query('//*[@id="modalShowServiceRequest"]')->length);
        $this->assertSame(0, $xpViewOnly->query('//*[@id="modalShowMovement"]')->length);
        $this->assertSame(0, $xpViewOnly->query('//*[@id="modalShowExitItem"]')->length);
        $this->assertSame(0, $xpViewOnly->query('//*[@id="modalArchivePreview"]')->length);
        $this->assertSame(0, $xpViewOnly->query('//button[contains(@class,"js-archive-preview-btn")]')->length);

        // 2. view_metadata + read_file (tanpa download) -> preview tetap 0 (policy preview mensyaratkan read_file + download)
        $grants->syncUserGrants($sensitiveItem, $petugas, ['view_metadata', 'read_file'], $superadmin);
        $htmlReadOnly = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $sensitiveItem))
            ->assertOk()
            ->getContent();
        $xpReadOnly = $this->createDomXPath($htmlReadOnly);
        $this->assertSame(0, $xpReadOnly->query('//*[@id="modalShowServiceRequest"]')->length);
        $this->assertSame(0, $xpReadOnly->query('//*[@id="modalShowMovement"]')->length);
        $this->assertSame(0, $xpReadOnly->query('//*[@id="modalShowExitItem"]')->length);
        $this->assertSame(0, $xpReadOnly->query('//*[@id="modalArchivePreview"]')->length);
        $this->assertSame(0, $xpReadOnly->query('//button[contains(@class,"js-archive-preview-btn")]')->length);
        $this->assertSame(0, $xpReadOnly->query('//a[contains(@href,"/download")]')->length);

        // 2b. view_metadata + read_file + download (tanpa edit/loan) -> hanya modal pratinjau 1x, 2 tombol pratinjau, 2 tautan unduh
        $grants->syncUserGrants($sensitiveItem, $petugas, ['view_metadata', 'read_file', 'download'], $superadmin);
        $htmlPreviewAllowed = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $sensitiveItem))
            ->assertOk()
            ->getContent();
        $xpPreviewAllowed = $this->createDomXPath($htmlPreviewAllowed);
        $this->assertSame(0, $xpPreviewAllowed->query('//*[@id="modalShowServiceRequest"]')->length);
        $this->assertSame(0, $xpPreviewAllowed->query('//*[@id="modalShowMovement"]')->length);
        $this->assertSame(0, $xpPreviewAllowed->query('//*[@id="modalShowExitItem"]')->length);
        $this->assertSame(1, $xpPreviewAllowed->query('//*[@id="modalArchivePreview"]')->length);
        $this->assertSame(2, $xpPreviewAllowed->query('//button[contains(@class,"js-archive-preview-btn")]')->length);
        $this->assertSame(2, $xpPreviewAllowed->query('//a[contains(@href,"/versions/") and contains(@href,"/download") and not(@id="archivePreviewDownloadLink")]')->length);

        // 3. view_metadata + loan -> hanya modal layanan muncul 1 kali
        $grants->syncUserGrants($sensitiveItem, $petugas, ['view_metadata', 'loan'], $superadmin);
        $htmlLoanOnly = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $sensitiveItem))
            ->assertOk()
            ->getContent();
        $xpLoanOnly = $this->createDomXPath($htmlLoanOnly);
        $this->assertSame(1, $xpLoanOnly->query('//*[@id="modalShowServiceRequest"]')->length);
        $this->assertSame(0, $xpLoanOnly->query('//*[@id="modalShowMovement"]')->length);
        $this->assertSame(0, $xpLoanOnly->query('//*[@id="modalShowExitItem"]')->length);

        // 4. Elektronik aktif -> layanan & keluar muncul 1 kali, pemindahan fisik 0 kali
        $electronicItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-P4A-EL-01',
            'nomor_dokumen' => 'EL-P4A-01',
            'nama_dokumen' => 'Dokumen Elektronik P4A',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);
        $this->attachVerifiedVersions($electronicItem, $unit, 2);
        $htmlElec = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $electronicItem))
            ->assertOk()
            ->getContent();
        $xpElec = $this->createDomXPath($htmlElec);
        $this->assertSame(1, $xpElec->query('//*[@id="modalShowServiceRequest"]')->length);
        $this->assertSame(0, $xpElec->query('//*[@id="modalShowMovement"]')->length);
        $this->assertSame(1, $xpElec->query('//*[@id="modalShowExitItem"]')->length);
        $this->assertSame(1, $xpElec->query('//*[@id="modalArchivePreview"]')->length);

        // 5. Arsip keluar -> semua modal operasi (layanan, pemindahan, keluar) 0 kali, pratinjau tetap 1 kali
        $exitedItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-P4A-OUT-01',
            'nomor_dokumen' => 'OUT-P4A-01',
            'nama_dokumen' => 'Dokumen Keluar P4A',
            'tahun_dokumen' => 2026,
            'medium' => 'keduanya',
            'lifecycle' => 'keluar',
            'access_level' => 'internal',
        ]);
        $this->attachVerifiedVersions($exitedItem, $unit, 2);
        $htmlExited = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $exitedItem))
            ->assertOk()
            ->getContent();
        $xpExited = $this->createDomXPath($htmlExited);
        $this->assertSame(0, $xpExited->query('//*[@id="modalShowServiceRequest"]')->length);
        $this->assertSame(0, $xpExited->query('//*[@id="modalShowMovement"]')->length);
        $this->assertSame(0, $xpExited->query('//*[@id="modalShowExitItem"]')->length);
        $this->assertSame(1, $xpExited->query('//*[@id="modalArchivePreview"]')->length);
    }
}
