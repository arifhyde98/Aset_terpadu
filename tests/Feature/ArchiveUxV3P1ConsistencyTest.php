<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\ArchiveNavigation;
use App\Services\Elabel\Dynamic\ArchiveCatalogQuery;
use App\Services\Elabel\Dynamic\ArchiveSummaryQuery;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveUxV3P1ConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_p1_exited_item_counts_location_csv_json_and_second_exit_cycle(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD Uji P1', 'singkatan' => 'BPKAD-P1']);
        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P1',
            'nama' => 'Bidang Aset P1',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        config(['archives.features' => array_fill_keys(array_keys(config('archives.features')), true)]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id, $admin->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'ST-P1',
            'nama' => 'Surat Tugas',
            'schema_fields' => [],
        ], $petugasA);

        $box1 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-P1-1', 'kapasitas_maksimal' => 5, 'active' => true]);
        $box2 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-P1-2', 'kapasitas_maksimal' => 5, 'active' => true]);

        $itemId = (int) $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.register.store'), [
                'archive_type_id' => $type->id,
                'medium' => 'fisik',
                'archive_box_id' => $box1->id,
                'nomor_dokumen' => 'P1-001',
                'nama_dokumen' => 'Dokumen Uji Keluar P1',
            ])->assertCreated()->json('data.id');
        $item = ArchiveItem::findOrFail($itemId);

        // Keluarkan dokumen siklus 1
        $exit1Id = (int) $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.items.exit', $item), [
                'reason' => 'Diserahkan ke Inspektorat',
            ])->assertCreated()->json('data.id');
        $exit1 = ArchiveExit::findOrFail($exit1Id);

        $summary = fn (): array => app(ArchiveSummaryQuery::class)->forUnit($unitA, $petugasA);
        $count = fn (string $name, array $args = []): int => (int) $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->getJson(route('elabel.dynamic.'.$name, $args))
            ->assertOk()
            ->json('total');

        $params = ['digital' => 'missing', 'type_id' => $type->id];
        $snapshot = fn (): array => [
            $count('catalog.index'),
            $count('catalog.index', $params),
            $summary()['digital_missing_count'],
            $summary()['exited_documents_count'],
            $count('exits.index'),
            $count('exits.index', ['state' => 'open']),
        ];

        // Target P1 setelah keluar: [1, 0, 0, 1, 1, 1]
        $this->assertSame([1, 0, 0, 1, 1, 1], $snapshot());

        // CSV penuh memuat dokumen keluar, sedangkan CSV digital=missing mengecualikannya
        $fullCsv = $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dynamic.catalog.export'))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Dokumen Uji Keluar P1', $fullCsv);

        $missingCsv = $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dynamic.catalog.export', ['digital' => 'missing']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringNotContainsString('Dokumen Uji Keluar P1', $missingCsv);

        // Tampilan desktop dan mobile pada Seluruh Arsip menampilkan status Keluar & lokasi "Keluar dari penyimpanan", bukan "Digital"
        $catalogHtml = $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->getContent();

        $dom = new \DOMDocument;
        @$dom->loadHTML($catalogHtml);
        $xpath = new \DOMXPath($dom);
        foreach (['id="catalog-item-'.$item->id.'"', 'data-catalog-row="'.$item->id.'"'] as $rowAttr) {
            $this->assertSame(0, $xpath->query('//*[@'.$rowAttr.']//*[normalize-space(.)="Digital"]')->length, "Row {$rowAttr} must not show Digital");
            $this->assertGreaterThanOrEqual(1, $xpath->query('//*[@'.$rowAttr.']//*[contains(normalize-space(.), "Keluar dari penyimpanan")]')->length, "Row {$rowAttr} must show Keluar dari penyimpanan");
            $this->assertGreaterThanOrEqual(1, $xpath->query('//*[@'.$rowAttr.']//*[normalize-space(.)="Keluar"]')->length, "Row {$rowAttr} must show Keluar badge");
        }

        // Dashboard kartu Dokumen Keluar mengarah ke exits.index?state=open
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dashboard'))
            ->assertOk()
            ->assertSee(route('elabel.dynamic.exits.index', ['state' => 'open']), false);

        // Halaman exits menyediakan tab "Arsip Keluar" serta filter cepat "Masih keluar" dan "Semua riwayat" di kedua keadaan
        foreach ([['state' => 'open'], []] as $q) {
            $this->actingAs($petugasA)
                ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
                ->get(route('elabel.dynamic.exits.index', $q))
                ->assertOk()
                ->assertSee('Arsip Keluar')
                ->assertSee('Masih keluar')
                ->assertSee('Semua riwayat');
        }

        // Pulihkan dokumen ke box2 -> [1, 1, 1, 0, 1, 0]
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.exits.restore', $exit1), ['archive_box_id' => $box2->id])
            ->assertOk();

        $this->assertSame([1, 1, 1, 0, 1, 0], $snapshot());

        // Detail dokumen aktif menampilkan pintasan #form-exit-arsip
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->assertSee('href="#form-exit-arsip"', false)
            ->assertSee('id="form-exit-arsip"', false);

        // Siklus keluar kedua -> [1, 0, 0, 1, 2, 1]
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.items.exit', $item), [
                'reason' => 'Diserahkan kembali untuk audit lanjutan',
            ])->assertCreated();

        $this->assertSame([1, 0, 0, 1, 2, 1], $snapshot());

        // Detail dokumen keluar menyembunyikan pintasan pengeluaran dan menampilkan lokasi "Keluar dari penyimpanan"
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->assertDontSee('href="#form-exit-arsip"', false)
            ->assertSee('Keluar dari penyimpanan');
    }

    public function test_p1_no_dual_active_menu_on_missing_digital_with_type_filter(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Menu P1', 'singkatan' => 'BPKAD-MP1']);
        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-MP1',
            'nama' => 'Bidang Aset MP1',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        config(['archives.features' => array_fill_keys(array_keys(config('archives.features')), true)]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$admin->id, $petugasA->id], $superadmin);

        $type = ArchiveType::create(['unit_id' => $unitA->id, 'kode' => 'ST-MP1', 'nama' => 'Surat Tugas', 'is_active' => true]);
        app(ArchiveTypeQuery::class)->invalidateCache();

        foreach ([$superadmin, $admin, $petugasA] as $user) {
            $this->actingAs($user)
                ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
                ->get(route('elabel.dynamic.catalog.index', ['digital' => 'missing', 'type_id' => $type->id]))
                ->assertOk();

            $groups = app(ArchiveNavigation::class)->groups(request(), [], $unitA->id);
            $links = array_merge(...array_values(array_column($groups, 'links')));
            $activeLinks = array_values(array_filter($links, static fn (array $l): bool => (bool) $l['active']));

            $this->assertCount(1, $activeLinks, "User {$user->role->value} must have exactly 1 active link");
        }
    }

    public function test_p1_location_labels_inactive_missing_digital_and_corrupted_file_distinction(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Loc P1', 'singkatan' => 'BPKAD-LP1']);
        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-LP1',
            'nama' => 'Bidang Aset LP1',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-LP2',
            'nama' => 'Bidang Lain LP2',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'LP-A',
            'nama' => 'Jenis Lokasi',
            'schema_fields' => [],
        ], $petugasA);
        $boxA = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $typeA->id, 'nomor_box' => 'BOX-LP-1', 'kapasitas_maksimal' => 5, 'active' => true]);

        // 1. Elektronik
        $elecId = (int) $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->post(route('elabel.dynamic.register.store'), [
                'archive_type_id' => $typeA->id,
                'medium' => 'elektronik',
                'nomor_dokumen' => 'EL-001',
                'nama_dokumen' => 'Dokumen Elektronik',
                'file' => UploadedFile::fake()->createWithContent('elec.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n"),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $elecItem = ArchiveItem::findOrFail($elecId);

        // 2. Fisik tanpa box (data transisi/legacy) + lifecycle inaktif
        $fisikNoBox = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'register_no' => 'REG-NOBOX-1',
            'nomor_dokumen' => 'NB-001',
            'nama_dokumen' => 'Fisik Inaktif Tanpa Box',
            'medium' => 'fisik',
            'lifecycle' => 'inaktif',
            'access_level' => 'internal',
        ]);

        // 3. Fisik dengan box + berkas rusak (primaryVersion pointing to missing file)
        $fisikBroken = ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'archive_box_id' => $boxA->id,
            'register_no' => 'REG-BROKEN-1',
            'nomor_dokumen' => 'BRK-001',
            'nama_dokumen' => 'Fisik Berkas Rusak',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
            'file_scan_pdf' => 'dynamic/missing-file.pdf',
        ]);
        ArchiveAttachment::create([
            'archive_item_id' => $fisikBroken->id,
            'kind' => 'primary',
            'logical_key' => 'main',
            'version' => 1,
            'file_title' => 'missing.pdf',
            'file_path' => 'dynamic/missing-file.pdf',
            'disk' => 'local',
            'file_type' => 'pdf',
            'mime' => 'application/pdf',
            'file_size' => 100,
            'verified_at' => now(),
        ]);

        // 4. Dokumen sensitif tanpa grant di unitA dan dokumen di unitB tidak boleh muncul
        ArchiveItem::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'register_no' => 'REG-SENS-1',
            'nomor_dokumen' => 'SENS-001',
            'nama_dokumen' => 'Dokumen Rahasia Tanpa Grant',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'rahasia',
        ]);
        $typeB = ArchiveType::create(['unit_id' => $unitB->id, 'kode' => 'LP-B', 'nama' => 'Jenis B', 'is_active' => true]);
        ArchiveItem::create([
            'unit_id' => $unitB->id,
            'archive_type_id' => $typeB->id,
            'register_no' => 'REG-UNITB-1',
            'nomor_dokumen' => 'UB-001',
            'nama_dokumen' => 'Dokumen Unit B',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        $query = app(ArchiveCatalogQuery::class);
        $this->assertSame('Elektronik', $query->locationLabel($elecItem->fresh('box')));
        $this->assertSame('Lokasi belum tercatat', $query->locationLabel($fisikNoBox->fresh('box')));
        $this->assertSame('BOX-LP-1', $query->locationLabel($fisikBroken->fresh('box')));
        $this->assertSame('berkas_rusak', $query->digitalCondition($fisikBroken->fresh('primaryVersions')));
        $this->assertSame('belum_dipindai', $query->digitalCondition($fisikNoBox->fresh('primaryVersions')));

        // Inaktif tanpa scan tetap masuk Belum Digitalisasi; sensitif tanpa grant & unit B tidak muncul
        $missing = $query->filtered($petugasA, $unitA, ['digital' => 'missing'])->pluck('id')->all();
        $this->assertSame([$fisikNoBox->id], $missing);

        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('Elektronik')
            ->assertSee('Lokasi belum tercatat')
            ->assertSee('BOX-LP-1')
            ->assertSee('Berkas Rusak')
            ->assertSee('Inaktif')
            ->assertDontSee('Dokumen Rahasia Tanpa Grant')
            ->assertDontSee('Dokumen Unit B');
    }
}
