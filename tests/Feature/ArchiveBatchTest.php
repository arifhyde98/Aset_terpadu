<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\Elabel\Dynamic\ProcessArchiveExportJob;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\Elabel\Dynamic\ArchiveBatchRow;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveStorageSetting;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveExportService;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveBatchTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.batch', true);
        Storage::fake('local');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedBatchContext(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD Uji Batch', 'singkatan' => 'BPKAD-BCH']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-BCH-A',
            'nama' => 'Bidang Aset Batch A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-BCH-B',
            'nama' => 'Bidang Keuangan Batch B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$officerA->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($unitA, [
            'kode' => 'BCH-A-'.substr(uniqid(), -4),
            'nama' => 'SP2D Uji Batch',
            'schema_fields' => [
                ['name' => 'nilai_sp2d', 'label' => 'Nilai SP2D', 'type' => 'number', 'required' => true],
                ['name' => 'sifat', 'label' => 'Sifat', 'type' => 'select', 'options' => ['UP', 'LS'], 'required' => false],
            ],
        ], $officerA);

        $typeB = $typeService->createType($unitB, [
            'kode' => 'BCH-B-'.substr(uniqid(), -4),
            'nama' => 'Arsip Unit B',
            'schema_fields' => [],
        ], $officerB);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'R-BCH-01', 'nama' => 'Ruang Batch A', 'active' => true]);
        $rackA = ArchiveRack::create(['room_id' => $roomA->id, 'kode' => 'RK-BCH-01', 'levels' => 5, 'active' => true]);

        $boxA = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => $rackA->id,
            'shelf_no' => 1,
            'nomor_box' => 'BOX-BCH-01',
            'barcode_code' => 'BC-BCH-01',
            'kapasitas_maksimal' => 5,
            'active' => true,
        ]);

        $boxA2 = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => $rackA->id,
            'shelf_no' => 2,
            'nomor_box' => 'BOX-BCH-02',
            'barcode_code' => 'BC-BCH-02',
            'kapasitas_maksimal' => 2,
            'active' => true,
        ]);

        $folderA = ArchiveFolder::create([
            'archive_box_id' => $boxA->id,
            'kode' => 'MAP-01',
            'nama' => 'Map SP2D 01',
            'active' => true,
        ]);

        $roomB = ArchiveRoom::create(['unit_id' => $unitB->id, 'kode' => 'R-BCH-02', 'nama' => 'Ruang Batch B', 'active' => true]);
        $rackB = ArchiveRack::create(['room_id' => $roomB->id, 'kode' => 'RK-BCH-02', 'levels' => 4, 'active' => true]);
        $boxB = ArchiveBox::create([
            'unit_id' => $unitB->id,
            'archive_type_id' => $typeB->id,
            'rack_id' => $rackB->id,
            'shelf_no' => 1,
            'nomor_box' => 'BOX-UNIT-B',
            'barcode_code' => 'BC-UNIT-B',
            'kapasitas_maksimal' => 5,
            'active' => true,
        ]);

        return [
            'superadmin' => $superadmin,
            'officerA' => $officerA,
            'officerB' => $officerB,
            'unitA' => $unitA,
            'unitB' => $unitB,
            'typeA' => $typeA,
            'typeB' => $typeB,
            'boxA' => $boxA,
            'boxA2' => $boxA2,
            'boxB' => $boxB,
            'folderA' => $folderA,
            'headersA' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id],
            'headersB' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitB->id],
        ];
    }

    public function test_feature_flag_navigation_restrict_admin_arsip_and_schema_readiness(): void
    {
        $ctx = $this->seedBatchContext();
        $officerA = $ctx['officerA'];

        // 1. Saat sakelar batch OFF -> rute 404 & tab lokal Import Massal tidak tampil di Registrasi
        config()->set('archives.features.batch', false);
        $this->actingAs($officerA)->get(route('elabel.dynamic.imports.index'))->assertNotFound();
        $this->actingAs($officerA)->get(route('elabel.dynamic.register.create'))
            ->assertOk()
            ->assertDontSee(route('elabel.dynamic.imports.index'), false)
            ->assertDontSee(route('elabel.dynamic.uploads.index'), false);

        // 2. Saat sakelar batch ON -> tab lokal Import Massal & Upload Massal tampil di Registrasi & rute dapat diakses
        config()->set('archives.features.batch', true);
        $this->actingAs($officerA)->get(route('elabel.dynamic.register.create'))
            ->assertOk()
            ->assertSee('Impor data')
            ->assertSee('Unggah lampiran');
        $this->actingAs($officerA)->get(route('elabel.dynamic.imports.index'))
            ->assertOk()
            ->assertSee('Import Massal Metadata Arsip');

        // 3. Saat tabel batch belum tersedia -> middleware archive.schema:batch mengembalikan 503 JSON / redirect
        $readiness = app(ArchiveSchemaReadiness::class);
        $readiness->flushMemoized();
        Schema::shouldReceive('getTableListing')->andReturn(['archive_units', 'archive_unit_users', 'archive_events', 'archive_type_versions', 'archive_rooms', 'archive_racks', 'archive_folders', 'archive_storage_settings', 'archive_item_grants', 'archive_movements', 'archive_exits', 'archive_types', 'archive_boxes', 'archive_items', 'archive_attachments', 'archive_loans']);
        Schema::shouldReceive('getColumnListing')->andReturnUsing(static fn (): array => ['unit_id', 'rack_id', 'shelf_no', 'active', 'register_no', 'type_version_id', 'folder_id', 'medium', 'access_level', 'lifecycle', 'registered_at', 'lock_version', 'kind', 'logical_key', 'version', 'disk', 'checksum', 'verified_at', 'due_on', 'returned_at', 'returned_by', 'return_condition']);

        $this->actingAs($officerA)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.imports.index'))
            ->assertStatus(503);
    }

    public function test_download_template_csv_and_xlsx_includes_version_metadata_columns(): void
    {
        $ctx = $this->seedBatchContext();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA']);

        $csvRes = $this->get(route('elabel.dynamic.imports.template', [
            'archive_type_id' => $ctx['typeA']->id,
            'format' => 'csv',
        ]))->assertOk();

        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat', $csvContent);

        $xlsxRes = $this->get(route('elabel.dynamic.imports.template', [
            'archive_type_id' => $ctx['typeA']->id,
            'format' => 'xlsx',
        ]))->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $xlsxRes->headers->get('content-disposition'));
    }

    public function test_preview_validates_rows_without_writing_archive_items(): void
    {
        $ctx = $this->seedBatchContext();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA']);

        $csv = implode("\n", [
            'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
            'SP2D-01,Belanja Modal 1,2026,fisik,internal,BOX-BCH-02,,Valid 1,100000,UP',
            'SP2D-02,Belanja Modal 2,2026,fisik,internal,BOX-BCH-02,,Valid 2,200000,LS',
            'SP2D-03,Kelebihan Box,2026,fisik,internal,BOX-BCH-02,,Over capacity,300000,UP',
            'SP2D-04,Elektronik Ditolak,2026,elektronik,internal,BOX-BCH-01,,Harus ditolak,400000,UP',
            'SP2D-05,Box Unit B,2026,fisik,internal,BOX-UNIT-B,,Lintas unit,500000,UP',
            'SP2D-06,Map Salah Box,2026,fisik,internal,BOX-BCH-02,MAP-01,Map milik box 1,600000,UP',
            ',Nama Tanpa Nomor,2026,fisik,internal,BOX-BCH-01,,Nomor kosong,700000,UP',
            'SP2D-01,Belanja Modal 1,2026,fisik,internal,BOX-BCH-01,,Duplikat dalam file,100000,UP',
            'SP2D-07,Meta Invalid,2026,fisik,internal,BOX-BCH-01,,Bukan angka,BUKAN_ANGKA,UP',
        ]);

        $file = UploadedFile::fake()->createWithContent('uji_preview.csv', $csv);
        $res = $this->postJson(route('elabel.dynamic.imports.preview'), [
            'archive_type_id' => $ctx['typeA']->id,
            'file' => $file,
            'idempotency_key' => 'idem-preview-test-01',
        ])->assertCreated();

        $res->assertJsonPath('data.total_rows', 9)
            ->assertJsonPath('data.valid_rows', 2)
            ->assertJsonPath('data.invalid_rows', 7)
            ->assertJsonPath('data.state', ArchiveBatch::STATE_PREVIEWED);

        $this->assertSame(0, ArchiveItem::where('unit_id', $ctx['unitA']->id)->count());
        $this->assertDatabaseHas('archive_events', [
            'unit_id' => $ctx['unitA']->id,
            'action' => 'batch_import_previewed',
        ]);
    }

    public function test_commit_registers_items_is_idempotent_and_guards_lock_and_type_version(): void
    {
        $ctx = $this->seedBatchContext();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA']);

        $csv = implode("\n", [
            'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
            'SP2D-101,Dokumen Commit 1,2026,fisik,internal,BOX-BCH-01,MAP-01,Catatan 1,1500000,UP',
            'SP2D-102,Dokumen Commit 2,2026,fisik,internal,BOX-BCH-01,,Catatan 2,2500000,LS',
        ]);

        $batchId = (int) $this->postJson(route('elabel.dynamic.imports.preview'), [
            'archive_type_id' => $ctx['typeA']->id,
            'file' => UploadedFile::fake()->createWithContent('commit.csv', $csv),
            'idempotency_key' => 'idem-commit-01',
        ])->assertCreated()->json('data.id');

        // Lock version usang -> 409
        $this->postJson(route('elabel.dynamic.imports.commit', $batchId), ['lock_version' => 99])->assertStatus(409);

        // Commit sah
        $this->postJson(route('elabel.dynamic.imports.commit', $batchId), ['lock_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_COMPLETED)
            ->assertJsonPath('data.processed_rows', 2)
            ->assertJsonPath('data.lock_version', 2);

        $this->assertSame(2, ArchiveItem::where('unit_id', $ctx['unitA']->id)->count());
        $this->assertSame(2, ArchiveBatchRow::where('batch_id', $batchId)->where('state', ArchiveBatchRow::STATE_COMMITTED)->count());

        // Commit ulang -> 409 Conflict
        $this->postJson(route('elabel.dynamic.imports.commit', $batchId), ['lock_version' => 2])->assertStatus(409);

        // Preview baru lalu terbitkan versi baru jenis arsip -> commit ditolak 409
        $csv2 = implode("\n", [
            'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
            'SP2D-103,Dokumen Versi Lama,2026,fisik,internal,BOX-BCH-01,,Catatan 3,3500000,UP',
        ]);
        $batch2Id = (int) $this->postJson(route('elabel.dynamic.imports.preview'), [
            'archive_type_id' => $ctx['typeA']->id,
            'file' => UploadedFile::fake()->createWithContent('commit2.csv', $csv2),
            'idempotency_key' => 'idem-commit-02',
        ])->assertCreated()->json('data.id');

        app(ArchiveTypeVersionService::class)->publishVersion($ctx['typeA'], [
            ['name' => 'nilai_sp2d', 'label' => 'Nilai SP2D', 'type' => 'number', 'required' => true],
        ], $ctx['officerA']);

        $this->postJson(route('elabel.dynamic.imports.commit', $batch2Id), ['lock_version' => 1])->assertStatus(409);
    }

    public function test_preview_idempotency_and_retry_without_duplicating_committed_rows(): void
    {
        $ctx = $this->seedBatchContext();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA']);

        $csv = implode("\n", [
            'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
            'SP2D-R1,Retry Row 1,2026,fisik,internal,BOX-BCH-02,,Row 1,100,UP',
            'SP2D-R2,Retry Row 2,2026,fisik,internal,BOX-BCH-02,,Row 2,200,LS',
        ]);

        $firstId = (int) $this->postJson(route('elabel.dynamic.imports.preview'), [
            'archive_type_id' => $ctx['typeA']->id,
            'file' => UploadedFile::fake()->createWithContent('retry.csv', $csv),
            'idempotency_key' => 'idem-retry-key',
        ])->assertCreated()->json('data.id');

        // Idempotency key sama tidak membuat batch ganda
        $secondId = (int) $this->postJson(route('elabel.dynamic.imports.preview'), [
            'archive_type_id' => $ctx['typeA']->id,
            'file' => UploadedFile::fake()->createWithContent('retry.csv', $csv),
            'idempotency_key' => 'idem-retry-key',
        ])->assertOk()->json('data.id');
        $this->assertSame($firstId, $secondId);

        // Simulasikan 1 slot box sudah terisi sebelum commit agar Row 2 gagal saat runtime
        ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA2']->id,
            'register_no' => 'REG-PREFILL-1',
            'nomor_dokumen' => 'PRE-01',
            'nama_dokumen' => 'Prefill',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'created_by' => $ctx['officerA']->id,
        ]);

        $this->postJson(route('elabel.dynamic.imports.commit', $firstId), ['lock_version' => 1])
            ->assertOk()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_COMPLETED_WITH_ERRORS)
            ->assertJsonPath('data.processed_rows', 1)
            ->assertJsonPath('data.lock_version', 2);

        // Tambah kapasitas box lalu retry -> hanya Row 2 yang diproses, Row 1 tidak diduplikasi
        $ctx['boxA2']->update(['kapasitas_maksimal' => 5]);

        $this->postJson(route('elabel.dynamic.batches.retry', $firstId), ['lock_version' => 2])
            ->assertOk()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_COMPLETED)
            ->assertJsonPath('data.processed_rows', 2);

        $this->assertSame(1, ArchiveItem::where('unit_id', $ctx['unitA']->id)->where('nomor_dokumen', 'SP2D-R1')->count());
        $this->assertSame(1, ArchiveItem::where('unit_id', $ctx['unitA']->id)->where('nomor_dokumen', 'SP2D-R2')->count());
    }

    public function test_cross_unit_isolation_revoked_actor_anti_formula_error_csv_and_utc_wita_cast(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);
        $frozenWita = Carbon::create(2026, 12, 25, 11, 45, 0, 'Asia/Makassar');
        Carbon::setTestNow($frozenWita);

        try {
            $ctx = $this->seedBatchContext();
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA']);

            $csv = implode("\n", [
                'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
                'SP2D-OK,Dokumen Sah,2026,fisik,internal,BOX-BCH-01,,OK,500,UP',
                '=CMD(),=1+1,2026,elektronik,internal,BOX-BCH-01,,Formula jahat,500,UP',
            ]);

            $batchId = (int) $this->postJson(route('elabel.dynamic.imports.preview'), [
                'archive_type_id' => $ctx['typeA']->id,
                'file' => UploadedFile::fake()->createWithContent('errors.csv', $csv),
                'idempotency_key' => 'idem-err-01',
            ])->assertCreated()->json('data.id');

            $this->postJson(route('elabel.dynamic.imports.commit', $batchId), ['lock_version' => 1])->assertOk();

            // Verifikasi UtcDatetimeCast: DB menyimpan UTC (03:45:00), JSON mengembalikan WITA (11:45:00)
            $rawBatch = DB::table('archive_batches')->where('id', $batchId)->first();
            $this->assertSame('2026-12-25 03:45:00', $rawBatch->committed_at);
            $this->getJson(route('elabel.dynamic.batches.show', $batchId))
                ->assertOk()
                ->assertJsonPath('data.committed_at_wita', '2026-12-25 11:45:00');

            // Unduh laporan error CSV -> anti-formula prefix '
            $this->flushHeaders();
            $errCsv = $this->actingAs($ctx['officerA'])
                ->get(route('elabel.dynamic.batches.errors', $batchId))
                ->assertOk()
                ->streamedContent();
            $this->assertStringContainsString("'=CMD()", $errCsv);
            $this->assertStringContainsString("'=1+1", $errCsv);

            // Isolasi lintas unit -> 403
            $this->actingAs($ctx['officerB'])->withHeaders($ctx['headersB'])
                ->getJson(route('elabel.dynamic.batches.show', $batchId))
                ->assertForbidden();

            // Pencabutan penugasan aktor -> akses ditolak
            app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [], $ctx['superadmin']);
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->getJson(route('elabel.dynamic.batches.show', $batchId))
                ->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_import_html_pages_have_no_non_flash_alert_elements(): void
    {
        $ctx = $this->seedBatchContext();
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA']);

        $csv = implode("\n", [
            'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
            'SP2D-HTML,Dokumen HTML,2026,fisik,internal,BOX-BCH-01,,HTML,500,UP',
        ]);

        $batchId = (int) $this->postJson(route('elabel.dynamic.imports.preview'), [
            'archive_type_id' => $ctx['typeA']->id,
            'file' => UploadedFile::fake()->createWithContent('html.csv', $csv),
            'idempotency_key' => 'idem-html-01',
        ])->assertCreated()->json('data.id');

        $this->flushHeaders();
        foreach ([route('elabel.dynamic.imports.index'), route('elabel.dynamic.batches.show', $batchId)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/<[^>]*\bclass="[^"]*\balert\b[^"]*"[^>]*>/', $html);
        }
    }

    public function test_sensitive_import_rows_are_hidden_without_grant_and_revealed_after_grant(): void
    {
        $ctx = $this->seedBatchContext();
        $officerA = $ctx['officerA'];
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [$officerA->id, $officerA2->id], $ctx['superadmin']);

        $csv = implode("\n", [
            'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
            'INT-PUB,Dokumen Internal Publik,2026,fisik,internal,BOX-BCH-01,,Publik,100,UP',
            'RHS-PRIV,Dokumen Rahasia Valid,2026,fisik,rahasia,BOX-BCH-01,,Rahasia,200,LS',
            'RHS-ERR,Dokumen Rahasia Error,2026,elektronik,rahasia,BOX-BCH-01,,Rahasia Invalid,300,UP',
        ]);

        $batchId = (int) $this->actingAs($officerA)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.imports.preview'), [
                'archive_type_id' => $ctx['typeA']->id,
                'file' => UploadedFile::fake()->createWithContent('sensitive.csv', $csv),
                'idempotency_key' => 'idem-sens-01',
            ])->assertCreated()->json('data.id');

        // 1. Saat masih previewed: officerA2 (tanpa izin) tidak boleh melihat baris rahasia di JSON, HTML, maupun errors CSV/JSON
        $showJsonPreview = $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.batches.show', $batchId))
            ->assertOk();
        $showJsonPreview->assertJsonPath('data.rows.0.restricted', false)
            ->assertJsonPath('data.rows.1.restricted', true)
            ->assertJsonPath('data.rows.1.raw_payload', null)
            ->assertJsonPath('data.rows.2.restricted', true)
            ->assertJsonPath('data.rows.2.raw_payload', null)
            ->assertJsonPath('data.rows.2.errors', []);
        $this->assertStringNotContainsString('RHS-PRIV', $showJsonPreview->getContent());
        $this->assertStringNotContainsString('RHS-ERR', $showJsonPreview->getContent());

        $this->flushHeaders();
        $htmlPreview = $this->actingAs($officerA2)
            ->get(route('elabel.dynamic.batches.show', $batchId))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Dokumen dibatasi sesuai izin akses', $htmlPreview);
        $this->assertStringNotContainsString('Dokumen Rahasia Valid', $htmlPreview);
        $this->assertStringNotContainsString('Dokumen Rahasia Error', $htmlPreview);

        $errJson = $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.batches.errors', $batchId))
            ->assertOk();
        $this->assertCount(0, $errJson->json('data'));

        $this->flushHeaders();
        $errCsv = $this->actingAs($officerA2)
            ->get(route('elabel.dynamic.batches.errors', $batchId))
            ->assertOk()
            ->streamedContent();
        $this->assertStringNotContainsString('RHS-ERR', $errCsv);
        $this->assertStringNotContainsString('Dokumen Rahasia Error', $errCsv);

        // 2. Setelah commit oleh officerA: officerA2 tetap tidak melihat item rahasia sebelum ada grant
        $this->actingAs($officerA)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.imports.commit', $batchId), ['lock_version' => 1])
            ->assertOk();

        $committedSecretItem = ArchiveItem::where('unit_id', $ctx['unitA']->id)
            ->where('nomor_dokumen', 'RHS-PRIV')
            ->firstOrFail();

        $showJsonCommitted = $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.batches.show', $batchId))
            ->assertOk();
        $showJsonCommitted->assertJsonPath('data.rows.1.restricted', true)
            ->assertJsonPath('data.rows.1.register_no', null);
        $this->assertStringNotContainsString($committedSecretItem->register_no, $showJsonCommitted->getContent());

        // 3. Setelah diberi grant view_metadata -> baris rahasia committed langsung terlihat
        app(ArchiveGrantService::class)->syncUserGrants($committedSecretItem, $officerA2, ['view_metadata'], $ctx['superadmin']);

        $showAfterGrant = $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.batches.show', $batchId))
            ->assertOk();
        $showAfterGrant->assertJsonPath('data.rows.1.restricted', false)
            ->assertJsonPath('data.rows.1.register_no', $committedSecretItem->register_no)
            ->assertJsonPath('data.rows.2.restricted', true);
    }

    public function test_preview_rejects_file_exceeding_unit_storage_max_upload_bytes(): void
    {
        $ctx = $this->seedBatchContext();
        ArchiveStorageSetting::updateOrCreate(
            ['unit_id' => $ctx['unitA']->id],
            ['max_upload_bytes' => 100]
        );

        $csv = implode("\n", [
            'nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,nomor_box,kode_map,keterangan,meta_nilai_sp2d,meta_sifat',
            'SP2D-BIG,Dokumen Melebihi Batas Unit,2026,fisik,internal,BOX-BCH-01,,Keterangan panjang untuk melebihi 100 byte,1000,UP',
        ]);

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.imports.preview'), [
                'archive_type_id' => $ctx['typeA']->id,
                'file' => UploadedFile::fake()->createWithContent('too_big.csv', $csv),
                'idempotency_key' => 'idem-unit-limit-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_bulk_upload_is_non_overwrite_and_detects_conflicts_and_permissions(): void
    {
        $ctx = $this->seedBatchContext();
        $officerA = $ctx['officerA'];
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [$officerA->id, $officerA2->id], $ctx['superadmin']);

        $itemPublic = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-UPL-001',
            'nomor_dokumen' => 'UPL-001',
            'nama_dokumen' => 'Dokumen Upload Publik',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'created_by' => $officerA->id,
        ]);

        $itemSecret = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-UPL-SEC',
            'nomor_dokumen' => 'UPL-SEC',
            'nama_dokumen' => 'Dokumen Upload Rahasia',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'created_by' => $officerA->id,
        ]);

        // 1. Unggah pertama -> v1
        $pdfV1 = UploadedFile::fake()->createWithContent('REG-UPL-001.pdf', "%PDF-1.4\n%versi-1\n");
        $batch1Id = (int) $this->actingAs($officerA)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.uploads.store'), [
                'files' => [$pdfV1],
                'idempotency_key' => 'idem-upl-v1',
            ])->assertCreated()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_COMPLETED)
            ->assertJsonPath('data.processed_rows', 1)
            ->json('data.id');

        $attV1 = ArchiveAttachment::where('archive_item_id', $itemPublic->id)->where('version', 1)->firstOrFail();
        $this->assertTrue(Storage::disk($attV1->disk)->exists($attV1->file_path));

        // 2. Unggah kedua untuk register_no sama -> v2, v1 tetap utuh & checksum tidak berubah
        $pdfV2 = UploadedFile::fake()->createWithContent('REG-UPL-001.pdf', "%PDF-1.4\n%versi-2-baru\n");
        $this->actingAs($officerA)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.uploads.store'), [
                'files' => [$pdfV2],
                'idempotency_key' => 'idem-upl-v2',
            ])->assertCreated()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_COMPLETED)
            ->assertJsonPath('data.processed_rows', 1);

        $attV2 = ArchiveAttachment::where('archive_item_id', $itemPublic->id)->where('version', 2)->firstOrFail();
        $this->assertSame(2, ArchiveAttachment::where('archive_item_id', $itemPublic->id)->count());
        $this->assertNotSame($attV1->file_path, $attV2->file_path);
        $this->assertTrue(Storage::disk($attV1->disk)->exists($attV1->file_path));
        $this->assertSame($attV1->checksum, hash('sha256', Storage::disk($attV1->disk)->get($attV1->file_path)));

        // 3. Konflik 2 file sama + register tidak ada + dokumen rahasia tanpa grant edit
        $c1 = UploadedFile::fake()->createWithContent('REG-UPL-001.pdf', "%PDF-1.4\n%konflik-1\n");
        $c2 = UploadedFile::fake()->createWithContent('REG-UPL-001.pdf', "%PDF-1.4\n%konflik-2\n");
        $missing = UploadedFile::fake()->createWithContent('REG-TIDAK-ADA.pdf', "%PDF-1.4\n%missing\n");
        $secFile = UploadedFile::fake()->createWithContent('REG-UPL-SEC.pdf', "%PDF-1.4\n%rahasia\n");

        $conflictBatchId = (int) $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.uploads.store'), [
                'files' => [$c1, $c2, $missing, $secFile],
                'idempotency_key' => 'idem-upl-conflict',
            ])->assertCreated()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_FAILED)
            ->assertJsonPath('data.processed_rows', 0)
            ->assertJsonPath('data.invalid_rows', 4)
            ->json('data.id');

        // Versi itemPublic tetap 2 (tidak tertimpa konflik)
        $this->assertSame(2, ArchiveAttachment::where('archive_item_id', $itemPublic->id)->count());

        // Petugas lain (officerA) tidak boleh melihat payload baris rahasia milik officerA2 yang gagal
        $showOther = $this->actingAs($officerA)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.batches.show', $conflictBatchId))
            ->assertOk();
        $showOther->assertJsonPath('data.rows.3.restricted', true)
            ->assertJsonPath('data.rows.3.raw_payload', null);
    }

    public function test_private_export_sanitizes_formulas_enforces_privacy_revocation_flag_off_and_expiry(): void
    {
        $ctx = $this->seedBatchContext();
        $officerA = $ctx['officerA'];
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [$officerA->id, $officerA2->id], $ctx['superadmin']);

        ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-EXP-01',
            'nomor_dokumen' => '=SUM(A1)',
            'nama_dokumen' => 'Dokumen Formula Publik',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'created_by' => $officerA->id,
        ]);

        ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-EXP-SEC',
            'nomor_dokumen' => 'SEC-EXPORT-01',
            'nama_dokumen' => 'Rahasia Tidak Boleh Terekspor',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'created_by' => $officerA->id,
        ]);

        // 1. officerA2 meminta ekspor CSV (queue sync di testing menjalankan job)
        $exportId = (int) $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.exports.store'), [
                'format' => 'csv',
                'idempotency_key' => 'idem-exp-csv-01',
            ])->assertCreated()->json('data.id');

        // Pembuat dapat mengunduh (200), isi tersanitasi anti-formula & tanpa dokumen rahasia
        $this->flushHeaders();
        $csvRes = $this->actingAs($officerA2)
            ->get(route('elabel.dynamic.exports.download', $exportId))
            ->assertOk();
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString("'=SUM(A1)", $csvContent);
        $this->assertStringNotContainsString('Rahasia Tidak Boleh Terekspor', $csvContent);

        // Penugasan tetap aktif, hanya izin metadata satu dokumen yang dicabut.
        $secret = ArchiveItem::where('register_no', 'REG-EXP-SEC')->sole();
        $grants = app(ArchiveGrantService::class);
        $grants->syncUserGrants($secret, $officerA2, ['view_metadata'], $ctx['superadmin']);
        $sensitiveId = $this->withHeaders($ctx['headersA'])->postJson(route('elabel.dynamic.exports.store'), [
            'format' => 'csv',
            'idempotency_key' => 'export-before-revocation',
        ])->assertCreated()->json('data.id');
        $this->flushHeaders();
        $this->assertStringContainsString('SEC-EXPORT-01', $this->get(route('elabel.dynamic.exports.download', $sensitiveId))->assertOk()->streamedContent());
        $grants->syncUserGrants($secret, $officerA2, [], $ctx['superadmin']);
        $this->getJson(route('elabel.dynamic.exports.download', $sensitiveId))->assertForbidden();

        // XLSX export juga berhasil dibuat dan diunduh oleh pembuat
        $xlsxId = (int) $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.exports.store'), [
                'format' => 'xlsx',
                'idempotency_key' => 'idem-exp-xlsx-01',
            ])->assertCreated()->json('data.id');
        $this->flushHeaders();
        $this->actingAs($officerA2)
            ->get(route('elabel.dynamic.exports.download', $xlsxId))
            ->assertOk();

        // Uji filter type_id/archive_type_id pada ekspor & idempotensi executeExportBatch()
        $otherType = app(ArchiveTypeVersionService::class)->createType($ctx['unitA'], [
            'kode' => 'BCH-OTH-'.substr(uniqid(), -4),
            'nama' => 'Jenis Lain Uji Filter',
            'schema_fields' => [],
        ], $officerA);
        ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $otherType->id,
            'archive_type_version_id' => $otherType->latestVersion->id,
            'register_no' => 'REG-EXP-OTHER',
            'nomor_dokumen' => 'OTHER-TYPE-01',
            'nama_dokumen' => 'Dokumen Jenis Lain',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'created_by' => $officerA->id,
        ]);

        $filteredExportId = (int) $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.exports.store'), [
                'format' => 'csv',
                'archive_type_id' => $otherType->id,
                'idempotency_key' => 'idem-exp-filtered-01',
            ])->assertCreated()->json('data.id');
        $this->flushHeaders();
        $filteredCsv = $this->actingAs($officerA2)
            ->get(route('elabel.dynamic.exports.download', $filteredExportId))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Dokumen Jenis Lain', $filteredCsv);
        $this->assertStringNotContainsString('Dokumen Formula Publik', $filteredCsv);

        $completedBatchBeforeRetry = ArchiveBatch::findOrFail($filteredExportId);
        $retriedBatch = app(ArchiveExportService::class)->executeExportBatch($filteredExportId);
        $this->assertSame($completedBatchBeforeRetry->result_path, $retriedBatch->result_path);
        $this->assertSame($completedBatchBeforeRetry->lock_version, $retriedBatch->lock_version);

        // Petugas lain di unit yang sama (officerA) ditolak 403 saat mengunduh ekspor milik officerA2
        $this->actingAs($officerA)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.exports.download', $exportId))
            ->assertForbidden();

        // Uji kedaluwarsa -> 410 Gone (gunakan $xlsxId sebelum pencabutan penugasan)
        ArchiveBatch::whereKey($xlsxId)->update(['expires_at' => now()->utc()->subMinute()]);
        $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.exports.download', $xlsxId))
            ->assertStatus(410);

        // U09: Pencabutan penugasan setelah ekspor jadi -> download ditolak 403
        app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [$officerA->id], $ctx['superadmin']);
        $this->actingAs($officerA2)->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.exports.download', $exportId))
            ->assertForbidden();

        // U09: Pencabutan penugasan SEBELUM ProcessArchiveExportJob dijalankan -> job gagal tanpa menulis file
        $queuedRevoke = ArchiveBatch::create([
            'unit_id' => $ctx['unitA']->id,
            'actor_id' => $officerA2->id,
            'kind' => ArchiveBatch::KIND_EXPORT_CATALOG,
            'kode' => 'EXP-REVOKE-JOB',
            'idempotency_key' => 'idem-exp-revoke-job',
            'payload_meta' => ['format' => 'csv', 'filters' => []],
            'state' => ArchiveBatch::STATE_QUEUED,
            'lock_version' => 1,
        ]);
        app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [$officerA->id], $ctx['superadmin']);
        (new ProcessArchiveExportJob($queuedRevoke->id))->handle(app(ArchiveExportService::class));
        $queuedRevoke->refresh();
        $this->assertSame(ArchiveBatch::STATE_FAILED, $queuedRevoke->state);
        $this->assertNull($queuedRevoke->result_path);

        // U10: Sakelar batch OFF saat antrean aktif -> job gagal tanpa menulis file
        $queuedFlagOff = ArchiveBatch::create([
            'unit_id' => $ctx['unitA']->id,
            'actor_id' => $officerA->id,
            'kind' => ArchiveBatch::KIND_EXPORT_CATALOG,
            'kode' => 'EXP-FLAGOFF-JOB',
            'idempotency_key' => 'idem-exp-flagoff-job',
            'payload_meta' => ['format' => 'csv', 'filters' => []],
            'state' => ArchiveBatch::STATE_QUEUED,
            'lock_version' => 1,
        ]);
        config()->set('archives.features.batch', false);
        (new ProcessArchiveExportJob($queuedFlagOff->id))->handle(app(ArchiveExportService::class));
        $queuedFlagOff->refresh();
        $this->assertSame(ArchiveBatch::STATE_FAILED, $queuedFlagOff->state);
        $this->assertNull($queuedFlagOff->result_path);
    }

    public function test_uploads_html_page_and_navigation_render_without_non_flash_alerts(): void
    {
        $ctx = $this->seedBatchContext();
        $html = $this->actingAs($ctx['officerA'])
            ->get(route('elabel.dynamic.uploads.index'))
            ->assertOk()
            ->assertSee('Upload Massal')
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/<[^>]*\bclass="[^"]*\balert\b[^"]*"[^>]*>/', $html);
    }

    public function test_uploads_page_candidate_items_respect_visibility_scope(): void
    {
        $ctx = $this->seedBatchContext();
        $officerA = $ctx['officerA'];
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        app(ArchiveUnitService::class)->syncMembers($ctx['unitA'], [$officerA->id, $officerA2->id], $ctx['superadmin']);

        ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-CAND-INT',
            'nomor_dokumen' => 'CAND-INT-01',
            'nama_dokumen' => 'Kandidat Internal Publik',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'created_by' => $officerA->id,
        ]);

        $secretItem = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-CAND-SEC',
            'nomor_dokumen' => 'CAND-SEC-01',
            'nama_dokumen' => 'Kandidat Rahasia Tersembunyi',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'created_by' => $officerA->id,
        ]);

        $htmlBefore = $this->actingAs($officerA2)
            ->get(route('elabel.dynamic.uploads.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('REG-CAND-INT', $htmlBefore);
        $this->assertStringNotContainsString('REG-CAND-SEC', $htmlBefore);
        $this->assertStringNotContainsString('Kandidat Rahasia Tersembunyi', $htmlBefore);

        app(ArchiveGrantService::class)->syncUserGrants($secretItem, $officerA2, ['view_metadata'], $ctx['superadmin']);

        $htmlAfter = $this->actingAs($officerA2)
            ->get(route('elabel.dynamic.uploads.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('REG-CAND-SEC', $htmlAfter);
    }

    public function test_failed_upload_batch_show_hides_retry_button_and_shows_upload_link(): void
    {
        $ctx = $this->seedBatchContext();
        $missing = UploadedFile::fake()->createWithContent('REG-NOTFOUND.pdf', "%PDF-1.4\n%missing\n");

        $batchId = (int) $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.uploads.store'), [
                'files' => [$missing],
                'idempotency_key' => 'idem-upl-failed-ui',
            ])->assertCreated()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_FAILED)
            ->json('data.id');

        $this->flushHeaders();
        $html = $this->actingAs($ctx['officerA'])
            ->get(route('elabel.dynamic.batches.show', $batchId))
            ->assertOk()
            ->assertDontSee('klik <strong>Ulangi Baris Gagal</strong>', false)
            ->assertDontSee(route('elabel.dynamic.batches.retry', $batchId), false)
            ->assertDontSee('Jenis: - (v1)')
            ->assertSee('Kembali ke Upload Massal')
            ->assertSee(route('elabel.dynamic.uploads.index'), false)
            ->getContent();
        $this->assertStringNotContainsString(route('elabel.dynamic.batches.retry', $batchId), $html);
    }

    public function test_database_export_uses_dedicated_queue_and_finishes_with_the_worker(): void
    {
        $ctx = $this->seedBatchContext();
        config(['queue.default' => 'database']);
        $id = $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.exports.store'), [
                'format' => 'csv',
                'idempotency_key' => 'queued-catalog-01',
            ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('jobs', ['queue' => ProcessArchiveExportJob::QUEUE]);
        $this->artisan('queue:work', [
            'connection' => 'database',
            '--once' => true,
            '--queue' => ProcessArchiveExportJob::QUEUE,
            '--sleep' => 0,
        ])->assertSuccessful();

        $batch = ArchiveBatch::findOrFail($id);
        $this->assertSame(ArchiveBatch::STATE_COMPLETED, $batch->state);
        Storage::disk('local')->assertExists($batch->result_path);
        $this->assertDatabaseMissing('jobs', ['queue' => ProcessArchiveExportJob::QUEUE]);
    }

    public function test_p5a_export_detail_renders_polling_panel_when_queued_then_completed_and_expired_states(): void
    {
        $ctx = $this->seedBatchContext();
        config(['queue.default' => 'database']);

        $id = (int) $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.exports.store'), [
                'format' => 'csv',
                'idempotency_key' => 'p5a-export-poll-01',
            ])->assertCreated()->json('data.id');

        // Saat queued: halaman detail menampilkan panel polling & tombol Periksa kembali
        $this->flushHeaders();
        $this->actingAs($ctx['officerA'])
            ->get(route('elabel.dynamic.batches.show', $id))
            ->assertOk()
            ->assertSee('id="exportStatusPanel"', false)
            ->assertSee('id="btnCheckExportStatus"', false)
            ->assertSee('Periksa kembali');

        // Jalankan worker antrean arsip-exports sekali
        $this->artisan('queue:work', [
            'connection' => 'database',
            '--once' => true,
            '--queue' => ProcessArchiveExportJob::QUEUE,
            '--sleep' => 0,
        ])->assertSuccessful();

        // Status JSON kini completed tanpa membuat ekspor kedua
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.batches.show', $id))
            ->assertOk()
            ->assertJsonPath('data.state', ArchiveBatch::STATE_COMPLETED);

        $this->assertSame(1, ArchiveBatch::where('unit_id', $ctx['unitA']->id)->where('kind', ArchiveBatch::KIND_EXPORT_CATALOG)->count());

        // Halaman HTML kini menampilkan status selesai + tombol unduh, tanpa panel polling
        $this->flushHeaders();
        $this->actingAs($ctx['officerA'])
            ->get(route('elabel.dynamic.batches.show', $id))
            ->assertOk()
            ->assertDontSee('id="exportStatusPanel"', false)
            ->assertSee('Ekspor Selesai')
            ->assertSee(route('elabel.dynamic.exports.download', $id), false);

        // Jika kedaluwarsa, tombol unduh tidak muncul dan tampil pesan kedaluwarsa
        ArchiveBatch::whereKey($id)->update(['expires_at' => now()->utc()->subMinute()]);
        $this->actingAs($ctx['officerA'])
            ->get(route('elabel.dynamic.batches.show', $id))
            ->assertOk()
            ->assertSee('Hasil Ekspor Kedaluwarsa')
            ->assertDontSee(route('elabel.dynamic.exports.download', $id), false);
    }
}
