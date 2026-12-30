<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveSummaryQuery;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class ArchiveReportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.reports', true);
        config()->set('archives.features.inventory', true);
        Storage::fake('local');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedReportContext(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD Uji Laporan', 'singkatan' => 'BPKAD-RPT']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-RPT-A',
            'nama' => 'Bidang Aset Laporan A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-RPT-B',
            'nama' => 'Bidang Keuangan Laporan B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$officerA->id, $officerA2->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($unitA, [
            'kode' => 'RPT-A-'.substr(uniqid(), -4),
            'nama' => 'Arsip Uji Laporan',
            'schema_fields' => [],
        ], $officerA);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'R-RPT-01', 'nama' => 'Ruang Laporan', 'active' => true]);
        $rackA = ArchiveRack::create(['room_id' => $roomA->id, 'kode' => 'RK-RPT-01', 'levels' => 4, 'active' => true]);
        $boxA = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => $rackA->id,
            'shelf_no' => 1,
            'nomor_box' => 'BOX-RPT-01',
            'barcode_code' => 'BC-RPT-01',
            'kapasitas_maksimal' => 10,
            'active' => true,
        ]);

        return [
            'superadmin' => $superadmin,
            'officerA' => $officerA,
            'officerA2' => $officerA2,
            'officerB' => $officerB,
            'unitA' => $unitA,
            'unitB' => $unitB,
            'typeA' => $typeA,
            'boxA' => $boxA,
            'headersA' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id],
            'headersB' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitB->id],
        ];
    }

    public function test_activity_explains_events_on_both_layouts_without_exposing_raw_data(): void
    {
        $ctx = $this->seedReportContext();
        $url = route('elabel.dynamic.reports.activity');
        $record = [
            'unit_id' => $ctx['unitA']->id,
            'actor_id' => $ctx['officerA']->id,
            'subject_type' => ArchiveRoom::class,
            'occurred_at' => now()->utc(),
        ];
        ArchiveEvent::create($record + [
            'action' => 'room_updated',
            'old_data' => ['nama' => 'Lantai satu'],
            'new_data' => ['nama' => 'Ruang <Tim>', 'reason' => 'catatan internal'],
        ]);
        ArchiveEvent::create($record + [
            'action' => 'legacy_event',
            'new_data' => ['nama' => 'data tersembunyi'],
        ]);
        ArchiveEvent::create(['unit_id' => $ctx['unitB']->id] + $record + [
            'action' => 'room_created',
            'new_data' => ['nama' => 'Ruang unit lain'],
        ]);

        ArchiveEvent::create(['subject_type' => ArchiveBox::class, 'subject_id' => $ctx['boxA']->id] + $record + [
            'action' => 'box_location_updated',
            'old_data' => ['rack_id' => 999999, 'rack_kode' => 'RAK-ASING'],
            'new_data' => ['rack_id' => $ctx['boxA']->rack_id, 'rack_kode' => 'RK-RPT-01', 'shelf_no' => 2],
        ]);

        foreach (['internal' => 'REG-UMUM', 'rahasia' => 'REG-RAHASIA'] as $level => $register) {
            $item = ArchiveItem::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
                'archive_box_id' => $ctx['boxA']->id,
                'register_no' => $register,
                'nomor_dokumen' => $register,
                'nama_dokumen' => 'Dokumen uji',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => $level,
                'lifecycle' => 'aktif',
                'created_by' => $ctx['officerA2']->id,
            ]);
            ArchiveEvent::create(['subject_type' => ArchiveAttachment::class] + $record + [
                'action' => 'file_version_previewed',
                'new_data' => ['archive_item_id' => $item->id, 'version' => 2, 'logical_key' => 'internal_path'],
            ]);
        }

        $response = $this->actingAs($ctx['officerA'])->get($url)->assertOk()
            ->assertSee('Menambahkan jenis arsip')
            ->assertSee('Boks BOX-RPT-01 · Ke rak RK-RPT-01, tingkat 2')
            ->assertDontSee('RAK-ASING')
            ->assertSee('No. register REG-UMUM · Versi 2')
            ->assertDontSee('REG-RAHASIA')
            ->assertDontSee('internal_path')
            ->assertSee('Arsip Uji Laporan')
            ->assertSee($ctx['officerA2']->name)
            ->assertSee('Aktivitas arsip lainnya')
            ->assertDontSee('legacy_event')
            ->assertDontSee('ArchiveRoom')
            ->assertDontSee('type_created')
            ->assertDontSee('catatan internal')
            ->assertDontSee('data tersembunyi')
            ->assertDontSee('Ruang unit lain');
        $this->assertSame(2, substr_count($response->getContent(), 'Nama berubah dari “Lantai satu” menjadi “Ruang &lt;Tim&gt;”'));

        $this->get($url.'?action=no_events')->assertOk()->assertSee('Belum ada aktivitas');
        $this->getJson($url.'?action=room_updated')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.action', 'room_updated');
    }

    public function test_reports_feature_flag_navigation_and_cross_unit_isolation(): void
    {
        $ctx = $this->seedReportContext();

        // 1. Sakelar OFF -> 404 & tidak muncul di navigasi utama maupun tab lokal
        config()->set('archives.features.reports', false);
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.reports.items'))->assertNotFound();
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.reports.storage'))->assertNotFound();
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.reports.loans'))->assertNotFound();
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertDontSee('Laporan Arsip');
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.reports.activity'))
            ->assertOk()
            ->assertDontSee('Rekapitulasi Arsip')
            ->assertDontSee('Laporan Penyimpanan')
            ->assertDontSee('Laporan Peminjaman');

        // 2. Sakelar ON -> 200, Laporan Arsip muncul di navigasi utama & 3 tab laporan tampil di navigasi lokal
        config()->set('archives.features.reports', true);
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('Laporan Arsip');
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.reports.items'))
            ->assertOk()
            ->assertSee('Rekapitulasi Arsip')
            ->assertSee('Laporan Penyimpanan')
            ->assertSee('Laporan Peminjaman');

        // 3. Isolasi lintas unit -> pengguna tanpa unit mendapat 403, dan officerB dengan header unitA tidak pernah mengakses unitA
        $unassigned = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $this->actingAs($unassigned)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.reports.items'))
            ->assertForbidden();

        $this->actingAs($ctx['officerB'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.reports.items'))
            ->assertOk()
            ->assertJsonPath('unit_id', $ctx['unitB']->id);
    }

    public function test_reconciliation_privacy_overdue_wita_dashboard_and_anti_formula_exports(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);
        $frozenWita = Carbon::create(2026, 12, 25, 13, 0, 0, 'Asia/Makassar');
        Carbon::setTestNow($frozenWita);

        try {
            $ctx = $this->seedReportContext();
            $officerA = $ctx['officerA'];
            $officerA2 = $ctx['officerA2'];

            $pubItem = ArchiveItem::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
                'archive_box_id' => $ctx['boxA']->id,
                'register_no' => 'REG-RPT-PUB',
                'nomor_dokumen' => '=SUM(A1)',
                'nama_dokumen' => 'Dokumen Publik Laporan',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'created_by' => $officerA->id,
            ]);

            $exitedItem = ArchiveItem::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
                'archive_box_id' => $ctx['boxA']->id,
                'register_no' => 'REG-RPT-EXIT',
                'nomor_dokumen' => 'EXIT-01',
                'nama_dokumen' => 'Dokumen Keluar Laporan',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'keluar',
                'created_by' => $officerA->id,
            ]);

            $secretItem = ArchiveItem::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
                'archive_box_id' => $ctx['boxA']->id,
                'register_no' => 'REG-RPT-SEC',
                'nomor_dokumen' => 'SEC-RPT-01',
                'nama_dokumen' => 'Dokumen Rahasia Laporan',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'rahasia',
                'lifecycle' => 'aktif',
                'created_by' => $officerA->id,
            ]);

            // Pinjaman terlambat (due_on kemarin WITA) pada pubItem
            ArchiveLoan::create([
                'archive_item_id' => $pubItem->id,
                'jenis_layanan' => 'pinjam_fisik',
                'requester_name' => 'Pegawai Terlambat',
                'requester_org' => 'Bidang Aset',
                'keperluan' => 'Audit',
                'tanggal_pinjam' => '2026-12-20',
                'due_on' => '2026-12-24',
                'status_persetujuan' => 'approved',
                'approved_by' => $officerA->id,
                'approved_at' => now()->utc()->subDays(5),
            ]);

            // Pinjaman sudah kembali (meski due_on kemarin) -> tidak terhitung overdue
            ArchiveLoan::create([
                'archive_item_id' => $exitedItem->id,
                'jenis_layanan' => 'pinjam_fisik',
                'requester_name' => 'Pegawai Sudah Kembali',
                'requester_org' => 'Bidang Aset',
                'keperluan' => 'Verifikasi',
                'tanggal_pinjam' => '2026-12-18',
                'due_on' => '2026-12-24',
                'status_persetujuan' => 'approved',
                'approved_by' => $officerA->id,
                'approved_at' => now()->utc()->subDays(7),
                'returned_at' => now()->utc()->subDay(),
                'returned_by' => $officerA->id,
            ]);

            // Pinjaman pada dokumen rahasia (tidak boleh terlihat oleh officerA2 tanpa grant)
            ArchiveLoan::create([
                'archive_item_id' => $secretItem->id,
                'jenis_layanan' => 'pinjam_fisik',
                'requester_name' => 'Pemohon Rahasia',
                'requester_org' => 'Inspektorat',
                'keperluan' => 'Rahasia',
                'tanggal_pinjam' => '2026-12-20',
                'due_on' => '2026-12-24',
                'status_persetujuan' => 'approved',
                'approved_by' => $officerA->id,
                'approved_at' => now()->utc()->subDays(5),
            ]);

            // 1 sesi Stock Opname open untuk indikator dashboard
            ArchiveInventory::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_box_id' => $ctx['boxA']->id,
                'kode' => 'SO-RPT-01',
                'state' => ArchiveInventory::STATE_OPEN,
                'active_box_id' => $ctx['boxA']->id,
                'expected_box_snapshot' => ['nomor_box' => $ctx['boxA']->nomor_box],
                'started_by' => $officerA->id,
                'started_at' => now()->utc(),
                'lock_version' => 1,
            ]);

            // A. Privasi sebelum grant untuk officerA2: hanya 2 item publik, 1 overdue, secret tidak muncul
            $summaryBefore = app(ArchiveSummaryQuery::class)->forUnit($ctx['unitA'], $officerA2);
            $this->assertSame(2, $summaryBefore['documents_count']);
            $this->assertSame(1, $summaryBefore['overdue_loans_count']);
            $this->assertSame(1, $summaryBefore['exited_documents_count']);
            $this->assertSame(1, $summaryBefore['open_inventories_count']);

            $itemsJson = $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
                ->getJson(route('elabel.dynamic.reports.items'))
                ->assertOk()
                ->assertJsonPath('totals.total', 2);
            $this->assertStringNotContainsString('Dokumen Rahasia Laporan', $itemsJson->getContent());

            $storageJson = $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
                ->getJson(route('elabel.dynamic.reports.storage'))
                ->assertOk()
                ->assertJsonPath('totals.total_boxes', 1)
                ->assertJsonPath('totals.visible_items_total', 2);

            $loansJson = $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
                ->getJson(route('elabel.dynamic.reports.loans'))
                ->assertOk()
                ->assertJsonPath('totals.total', 2)
                ->assertJsonPath('totals.overdue', 1);
            $this->assertStringNotContainsString('Pemohon Rahasia', $loansJson->getContent());

            // B. Rekonsiliasi & Anti-Formula pada ekspor CSV, XLSX, dan PDF
            $this->flushHeaders();
            $csvRes = $this->actingAs($officerA2)
                ->get(route('elabel.dynamic.reports.items.export', ['format' => 'csv']))
                ->assertOk();
            $csvContent = $csvRes->streamedContent();
            $this->assertStringContainsString("'=SUM(A1)", $csvContent);
            $this->assertStringNotContainsString('Dokumen Rahasia Laporan', $csvContent);
            $this->assertStringContainsString('Total: 2 dokumen', $csvContent);

            $xlsxRes = $this->actingAs($officerA2)
                ->get(route('elabel.dynamic.reports.items.export', ['format' => 'xlsx']))
                ->assertOk();
            $sheets = Excel::toArray(new class implements ToArray
            {
                public function array(array $array): array
                {
                    return $array;
                }
            }, $xlsxRes->getFile());
            // 1 header + 2 data rows + 1 summary row = 4 rows
            $this->assertCount(4, $sheets[0]);

            foreach (['items', 'storage', 'loans'] as $kind) {
                $pdfRes = $this->actingAs($officerA2)
                    ->get(route("elabel.dynamic.reports.{$kind}.export", ['format' => 'pdf']))
                    ->assertOk();
                $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
                $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());
            }

            // C. Setelah diberi grant view_metadata -> secretItem masuk di semua saluran
            app(ArchiveGrantService::class)->syncUserGrants($secretItem, $officerA2, ['view_metadata'], $ctx['superadmin']);

            $summaryAfter = app(ArchiveSummaryQuery::class)->forUnit($ctx['unitA'], $officerA2);
            $this->assertSame(3, $summaryAfter['documents_count']);
            $this->assertSame(2, $summaryAfter['overdue_loans_count']);

            $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
                ->getJson(route('elabel.dynamic.reports.items'))
                ->assertOk()
                ->assertJsonPath('totals.total', 3);

            $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
                ->getJson(route('elabel.dynamic.reports.loans'))
                ->assertOk()
                ->assertJsonPath('totals.total', 3)
                ->assertJsonPath('totals.overdue', 2);

            // D. Halaman HTML bebas elemen .alert non-flash
            $this->flushHeaders();
            foreach (['items', 'storage', 'loans'] as $kind) {
                $html = $this->actingAs($officerA2)
                    ->get(route("elabel.dynamic.reports.{$kind}"))
                    ->assertOk()
                    ->getContent();
                $this->assertDoesNotMatchRegularExpression('/<[^>]*\bclass="[^"]*\balert\b[^"]*"[^>]*>/', $html);
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_p4_dashboard_counts_match_target_destinations_including_missing_digital_and_wita_overdue(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);
        Carbon::setTestNow(Carbon::create(2026, 12, 26, 0, 30, 0, 'Asia/Makassar')); // 25 Des 16:30 UTC

        try {
            $ctx = $this->seedReportContext();
            $officer = $ctx['officerA'];
            $unit = $ctx['unitA'];
            $headers = $ctx['headersA'];

            // 1. Dokumen fisik dengan file_scan_pdf terisi TETAPI tanpa primaryVersions -> tetap dihitung belum digitalisasi
            $orphanPathItem = ArchiveItem::create([
                'unit_id' => $unit->id,
                'register_no' => 'REG-P4-ORPHAN',
                'archive_type_id' => $ctx['typeA']->id,
                'archive_box_id' => $ctx['boxA']->id,
                'nomor_dokumen' => 'P4-ORPHAN',
                'nama_dokumen' => 'Dokumen Path Tanpa Versi Utama',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'file_scan_pdf' => 'dynamic/orphan.pdf',
                'lock_version' => 1,
                'status' => 'Tersedia',
            ]);

            // 2. Pinjaman fisik jatuh tempo HARI INI WITA (26 Des) -> BUKAN overdue
            ArchiveLoan::create([
                'archive_item_id' => $orphanPathItem->id,
                'user_id' => $officer->id,
                'requester_name' => 'Pemohon Hari Ini',
                'jenis_layanan' => 'pinjam_fisik',
                'tanggal_pinjam' => '2026-12-20',
                'due_on' => '2026-12-26',
                'status_persetujuan' => 'approved',
                'keperluan' => 'Jatuh tempo hari ini WITA',
            ]);

            // 3. Pinjaman fisik jatuh tempo KEMARIN WITA (25 Des) -> OVERDUE
            ArchiveLoan::create([
                'archive_item_id' => $orphanPathItem->id,
                'user_id' => $officer->id,
                'requester_name' => 'Pemohon Terlambat',
                'jenis_layanan' => 'pinjam_fisik',
                'tanggal_pinjam' => '2026-12-10',
                'due_on' => '2026-12-25',
                'status_persetujuan' => 'approved',
                'keperluan' => 'Terlambat 1 hari WITA',
            ]);

            // 4. Permintaan scan menunggu
            ArchiveLoan::create([
                'archive_item_id' => $orphanPathItem->id,
                'user_id' => $officer->id,
                'requester_name' => 'Pemohon Scan',
                'jenis_layanan' => 'scan_digital',
                'tanggal_pinjam' => '2026-12-26',
                'status_persetujuan' => 'pending',
                'keperluan' => 'Minta scan',
            ]);

            $summary = app(ArchiveSummaryQuery::class)->forUnit($unit, $officer);

            // Cocokkan angka dashboard dengan total hasil di setiap daftar tujuan
            $catalogTotal = $this->actingAs($officer)->withHeaders($headers)
                ->getJson(route('elabel.dynamic.catalog.index'))->assertOk()->json('total');
            $missingTotal = $this->actingAs($officer)->withHeaders($headers)
                ->getJson(route('elabel.dynamic.catalog.index', ['digital' => 'missing']))->assertOk()->json('total');
            $pendingScanTotal = $this->actingAs($officer)->withHeaders($headers)
                ->getJson(route('elabel.dynamic.services.index', ['jenis_layanan' => 'scan_digital', 'status' => 'pending']))->assertOk()->json('total');
            $activePhysicalTotal = $this->actingAs($officer)->withHeaders($headers)
                ->getJson(route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']))->assertOk()->json('total');
            $overdueTotal = $this->actingAs($officer)->withHeaders($headers)
                ->getJson(route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved', 'overdue' => 1]))->assertOk()->json('total');

            $this->assertSame($catalogTotal, $summary['documents_count']);
            $this->assertSame($missingTotal, $summary['digital_missing_count']);
            $this->assertGreaterThanOrEqual(1, $missingTotal);
            $this->assertSame($pendingScanTotal, $summary['pending_scan_requests_count']);
            $this->assertSame($activePhysicalTotal, $summary['active_physical_loans_count']);
            $this->assertSame($overdueTotal, $summary['overdue_loans_count']);
            $this->assertSame(1, $overdueTotal);

            // Dashboard menyembunyikan tombol batch/inventory saat sakelar sub-fitur dimatikan
            config()->set('archives.features.batch', false);
            config()->set('archives.features.inventory', false);

            $this->flushHeaders();
            $this->actingAs($officer)
                ->get(route('elabel.dashboard'))
                ->assertOk()
                ->assertSee(route('elabel.dynamic.catalog.index', ['digital' => 'missing']), false)
                ->assertSee('overdue=1', false)
                ->assertDontSee(route('elabel.dynamic.imports.index'), false)
                ->assertDontSee(route('elabel.dynamic.inventories.index', ['state' => 'open']), false);
        } finally {
            Carbon::setTestNow();
        }
    }
}
