<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\ArchiveNavigation;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveTabAndTwoColumnSimplificationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    private function createXPath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);

        return new \DOMXPath($dom);
    }

    private function seedTwoUnitsFixture(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Tab Kolom', 'singkatan' => 'BPKAD-TK']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-TK-A',
            'nama' => 'Bidang Aset Uji A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-TK-B',
            'nama' => 'Bidang Aset Uji B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        config(['archives.features' => array_fill_keys(array_keys(config('archives.features')), true)]);

        $unitSvc = app(ArchiveUnitService::class);
        $unitSvc->syncMembers($unitA, [$admin->id, $adminArsip->id], $superadmin);
        $unitSvc->syncMembers($unitB, [$admin->id], $superadmin);

        $typeSvc = app(ArchiveTypeVersionService::class);
        $typeA = $typeSvc->createType($unitA, [
            'kode' => 'TK-SK',
            'nama' => 'Surat Keputusan Uji',
            'schema_fields' => [],
        ], $superadmin);
        $typeB = $typeSvc->createType($unitB, [
            'kode' => 'TK-B',
            'nama' => 'Dokumen Unit B',
            'schema_fields' => [],
        ], $superadmin);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'R-TK-01', 'nama' => 'Ruang Arsip Utama', 'active' => true]);
        $rackA = ArchiveRack::create(['unit_id' => $unitA->id, 'room_id' => $roomA->id, 'kode' => 'RAK-TK-A', 'levels' => 4, 'active' => true]);
        $boxA1 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'rack_id' => $rackA->id, 'shelf_no' => 1, 'nomor_box' => 'BOX-TK-01', 'kapasitas_maksimal' => 20, 'active' => true]);
        $boxA2 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'rack_id' => $rackA->id, 'shelf_no' => 2, 'nomor_box' => 'BOX-TK-02', 'kapasitas_maksimal' => 20, 'active' => true]);

        return compact('superadmin', 'admin', 'adminArsip', 'unitA', 'unitB', 'typeA', 'typeB', 'roomA', 'rackA', 'boxA1', 'boxA2');
    }

    public function test_services_collapsible_form_filters_date_preservation_and_decision_error_routing(): void
    {
        $ctx = $this->seedTwoUnitsFixture();
        $adminArsip = $ctx['adminArsip'];
        $unitA = $ctx['unitA'];
        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        $physItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_box_id' => $ctx['boxA1']->id,
            'register_no' => 'REG-TK-PHYS-01',
            'nomor_dokumen' => 'SK/001/2026',
            'nama_dokumen' => 'SK Pengamanan Aset Fisik',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
        ]);
        $elecItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'register_no' => 'REG-TK-ELEC-01',
            'nomor_dokumen' => 'SK/002/2026',
            'nama_dokumen' => 'SK Elektronik Penuh',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
        ]);

        $loanPending = ArchiveLoan::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $physItem->id,
            'jenis_layanan' => 'pinjam_fisik',
            'requester_name' => 'Siti Pemohon',
            'keperluan' => 'Pemeriksaan fisik',
            'status_persetujuan' => 'pending',
        ]);
        $loanApproved = ArchiveLoan::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $physItem->id,
            'jenis_layanan' => 'pinjam_fisik',
            'requester_name' => 'Budi Peminjam',
            'keperluan' => 'Pinjaman aktif',
            'due_on' => now('Asia/Makassar')->addDays(3)->toDateString(),
            'status_persetujuan' => 'approved',
        ]);

        // 1. Default state: form closed, queue full-width, 2 tabs, no duplicate header button, per-doc Terima Kembali intact
        $defaultHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->assertDontSee('Halaman Pengembalian')
            ->assertSee('Terima Kembali')
            ->getContent();

        $xp = $this->createXPath($defaultHtml);
        $this->assertSame(1, $xp->query('//details[@id="serviceRequestPanel" and not(@open)]')->length);
        $this->assertSame(1, $xp->query('//*[@data-adaptive-panel="services"]')->length);
        $this->assertSame(0, $xp->query('//*[contains(@class,"col-lg-4")]//form[@id="archiveServiceRequestForm"]')->length);

        $this->assertSame(2, $xp->query('//noscript//textarea[@name="catatan_admin" and @required and contains(@id,"-reject-note")]')->length);
        $this->assertSame(0, $xp->query('//noscript//textarea[@required and contains(@id,"-approve-note")]')->length);

        // 2. Arriving from detail with electronic item -> form auto-opens, pinjam_fisik & due_on disabled
        $fromDetailHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index', ['item_id' => $elecItem->id]))
            ->assertOk()
            ->getContent();
        $xpDetail = $this->createXPath($fromDetailHtml);
        $this->assertSame(1, $xpDetail->query('//details[@id="serviceRequestPanel" and @open]')->length);
        $this->assertSame(1, $xpDetail->query('//select[@id="serviceJenisLayanan"]/option[@value="pinjam_fisik" and @disabled]')->length);
        $this->assertSame(1, $xpDetail->query('//input[@id="serviceDueOn" and @disabled]')->length);

        // 3. Date range & filter preservation across quick filters
        $scanDateHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index', [
                'jenis_layanan' => 'scan_digital',
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-28',
            ]))
            ->assertOk()
            ->getContent();
        $xpScan = $this->createXPath($scanDateHtml);
        // Active filter summary visible even when Filter lainnya is closed
        $this->assertSame(1, $xpScan->query('//details[@id="serviceAdvancedFilters" and not(@open)]')->length);
        $this->assertSame(1, $xpScan->query('//*[@data-active-filter-summary="services"]')->length);
        $this->assertStringContainsString('Tanggal: 2026-12-01 s.d. 2026-12-28', $scanDateHtml);

        // Menunggu preserves scan_digital + date_from + date_to
        $expectedPendingUrl = route('elabel.dynamic.services.index', [
            'jenis_layanan' => 'scan_digital',
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-28',
            'status' => 'pending',
        ]);
        $this->assertStringContainsString(htmlspecialchars($expectedPendingUrl, ENT_QUOTES), $scanDateHtml);

        // Dipinjam uses pinjam_fisik + approved + dates and drops overdue
        $expectedBorrowedUrl = route('elabel.dynamic.services.index', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-28',
            'jenis_layanan' => 'pinjam_fisik',
            'status' => 'approved',
        ]);
        $this->assertStringContainsString(htmlspecialchars($expectedBorrowedUrl, ENT_QUOTES), $scanDateHtml);

        $overdue = $this->get($expectedBorrowedUrl.'&overdue=1&page=2')->assertOk();
        $xpath = $this->createXPath($overdue->getContent());
        $this->assertSame(1, $xpath->query('//details[@id="serviceAdvancedFilters"]//input[@name="overdue" and @checked]')->length);
        $this->assertSame($expectedBorrowedUrl, $xpath->evaluate('string(//a[normalize-space(.)="Dipinjam"]/@href)'));

        // 4. Service request validation error -> auto-opens #serviceRequestPanel
        $errReqHtml = $this->actingAs($adminArsip)
            ->withHeaders($headers)
            ->from(route('elabel.dynamic.services.index'))
            ->followingRedirects()
            ->post(route('elabel.dynamic.services.store'), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'service_request',
                'archive_item_id' => $physItem->id,
                'jenis_layanan' => 'scan_digital',
                'keperluan' => '',
            ])
            ->assertOk()
            ->getContent();
        $xpErrReq = $this->createXPath($errReqHtml);
        $this->assertSame(1, $xpErrReq->query('//details[@id="serviceRequestPanel" and @open]')->length);

        // 5. Loan decision validation error (catatan_admin > 1000) -> keeps #serviceRequestPanel CLOSED and targets exact loan decision
        $errDecHtml = $this->actingAs($adminArsip)
            ->withHeaders($headers)
            ->from(route('elabel.dynamic.services.index'))
            ->followingRedirects()
            ->post(route('elabel.dynamic.services.reject', $loanPending), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'loan_decision',
                '_decision_loan_id' => $loanPending->id,
                '_decision_action' => 'reject',
                'catatan_admin' => str_repeat('A', 1005),
            ])
            ->assertOk()
            ->getContent();
        $xpErrDec = $this->createXPath($errDecHtml);
        $this->assertSame(1, $xpErrDec->query('//details[@id="serviceRequestPanel" and not(@open)]')->length);
        $this->assertSame(
            1,
            $xpErrDec->query('//div[@id="modalLoanDecision" and @data-decision-error-loan-id="'.$loanPending->id.'" and @data-decision-error-action="reject"]')->length
        );

        // 6. Returns page has no duplicate header buttons
        $retHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.returns.index'))
            ->assertOk()
            ->assertDontSee('Permintaan Dokumen')
            ->assertSee('Terima Kembali')
            ->getContent();
        $xpRet = $this->createXPath($retHtml);
        $this->assertSame(1, $xpRet->query('//nav[@data-arsip-local-nav="services"]//a[@aria-current="page"]')->length);
    }

    public function test_storage_movements_reports_retention_settings_and_detail_layouts(): void
    {
        $ctx = $this->seedTwoUnitsFixture();
        $superadmin = $ctx['superadmin'];
        $adminArsip = $ctx['adminArsip'];
        $unitA = $ctx['unitA'];
        $headers = ['X-Archive-Unit-Id' => (string) $unitA->id];

        $item = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_box_id' => $ctx['boxA1']->id,
            'register_no' => 'REG-TK-DET-01',
            'nomor_dokumen' => 'SK/DET/2026',
            'nama_dokumen' => 'Dokumen Detail dan Pemindahan Uji Panjang Sekali',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
        ]);

        ArchiveMovement::create([
            'unit_id' => $unitA->id,
            'archive_item_id' => $item->id,
            'from_box_id' => $ctx['boxA1']->id,
            'to_box_id' => $ctx['boxA2']->id,
            'moved_at' => now(),
            'actor_id' => $adminArsip->id,
            'reason' => str_repeat('Penataan ulang rak ruang arsip utama ', 5),
        ]);

        // 1. Box page: contextual Cek Fisik, no duplicate header Cetak Label QR Box
        $boxHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertSee('Cek Fisik Arsip')
            ->assertDontSee('Cetak Label QR Box')
            ->getContent();
        $this->assertStringContainsString('Cetak Label', $boxHtml);

        // 2. Rooms, Racks, Activity render mobile card lists
        foreach ([
            ['elabel.dynamic.rooms.index', 'rooms'],
            ['elabel.dynamic.racks.index', 'racks'],
            ['elabel.dynamic.reports.activity', 'activity'],
        ] as [$routeName, $listName]) {
            $html = $this->actingAs($adminArsip)->withHeaders($headers)
                ->get(route($routeName))
                ->assertOk()
                ->getContent();
            $xp = $this->createXPath($html);
            $this->assertSame(1, $xp->query('//*[@data-mobile-list="'.$listName.'"]')->length, "Expected mobile card list for {$listName}");
        }

        // 3. Movements: Catat Pemindahan first, bidirectional links, populated long history
        $movHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.movements.index'))
            ->assertOk()
            ->assertSee('href="#riwayat-pemindahan"', false)
            ->assertSee('href="#catat-pemindahan"', false)
            ->assertSee('Penataan ulang rak ruang arsip utama')
            ->getContent();
        $this->assertLessThan(strpos($movHtml, 'id="riwayat-pemindahan"'), strpos($movHtml, 'id="catat-pemindahan"'));

        // 4. Reports Items contextual Tinjauan Retensi & Forms contextual JRA
        $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.reports.items'))
            ->assertOk()
            ->assertSee(route('elabel.dynamic.retention-reviews.index'), false);

        $formsHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertSee(route('elabel.dynamic.retention-rules.index'), false)
            ->getContent();
        $xpForms = $this->createXPath($formsHtml);
        $this->assertSame(1, $xpForms->query('//details[@id="createArchiveTypePanel" and not(@open)]')->length);

        // 5. Retention rules collapsible form closed by default; reviews/rules have no duplicate header buttons
        $rulesHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.retention-rules.index'))
            ->assertOk()
            ->getContent();
        $xpRules = $this->createXPath($rulesHtml);
        $this->assertSame(1, $xpRules->query('//details[@id="retentionRuleCreatePanel" and not(@open)]')->length);

        // 6. Uploads page: no duplicate header Import Massal link, export runs independently
        $uplHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.uploads.index'))
            ->assertOk()
            ->getContent();
        $xpUpl = $this->createXPath($uplHtml);
        $this->assertSame(
            1,
            $xpUpl->query('//main//a[@href="'.route('elabel.dynamic.imports.index').'"]')->length,
            'Import Massal link should appear only once (in local-nav) on Uploads page'
        );

        $exportUrl = route('elabel.dynamic.exports.store');
        $this->assertSame(1, $xpUpl->query('//form[@action="'.$exportUrl.'" and not(.//input[@type="file"]) and not(ancestor::form)]')->length);
        $this->assertSame(1, $xpUpl->query('//form[@id="bulkUploadForm"]//input[@type="file" and @required]')->length);

        // 7. Detail DOM order: info -> files -> edit -> upload -> exit
        $detailHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->getContent();
        $posInfo = strpos($detailHtml, 'data-detail-section="info"');
        $posFiles = strpos($detailHtml, 'data-detail-section="files"');
        $posEdit = strpos($detailHtml, 'data-detail-section="edit"');
        $posUpload = strpos($detailHtml, 'data-detail-section="upload"');
        $posExit = strpos($detailHtml, 'data-detail-section="exit"');
        $this->assertNotFalse($posInfo);
        $this->assertLessThan($posFiles, $posInfo);
        $this->assertLessThan($posEdit, $posFiles);
        $this->assertLessThan($posUpload, $posEdit);
        $this->assertLessThan($posExit, $posUpload);

        // 8. Quick view distinguishes Riwayat File from Riwayat Aktivitas
        $qvHtml = $this->actingAs($adminArsip)->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', ['item' => $item, 'format' => 'quick_view']))
            ->assertOk()
            ->assertSee('Informasi Dokumen')
            ->assertSee('Lokasi Fisik')
            ->assertSee('Riwayat File')
            ->assertSee('Riwayat Aktivitas')
            ->getContent();
        $this->assertStringContainsString('REG-TK-DET-01', $qvHtml);

        // 9. Superadmin has separate Unit & Izin Sensitif menu links even when 0 grants exist
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->assertSee('Izin Dokumen Sensitif');
        $superNav = app(ArchiveNavigation::class)->groups(request(), [], $unitA->id);
        $settingsLabels = array_column($superNav['settings']['links'], 'label');
        $this->assertContains('Unit Pengelola Arsip', $settingsLabels);
        $this->assertContains('Izin Dokumen Sensitif', $settingsLabels);
    }

    public function test_sensitive_permissions_revoked_expired_grants_and_disabled_features_do_not_leak(): void
    {
        $ctx = $this->seedTwoUnitsFixture();
        $superadmin = $ctx['superadmin'];
        $admin = $ctx['admin'];
        $adminArsip = $ctx['adminArsip'];
        $unitA = $ctx['unitA'];
        $headersA = ['X-Archive-Unit-Id' => (string) $unitA->id];

        $sensItem = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_box_id' => $ctx['boxA1']->id,
            'register_no' => 'REG-TK-RAHASIA-01',
            'nomor_dokumen' => 'RHS/999/2026',
            'nama_dokumen' => 'Dokumen Sangat Rahasia Tidak Boleh Bocor',
            'tahun_dokumen' => 2026,
            'medium' => 'keduanya',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
        ]);
        ArchiveAttachment::create([
            'archive_item_id' => $sensItem->id,
            'version' => 1,
            'kind' => 'primary',
            'logical_key' => 'main',
            'file_path' => 'dynamic/rahasia-secret.pdf',
            'file_title' => 'rahasia-secret-file.pdf',
            'disk' => 'local',
            'file_type' => 'pdf',
            'mime' => 'application/pdf',
            'file_size' => 1024,
            'uploaded_by' => $superadmin->id,
            'verified_at' => now(),
        ]);

        // 1. Superadmin can open sensitive-grants page without seeing secret metadata or file links
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headersA)
            ->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->assertSee('REG-TK-RAHASIA-01')
            ->assertDontSee('Dokumen Sangat Rahasia Tidak Boleh Bocor')
            ->assertDontSee('rahasia-secret-file.pdf');

        // 2. Grant view_metadata ONLY to adminArsip -> quick view must NOT leak file title or download URL
        app(ArchiveGrantService::class)->syncUserGrants($sensItem, $adminArsip, ['view_metadata'], $superadmin);

        $qvMetaOnly = $this->actingAs($adminArsip)->withHeaders($headersA)
            ->get(route('elabel.dynamic.catalog.show', ['item' => $sensItem, 'format' => 'quick_view']))
            ->assertOk()
            ->assertSee('REG-TK-RAHASIA-01')
            ->assertDontSee('rahasia-secret-file.pdf')
            ->assertDontSee('versions/download')
            ->getContent();
        $this->assertStringContainsString('izin melihat metadata', $qvMetaOnly);

        // 3. Expire the grant -> catalog and quick_view must deny/hide
        ArchiveItemGrant::where('archive_item_id', $sensItem->id)
            ->where('user_id', $adminArsip->id)
            ->update(['expires_at' => now()->utc()->subHour()]);

        $this->actingAs($adminArsip)->withHeaders($headersA)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertDontSee('REG-TK-RAHASIA-01')
            ->assertDontSee('Dokumen Sangat Rahasia Tidak Boleh Bocor');

        $this->actingAs($adminArsip)->withHeaders($headersA)
            ->get(route('elabel.dynamic.catalog.show', ['item' => $sensItem, 'format' => 'quick_view']))
            ->assertForbidden();

        // 4. Optional features disabled -> contextual links & single-tab bars hidden cleanly
        config()->set('archives.features.dossier', false);
        config()->set('archives.features.dossier_template', false);
        config()->set('archives.features.batch', false);
        config()->set('archives.features.inventory', false);
        config()->set('archives.features.retention', false);
        config()->set('archives.features.reports', false);

        $regOffHtml = $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headersA)
            ->get(route('elabel.dynamic.register.create'))
            ->assertOk()
            ->assertDontSee('Proses massal')
            ->getContent();
        $this->assertStringNotContainsString(route('elabel.dynamic.imports.index'), $regOffHtml);

        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headersA)
            ->get(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->assertDontSee('Cek Fisik Arsip');

        $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headersA)
            ->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertDontSee('Aturan Retensi (JRA)');

        // 5. Dossier enabled but template disabled -> single destination renders no single-tab nav bar
        config()->set('archives.features.dossier', true);
        $dosSingleHtml = $this->actingAs($admin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeaders($headersA)
            ->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->assertSee('Berkas Kegiatan Unit')
            ->getContent();
        $xpDos = $this->createXPath($dosSingleHtml);
        $this->assertSame(0, $xpDos->query('//nav[@data-arsip-local-nav="dossiers"]')->length);

        // 6. Schema not ready for retention -> contextual links remain hidden even when flag is true
        config()->set('archives.features.retention', true);
        $fakeSchema = new class extends ArchiveSchemaReadiness
        {
            public function missingForRetention(): array
            {
                return ['archive_retention_rules', 'archive_retention_reviews'];
            }
        };
        $this->app->bind(ArchiveSchemaReadiness::class, static fn () => $fakeSchema);
        try {
            $this->actingAs($admin)
                ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
                ->withHeaders($headersA)
                ->get(route('elabel.dynamic.forms.index'))
                ->assertOk()
                ->assertDontSee('Aturan Retensi (JRA)');
        } finally {
            $this->app->scoped(ArchiveSchemaReadiness::class);
        }
    }
}
