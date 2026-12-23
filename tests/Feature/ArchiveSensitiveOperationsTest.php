<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveSummaryQuery;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveSensitiveOperationsTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\nSENSITIVE OPS\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_sensitive_document_visibility_and_per_ability_authorization_across_same_unit_officers(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasFull = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasNone = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasViewOnly = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD Sensitif', 'singkatan' => 'BSN']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-SENS',
            'nama' => 'Unit Sensitif',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);

        app(ArchiveUnitService::class)->syncMembers($unit, [
            $petugasFull->id,
            $petugasNone->id,
            $petugasViewOnly->id,
        ], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'SENS-01',
            'nama' => 'Dokumen Rahasia',
            'schema_fields' => [],
        ], $petugasFull);

        $box1 = ArchiveBox::create(['unit_id' => $unit->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-S1', 'kapasitas_maksimal' => 10, 'active' => true]);
        $box2 = ArchiveBox::create(['unit_id' => $unit->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-S2', 'kapasitas_maksimal' => 10, 'active' => true]);

        $headers = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unit->id];

        // Daftarkan 1 dokumen rahasia (keduanya: fisik + PDF)
        $item = ArchiveItem::findOrFail((int) $this->actingAs($petugasFull)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'keduanya',
            'archive_box_id' => $box1->id,
            'access_level' => 'rahasia',
            'nomor_dokumen' => 'RHS-OPS-01',
            'nama_dokumen' => 'Dokumen Rahasia Operasional',
            'file' => UploadedFile::fake()->createWithContent('rhs.pdf', self::PDF),
        ], $headers)->assertCreated()->json('data.id'));

        $version = ArchiveAttachment::where('archive_item_id', $item->id)->firstOrFail();

        // Beri grant: petugasFull = semua ability; petugasViewOnly = HANYA view_metadata; petugasNone = tidak ada grant
        $grants = app(ArchiveGrantService::class);
        $grants->syncUserGrants($item, $petugasFull, ['view_metadata', 'download', 'edit', 'loan'], $superadmin);
        $grants->syncUserGrants($item, $petugasViewOnly, ['view_metadata'], $superadmin);

        // petugasFull memindahkan dokumen ke box2, mengajukan pinjam fisik (approved) dan scan digital (pending)
        $this->actingAs($petugasFull)->withHeaders($headers)->postJson(route('elabel.dynamic.movements.store'), [
            'archive_item_id' => $item->id,
            'to_box_id' => $box2->id,
            'reason' => 'Penataan rahasia',
        ])->assertCreated();

        $physicalLoan = ArchiveLoan::findOrFail((int) $this->actingAs($petugasFull)->withHeaders($headers)->postJson(route('elabel.dynamic.services.store'), [
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'pinjam_fisik',
            'keperluan' => 'Audit fisik rahasia',
        ])->assertCreated()->json('data.id'));

        $scanLoan = ArchiveLoan::findOrFail((int) $this->actingAs($petugasFull)->withHeaders($headers)->postJson(route('elabel.dynamic.services.store'), [
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'scan_digital',
            'keperluan' => 'Permintaan scan rahasia',
        ])->assertCreated()->json('data.id'));

        // Pemegang view_metadata SAJA ditolak 403 pada SEMUA tindakan operasional (download, edit, move, loan, approve, reject, return)
        $this->actingAs($petugasViewOnly)->get(route('elabel.dynamic.items.versions.download', [$item, $version]))->assertForbidden();
        $this->actingAs($petugasViewOnly)->withHeaders($headers)->patchJson(route('elabel.dynamic.catalog.update', $item), [
            'lock_version' => 1,
            'nama_dokumen' => 'Coba Edit',
        ])->assertForbidden();
        $this->actingAs($petugasViewOnly)->withHeaders($headers)->postJson(route('elabel.dynamic.movements.store'), [
            'archive_item_id' => $item->id,
            'to_box_id' => $box1->id,
            'reason' => 'Coba pindah',
        ])->assertForbidden();
        $this->actingAs($petugasViewOnly)->withHeaders($headers)->postJson(route('elabel.dynamic.services.store'), [
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'pinjam_fisik',
            'keperluan' => 'Coba pinjam',
        ])->assertForbidden();
        $this->actingAs($petugasViewOnly)->withHeaders($headers)->postJson(route('elabel.dynamic.services.approve', $physicalLoan))->assertForbidden();
        $this->actingAs($petugasViewOnly)->withHeaders($headers)->postJson(route('elabel.dynamic.services.reject', $physicalLoan))->assertForbidden();
        $this->actingAs($petugasViewOnly)->withHeaders($headers)->postJson(route('elabel.dynamic.items.exit', $item), ['reason' => 'Coba keluar'])->assertForbidden();

        // petugasFull menyetujui pinjam fisik -> ringkasan memisahkan pinjam fisik (1) dan scan pending (1)
        $this->actingAs($petugasFull)->withHeaders($headers)->postJson(route('elabel.dynamic.services.approve', $physicalLoan))->assertOk();

        // petugasViewOnly juga ditolak 403 saat mencoba mengembalikan pinjaman
        $this->actingAs($petugasViewOnly)->withHeaders($headers)->postJson(route('elabel.dynamic.services.returned', $physicalLoan), [
            'return_condition' => 'baik',
        ])->assertForbidden();

        // Bandingkan ringkasan & daftar antara petugasFull vs petugasNone
        $summaryFull = app(ArchiveSummaryQuery::class)->forUnit($unit, $petugasFull);
        $summaryNone = app(ArchiveSummaryQuery::class)->forUnit($unit, $petugasNone);

        $this->assertSame(1, $summaryFull['documents_count']);
        $this->assertSame(1, $summaryFull['active_physical_loans_count']);
        $this->assertSame(1, $summaryFull['pending_scan_requests_count']);

        $this->assertSame(0, $summaryNone['documents_count']);
        $this->assertSame(0, $summaryNone['active_physical_loans_count']);
        $this->assertSame(0, $summaryNone['pending_scan_requests_count']);

        $this->actingAs($petugasFull)->getJson(route('elabel.dynamic.movements.index'))->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($petugasNone)->getJson(route('elabel.dynamic.movements.index'))->assertOk()->assertJsonPath('total', 0);

        $this->actingAs($petugasFull)->getJson(route('elabel.dynamic.services.index'))->assertOk()->assertJsonPath('total', 2);
        $this->actingAs($petugasNone)->getJson(route('elabel.dynamic.services.index'))->assertOk()->assertJsonPath('total', 0);

        $this->actingAs($petugasFull)->getJson(route('elabel.dynamic.returns.index'))->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($petugasNone)->getJson(route('elabel.dynamic.returns.index'))->assertOk()->assertJsonPath('total', 0);

        // Kembalikan pinjaman, keluarkan dokumen, lalu pastikan petugasViewOnly ditolak saat restore & petugasNone tidak melihat exits/activity
        $this->actingAs($petugasFull)->withHeaders($headers)->postJson(route('elabel.dynamic.services.returned', $physicalLoan), ['return_condition' => 'baik'])->assertOk();
        $exit = ArchiveExit::findOrFail((int) $this->actingAs($petugasFull)->withHeaders($headers)->postJson(route('elabel.dynamic.items.exit', $item), [
            'reason' => 'Serah rahasia',
        ])->assertCreated()->json('data.id'));

        $this->actingAs($petugasViewOnly)->withHeaders($headers)->postJson(route('elabel.dynamic.exits.restore', $exit), [
            'archive_box_id' => $box2->id,
        ])->assertForbidden();

        $this->actingAs($petugasFull)->getJson(route('elabel.dynamic.exits.index'))->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($petugasNone)->getJson(route('elabel.dynamic.exits.index'))->assertOk()->assertJsonPath('total', 0);

        // Riwayat aktivitas tidak boleh membocorkan event dokumen sensitif ke petugasNone
        $this->actingAs($petugasFull)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'item_moved']))->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($petugasNone)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'item_moved']))->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($petugasNone)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'item_exited']))->assertOk()->assertJsonPath('total', 0);
    }

    public function test_sensitive_registration_returns_safe_confirmation_and_superadmin_first_grant_workflow_works_without_leaking_metadata(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD First Grant', 'singkatan' => 'BFG']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-FG',
            'nama' => 'Unit First Grant',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'FG-RHS',
            'nama' => 'Nota Sangat Rahasia',
            'schema_fields' => [
                ['name' => 'sandi_rahasia', 'label' => 'Sandi Rahasia', 'type' => 'text', 'required' => true],
            ],
        ], $petugas);

        // 1. Registrasi dokumen rahasia via Web -> redirect ke katalog (200 OK, BUKAN 403!)
        $this->actingAs($petugas)
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $unit->id,
                'archive_type_id' => $type->id,
                'medium' => 'elektronik',
                'access_level' => 'rahasia',
                'nomor_dokumen' => 'FG-001',
                'nama_dokumen' => 'Judul Rahasia Tidak Boleh Bocor',
                'metadata' => ['sandi_rahasia' => 'KODE-X99'],
                'file' => UploadedFile::fake()->createWithContent('fg1.pdf', self::PDF),
            ])
            ->assertRedirect(route('elabel.dynamic.catalog.index'))
            ->assertSessionHas('success');

        $webItem = ArchiveItem::where('unit_id', $unit->id)->where('nomor_dokumen', 'FG-001')->firstOrFail();

        // Detail tetap menolak tanpa grant (tidak ada akses implisit)
        $this->actingAs($petugas)->get(route('elabel.dynamic.catalog.show', $webItem))->assertForbidden();

        // 2. Registrasi dokumen sangat_rahasia via JSON -> 201 dengan payload minimal (tanpa metadata/file_scan_pdf)
        $jsonRes = $this->actingAs($petugas)->post(route('elabel.dynamic.register.store'), [
            '_archive_unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'access_level' => 'sangat_rahasia',
            'nomor_dokumen' => 'FG-002',
            'nama_dokumen' => 'Judul Sangat Rahasia',
            'metadata' => ['sandi_rahasia' => 'KODE-SUPER-SECRET'],
            'file' => UploadedFile::fake()->createWithContent('fg2.pdf', self::PDF),
        ], ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unit->id])
            ->assertCreated()
            ->assertJsonPath('data.requires_grant', true)
            ->assertJsonPath('data.access_level', 'sangat_rahasia')
            ->assertJsonMissingPath('data.metadata')
            ->assertJsonMissingPath('data.file_scan_pdf');

        $this->assertStringNotContainsString('KODE-SUPER-SECRET', $jsonRes->getContent());

        // 3. Non-Superadmin ditolak 403 pada layar pemberian izin pertama
        $this->actingAs($petugas)->get(route('elabel.dynamic.sensitive-grants.index'))->assertForbidden();

        // 4. Superadmin membuka layar izin pertama: melihat register_no TANPA bocoran judul/metadata rahasia
        $this->actingAs($superadmin)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unit->id])
            ->assertOk();

        $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->assertSee($webItem->register_no)
            ->assertDontSee('Judul Rahasia Tidak Boleh Bocor')
            ->assertDontSee('KODE-X99');

        // 5. Superadmin memberikan izin pertama (view_metadata saja) kepada petugas lewat form web
        $this->actingAs($superadmin)
            ->put(route('elabel.dynamic.items.grants.sync', $webItem), [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugas->id,
                'abilities' => ['view_metadata'],
            ])
            ->assertRedirect(route('elabel.dynamic.sensitive-grants.index'))
            ->assertSessionHas('success');

        // Petugas kini dapat melihat detail metadata, namun tetap ditolak 403 untuk download/edit/loan
        $this->actingAs($petugas)->get(route('elabel.dynamic.catalog.show', $webItem))->assertOk();
        $version = ArchiveAttachment::where('archive_item_id', $webItem->id)->firstOrFail();
        $this->actingAs($petugas)->get(route('elabel.dynamic.items.versions.download', [$webItem, $version]))->assertForbidden();
    }

    public function test_explicit_revoke_all_from_web_revokes_only_target_user_while_missing_abilities_on_normal_save_is_rejected(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasTarget = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'name' => 'Petugas Target']);
        $petugasLain = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'name' => 'Petugas Lain']);

        $opd = Opd::create(['nama' => 'BPKAD Revoke', 'singkatan' => 'BRV']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-RVK',
            'nama' => 'Unit Revoke',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugasTarget->id, $petugasLain->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'RVK-01',
            'nama' => 'Rahasia Revoke',
            'schema_fields' => [],
        ], $petugasTarget);

        $headers = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unit->id];
        $item = ArchiveItem::findOrFail((int) $this->actingAs($petugasTarget)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'access_level' => 'rahasia',
            'nomor_dokumen' => 'RVK-001',
            'nama_dokumen' => 'Dokumen Uji Cabut Izin',
            'file' => UploadedFile::fake()->createWithContent('rvk.pdf', self::PDF),
        ], $headers)->assertCreated()->json('data.id'));

        $version = ArchiveAttachment::where('archive_item_id', $item->id)->firstOrFail();

        // Beri view_metadata + download ke kedua petugas + superadmin agar bisa membuka catalog/show
        $grantService = app(ArchiveGrantService::class);
        $grantService->syncUserGrants($item, $superadmin, ['view_metadata'], $superadmin);
        $grantService->syncUserGrants($item, $petugasTarget, ['view_metadata', 'download'], $superadmin);
        $grantService->syncUserGrants($item, $petugasLain, ['view_metadata', 'download'], $superadmin);

        $this->actingAs($superadmin)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unit->id])->assertOk();

        // Kedua panel memuat tombol eksplisit Cabut Semua Izin beserta konfirmasi nama & nomor register
        $this->actingAs($superadmin)->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->assertSee('name="revoke_all" value="1"', false)
            ->assertSee('Cabut Semua Izin')
            ->assertSee('data-register-no="'.$item->register_no.'"', false);

        $this->actingAs($superadmin)->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->assertSee('name="revoke_all" value="1"', false)
            ->assertSee('Cabut Semua Izin')
            ->assertSee('data-register-no="'.$item->register_no.'"', false);

        // 1. Simpan biasa TANPA abilities dan TANPA revoke_all WAJIB ditolak validasi (tidak mencabut diam-diam)
        $this->actingAs($superadmin)->put(route('elabel.dynamic.items.grants.sync', $item), [
            '_archive_unit_id' => $unit->id,
            'user_id' => $petugasTarget->id,
        ])->assertSessionHasErrors('abilities');

        $this->actingAs($petugasTarget)->get(route('elabel.dynamic.catalog.show', $item))->assertOk();

        // 2. Non-Superadmin yang mencoba revoke_all WAJIB ditolak 403
        $this->actingAs($petugasLain)->put(route('elabel.dynamic.items.grants.sync', $item), [
            '_archive_unit_id' => $unit->id,
            'user_id' => $petugasTarget->id,
            'revoke_all' => '1',
        ])->assertForbidden();

        // 3. Aksi cabut eksplisit oleh Superadmin mencabut SEMUA izin petugasTarget tanpa mengganggu petugasLain
        $this->actingAs($superadmin)->put(route('elabel.dynamic.items.grants.sync', $item), [
            '_archive_unit_id' => $unit->id,
            'user_id' => $petugasTarget->id,
            'revoke_all' => '1',
        ])->assertRedirect(route('elabel.dynamic.catalog.show', $item))
            ->assertSessionHas('success');

        $this->actingAs($petugasTarget)->get(route('elabel.dynamic.catalog.show', $item))->assertForbidden();
        $this->actingAs($petugasTarget)->get(route('elabel.dynamic.items.versions.download', [$item, $version]))->assertForbidden();

        // Izin petugasLain tetap utuh
        $this->actingAs($petugasLain)->get(route('elabel.dynamic.catalog.show', $item))->assertOk();
        $this->actingAs($petugasLain)->get(route('elabel.dynamic.items.versions.download', [$item, $version]))->assertOk();

        // 4. Jalur JSON dengan abilities: [] eksplisit tetap didukung untuk mencabut izin petugasLain
        $this->actingAs($superadmin)->withHeaders($headers)->putJson(route('elabel.dynamic.items.grants.sync', $item), [
            'user_id' => $petugasLain->id,
            'abilities' => [],
        ])->assertOk();

        $this->actingAs($petugasLain)->get(route('elabel.dynamic.catalog.show', $item))->assertForbidden();
    }
}
