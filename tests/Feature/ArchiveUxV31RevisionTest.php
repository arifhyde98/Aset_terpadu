<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\ArchiveLocalNavigation;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveUxV31RevisionTest extends TestCase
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

    public function test_f01_and_f02_unit_header_consistency_reselect_required_and_same_unit_disabled(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD V31 F02', 'singkatan' => 'V31-F02']);
        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V31-A',
            'nama' => 'Bidang Aset V31 A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V31-B',
            'nama' => 'Bidang Perbendaharaan V31 B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        // 1. Belum memilih unit -> units.index menampilkan "Belum dipilih" dan pemilih unit
        $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.units.index'))
            ->assertOk()
            ->assertSee('Belum dipilih')
            ->assertSee('id="headerArchiveUnitSelect"', false);

        // 2. Pilih unit A -> konsisten pada katalog -> units.index -> katalog (F02),
        //    dan tombol Ganti Unit dalam keadaan disabled untuk unit sama (F01)
        $this->actingAs($superadmin)
            ->post(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])
            ->assertRedirect(route('elabel.dynamic.dashboard'));

        $catHtml = $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('UNIT-V31-A — Bidang Aset V31 A')
            ->assertDontSee('Belum dipilih')
            ->getContent();
        $this->assertStringContainsString('id="headerArchiveUnitSubmit"', $catHtml);
        $this->assertStringContainsString('disabled', $catHtml);

        $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.units.index'))
            ->assertOk()
            ->assertSee('UNIT-V31-A — Bidang Aset V31 A')
            ->assertDontSee('Belum dipilih');

        $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('UNIT-V31-A — Bidang Aset V31 A');

        // 3. Unit A dikeluarkan dari pilot sehingga tersisa 1 unit (Unit B) ->
        //    wajib pilih ulang dihormati, header TIDAK menebak Unit B secara otomatis
        config()->set('archives.pilot_unit_ids', [$unitB->id]);

        $reselectHtml = $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.units.index'))
            ->assertOk()
            ->assertSee('Belum dipilih')
            ->assertSee('id="headerArchiveUnitSelect"', false)
            ->getContent();
        $this->assertTrue(app(ArchiveUnitContext::class)->isReselectRequired(request(), $superadmin));
        $this->assertStringContainsString('UNIT-V31-B — Bidang Perbendaharaan V31 B', $reselectHtml);
    }

    public function test_f03_quick_scan_eligibility_and_distinct_server_conflict_messages(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V31 F03', 'singkatan' => 'V31-F03']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V31-F03',
            'nama' => 'Bidang Aset V31 F03',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'F03-ST',
            'nama' => 'Surat Tugas F03',
            'schema_fields' => [],
        ], $petugas);
        $box = ArchiveBox::create(['unit_id' => $unit->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-F03-1', 'kapasitas_maksimal' => 20, 'active' => true]);

        // Kasus 1: Bersih (tanpa path & tanpa versi) -> LAYAK Unggah Scan
        $cleanItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-F03-CLEAN',
            'nomor_dokumen' => 'F03-01',
            'nama_dokumen' => 'Bersih Siap Scan',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        // Kasus 2: Path lama saja dengan file ada -> Perlu Tinjau, TANPA tombol Unggah Scan
        Storage::disk('local')->put("dynamic/{$unit->id}/legacy-exists.pdf", "%PDF-1.4\n%%EOF\n");
        $legacyExistsItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-F03-LEG-OK',
            'nomor_dokumen' => 'F03-02',
            'nama_dokumen' => 'Path Lama File Ada',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
            'file_scan_pdf' => "dynamic/{$unit->id}/legacy-exists.pdf",
        ]);

        // Kasus 3: Path lama saja dengan file hilang -> Berkas Rusak + Perlu Tinjau, TANPA tombol Unggah Scan
        $legacyMissingItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-F03-LEG-MISS',
            'nomor_dokumen' => 'F03-03',
            'nama_dokumen' => 'Path Lama File Hilang',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
            'file_scan_pdf' => "dynamic/{$unit->id}/legacy-missing.pdf",
        ]);

        // Kasus 4: Versi saja tanpa file_scan_pdf -> Perlu Tinjau, TANPA tombol Unggah Scan
        Storage::disk('local')->put("dynamic/{$unit->id}/ver-only.pdf", "%PDF-1.4\n%%EOF\n");
        $versionOnlyItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-F03-VER-ONLY',
            'nomor_dokumen' => 'F03-04',
            'nama_dokumen' => 'Versi Tanpa Path',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
            'file_scan_pdf' => null,
        ]);
        ArchiveAttachment::create([
            'archive_item_id' => $versionOnlyItem->id,
            'kind' => 'primary',
            'logical_key' => 'main',
            'version' => 1,
            'file_title' => 'ver-only.pdf',
            'file_path' => "dynamic/{$unit->id}/ver-only.pdf",
            'disk' => 'local',
            'file_type' => 'pdf',
            'mime' => 'application/pdf',
            'file_size' => 16,
            'verified_at' => now()->utc(),
        ]);

        // Kasus 5: Lengkap (path + versi) -> tidak muncul di Belum Digitalisasi
        Storage::disk('local')->put("dynamic/{$unit->id}/complete.pdf", "%PDF-1.4\n%%EOF\n");
        $completeItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-F03-COMPLETE',
            'nomor_dokumen' => 'F03-05',
            'nama_dokumen' => 'Dokumen Sudah Lengkap',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
            'file_scan_pdf' => "dynamic/{$unit->id}/complete.pdf",
        ]);
        ArchiveAttachment::create([
            'archive_item_id' => $completeItem->id,
            'kind' => 'primary',
            'logical_key' => 'main',
            'version' => 1,
            'file_title' => 'complete.pdf',
            'file_path' => "dynamic/{$unit->id}/complete.pdf",
            'disk' => 'local',
            'file_type' => 'pdf',
            'mime' => 'application/pdf',
            'file_size' => 16,
            'verified_at' => now()->utc(),
        ]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        $html = $this->actingAs($petugas)->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing']))
            ->assertOk()
            ->assertSee('Perlu Tinjau')
            ->assertDontSee('REG-F03-COMPLETE')
            ->getContent();

        // Hanya REG-F03-CLEAN yang memiliki tombol Unggah Scan (desktop + mobile)
        $this->assertStringContainsString('data-register-no="REG-F03-CLEAN"', $html);
        $this->assertStringNotContainsString('data-register-no="REG-F03-LEG-OK"', $html);
        $this->assertStringNotContainsString('data-register-no="REG-F03-LEG-MISS"', $html);
        $this->assertStringNotContainsString('data-register-no="REG-F03-VER-ONLY"', $html);

        // Pesan server 409 membedakan data lama perlu tinjau vs konflik serentak, serta membersihkan file baru
        $filesSnapshot = Storage::disk('local')->allFiles("dynamic/{$unit->id}");

        $this->actingAs($petugas)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $legacyExistsItem), [
                '_archive_unit_id' => $unit->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('try-leg-ok.pdf'),
            ])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'Dokumen sudah memiliki referensi berkas lama tanpa catatan versi. Tinjau dokumen di halaman detail sebelum mengunggah versi baru.']);

        $this->actingAs($petugas)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $legacyMissingItem), [
                '_archive_unit_id' => $unit->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('try-leg-miss.pdf'),
            ])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'Dokumen sudah memiliki referensi berkas lama tanpa catatan versi. Tinjau dokumen di halaman detail sebelum mengunggah versi baru.']);

        $this->actingAs($petugas)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $versionOnlyItem), [
                '_archive_unit_id' => $unit->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('try-ver-only.pdf'),
            ])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'Dokumen sudah memiliki versi berkas utama yang perlu diselaraskan. Tinjau dokumen di halaman detail sebelum mengunggah versi baru.']);

        $this->actingAs($petugas)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $completeItem), [
                '_archive_unit_id' => $unit->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('try-complete.pdf'),
            ])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'Berkas digital utama sudah diunggah oleh petugas lain. Gunakan halaman detail untuk menambah versi baru secara sengaja.']);

        // Tidak ada file yatim tertinggal dan data lama tidak diubah otomatis
        $this->assertSame($filesSnapshot, Storage::disk('local')->allFiles("dynamic/{$unit->id}"));
        $this->assertSame("dynamic/{$unit->id}/legacy-missing.pdf", $legacyMissingItem->fresh()->file_scan_pdf);

        // Clean item tetap bisa quick_scan
        $this->actingAs($petugas)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.items.versions.store', $cleanItem), [
                '_archive_unit_id' => $unit->id,
                'kind' => 'primary',
                'logical_key' => 'main',
                'quick_scan' => 1,
                'file' => $this->fakePdf('clean-first.pdf'),
            ])->assertCreated();
    }

    public function test_f04_missing_digital_html_has_constant_query_count_across_1_5_25_rows_and_sensitive_mix(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V31 F04', 'singkatan' => 'V31-F04']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V31-F04',
            'nama' => 'Bidang Aset V31 F04',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'F04-ST',
            'nama' => 'Surat Tugas F04',
            'schema_fields' => [],
        ], $petugas);
        $box = ArchiveBox::create(['unit_id' => $unit->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-F04-1', 'kapasitas_maksimal' => 50, 'active' => true]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        $measure = function () use ($petugas, $headers): array {
            // Warmup request pertama (session/config/view cache)
            $this->actingAs($petugas)->withHeaders($headers)
                ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing']))
                ->assertOk();

            DB::flushQueryLog();
            DB::enableQueryLog();
            $res = $this->actingAs($petugas)->withHeaders($headers)
                ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing']))
                ->assertOk();
            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            return ['count' => count($queries), 'html' => $res->getContent()];
        };

        $seedItems = function (int $from, int $to) use ($unit, $type, $box): void {
            for ($i = $from; $i <= $to; $i++) {
                ArchiveItem::create([
                    'unit_id' => $unit->id,
                    'archive_type_id' => $type->id,
                    'archive_box_id' => $box->id,
                    'register_no' => sprintf('REG-F04-%03d', $i),
                    'nomor_dokumen' => sprintf('F04-%03d', $i),
                    'nama_dokumen' => "Dokumen Uji Perf {$i}",
                    'medium' => 'fisik',
                    'lifecycle' => 'aktif',
                    'access_level' => 'internal',
                ]);
            }
        };

        $seedItems(1, 1);
        $q1 = $measure()['count'];

        $seedItems(2, 5);
        $q5 = $measure()['count'];

        $seedItems(6, 25);
        $q25 = $measure()['count'];

        // Jumlah kueri TIDAK bertambah per baris (konstan antara 1, 5, dan 25 baris)
        $this->assertSame($q1, $q5, "Expected constant queries between 1 ({$q1}) and 5 ({$q5}) rows");
        $this->assertSame($q5, $q25, "Expected constant queries between 5 ({$q5}) and 25 ({$q25}) rows");

        // Kombinasi dokumen sensitif: 1 dengan grant edit, 1 hanya view_metadata -> tetap hanya +1 kueri batch, bukan per baris
        $sensEditable = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-F04-SENS-EDIT',
            'nomor_dokumen' => 'F04-SE',
            'nama_dokumen' => 'Sensitif Bisa Edit',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'terbatas',
        ]);
        $sensReadOnly = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-F04-SENS-RO',
            'nomor_dokumen' => 'F04-SR',
            'nama_dokumen' => 'Sensitif Hanya Lihat',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'terbatas',
        ]);
        app(ArchiveGrantService::class)->syncUserGrants($sensEditable, $petugas, ['view_metadata', 'edit'], $superadmin);
        app(ArchiveGrantService::class)->syncUserGrants($sensReadOnly, $petugas, ['view_metadata'], $superadmin);

        $sensResult = $measure();
        $this->assertLessThanOrEqual($q25 + 1, $sensResult['count'], 'Sensitive items must use at most 1 batch grant query');
        $this->assertStringContainsString('data-register-no="REG-F04-SENS-EDIT"', $sensResult['html']);
        $this->assertStringNotContainsString('data-register-no="REG-F04-SENS-RO"', $sensResult['html']);
    }

    public function test_f05_service_titles_descriptions_and_active_tabs_match_filters(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD V31 F05', 'singkatan' => 'V31-F05']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V31-F05',
            'nama' => 'Bidang Aset V31 F05',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        $cases = [
            [
                'query' => ['status' => 'returned'],
                'title' => 'Arsip Dikembalikan',
                'notSee' => 'permintaan scan yang telah selesai',
                'activeTab' => 'Dikembalikan',
            ],
            [
                'query' => ['overdue' => '1'],
                'title' => 'Pinjaman Fisik Terlambat (WITA)',
                'notSee' => null,
                'activeTab' => 'Sedang Dipinjam',
            ],
            [
                'query' => ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved', 'overdue' => '1'],
                'title' => 'Pinjaman Fisik Terlambat (WITA)',
                'notSee' => null,
                'activeTab' => 'Sedang Dipinjam',
            ],
            [
                'query' => ['jenis_layanan' => 'scan_digital', 'status' => 'pending'],
                'title' => 'Permintaan Scan Menunggu',
                'notSee' => null,
                'activeTab' => 'Semua Permintaan',
            ],
            [
                'query' => ['jenis_layanan' => 'scan_digital', 'date_from' => '2026-12-01', 'date_to' => '2026-12-26'],
                'title' => 'Permintaan Scan Digital',
                'notSee' => null,
                'activeTab' => 'Semua Permintaan',
            ],
        ];

        foreach ($cases as $case) {
            $res = $this->actingAs($superadmin)->withHeaders($headers)
                ->get(route('elabel.dynamic.services.index', $case['query']))
                ->assertOk()
                ->assertSee($case['title']);

            if ($case['notSee'] !== null) {
                $res->assertDontSee($case['notSee']);
            }

            $tabs = app(ArchiveLocalNavigation::class)->forSection('services', request(), $unit->id)['tabs'];
            $active = array_values(array_filter($tabs, static fn (array $t): bool => $t['active']));
            $this->assertCount(1, $active);
            $this->assertSame($case['activeTab'], $active[0]['label'], 'Active tab mismatch for '.json_encode($case['query']));
        }
    }
}
