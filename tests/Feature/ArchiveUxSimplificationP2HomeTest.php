<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveTypeVersion;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveSummaryQuery;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class ArchiveUxSimplificationP2HomeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    private function seedTwoUnitsContext(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $officerSingle = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerMulti = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerNone = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opdA = Opd::create(['nama' => 'BPKAD P2 Unit A', 'singkatan' => 'P2-A']);
        $opdB = Opd::create(['nama' => 'BPKAD P2 Unit B', 'singkatan' => 'P2-B']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opdA->id,
            'kode' => 'UNIT-P2-A',
            'nama' => 'Bidang P2 Satu',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opdB->id,
            'kode' => 'UNIT-P2-B',
            'nama' => 'Bidang P2 Dua',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$admin->id, $officerSingle->id, $officerMulti->id], $superadmin);
        $unitService->syncMembers($unitB, [$admin->id, $officerMulti->id], $superadmin);

        $typeA = ArchiveType::create(['unit_id' => $unitA->id, 'kode' => 'SK-A', 'nama' => 'SK Unit A', 'is_active' => true]);
        $verA = ArchiveTypeVersion::create(['archive_type_id' => $typeA->id, 'version' => 1, 'schema_fields' => [], 'published_at' => now()->utc()]);
        $boxA = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-P2-A1', 'kapasitas_maksimal' => 50, 'active' => true]);

        $typeB = ArchiveType::create(['unit_id' => $unitB->id, 'kode' => 'SK-B', 'nama' => 'SK Unit B', 'is_active' => true]);
        $verB = ArchiveTypeVersion::create(['archive_type_id' => $typeB->id, 'version' => 1, 'schema_fields' => [], 'published_at' => now()->utc()]);
        $boxB = ArchiveBox::create(['unit_id' => $unitB->id, 'archive_type_id' => $typeB->id, 'nomor_box' => 'BOX-P2-B1', 'kapasitas_maksimal' => 50, 'active' => true]);

        return compact(
            'superadmin', 'admin', 'officerSingle', 'officerMulti', 'officerNone',
            'unitA', 'unitB', 'typeA', 'verA', 'boxA', 'typeB', 'verB', 'boxB'
        );
    }

    private function createItem(ArchiveUnit $unit, ArchiveType $type, ArchiveTypeVersion $ver, ?ArchiveBox $box, string $regNo, string $accessLevel = 'internal', string $medium = 'fisik'): ArchiveItem
    {
        return ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'type_version_id' => $ver->id,
            'archive_box_id' => $box?->id,
            'register_no' => $regNo,
            'nomor_dokumen' => 'NO-'.$regNo,
            'nama_dokumen' => 'Dokumen '.$regNo,
            'tahun_dokumen' => 2026,
            'medium' => $medium,
            'access_level' => $accessLevel,
            'lifecycle' => 'aktif',
            'status' => 'Tersedia',
            'registered_at' => now()->utc(),
            'lock_version' => 1,
        ]);
    }

    public function test_p2a_four_home_states_render_distinct_messages_without_unit_badge_or_zero_stats_when_unready(): void
    {
        $ctx = $this->seedTwoUnitsContext();

        // 1. Sistem / skema belum siap -> pesan khusus sistem belum siap, tanpa angka 0 & tanpa lencana Unit Aktif
        $mockSchema = Mockery::mock(ArchiveSchemaReadiness::class);
        $mockSchema->shouldReceive('isOperationalReady')->andReturn(false);
        $mockSchema->shouldReceive('isBatchReady')->andReturn(false);
        $mockSchema->shouldReceive('isDossierReady')->andReturn(false);
        $mockSchema->shouldReceive('isInventoryReady')->andReturn(false);
        $mockSchema->shouldReceive('isRetentionReady')->andReturn(false);
        $mockSchema->shouldReceive('isDossierTemplateReady')->andReturn(false);
        $this->app->instance(ArchiveSchemaReadiness::class, $mockSchema);

        $unreadyHtml = $this->actingAs($ctx['officerSingle'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-home-state="schema-not-ready"', $unreadyHtml);
        $this->assertStringContainsString('Layanan arsip belum siap', $unreadyHtml);
        $this->assertStringNotContainsString('Belum Ada Unit yang Dapat Digunakan', $unreadyHtml);
        $this->assertStringNotContainsString('Perlu Ditindaklanjuti', $unreadyHtml);
        $this->assertStringNotContainsString('Unit Aktif', $unreadyHtml);

        // Pulihkan ArchiveSchemaReadiness asli
        $this->app->forgetInstance(ArchiveSchemaReadiness::class);

        // 2. Tidak ada unit operasional -> pesan penugasan & aktivasi, tanpa lencana Unit Aktif
        $noUnitHtml = $this->actingAs($ctx['officerNone'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-home-state="no-unit"', $noUnitHtml);
        $this->assertStringContainsString('Belum ada unit yang dapat Anda gunakan', $noUnitHtml);
        $this->assertStringNotContainsString('Perlu Ditindaklanjuti', $noUnitHtml);
        $this->assertStringNotContainsString('Unit Aktif', $noUnitHtml);

        // 3. Multi-unit tanpa pilihan aktif -> kartu pemilih langsung di tengah halaman
        $selectHtml = $this->actingAs($ctx['officerMulti'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-home-state="select-unit"', $selectHtml);
        $this->assertStringContainsString('Pilih Unit Pengelola Arsip', $selectHtml);
        $this->assertStringContainsString(route('elabel.dynamic.active-unit'), $selectHtml);
        $this->assertStringNotContainsString('Perlu Ditindaklanjuti', $selectHtml);

        // 3b. Satu unit dengan reselectRequired=true -> wajib pilih ulang secara eksplisit
        $reselectHtml = $this->actingAs($ctx['officerSingle'])
            ->withSession([ArchiveUnitContext::SESSION_RESELECT_MAP_KEY => [$ctx['officerSingle']->id => true]])
            ->get(route('elabel.dashboard'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-home-state="select-unit"', $reselectHtml);
        $this->assertStringContainsString('Unit aktif Anda sebelumnya berubah atau dicabut', $reselectHtml);

        // 4. Satu unit terpilih otomatis -> tampil identitas unit TANPA form Ganti Unit, dan antrean kosong tampil
        $this->flushSession();
        $singleHtml = $this->actingAs($ctx['officerSingle'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-home-state="active-unit"', $singleHtml);
        $this->assertStringContainsString('UNIT-P2-A', $singleHtml);
        $this->assertStringContainsString('Bidang P2 Satu', $singleHtml);
        $this->assertStringNotContainsString('Ganti Unit:', $singleHtml);
        $this->assertStringContainsString('data-home-queue-empty="1"', $singleHtml);
        $this->assertStringContainsString('Tidak ada tugas tertunda yang terlihat untuk Anda.', $singleHtml);
        $this->assertStringContainsString(route('elabel.dynamic.services.index'), $singleHtml);

        // 4b. Multi-unit setelah memilih unit -> tampil form Ganti Unit di kepala beranda
        $multiActiveHtml = $this->actingAs($ctx['officerMulti'])
            ->withSession([ArchiveUnitContext::SESSION_MAP_KEY => [$ctx['officerMulti']->id => $ctx['unitA']->id]])
            ->get(route('elabel.dashboard'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-home-state="active-unit"', $multiActiveHtml);
        $this->assertStringContainsString('Ganti Unit:', $multiActiveHtml);

        // 5. Dashboard Arsip Khusus untuk Admin & Superadmin tetap terpisah utuh
        foreach ([$ctx['superadmin'], $ctx['admin']] as $actor) {
            $specialHtml = $this->actingAs($actor)->get(route('elabel.dashboard'))->assertOk()->getContent();
            $this->assertStringContainsString('Katalog BPKB', $specialHtml);
            $this->assertStringNotContainsString('data-home-state="active-unit"', $specialHtml);
        }
    }

    public function test_p2b_pending_physical_loan_count_matches_filtered_list_with_isolation_sensitive_grants_wita_and_pagination(): void
    {
        $ctx = $this->seedTwoUnitsContext();
        $todayWita = now('Asia/Makassar')->toDateString();
        $yesterdayWita = now('Asia/Makassar')->subDay()->toDateString();

        // 28 pengajuan pinjam_fisik pending di Unit A (> 1 halaman paginasi 25)
        $itemInternalA = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-P2-INT-A');
        for ($i = 1; $i <= 28; $i++) {
            ArchiveLoan::create([
                'archive_item_id' => $itemInternalA->id,
                'user_id' => $ctx['officerSingle']->id,
                'requester_name' => "Pemohon {$i}",
                'jenis_layanan' => 'pinjam_fisik',
                'tanggal_pinjam' => $todayWita,
                'due_on' => $todayWita,
                'status_persetujuan' => 'pending',
                'keperluan' => "Keperluan {$i}",
            ]);
        }

        // Data campuran yang TIDAK boleh masuk pending_physical_loans_count:
        // - 1 pinjam_fisik rejected
        ArchiveLoan::create([
            'archive_item_id' => $itemInternalA->id,
            'user_id' => $ctx['officerSingle']->id,
            'requester_name' => 'Pemohon Ditolak',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => $todayWita,
            'status_persetujuan' => 'rejected',
            'keperluan' => 'Ditolak',
        ]);
        // - 1 pinjam_fisik returned
        ArchiveLoan::create([
            'archive_item_id' => $itemInternalA->id,
            'user_id' => $ctx['officerSingle']->id,
            'requester_name' => 'Pemohon Kembali',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => $yesterdayWita,
            'due_on' => $yesterdayWita,
            'status_persetujuan' => 'returned',
            'returned_at' => now()->utc(),
            'keperluan' => 'Sudah kembali',
        ]);
        // - 1 pinjam_fisik approved jatuh tempo HARI INI WITA (aktif, BUKAN terlambat)
        ArchiveLoan::create([
            'archive_item_id' => $itemInternalA->id,
            'user_id' => $ctx['officerSingle']->id,
            'requester_name' => 'Pemohon Hari Ini',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => $todayWita,
            'due_on' => $todayWita,
            'status_persetujuan' => 'approved',
            'keperluan' => 'Jatuh tempo hari ini',
        ]);
        // - 1 pinjam_fisik approved jatuh tempo KEMARIN WITA (aktif & terlambat)
        $itemOverdueA = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-P2-OVD-A');
        ArchiveLoan::create([
            'archive_item_id' => $itemOverdueA->id,
            'user_id' => $ctx['officerSingle']->id,
            'requester_name' => 'Pemohon Kemarin',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => $yesterdayWita,
            'due_on' => $yesterdayWita,
            'status_persetujuan' => 'approved',
            'keperluan' => 'Terlambat WITA',
        ]);
        // - 2 scan_digital pending
        for ($s = 1; $s <= 2; $s++) {
            ArchiveLoan::create([
                'archive_item_id' => $itemInternalA->id,
                'user_id' => $ctx['officerSingle']->id,
                'requester_name' => "Pemohon Scan {$s}",
                'jenis_layanan' => 'scan_digital',
                'tanggal_pinjam' => $todayWita,
                'status_persetujuan' => 'pending',
                'keperluan' => "Scan {$s}",
            ]);
        }

        // - 1 dokumen sensitif Unit A dengan 1 pinjam_fisik pending (tanpa grant awal)
        $itemSecretA = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-P2-SEC-A', 'rahasia');
        ArchiveLoan::create([
            'archive_item_id' => $itemSecretA->id,
            'user_id' => $ctx['superadmin']->id,
            'requester_name' => 'Pemohon Rahasia',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => $todayWita,
            'status_persetujuan' => 'pending',
            'keperluan' => 'Rahasia',
        ]);

        // - 3 pinjam_fisik pending di Unit B (TIDAK boleh bocor ke Unit A)
        $itemB = $this->createItem($ctx['unitB'], $ctx['typeB'], $ctx['verB'], $ctx['boxB'], 'REG-P2-INT-B');
        for ($b = 1; $b <= 3; $b++) {
            ArchiveLoan::create([
                'archive_item_id' => $itemB->id,
                'user_id' => $ctx['officerMulti']->id,
                'requester_name' => "Pemohon Unit B {$b}",
                'jenis_layanan' => 'pinjam_fisik',
                'tanggal_pinjam' => $todayWita,
                'status_persetujuan' => 'pending',
                'keperluan' => 'Unit B',
            ]);
        }

        // Verifikasi tanpa grant dokumen sensitif: pending_physical = 28 (cocok dengan total JSON servicesIndex lintas halaman!)
        $summaryQuery = app(ArchiveSummaryQuery::class);
        $summaryBeforeGrant = $summaryQuery->forUnit($ctx['unitA'], $ctx['officerSingle']);
        $this->assertSame(28, $summaryBeforeGrant['pending_physical_loans_count']);
        $this->assertSame(2, $summaryBeforeGrant['pending_scan_requests_count']);
        $this->assertSame(2, $summaryBeforeGrant['active_physical_loans_count']);
        $this->assertSame(1, $summaryBeforeGrant['overdue_loans_count']);

        $listBeforeGrant = $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'pending']))
            ->assertOk()
            ->json();
        $this->assertSame($summaryBeforeGrant['pending_physical_loans_count'], $listBeforeGrant['total']);

        // Berikan grant view_metadata untuk dokumen sensitif -> naik jadi 29 dan tetap cocok dengan daftar
        $grant = ArchiveItemGrant::create([
            'archive_item_id' => $itemSecretA->id,
            'user_id' => $ctx['officerSingle']->id,
            'ability' => 'view_metadata',
            'granted_by' => $ctx['superadmin']->id,
            'granted_at' => now()->utc(),
        ]);

        $summaryWithGrant = $summaryQuery->forUnit($ctx['unitA'], $ctx['officerSingle']);
        $this->assertSame(29, $summaryWithGrant['pending_physical_loans_count']);

        $listWithGrant = $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'pending']))
            ->assertOk()
            ->json();
        $this->assertSame(29, $listWithGrant['total']);

        // Cabut grant -> kembali jadi 28 dan cocok dengan total daftar services.index
        $grant->update(['revoked_at' => now()->utc()]);
        $summaryRevoked = $summaryQuery->forUnit($ctx['unitA'], $ctx['officerSingle']);
        $this->assertSame(28, $summaryRevoked['pending_physical_loans_count']);
        $listRevoked = $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'pending']))
            ->assertOk()
            ->json();
        $this->assertSame(28, $listRevoked['total']);

        // Verifikasi HTML Beranda menampilkan tautan pending pinjam fisik & tidak menampilkan pesan antrean kosong
        $html = $this->actingAs($ctx['officerSingle'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Pengajuan Pinjam Menunggu', $html);
        $this->assertStringContainsString(
            htmlspecialchars(route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'pending']), ENT_QUOTES, 'UTF-8'),
            $html
        );
        $this->assertStringNotContainsString('data-home-queue-empty="1"', $html);

        // Verifikasi query count konstan O(1) (tidak bertambah per dokumen/pinjaman; 4 metrik layanan digabung ke 1 kueri SQL)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $summaryQuery->forUnit($ctx['unitA'], $ctx['officerSingle']);
        $queryCountA = count(DB::getQueryLog());
        DB::flushQueryLog();
        $summaryQuery->forUnit($ctx['unitB'], $ctx['officerMulti']);
        $queryCountB = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($queryCountA, $queryCountB, "Query count must stay O(1) regardless of item/loan count (A={$queryCountA}, B={$queryCountB})");
        $this->assertLessThanOrEqual(15, $queryCountA);
    }

    public function test_p2a_optional_feature_flags_hide_disabled_tools_on_home(): void
    {
        $ctx = $this->seedTwoUnitsContext();

        config([
            'archives.features.dossier' => false,
            'archives.features.batch' => false,
            'archives.features.inventory' => false,
            'archives.features.reports' => false,
        ]);

        $htmlOff = $this->actingAs($ctx['officerSingle'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('elabel.dynamic.dossiers.index'), $htmlOff);
        $this->assertStringNotContainsString(route('elabel.dynamic.imports.index'), $htmlOff);
        $this->assertStringNotContainsString(route('elabel.dynamic.uploads.index'), $htmlOff);
        $this->assertStringNotContainsString(route('elabel.dynamic.inventories.index'), $htmlOff);
        $this->assertStringNotContainsString(route('elabel.dynamic.reports.items'), $htmlOff);
        // Akses inti tetap ada
        $this->assertStringContainsString(route('elabel.dynamic.register.create'), $htmlOff);
        $this->assertStringContainsString(route('elabel.dynamic.returns.index'), $htmlOff);
        $this->assertStringContainsString(route('elabel.dynamic.reports.activity'), $htmlOff);
    }

    public function test_p2_1_r01_summary_cards_align_numbers_labels_and_target_urls_without_nested_links(): void
    {
        $ctx = $this->seedTwoUnitsContext();

        // Buat 2 box tambahan (total 3 box di Unit A)
        ArchiveBox::create(['unit_id' => $ctx['unitA']->id, 'archive_type_id' => $ctx['typeA']->id, 'nomor_box' => 'BOX-P2-A2', 'kapasitas_maksimal' => 40, 'active' => true]);
        ArchiveBox::create(['unit_id' => $ctx['unitA']->id, 'archive_type_id' => $ctx['typeA']->id, 'nomor_box' => 'BOX-P2-A3', 'kapasitas_maksimal' => 30, 'active' => true]);

        // 5 dokumen total: 2 punya file terverifikasi (digital_complete=2), 2 fisik belum digital (digital_missing=2), 1 keluar (exited=1)
        $itemWithFile1 = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-R01-1');
        $itemWithFile1->update(['file_scan_pdf' => 'dynamic/unit-1/f1.pdf']);
        \App\Models\Elabel\Dynamic\ArchiveAttachment::create([
            'archive_item_id' => $itemWithFile1->id,
            'file_title' => 'f1.pdf',
            'file_path' => 'dynamic/unit-1/f1.pdf',
            'file_type' => 'pdf',
            'mime' => 'application/pdf',
            'kind' => 'primary',
            'logical_key' => 'main',
            'version' => 1,
            'disk' => 'local',
            'checksum' => hash('sha256', 'f1'),
            'verified_at' => now()->utc(),
        ]);
        $itemWithFile2 = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], null, 'REG-R01-2', 'internal', 'elektronik');
        $itemWithFile2->update(['file_scan_pdf' => 'dynamic/unit-1/f2.pdf']);
        \App\Models\Elabel\Dynamic\ArchiveAttachment::create([
            'archive_item_id' => $itemWithFile2->id,
            'file_title' => 'f2.pdf',
            'file_path' => 'dynamic/unit-1/f2.pdf',
            'file_type' => 'pdf',
            'mime' => 'application/pdf',
            'kind' => 'primary',
            'logical_key' => 'main',
            'version' => 1,
            'disk' => 'local',
            'checksum' => hash('sha256', 'f2'),
            'verified_at' => now()->utc(),
        ]);
        $itemMissing1 = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-R01-3');
        $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-R01-4');

        // 1 arsip fisik pada box valid yang dikeluarkan melalui alur pengeluaran resmi (membuat catatan ArchiveExit + lifecycle keluar)
        $itemExited = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-R01-5');
        $this->actingAs($ctx['officerSingle'])
            ->withHeader('X-Archive-Unit-Id', (string) $ctx['unitA']->id)
            ->postJson(route('elabel.dynamic.items.exit', $itemExited), [
                'reason' => 'Diserahkan untuk pemeriksaan eksternal R01',
            ])
            ->assertCreated();

        // 1 pinjaman fisik aktif
        ArchiveLoan::create([
            'archive_item_id' => $itemMissing1->id,
            'user_id' => $ctx['officerSingle']->id,
            'requester_name' => 'Pemohon Aktif',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => now('Asia/Makassar')->toDateString(),
            'status_persetujuan' => 'approved',
            'keperluan' => 'Aktif',
        ]);

        $html = $this->actingAs($ctx['officerSingle'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($dom);

        // Tidak ada tautan bersarang (<a> di dalam <a>)
        $this->assertSame(0, $xpath->query('//main//a//a')->length);

        $readCard = function (string $cardKey, string $expectedHref, string $expectedLabel, string $expectedPrimaryText) use ($xpath): int {
            $nodes = $xpath->query("//a[@data-summary-card='{$cardKey}']");
            $this->assertSame(1, $nodes->length, "Card {$cardKey} must exist once");
            /** @var \DOMElement $el */
            $el = $nodes->item(0);
            $this->assertSame($expectedHref, trim($el->getAttribute('href')));

            $labelNodes = $xpath->query('.//span[contains(concat(" ", normalize-space(@class), " "), " fw-semibold ")]', $el);
            $this->assertSame(1, $labelNodes->length, "Card {$cardKey} must have one label element");
            $this->assertSame($expectedLabel, trim((string) preg_replace('/\s+/', ' ', $labelNodes->item(0)->textContent)));

            // Baca elemen angka utama (.fs-4) secara spesifik agar angka di keterangan (<small>) tidak ikut memenuhi asersi
            $valueNodes = $xpath->query('.//div[contains(concat(" ", normalize-space(@class), " "), " fs-4 ")]', $el);
            $this->assertSame(1, $valueNodes->length, "Card {$cardKey} must have one primary value element");
            $primaryText = trim((string) preg_replace('/\s+/', ' ', $valueNodes->item(0)->textContent));
            $this->assertSame($expectedPrimaryText, $primaryText);

            $this->assertMatchesRegularExpression('/^([\d,]+)/', $primaryText);
            preg_match('/^([\d,]+)/', $primaryText, $matches);

            return (int) str_replace(',', '', $matches[1]);
        };

        // Cocokkan tiap kartu dengan label, elemen angka utama, dan URL tujuan aktual
        $documentsCardCount = $readCard('documents', route('elabel.dynamic.catalog.index'), 'Seluruh Dokumen', '5');
        $activeLoansCardCount = $readCard('active_loans', route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']), 'Pinjaman Fisik Aktif', '1');
        $digitalMissingCardCount = $readCard('digital_missing', route('elabel.dynamic.catalog.index', ['digital' => 'missing']), 'Belum Digitalisasi', '2');
        $boxesCardCount = $readCard('boxes', route('elabel.dynamic.unit-boxes.index'), 'Lokasi & Box', '3 box');
        $exitsCardCount = $readCard('exits', route('elabel.dynamic.exits.index', ['state' => 'open']), 'Arsip Keluar', '1');

        // Keterangan operasional R01 tepat & tidak ada klaim sah tanpa scan
        $this->assertStringContainsString('Untuk arsip fisik, unggah file bersifat opsional saat registrasi.', $html);
        $this->assertStringNotContainsString('arsip fisik tetap sah tanpa scan', $html);

        // Bandingkan angka utama setiap kartu dengan hasil daftar tujuannya
        $allTotal = (int) $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->json('total');
        $this->assertSame($documentsCardCount, $allTotal);

        $activeLoansTotal = (int) $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']))
            ->assertOk()
            ->json('total');
        $this->assertSame($activeLoansCardCount, $activeLoansTotal);

        $missingTotal = (int) $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.catalog.index', ['digital' => 'missing']))
            ->assertOk()
            ->json('total');
        $this->assertSame($digitalMissingCardCount, $missingTotal);

        $boxesData = $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.unit-boxes.index'))
            ->assertOk()
            ->json('data');
        $this->assertIsArray($boxesData);
        $this->assertSame($boxesCardCount, count($boxesData));

        $exitsOpenTotal = (int) $this->actingAs($ctx['officerSingle'])
            ->getJson(route('elabel.dynamic.exits.index', ['state' => 'open']))
            ->assertOk()
            ->json('total');
        $this->assertSame($exitsCardCount, $exitsOpenTotal);
    }

    public function test_p2_1_r02_positive_tasks_first_dom_order_empty_queue_and_unavailable_sources(): void
    {
        $ctx = $this->seedTwoUnitsContext();
        config()->set('archives.features.inventory', true);
        $todayWita = now('Asia/Makassar')->toDateString();
        $yesterdayWita = now('Asia/Makassar')->subDay()->toDateString();

        $itemA = $this->createItem($ctx['unitA'], $ctx['typeA'], $ctx['verA'], $ctx['boxA'], 'REG-R02-A');

        // 1. Satu tugas positif saja (pending_physical = 3, lainnya 0) -> muncul paling depan dalam DOM
        for ($i = 1; $i <= 3; $i++) {
            ArchiveLoan::create([
                'archive_item_id' => $itemA->id,
                'user_id' => $ctx['officerSingle']->id,
                'requester_name' => "P{$i}",
                'jenis_layanan' => 'pinjam_fisik',
                'tanggal_pinjam' => $todayWita,
                'status_persetujuan' => 'pending',
                'keperluan' => "K{$i}",
            ]);
        }

        $htmlSinglePos = $this->actingAs($ctx['officerSingle'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $posPending = strpos($htmlSinglePos, 'data-queue-task="pending_physical"');
        $posOverdue = strpos($htmlSinglePos, 'data-queue-task="overdue"');
        $this->assertNotFalse($posPending);
        $this->assertNotFalse($posOverdue);
        $this->assertLessThan($posOverdue, $posPending, 'Positive pending_physical task must appear before zero overdue task in DOM');
        $this->assertStringNotContainsString('data-home-queue-empty="1"', $htmlSinglePos);
        $this->assertStringContainsString('placeholder="Nomor atau perihal"', $htmlSinglePos);

        // 2. Beberapa tugas positif -> urutan ketat: overdue -> pending_physical -> pending_scan -> open_inventories
        ArchiveLoan::create([
            'archive_item_id' => $itemA->id,
            'user_id' => $ctx['officerSingle']->id,
            'requester_name' => 'Overdue',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => $yesterdayWita,
            'due_on' => $yesterdayWita,
            'status_persetujuan' => 'approved',
            'keperluan' => 'Terlambat',
        ]);
        ArchiveLoan::create([
            'archive_item_id' => $itemA->id,
            'user_id' => $ctx['officerSingle']->id,
            'requester_name' => 'Scan',
            'jenis_layanan' => 'scan_digital',
            'tanggal_pinjam' => $todayWita,
            'status_persetujuan' => 'pending',
            'keperluan' => 'Scan',
        ]);
        \App\Models\Elabel\Dynamic\ArchiveInventory::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_box_id' => $ctx['boxA']->id,
            'kode' => 'SO-R02-1',
            'state' => \App\Models\Elabel\Dynamic\ArchiveInventory::STATE_OPEN,
            'active_box_id' => $ctx['boxA']->id,
            'started_by' => $ctx['officerSingle']->id,
            'started_at' => now()->utc(),
            'lock_version' => 1,
        ]);

        $htmlMultiPos = $this->actingAs($ctx['officerSingle'])->get(route('elabel.dashboard'))->assertOk()->getContent();
        $p1 = strpos($htmlMultiPos, 'data-queue-task="overdue"');
        $p2 = strpos($htmlMultiPos, 'data-queue-task="pending_physical"');
        $p3 = strpos($htmlMultiPos, 'data-queue-task="pending_scan"');
        $p4 = strpos($htmlMultiPos, 'data-queue-task="open_inventories"');
        $this->assertTrue($p1 < $p2 && $p2 < $p3 && $p3 < $p4, 'Positive tasks must follow strict priority: overdue -> pending_physical -> pending_scan -> open_inventories');

        // 3. Sumber antrean hilang/null -> TIDAK boleh dinyatakan kosong dan TIDAK menampilkan nol untuk sumber hilang
        $partialSummary = [
            'has_unit' => true,
            'documents_count' => 1,
            'digital_complete_count' => 0,
            'digital_missing_count' => 1,
            'active_loans_count' => 0,
            'active_physical_loans_count' => 0,
            'pending_physical_loans_count' => 0,
            'pending_scan_requests_count' => null,
            'overdue_loans_count' => 0,
            'box_count' => 1,
            'box_capacity_total' => 50,
            'exited_documents_count' => 0,
            'open_inventories_count' => 0,
        ];
        $this->actingAs($ctx['officerSingle']);
        $partialHtml = view('elabel.dashboard-unit', [
            'schemaReady' => true,
            'reselectRequired' => false,
            'accessibleUnits' => collect([$ctx['unitA']]),
            'activeUnit' => $ctx['unitA'],
            'summary' => $partialSummary,
        ])->render();
        $this->assertStringContainsString('data-home-queue-incomplete="1"', $partialHtml);
        $this->assertStringNotContainsString('data-home-queue-empty="1"', $partialHtml);
        $this->assertStringContainsString('data-queue-task="pending_scan"', $partialHtml);
        $this->assertStringContainsString('data-queue-unavailable="1"', $partialHtml);
    }
}
