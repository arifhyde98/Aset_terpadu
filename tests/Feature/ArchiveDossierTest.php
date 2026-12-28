<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveDossierEntry;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveDossierTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\nDOSSIER TEST PDF\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.dossier', true);
        Storage::fake('local');
    }

    /**
     * @return array{
     *     superadmin: User,
     *     officerA: User,
     *     officerA2: User,
     *     officerB: User,
     *     unassigned: User,
     *     unitA: ArchiveUnit,
     *     unitB: ArchiveUnit,
     *     typeA: \App\Models\Elabel\Dynamic\ArchiveType,
     *     typeB: \App\Models\Elabel\Dynamic\ArchiveType,
     *     headersA: array<string, string>,
     *     headersB: array<string, string>
     * }
     */
    private function seedTwoUnits(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $unassigned = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD Uji Dossier', 'singkatan' => 'BUD']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-DOS-A',
            'nama' => 'Bidang Dossier A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-DOS-B',
            'nama' => 'Bidang Dossier B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$officerA->id, $officerA2->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($unitA, [
            'kode' => 'DOS-A-'.substr(uniqid(), -4),
            'nama' => 'Surat Kegiatan A',
            'schema_fields' => [],
        ], $officerA);
        $typeB = $typeService->createType($unitB, [
            'kode' => 'DOS-B-'.substr(uniqid(), -4),
            'nama' => 'Surat Kegiatan B',
            'schema_fields' => [],
        ], $officerB);

        return [
            'superadmin' => $superadmin,
            'officerA' => $officerA,
            'officerA2' => $officerA2,
            'officerB' => $officerB,
            'unassigned' => $unassigned,
            'unitA' => $unitA,
            'unitB' => $unitB,
            'typeA' => $typeA,
            'typeB' => $typeB,
            'headersA' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id],
            'headersB' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitB->id],
        ];
    }

    private function registerElectronicItem(User $actor, ArchiveUnit $unit, int $typeId, string $nomor, string $nama, string $accessLevel = 'internal'): ArchiveItem
    {
        $headers = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unit->id];

        $response = $this->actingAs($actor)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeId,
            'medium' => 'elektronik',
            'access_level' => $accessLevel,
            'nomor_dokumen' => $nomor,
            'nama_dokumen' => $nama,
            'tahun_dokumen' => 2026,
            'file' => UploadedFile::fake()->createWithContent(strtolower($nomor).'.pdf', self::PDF),
        ], $headers)->assertCreated();

        return ArchiveItem::findOrFail((int) $response->json('data.id'));
    }

    public function test_create_edit_requirements_completeness_link_unlink_multi_dossier_and_duplicate_prevention(): void
    {
        $ctx = $this->seedTwoUnits();
        $officer = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $item1 = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'ND-001', 'SK Panitia Kegiatan');
        $item2 = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'ND-002', 'Laporan Akhir Kegiatan');
        $item3 = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'ND-003', 'Dokumentasi Foto');

        // 1. Buat Berkas Kegiatan
        $createResp = $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Pengadaan Peralatan Kantor',
            'tahun' => 2026,
            'status' => 'draf',
            'responsible_user_id' => $officer->id,
            'keterangan' => 'Kegiatan pengadaan triwulan I',
        ])->assertCreated();

        $dossier = ArchiveDossier::findOrFail((int) $createResp->json('data.id'));
        $this->assertSame($unitA->id, $dossier->unit_id);
        $this->assertStringStartsWith('BK-2026-', $dossier->kode);
        $this->assertSame('draf', $dossier->status);

        // 2. Kondisi tanpa persyaratan wajib -> Belum Dinilai (walau ada opsional)
        $optEntryResp = $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Dokumentasi Pendukung',
            'required' => false,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated();
        $optEntry = ArchiveDossierEntry::findOrFail((int) $optEntryResp->json('data.id'));

        $this->actingAs($officer)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'belum_dinilai')
            ->assertJsonPath('data.progress.label', 'Belum Dinilai')
            ->assertJsonPath('data.progress.percent', null)
            ->assertJsonPath('data.progress.optional_total', 1);

        // 3. Edit Berkas Kegiatan (draf -> aktif)
        $this->actingAs($officer)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.update', $dossier), [
            'nama' => 'Pengadaan Peralatan Kantor 2026',
            'tahun' => 2026,
            'status' => 'aktif',
            'responsible_user_id' => $ctx['officerA2']->id,
            'keterangan' => 'Diperbarui menjadi aktif',
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk()
            ->assertJsonPath('data.status', 'aktif')
            ->assertJsonPath('data.nama', 'Pengadaan Peralatan Kantor 2026');

        // 4. Tambah 2 persyaratan wajib -> 0% Belum Lengkap
        $req1 = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'SK Panitia',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $req2 = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Laporan Akhir',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $this->actingAs($officer)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'belum_lengkap')
            ->assertJsonPath('data.progress.percent', 0)
            ->assertJsonPath('data.progress.required_total', 2)
            ->assertJsonPath('data.progress.required_fulfilled', 0);

        // 5. Pencarian dokumen terdaftar & penautan item1 -> 50% Belum Lengkap
        $this->actingAs($officer)->getJson(route('elabel.dynamic.dossiers.search-items', [$dossier, 'q' => 'ND-001']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $item1->id);

        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $req1]), [
            'archive_item_id' => $item1->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->actingAs($officer)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'belum_lengkap')
            ->assertJsonPath('data.progress.percent', 50)
            ->assertJsonPath('data.progress.required_fulfilled', 1);

        // 6. Pencegahan duplikasi: item1 tidak boleh ditautkan lagi pada req2 dalam berkas yang sama
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $req2]), [
            'archive_item_id' => $item1->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertStatus(409);

        // 7. Tautkan item2 ke req2 -> 100% Lengkap walau persyaratan opsional belum ditautkan
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $req2]), [
            'archive_item_id' => $item2->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->actingAs($officer)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'lengkap')
            ->assertJsonPath('data.progress.percent', 100)
            ->assertJsonPath('data.progress.optional_fulfilled', 0);

        // 8. Satu dokumen (item1) dapat dirujuk oleh beberapa berkas kegiatan
        $dossier2 = ArchiveDossier::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Audit Internal 2026',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $reqD2 = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier2), [
            'expected_label' => 'SK Referensi',
            'required' => true,
            'archive_item_id' => $item1->id,
            'lock_version' => $dossier2->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));
        $this->assertSame($item1->id, $reqD2->archive_item_id);

        // 9. Lepas tautan via DELETE/unlink tanpa menghapus persyaratan maupun dokumen & berkas sumber
        $attachmentBefore = ArchiveAttachment::where('archive_item_id', $item2->id)->firstOrFail();
        $this->actingAs($officer)->withHeaders($headers)
            ->deleteJson(route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $req2]), [
                'lock_version' => $dossier->fresh()->lock_version,
            ])
            ->assertOk();

        $this->assertDatabaseHas('archive_dossier_entries', [
            'id' => $req2->id,
            'expected_label' => 'Laporan Akhir',
            'archive_item_id' => null,
        ]);
        $this->assertDatabaseHas('archive_items', ['id' => $item2->id]);
        $this->assertDatabaseHas('archive_attachments', ['id' => $attachmentBefore->id]);
        $this->assertTrue(Storage::disk('local')->exists($attachmentBefore->file_path));

        // Lepas ulang pada slot kosong ditolak 409
        $this->actingAs($officer)->withHeaders($headers)
            ->postJson(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $req2]), [
                'lock_version' => $dossier->fresh()->lock_version,
            ])
            ->assertStatus(409);

        // Tautkan opsional item3 tidak membuat progres wajib 100%
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $optEntry]), [
            'archive_item_id' => $item3->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->actingAs($officer)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'belum_lengkap')
            ->assertJsonPath('data.progress.percent', 50)
            ->assertJsonPath('data.progress.optional_fulfilled', 1);

        // 10. Pencatatan audit di archive_events
        $actions = ArchiveEvent::where('subject_type', ArchiveDossier::class)
            ->where('subject_id', $dossier->id)
            ->pluck('action')
            ->all();
        $this->assertContains('dossier_created', $actions);
        $this->assertContains('dossier_updated', $actions);
        $this->assertContains('dossier_entry_added', $actions);
        $this->assertContains('dossier_item_linked', $actions);
        $this->assertContains('dossier_item_unlinked', $actions);
    }

    public function test_cross_unit_rejection_unassigned_user_and_role_boundaries(): void
    {
        $ctx = $this->seedTwoUnits();
        $itemB = $this->registerElectronicItem($ctx['officerB'], $ctx['unitB'], $ctx['typeB']->id, 'B-001', 'Dokumen Unit B');

        $dossierA = ArchiveDossier::findOrFail((int) $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Unit A',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $entryA = ArchiveDossierEntry::findOrFail((int) $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])->postJson(route('elabel.dynamic.dossiers.entries.store', $dossierA), [
            'expected_label' => 'Lampiran A',
            'required' => true,
            'lock_version' => $dossierA->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        // Penolakan menautkan dokumen Unit B ke berkas Unit A
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossierA, $entryA]), [
            'archive_item_id' => $itemB->id,
            'lock_version' => $dossierA->fresh()->lock_version,
        ])->assertForbidden();

        // Officer Unit B tidak dapat melihat, mengedit, atau menutup berkas Unit A
        $this->actingAs($ctx['officerB'])->getJson(route('elabel.dynamic.dossiers.show', $dossierA))->assertForbidden();
        $this->actingAs($ctx['officerB'])->withHeaders($ctx['headersB'])->postJson(route('elabel.dynamic.dossiers.close', $dossierA), [
            'lock_version' => $dossierA->fresh()->lock_version,
        ])->assertForbidden();

        // Petugas tanpa penugasan unit ditolak 403
        $this->actingAs($ctx['unassigned'])->getJson(route('elabel.dynamic.dossiers.index'))->assertForbidden();
        $this->actingAs($ctx['unassigned'])->withHeaders($ctx['headersA'])->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Gagal Tanpa Unit',
            'tahun' => 2026,
        ])->assertForbidden();

        // Role OPD & KPB ditolak oleh CheckRole (redirect ke home dengan error)
        $opdUser = User::factory()->create(['role' => UserRole::OPD]);
        $kpbUser = User::factory()->create(['role' => UserRole::KPB]);
        $this->actingAs($opdUser)->get(route('elabel.dynamic.dossiers.index'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');
        $this->actingAs($kpbUser)->get(route('elabel.dynamic.dossiers.index'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        // Konteks unit hilang atau tidak cocok ditolak 409
        $this->flushHeaders();
        $this->actingAs($ctx['officerA'])->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Tanpa Header Unit',
            'tahun' => 2026,
        ])->assertStatus(409);

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersB'])->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Header Unit Salah',
            'tahun' => 2026,
        ])->assertStatus(409);
        $this->flushHeaders();
    }

    public function test_sensitive_document_privacy_mid_session_revocation_no_auto_file_grant_and_close_scope_guard(): void
    {
        $ctx = $this->seedTwoUnits();
        $superadmin = $ctx['superadmin'];
        $officerWithGrant = $ctx['officerA'];
        $officerNoGrant = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        // Daftarkan 1 dokumen rahasia (dengan file PDF privat)
        $secretItem = $this->registerElectronicItem($officerWithGrant, $unitA, $ctx['typeA']->id, 'RHS-999', 'Dokumen Rahasia Pimpinan', 'rahasia');
        $secretAttachment = ArchiveAttachment::where('archive_item_id', $secretItem->id)->firstOrFail();

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Evaluasi Kinerja Khusus',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $entry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Berita Acara Evaluasi',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        // Tanpa grant: tidak muncul di search-items & gagal ditautkan (403)
        $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.search-items', [$dossier, 'q' => 'RHS-999']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry]), [
            'archive_item_id' => $secretItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertForbidden();

        // Beri grant HANYA view_metadata kepada officerWithGrant (bukan read_file/download)
        $grants = app(ArchiveGrantService::class);
        $grants->syncUserGrants($secretItem, $officerWithGrant, ['view_metadata'], $superadmin);

        // Kini officerWithGrant dapat menautkan dokumen rahasia
        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry]), [
            'archive_item_id' => $secretItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        // Menautkan dokumen TIDAK memberikan izin file/unduh otomatis
        $this->actingAs($officerWithGrant)->get(route('elabel.dynamic.items.versions.download', [$secretItem, $secretAttachment]))
            ->assertForbidden();

        // officerWithGrant melihat 100% Lengkap, nama dokumen, dan riwayat tautan
        $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'lengkap')
            ->assertJsonPath('data.progress.percent', 100)
            ->assertJsonPath('data.entries.0.is_linked', true)
            ->assertJsonPath('data.entries.0.item.nomor_dokumen', 'RHS-999')
            ->assertJsonPath('data.can_close_full_scope', true);

        // officerNoGrant (tanpa grant) TIDAK boleh mengetahui nama, jumlah, persentase, status lengkap, maupun riwayat tautan
        $respNoGrant = $this->actingAs($officerNoGrant)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'belum_lengkap')
            ->assertJsonPath('data.progress.percent', 0)
            ->assertJsonPath('data.progress.required_fulfilled', 0)
            ->assertJsonPath('data.entries.0.is_linked', false)
            ->assertJsonPath('data.entries.0.item', null)
            ->assertJsonPath('data.can_close_full_scope', false);

        $this->assertStringNotContainsString('RHS-999', (string) $respNoGrant->getContent());
        $this->assertStringNotContainsString('Dokumen Rahasia Pimpinan', (string) $respNoGrant->getContent());
        $activityActionsNoGrant = collect($respNoGrant->json('data.activities'))->pluck('action')->all();
        $this->assertNotContains('dossier_item_linked', $activityActionsNoGrant);

        // Filter kelengkapan aman sesuai izin: ?completeness=lengkap tidak bocor ke officerNoGrant
        $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'lengkap']))
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAs($officerNoGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'lengkap']))
            ->assertOk()
            ->assertJsonPath('total', 0);

        // officerNoGrant DILARANG menutup berkas (tidak punya kewenangan penuh atas seluruh cakupan berkas) & DILARANG melepas tautan tersembunyi
        $this->actingAs($officerNoGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.close', $dossier), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertForbidden();
        $this->actingAs($officerNoGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entry]), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertForbidden();

        // Pencabutan grant ketika sesi masih aktif berlaku SEGERA
        $grants->syncUserGrants($secretItem, $officerWithGrant, [], $superadmin);

        $respAfterRevoke = $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'belum_lengkap')
            ->assertJsonPath('data.progress.percent', 0)
            ->assertJsonPath('data.entries.0.is_linked', false)
            ->assertJsonPath('data.entries.0.item', null)
            ->assertJsonPath('data.can_close_full_scope', false);

        $this->assertStringNotContainsString('RHS-999', (string) $respAfterRevoke->getContent());
        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.close', $dossier), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertForbidden();
    }

    public function test_close_locks_dossier_prevents_double_close_and_enforces_optimistic_lock(): void
    {
        $ctx = $this->seedTwoUnits();
        $officer = $ctx['officerA'];
        $headers = $ctx['headersA'];
        $item = $this->registerElectronicItem($officer, $ctx['unitA'], $ctx['typeA']->id, 'LOCK-01', 'Dokumen Final');

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Penutupan',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $initialVersion = (int) $dossier->lock_version;

        // Edit pertama sukses & naikkan lock_version
        $this->actingAs($officer)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.update', $dossier), [
            'nama' => 'Kegiatan Penutupan Revisi 1',
            'tahun' => 2026,
            'status' => 'aktif',
            'lock_version' => $initialVersion,
        ])->assertOk();

        // Edit bersamaan dengan lock_version usang ditolak 409
        $this->actingAs($officer)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.update', $dossier), [
            'nama' => 'Kegiatan Penutupan Konflik',
            'tahun' => 2026,
            'status' => 'aktif',
            'lock_version' => $initialVersion,
        ])->assertStatus(409);

        $entry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Dokumen Wajib',
            'required' => true,
            'archive_item_id' => $item->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        // Tutup berkas
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.close', $dossier), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'ditutup');

        $dossier->refresh();
        $this->assertTrue($dossier->isClosed());
        $this->assertSame($officer->id, $dossier->closed_by);
        $this->assertNotNull($dossier->closed_at);

        // Penutupan ganda & seluruh mutasi pasca-tutup ditolak 409
        $closedVersion = (int) $dossier->lock_version;
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.close', $dossier), [
            'lock_version' => $closedVersion,
        ])->assertStatus(409);
        $this->actingAs($officer)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.update', $dossier), [
            'nama' => 'Coba Ubah Setelah Tutup',
            'tahun' => 2026,
            'status' => 'aktif',
            'lock_version' => $closedVersion,
        ])->assertStatus(409);
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Tambahan Setelah Tutup',
            'required' => false,
            'lock_version' => $closedVersion,
        ])->assertStatus(409);
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entry]), [
            'lock_version' => $closedVersion,
        ])->assertStatus(409);
        $this->actingAs($officer)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry]), [
            'expected_label' => 'Ubah Label',
            'required' => false,
            'lock_version' => $closedVersion,
        ])->assertStatus(409);
    }

    public function test_feature_flag_disabled_hides_tab_and_blocks_dossier_routes(): void
    {
        $ctx = $this->seedTwoUnits();

        // Saat ARSIP_BIDANG_DOSSIER_ENABLED=false (default): A0-A5 tetap jalan, tab Berkas Kegiatan tersembunyi, rute A6.1 ditolak
        config()->set('archives.features.dossier', false);

        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertDontSee('Berkas Kegiatan');

        // Superadmin & admin_arsip sama-sama menerima 404 dari archive.feature:dossier saat A6.1 nonaktif
        $this->actingAs($ctx['superadmin'])
            ->withSession(['archive_active_unit_by_user' => [$ctx['superadmin']->id => $ctx['unitA']->id]])
            ->getJson(route('elabel.dynamic.dossiers.index'))
            ->assertNotFound();

        $this->actingAs($ctx['officerA'])->getJson(route('elabel.dynamic.dossiers.index'))->assertNotFound();
    }

    public function test_pre_a61_schema_compatibility_does_not_break_a0_a5(): void
    {
        $ctx = $this->seedTwoUnits();

        // Saat fitur A6.1 aktif namun skema A6.1 belum dimigrasi: operasional A0-A5 tetap lulus, A6.1 kembalikan 503/redirect aman
        config()->set('archives.features.dossier', true);

        $mockReadiness = \Mockery::mock(ArchiveSchemaReadiness::class)->makePartial();
        $mockReadiness->shouldReceive('isPreparationReady')->andReturn(true);
        $mockReadiness->shouldReceive('isOperationalReady')->andReturn(true);
        $mockReadiness->shouldReceive('missingForOperation')->andReturn([]);
        $mockReadiness->shouldReceive('isDossierReady')->andReturn(false);
        $mockReadiness->shouldReceive('missingForDossier')->andReturn(['archive_dossiers', 'archive_dossier_entries']);
        $this->app->singleton(ArchiveSchemaReadiness::class, static fn () => $mockReadiness);

        // Menu 04 A0-A5 tetap 200 dan menyembunyikan tab A6.1
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertDontSee('Berkas Kegiatan');

        // Akses langsung A6.1 JSON -> 503 (bukan 500), Web -> redirect aman ke catalog.index
        $this->actingAs($ctx['officerA'])->getJson(route('elabel.dynamic.dossiers.index'))
            ->assertStatus(503)
            ->assertJsonPath('missing.0', 'archive_dossiers');

        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.dossiers.index'))
            ->assertRedirect(route('elabel.dynamic.catalog.index'))
            ->assertSessionHas('error');
    }

    public function test_web_views_menu04_tabs_and_admin_arsip_navigation_isolation(): void
    {
        $ctx = $this->seedTwoUnits();
        $officer = $ctx['officerA'];

        // Menu 04 menampilkan tautan Katalog & Berkas Kegiatan saat A6.1 aktif dan skema siap
        $this->actingAs($officer)->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('Katalog Arsip')
            ->assertSee('Berkas Kegiatan')
            ->assertDontSee('Katalog BPKB')
            ->assertDontSee('Katalog Sertifikat')
            ->assertDontSee('Surat Penyerahan');

        // Daftar Berkas Kegiatan & Detail tampil rapi untuk admin_arsip tanpa katalog khusus (desktop sidebar, topbar & mobile nav)
        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officer)->withHeaders($ctx['headersA'])->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Inventarisasi Tahunan',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $this->flushHeaders();

        $this->actingAs($officer)->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->assertSee('Berkas Kegiatan Unit')
            ->assertSee($dossier->kode)
            ->assertSee('Inventarisasi Tahunan')
            ->assertSee('Katalog Arsip')
            ->assertDontSee('Katalog BPKB')
            ->assertDontSee('Katalog Sertifikat')
            ->assertDontSee('Surat Penyerahan');

        $this->actingAs($officer)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee($dossier->kode)
            ->assertSee('Progres Kelengkapan')
            ->assertSee('Daftar Persyaratan Dokumen')
            ->assertSee('Riwayat Aktivitas')
            ->assertSee('Tutup Kegiatan')
            ->assertDontSee('Katalog BPKB')
            ->assertDontSee('Katalog Sertifikat')
            ->assertDontSee('Surat Penyerahan');
    }

    public function test_unit_activity_report_and_dossier_history_filter_sensitive_dossier_events_before_pagination(): void
    {
        $ctx = $this->seedTwoUnits();
        $superadmin = $ctx['superadmin'];
        $officerWithGrant = $ctx['officerA'];
        $officerNoGrant = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $secretItem = $this->registerElectronicItem($officerWithGrant, $unitA, $ctx['typeA']->id, 'RHS-LOG-01', 'Rahasia Log Unit', 'rahasia');
        $normalItem = $this->registerElectronicItem($officerWithGrant, $unitA, $ctx['typeA']->id, 'INT-LOG-01', 'Internal Log Unit', 'internal');

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Audit Lintas Halaman',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $grants = app(ArchiveGrantService::class);
        $grants->syncUserGrants($secretItem, $officerWithGrant, ['view_metadata'], $superadmin);

        // 1. Tambah persyaratan dengan dokumen sensitif langsung -> mencatat dossier_entry_added (new_data.archive_item_id)
        $entryDirect = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Persyaratan A',
            'required' => true,
            'archive_item_id' => $secretItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        // 2. Lepas tautan dokumen sensitif -> mencatat dossier_item_unlinked (old_data.archive_item_id)
        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entryDirect]), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        // 3. Tautkan kembali dokumen sensitif -> mencatat dossier_item_linked (new_data.archive_item_id)
        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entryDirect]), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertStatus(422); // memastikan validasi archive_item_id tetap aktif

        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entryDirect]), [
            'archive_item_id' => $secretItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        // Tambah 1 event dokumen internal agar daftar tidak kosong
        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Persyaratan B',
            'required' => false,
            'archive_item_id' => $normalItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated();

        $this->flushHeaders();

        // Petugas berizin melihat event tautan sensitif di Menu 28 (JSON & filter aksi)
        $authLinked = $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'dossier_item_linked']))
            ->assertOk();
        $this->assertSame(1, $authLinked->json('total'));
        $this->assertSame($secretItem->id, $authLinked->json('data.0.new_data.archive_item_id'));

        $authUnlinked = $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'dossier_item_unlinked']))
            ->assertOk();
        $this->assertSame(1, $authUnlinked->json('total'));

        // Petugas TANPA grant tidak melihat satupun event dossier sensitif di Menu 28 (total=0, data kosong, HTML bersih)
        foreach (['dossier_item_linked', 'dossier_item_unlinked'] as $action) {
            $unauthJson = $this->actingAs($officerNoGrant)->getJson(route('elabel.dynamic.reports.activity', ['action' => $action]))
                ->assertOk();
            $this->assertSame(0, $unauthJson->json('total'));
            $this->assertCount(0, $unauthJson->json('data'));

            $unauthHtml = $this->actingAs($officerNoGrant)->get(route('elabel.dynamic.reports.activity', ['action' => $action]))
                ->assertOk();
            $this->assertStringNotContainsString($action, (string) $unauthHtml->getContent());
            $this->assertStringNotContainsString('Slot Persyaratan A', (string) $unauthHtml->getContent());
            $this->assertStringNotContainsString('RHS-LOG-01', (string) $unauthHtml->getContent());
        }

        // Filter dossier_entry_added untuk petugas tanpa grant hanya menampilkan event normalItem (total=1), bukan secretItem
        $unauthAdded = $this->actingAs($officerNoGrant)->getJson(route('elabel.dynamic.reports.activity', ['action' => 'dossier_entry_added']))
            ->assertOk();
        $this->assertSame(1, $unauthAdded->json('total'));
        $this->assertSame($normalItem->id, $unauthAdded->json('data.0.new_data.archive_item_id'));

        // Cabut grant mid-session -> petugas semula segera kehilangan akses pada Menu 28 dan detail
        $grants->syncUserGrants($secretItem, $officerWithGrant, [], $superadmin);

        foreach (['dossier_item_linked', 'dossier_item_unlinked'] as $action) {
            $afterRevoke = $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.reports.activity', ['action' => $action]))
                ->assertOk();
            $this->assertSame(0, $afterRevoke->json('total'));
            $this->assertCount(0, $afterRevoke->json('data'));
        }

        $afterRevokeDetail = $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk();
        $detailActions = collect($afterRevokeDetail->json('data.activities'))->pluck('action')->all();
        $this->assertNotContains('dossier_item_linked', $detailActions);
        $this->assertNotContains('dossier_item_unlinked', $detailActions);
    }

    public function test_link_overwrite_rejected_with_409_and_stale_lock_version_rejected_across_all_mutations(): void
    {
        $ctx = $this->seedTwoUnits();
        $officer = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $item1 = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'OV-01', 'Dokumen Satu');
        $item2 = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'OV-02', 'Dokumen Dua');

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Konflik Tautan',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $entry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Utama',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $staleVersion = (int) $dossier->fresh()->lock_version;

        // Tautkan item1 (sukses, menaikkan lock_version)
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry]), [
            'archive_item_id' => $item1->id,
            'lock_version' => $staleVersion,
        ])->assertOk();

        $eventsBefore = ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count();
        $currentVersion = (int) $dossier->fresh()->lock_version;

        // Penimpaan langsung slot terisi dengan item2 DITOLAK 409 tanpa event baru
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry]), [
            'archive_item_id' => $item2->id,
            'lock_version' => $currentVersion,
        ])->assertStatus(409);

        $this->assertSame($item1->id, $entry->fresh()->archive_item_id);
        $this->assertSame($eventsBefore, ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count());

        // lock_version usang ditolak 409 pada addEntry, updateEntry, unlinkItem, dan close (tanpa event baru)
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Usang',
            'required' => false,
            'lock_version' => $staleVersion,
        ])->assertStatus(409);

        $this->actingAs($officer)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry]), [
            'expected_label' => 'Ubah Usang',
            'required' => true,
            'lock_version' => $staleVersion,
        ])->assertStatus(409);

        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entry]), [
            'lock_version' => $staleVersion,
        ])->assertStatus(409);

        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.close', $dossier), [
            'lock_version' => $staleVersion,
        ])->assertStatus(409);

        $this->assertSame($eventsBefore, ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count());

        // Penggantian eksplisit: lepas tautan -> tautkan item2 (sukses)
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entry]), [
            'lock_version' => $currentVersion,
        ])->assertOk();

        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry]), [
            'archive_item_id' => $item2->id,
            'lock_version' => (int) $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->assertSame($item2->id, $entry->fresh()->archive_item_id);
    }

    public function test_link_response_omits_storage_path_and_technical_attributes_while_keeping_file_access_separate(): void
    {
        $ctx = $this->seedTwoUnits();
        $superadmin = $ctx['superadmin'];
        $officer = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $secretItem = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'RSP-01', 'Dokumen Respons Terbatas', 'rahasia');
        $attachment = ArchiveAttachment::where('archive_item_id', $secretItem->id)->firstOrFail();

        app(ArchiveGrantService::class)->syncUserGrants($secretItem, $officer, ['view_metadata'], $superadmin);

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Payload',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $entry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Dokumen Rahasia',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $linkResp = $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry]), [
            'archive_item_id' => $secretItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $itemPayload = $linkResp->json('data.item');
        $this->assertIsArray($itemPayload);
        $this->assertSame($secretItem->id, $itemPayload['id']);
        $this->assertSame('RSP-01', $itemPayload['nomor_dokumen']);
        $this->assertArrayNotHasKey('file_scan_pdf', $itemPayload);
        $this->assertArrayNotHasKey('file_path', $itemPayload);
        $this->assertArrayNotHasKey('metadata', $itemPayload);
        $this->assertArrayNotHasKey('input_by', $itemPayload);
        $this->assertStringNotContainsString('file_scan_pdf', (string) $linkResp->getContent());
        $this->assertStringNotContainsString((string) $attachment->file_path, (string) $linkResp->getContent());

        // Izin baca versi dan unduh tetap terpisah (ditolak 403 karena hanya punya view_metadata)
        $this->flushHeaders();
        $this->actingAs($officer)->getJson(route('elabel.dynamic.items.versions.index', $secretItem))->assertForbidden();
        $this->actingAs($officer)->get(route('elabel.dynamic.items.versions.download', [$secretItem, $attachment]))->assertForbidden();
    }

    public function test_db_paginated_completeness_filter_across_pages_and_permission_changes_plus_form_recovery(): void
    {
        $ctx = $this->seedTwoUnits();
        $superadmin = $ctx['superadmin'];
        $officerWithGrant = $ctx['officerA'];
        $officerNoGrant = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $normalItem = $this->registerElectronicItem($officerWithGrant, $unitA, $ctx['typeA']->id, 'PAG-01', 'Dokumen Paginasi');
        $secretItem = $this->registerElectronicItem($officerWithGrant, $unitA, $ctx['typeA']->id, 'PAG-RHS', 'Dokumen Paginasi Rahasia', 'rahasia');
        $grants = app(ArchiveGrantService::class);
        $grants->syncUserGrants($secretItem, $officerWithGrant, ['view_metadata'], $superadmin);

        // Buat 16 berkas "lengkap" (internal) -> melintasi 2 halaman (perPage=15)
        for ($i = 1; $i <= 16; $i++) {
            $d = ArchiveDossier::findOrFail((int) $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
                'nama' => sprintf('Kegiatan Lengkap %02d', $i),
                'tahun' => 2026,
                'status' => 'aktif',
            ])->assertCreated()->json('data.id'));

            $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $d), [
                'expected_label' => 'Syarat Wajib',
                'required' => true,
                'archive_item_id' => $normalItem->id,
                'lock_version' => $d->fresh()->lock_version,
            ])->assertCreated();
        }

        // Buat 1 berkas dengan dokumen sensitif (lengkap bagi officerWithGrant, belum_lengkap bagi officerNoGrant)
        $secretDossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Sensitif Paginasi',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $secretDossier), [
            'expected_label' => 'Syarat Sensitif',
            'required' => true,
            'archive_item_id' => $secretItem->id,
            'lock_version' => $secretDossier->fresh()->lock_version,
        ])->assertCreated();

        // Buat 1 berkas tanpa syarat wajib (belum_dinilai)
        $unratedDossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerWithGrant)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Belum Dinilai',
            'tahun' => 2026,
            'status' => 'draf',
        ])->assertCreated()->json('data.id'));

        $this->flushHeaders();

        // Halaman 1 & 2 untuk officerWithGrant: total 17 lengkap (15 di hal 1, 2 di hal 2)
        $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'lengkap', 'page' => 1]))
            ->assertOk()
            ->assertJsonPath('total', 17)
            ->assertJsonCount(15, 'data');

        $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'lengkap', 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('total', 17)
            ->assertJsonCount(2, 'data');

        // Untuk officerNoGrant: total 16 lengkap (15 hal 1, 1 hal 2), 1 belum_lengkap (secretDossier), 1 belum_dinilai
        $this->actingAs($officerNoGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'lengkap', 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('total', 16)
            ->assertJsonCount(1, 'data');

        $this->actingAs($officerNoGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'belum_lengkap']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $secretDossier->id);

        $this->actingAs($officerNoGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'belum_dinilai']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $unratedDossier->id);

        // Cabut grant -> officerWithGrant segera melihat 16 lengkap & 1 belum_lengkap
        $grants->syncUserGrants($secretItem, $officerWithGrant, [], $superadmin);

        $this->actingAs($officerWithGrant)->getJson(route('elabel.dynamic.dossiers.index', ['completeness' => 'lengkap']))
            ->assertOk()
            ->assertJsonPath('total', 16);

        // Uji pemulihan input form tambah persyaratan saat validasi gagal (web)
        $this->actingAs($officerWithGrant)
            ->from(route('elabel.dynamic.dossiers.show', $unratedDossier))
            ->post(route('elabel.dynamic.dossiers.entries.store', $unratedDossier), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'add_entry',
                '_form_dossier_id' => $unratedDossier->id,
                'lock_version' => $unratedDossier->fresh()->lock_version,
                'expected_label' => '',
                'required' => '0',
                'sort_order' => '7',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $unratedDossier))
            ->assertSessionHasErrors('expected_label')
            ->assertSessionHasInput('_form_context', 'add_entry')
            ->assertSessionHasInput('required', '0')
            ->assertSessionHasInput('sort_order', '7');
    }

    public function test_validation_error_redirect_preserves_original_lock_version_and_prevents_overwriting_concurrent_edit(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerB = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerA)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Nama Awal Kegiatan',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $versionOpenedByA = (int) $dossier->fresh()->lock_version; // versi 1

        // Petugas B mengubah nama pada versi 1 -> DB naik menjadi versi 2
        $this->actingAs($officerB)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.update', $dossier), [
            'nama' => 'Nama Baru Petugas B',
            'tahun' => 2026,
            'status' => 'aktif',
            'lock_version' => $versionOpenedByA,
        ])->assertOk();

        $versionAfterB = (int) $dossier->fresh()->lock_version; // versi 2
        $this->assertSame($versionOpenedByA + 1, $versionAfterB);
        $eventsAfterB = ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count();

        $this->flushHeaders();

        // Petugas A mengirim nama lama dengan tahun tidak valid (2101) pada versi asli (versi 1)
        $this->actingAs($officerA)
            ->from(route('elabel.dynamic.dossiers.show', $dossier))
            ->patch(route('elabel.dynamic.dossiers.update', $dossier), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_dossier',
                '_form_dossier_id' => $dossier->id,
                'lock_version' => $versionOpenedByA,
                'nama' => 'Nama Lama Petugas A',
                'tahun' => 2101,
                'status' => 'aktif',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertSessionHasErrors('tahun');

        // Halaman hasil redirect memulihkan isian A dengan lock_version ASLI (versi 1), bukan versi 2, dan menampilkan peringatan konflik
        $redirectHtml = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Nama Lama Petugas A')
            ->assertSee("versi berubah dari {$versionOpenedByA} ke {$versionAfterB}")
            ->getContent();

        // Pastikan hidden lock_version pada #modalEditDossier tetap versi asli A (1), sementara #modalAddEntry memakai versi terbaru (2)
        $this->assertMatchesRegularExpression('/id="modalEditDossier".*?name="lock_version" value="'.$versionOpenedByA.'"/s', $redirectHtml);
        $this->assertMatchesRegularExpression('/id="modalAddEntry".*?name="lock_version" value="'.$versionAfterB.'"/s', $redirectHtml);

        // Petugas A memperbaiki tahun (2026) dan mengirim ulang nilai hidden aktual (versi 1) -> DITOLAK 409, data B utuh, tanpa event baru
        $this->actingAs($officerA)
            ->patch(route('elabel.dynamic.dossiers.update', $dossier), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_dossier',
                '_form_dossier_id' => $dossier->id,
                'lock_version' => $versionOpenedByA,
                'nama' => 'Nama Lama Petugas A',
                'tahun' => 2026,
                'status' => 'aktif',
            ])
            ->assertStatus(409);

        $this->assertSame('Nama Baru Petugas B', $dossier->fresh()->nama);
        $this->assertSame($versionAfterB, (int) $dossier->fresh()->lock_version);
        $this->assertSame($eventsAfterB, ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count());

        // Pemulihan saat versi masih cocok: kirim tahun invalid pada versi terbaru (2) -> redirect tanpa peringatan konflik -> kirim ulang sukses
        $this->actingAs($officerB)
            ->from(route('elabel.dynamic.dossiers.show', $dossier))
            ->patch(route('elabel.dynamic.dossiers.update', $dossier), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_dossier',
                '_form_dossier_id' => $dossier->id,
                'lock_version' => $versionAfterB,
                'nama' => 'Nama Revisi Sah B',
                'tahun' => 2101,
                'status' => 'aktif',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertSessionHasErrors('tahun');

        $this->actingAs($officerB)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Nama Revisi Sah B')
            ->assertDontSee('versi berubah dari');

        $this->actingAs($officerB)
            ->patch(route('elabel.dynamic.dossiers.update', $dossier), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_dossier',
                '_form_dossier_id' => $dossier->id,
                'lock_version' => $versionAfterB,
                'nama' => 'Nama Revisi Sah B',
                'tahun' => 2026,
                'status' => 'aktif',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier));

        $this->assertSame('Nama Revisi Sah B', $dossier->fresh()->nama);
    }

    public function test_lock_version_is_strictly_required_positive_integer_across_all_existing_dossier_mutations(): void
    {
        $ctx = $this->seedTwoUnits();
        $officer = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $item1 = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'LV-01', 'Dokumen Versi 1');
        $item2 = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'LV-02', 'Dokumen Versi 2');

        // Pembuatan berkas baru TIDAK membutuhkan lock_version
        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Wajib Lock Version',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $linkedEntry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Terisi',
            'required' => true,
            'archive_item_id' => $item1->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $emptyEntry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Kosong',
            'required' => false,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $eventsBefore = ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count();
        $versionBefore = (int) $dossier->fresh()->lock_version;

        $invalidVersions = [
            'missing' => null,
            'empty' => '',
            'array' => [1],
            'float' => 1.5,
            'decimal_string' => '1.5',
            'zero' => 0,
            'negative' => -1,
            'non_numeric' => 'salah',
        ];

        foreach ($invalidVersions as $case => $badVersion) {
            $payloadBase = $case === 'missing' ? [] : ['lock_version' => $badVersion];

            $this->actingAs($officer)->withHeaders($headers)->patchJson(
                route('elabel.dynamic.dossiers.update', $dossier),
                array_merge(['nama' => 'Gagal', 'tahun' => 2026, 'status' => 'aktif'], $payloadBase)
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');

            $this->actingAs($officer)->withHeaders($headers)->postJson(
                route('elabel.dynamic.dossiers.entries.store', $dossier),
                array_merge(['expected_label' => 'Gagal', 'required' => true], $payloadBase)
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');

            $this->actingAs($officer)->withHeaders($headers)->patchJson(
                route('elabel.dynamic.dossiers.entries.update', [$dossier, $linkedEntry]),
                array_merge(['expected_label' => 'Gagal', 'required' => true], $payloadBase)
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');

            $this->actingAs($officer)->withHeaders($headers)->postJson(
                route('elabel.dynamic.dossiers.entries.link', [$dossier, $emptyEntry]),
                array_merge(['archive_item_id' => $item2->id], $payloadBase)
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');

            $this->actingAs($officer)->withHeaders($headers)->postJson(
                route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $linkedEntry]),
                $payloadBase
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');

            $this->actingAs($officer)->withHeaders($headers)->deleteJson(
                route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $linkedEntry]),
                $payloadBase
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');

            $this->actingAs($officer)->withHeaders($headers)->deleteJson(
                route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $emptyEntry]),
                array_merge(['remove_slot' => 1], $payloadBase)
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');

            $this->actingAs($officer)->withHeaders($headers)->postJson(
                route('elabel.dynamic.dossiers.close', $dossier),
                $payloadBase
            )->assertStatus(422)->assertJsonValidationErrors('lock_version');
        }

        // Penolakan web (redirect dengan validation error lock_version)
        $this->flushHeaders();
        $this->actingAs($officer)
            ->from(route('elabel.dynamic.dossiers.show', $dossier))
            ->post(route('elabel.dynamic.dossiers.close', $dossier), [
                '_archive_unit_id' => $unitA->id,
                'lock_version' => 'salah',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertSessionHasErrors('lock_version');

        // Data dan event 100% utuh
        $this->assertSame('aktif', $dossier->fresh()->status);
        $this->assertSame($versionBefore, (int) $dossier->fresh()->lock_version);
        $this->assertSame($item1->id, $linkedEntry->fresh()->archive_item_id);
        $this->assertDatabaseHas('archive_dossier_entries', ['id' => $emptyEntry->id]);
        $this->assertSame($eventsBefore, ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count());
    }

    public function test_missing_or_invalid_lock_version_on_web_redirect_does_not_restore_stale_inputs_to_latest_version(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerB = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerA)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Nama Awal V4',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $versionA = (int) $dossier->fresh()->lock_version;

        // Petugas B memperbarui nama -> versi naik
        $this->actingAs($officerB)->withHeaders($headers)->patchJson(route('elabel.dynamic.dossiers.update', $dossier), [
            'nama' => 'Nama Mutakhir Petugas B',
            'tahun' => 2026,
            'status' => 'aktif',
            'lock_version' => $versionA,
        ])->assertOk();

        $versionB = (int) $dossier->fresh()->lock_version;
        $eventsBefore = ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count();
        $entriesBefore = ArchiveDossierEntry::where('dossier_id', $dossier->id)->count();

        $this->flushHeaders();

        $badLockCases = [
            'missing' => null,
            'empty' => '',
            'array' => [$versionB],
            'invalid' => 'tidak-valid',
        ];

        foreach ($badLockCases as $case => $badVersion) {
            // 1. Kasus edit_dossier: input gagal A TIDAK boleh dipulihkan dengan versi terbaru B
            $editPayload = [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_dossier',
                '_form_dossier_id' => $dossier->id,
                'nama' => 'Nama Lama Petugas A',
                'tahun' => 2026,
                'status' => 'aktif',
            ];
            if ($case !== 'missing') {
                $editPayload['lock_version'] = $badVersion;
            }

            $this->actingAs($officerA)
                ->from(route('elabel.dynamic.dossiers.show', $dossier))
                ->patch(route('elabel.dynamic.dossiers.update', $dossier), $editPayload)
                ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
                ->assertSessionHasErrors('lock_version');

            $htmlEdit = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
                ->assertOk()
                ->assertSee('Versi data formulir sebelumnya hilang atau tidak valid')
                ->assertDontSee('Nama Lama Petugas A')
                ->getContent();

            $this->assertMatchesRegularExpression('/id="edit-nama"[^>]*value="Nama Mutakhir Petugas B"/', $htmlEdit);
            $this->assertMatchesRegularExpression('/id="modalEditDossier".*?name="lock_version" value="'.$versionB.'"/s', $htmlEdit);

            // 2. Kasus add_entry: input gagal TIDAK boleh dipulihkan ke modal tambah persyaratan
            $entryPayload = [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'add_entry',
                '_form_dossier_id' => $dossier->id,
                'expected_label' => 'Syarat Tidak Sengaja',
                'required' => '0',
                'sort_order' => '9',
            ];
            if ($case !== 'missing') {
                $entryPayload['lock_version'] = $badVersion;
            }

            $this->actingAs($officerA)
                ->from(route('elabel.dynamic.dossiers.show', $dossier))
                ->post(route('elabel.dynamic.dossiers.entries.store', $dossier), $entryPayload)
                ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
                ->assertSessionHasErrors('lock_version');

            $htmlEntry = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
                ->assertOk()
                ->assertSee('Versi data formulir sebelumnya hilang atau tidak valid')
                ->assertDontSee('Syarat Tidak Sengaja')
                ->getContent();

            $this->assertMatchesRegularExpression('/id="entry-label"[^>]*value=""/', $htmlEntry);
        }

        // Pastikan perubahan B utuh, tidak ada persyaratan tambahan, dan tidak ada event mutasi tambahan
        $this->assertSame('Nama Mutakhir Petugas B', $dossier->fresh()->nama);
        $this->assertSame($versionB, (int) $dossier->fresh()->lock_version);
        $this->assertSame($entriesBefore, ArchiveDossierEntry::where('dossier_id', $dossier->id)->count());
        $this->assertSame($eventsBefore, ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count());

        // Kasus kontrol: lock_version valid & cocok -> pemulihan input tetap bekerja normal
        $this->actingAs($officerB)
            ->from(route('elabel.dynamic.dossiers.show', $dossier))
            ->post(route('elabel.dynamic.dossiers.entries.store', $dossier), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'add_entry',
                '_form_dossier_id' => $dossier->id,
                'lock_version' => $versionB,
                'expected_label' => '',
                'required' => '0',
                'sort_order' => '7',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertSessionHasErrors('expected_label');

        $htmlControl = (string) $this->actingAs($officerB)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertDontSee('Versi data formulir sebelumnya hilang atau tidak valid')
            ->getContent();

        $this->assertMatchesRegularExpression('/id="entry-sort"[^>]*value="7"/', $htmlControl);
    }

    public function test_a611_guidance_empty_states_contextual_banners_and_navigation_modes(): void
    {
        $ctx = $this->seedTwoUnits();
        $officer = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headers = $ctx['headersA'];

        // 1. Halaman daftar saat benar-benar kosong -> Empty State A + Panduan Penggunaan + alur 5 langkah
        $htmlEmpty = (string) $this->actingAs($officer)
            ->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->assertSee('Panduan Penggunaan')
            ->assertSee('modalDossierGuide')
            ->assertSee('Buat Kegiatan')
            ->assertSee('Tambah Persyaratan')
            ->assertSee('Tautkan Dokumen')
            ->assertSee('Periksa Kelengkapan')
            ->assertSee('Tutup Kegiatan')
            ->assertSee('Belum Ada Berkas Kegiatan')
            ->assertSee('Buat Berkas Kegiatan Pertama')
            ->assertSee('dibuat otomatis dan unik oleh sistem')
            ->assertSee('Setelah kegiatan disimpan, Anda dapat menambahkan persyaratan dan menautkan dokumen terkait.')
            ->getContent();

        $this->assertStringNotContainsString('Tidak Ditemukan Berkas Kegiatan', $htmlEmpty);

        // 2. Buat 1 kegiatan untuk uji Empty State B (hasil filter kosong) & 5 kondisi panduan kontekstual detail
        $createResp = $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Perjalanan Dinas Pengukuran Dampelas',
            'tahun' => 2026,
            'status' => 'aktif',
            'responsible_user_id' => $officer->id,
            'keterangan' => 'Pelaksanaan perjalanan dinas pengukuran aset.',
        ])->assertCreated();
        $dossier = ArchiveDossier::findOrFail((int) $createResp->json('data.id'));

        $this->flushHeaders();

        // Empty State B saat pencarian tidak cocok
        $this->actingAs($officer)
            ->get(route('elabel.dynamic.dossiers.index', ['q' => 'KATA-KUNCI-TIDAK-ADA']))
            ->assertOk()
            ->assertSee('Tidak Ditemukan Berkas Kegiatan')
            ->assertSee('Atur Ulang Filter')
            ->assertDontSee('Belum Ada Berkas Kegiatan');

        // Cek kartu responsif mobile pada daftar & mode navigasi horizontal
        $officer->update(['sidebar_mode' => 'horizontal']);
        $this->actingAs($officer->fresh())
            ->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->assertSee('d-md-none', false)
            ->assertSee('Perjalanan Dinas Pengukuran Dampelas');

        $officer->update(['sidebar_mode' => 'classic']);

        // 3. Halaman detail — Kondisi A (Belum ada persyaratan)
        $htmlCondA = (string) $this->actingAs($officer->fresh())
            ->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Panduan Penggunaan')
            ->assertSee('modalDossierGuide')
            ->assertSee('Mulailah dengan menambahkan persyaratan dokumen yang dibutuhkan dalam kegiatan ini.')
            ->assertSee('Dokumen belum terdaftar?')
            ->assertSee('Tambah Arsip')
            ->assertSee('target="_blank"', false)
            ->assertSee('Menambahkan persyaratan belum berarti dokumen sudah tersimpan')
            ->getContent();

        // Pastikan kotak panduan kontekstual tidak memakai kelas .alert agar tidak auto-dismiss 5 detik
        $this->assertMatchesRegularExpression('/<div class="bg-info-subtle[^"]*">.*?Langkah Berikutnya:/s', $htmlCondA);
        $this->assertDoesNotMatchRegularExpression('/<div class="[^"]*\balert\b[^"]*">[^<]*<[^>]*>[^<]*Langkah Berikutnya:/s', $htmlCondA);

        // 4. Kondisi B (Hanya persyaratan opsional)
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Dokumentasi Foto',
            'required' => false,
            'sort_order' => 1,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated();

        $this->flushHeaders();
        $this->actingAs($officer)
            ->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Belum ada persyaratan wajib. Tambahkan persyaratan wajib jika Anda ingin sistem menghitung persentase kelengkapan.')
            ->assertSee('d-md-none', false);

        // 5. Kondisi C (Ada persyaratan wajib, belum lengkap)
        $reqEntryResp = $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Surat Tugas',
            'required' => true,
            'sort_order' => 2,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated();
        $reqEntry = ArchiveDossierEntry::findOrFail((int) $reqEntryResp->json('data.id'));

        $this->flushHeaders();
        $this->actingAs($officer)
            ->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Tautkan dokumen yang sudah terdaftar pada setiap persyaratan.');

        // 6. Kondisi D (Lengkap)
        $item = $this->registerElectronicItem($officer, $unitA, $ctx['typeA']->id, 'ST-001', 'Surat Tugas Dampelas');
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $reqEntry]), [
            'archive_item_id' => $item->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->flushHeaders();
        $this->actingAs($officer)
            ->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Seluruh persyaratan wajib dalam cakupan yang dapat Anda lihat telah terpenuhi.');

        // 7. Kondisi E (Ditutup)
        $this->actingAs($officer)->withHeaders($headers)->postJson(route('elabel.dynamic.dossiers.close', $dossier), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->flushHeaders();
        $this->actingAs($officer)
            ->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Berkas kegiatan telah ditutup dan dikunci.');
    }

    public function test_a611_edit_requirement_reorders_toggles_required_updates_progress_and_enforces_v4_lock_recovery(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $officerB = $ctx['officerB'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];
        $headersB = $ctx['headersB'];

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Edit Persyaratan',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $entry1 = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Surat Tugas',
            'required' => true,
            'sort_order' => 1,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $entry2 = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Dokumentasi Pendukung',
            'required' => false,
            'sort_order' => 2,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $item = $this->registerElectronicItem($officerA, $unitA, $ctx['typeA']->id, 'DOC-ED-1', 'Berita Acara Pengukuran');
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry2]), [
            'archive_item_id' => $item->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        // Awal: 1 wajib (belum tertaut), 1 opsional (tertaut) -> 0% (0/1)
        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.percent', 0)
            ->assertJsonPath('data.progress.required_total', 1);

        // Edit entry2 via web PATCH: ubah menjadi wajib, ganti label, ubah urutan ke 0 (paling atas)
        $this->flushHeaders();
        $vBefore = (int) $dossier->fresh()->lock_version;
        $this->actingAs($officerA)
            ->from(route('elabel.dynamic.dossiers.show', $dossier))
            ->patch(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry2]), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_entry',
                '_form_dossier_id' => $dossier->id,
                '_form_entry_id' => $entry2->id,
                'lock_version' => $vBefore,
                'expected_label' => 'Berita Acara Lapangan',
                'required' => '1',
                'sort_order' => '0',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier));

        // Sekarang: 2 wajib, 1 terpenuhi -> 50% (1/2) dan Berita Acara Lapangan berada di posisi 0
        $showAfterToggle1 = $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.percent', 50)
            ->assertJsonPath('data.progress.required_total', 2)
            ->assertJsonPath('data.progress.required_fulfilled', 1)
            ->assertJsonPath('data.entries.0.expected_label', 'Berita Acara Lapangan')
            ->assertJsonPath('data.entries.0.sort_order', 0)
            ->assertJsonPath('data.entries.1.expected_label', 'Surat Tugas');
        $this->assertNotNull($showAfterToggle1);

        // Ubah entry1 dari wajib menjadi opsional -> progres naik menjadi 100% (1/1 Lengkap)
        $this->actingAs($officerA)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry1]), [
            'expected_label' => 'Surat Tugas',
            'required' => false,
            'sort_order' => 5,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.status', 'lengkap')
            ->assertJsonPath('data.progress.percent', 100)
            ->assertJsonPath('data.progress.required_total', 1);

        // Isolasi lintas unit: officerB tidak boleh mengubah persyaratan unitA
        $this->actingAs($officerB)->withHeaders($headersB)->patchJson(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry1]), [
            'expected_label' => 'Serangan Lintas Unit',
            'required' => true,
            'sort_order' => 1,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertForbidden();

        // Uji perlindungan lock_version V4 pada edit_entry web form
        $vCurrent = (int) $dossier->fresh()->lock_version;
        $this->actingAs($officerA2)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossiers.update', $dossier), [
            'nama' => 'Kegiatan Uji Edit Persyaratan Revisi',
            'tahun' => 2026,
            'status' => 'aktif',
            'lock_version' => $vCurrent,
        ])->assertOk();
        $vLatest = (int) $dossier->fresh()->lock_version;

        $this->flushHeaders();

        // Missing lock_version pada edit_entry tidak boleh memulihkan input gagal
        $this->actingAs($officerA)
            ->from(route('elabel.dynamic.dossiers.show', $dossier))
            ->patch(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry1]), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_entry',
                '_form_dossier_id' => $dossier->id,
                '_form_entry_id' => $entry1->id,
                'expected_label' => 'Label Gagal Tanpa Versi',
                'required' => '1',
                'sort_order' => '9',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertSessionHasErrors('lock_version');

        $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Versi data formulir sebelumnya hilang atau tidak valid')
            ->assertDontSee('Label Gagal Tanpa Versi');

        // Kontrol: lock_version valid & cocok dengan expected_label kosong -> input sort_order pulih
        $this->actingAs($officerA2)
            ->from(route('elabel.dynamic.dossiers.show', $dossier))
            ->patch(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry1]), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_entry',
                '_form_dossier_id' => $dossier->id,
                '_form_entry_id' => $entry1->id,
                'lock_version' => $vLatest,
                'expected_label' => '',
                'required' => '1',
                'sort_order' => '12',
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertSessionHasErrors('expected_label');

        $htmlRecovered = (string) $this->actingAs($officerA2)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertDontSee('Versi data formulir sebelumnya hilang atau tidak valid')
            ->getContent();
        $this->assertMatchesRegularExpression('/id="edit-entry-sort"[^>]*value="12"/', $htmlRecovered);

        // Tutup kegiatan -> edit persyaratan dan hapus slot harus ditolak 409
        $this->actingAs($officerA2)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.close', $dossier), [
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->actingAs($officerA2)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry1]), [
            'expected_label' => 'Edit Setelah Tutup',
            'required' => false,
            'sort_order' => 1,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertStatus(409);

        $this->actingAs($officerA2)->withHeaders($headersA)->deleteJson(route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $entry1]), [
            'remove_slot' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertStatus(409);
    }

    public function test_a611_remove_empty_requirement_rejects_linked_and_protects_hidden_sensitive_slots(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        $publicItem = $this->registerElectronicItem($officerA, $unitA, $ctx['typeA']->id, 'PUB-RM-1', 'Dokumen Internal Biasa', 'internal');
        $secretItem = $this->registerElectronicItem($officerA, $unitA, $ctx['typeA']->id, 'SEC-RM-1', 'Dokumen Rahasia Khusus', 'rahasia');
        app(ArchiveGrantService::class)->syncUserGrants($secretItem, $officerA, ['view_metadata'], $ctx['superadmin']);

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Hapus Persyaratan',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $emptyEntry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Kosong Siap Hapus',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $publicEntry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Tertaut Internal',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $secretEntry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Tertaut Rahasia',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $publicEntry]), [
            'archive_item_id' => $publicItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $secretEntry]), [
            'archive_item_id' => $secretItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        // 1. Hapus persyaratan yang masih tertaut dokumen visible dengan remove_slot=1 -> ditolak 409 (tidak melepas tautan secara diam-diam)
        $this->actingAs($officerA)->withHeaders($headersA)->deleteJson(route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $publicEntry]), [
            'remove_slot' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertStatus(409);
        $this->assertSame($publicItem->id, (int) $publicEntry->fresh()->archive_item_id);

        // 2. Hapus persyaratan yang benar-benar kosong -> berhasil, slot terhapus, dokumen lain utuh
        $this->actingAs($officerA)->withHeaders($headersA)->deleteJson(route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $emptyEntry]), [
            'remove_slot' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();
        $this->assertDatabaseMissing('archive_dossier_entries', ['id' => $emptyEntry->id]);

        // 3. officerA2 (tanpa grant rahasia): slot rahasia TIDAK boleh bocor di UI dan TIDAK boleh dihapus/diubah
        $this->flushHeaders();
        $this->actingAs($officerA2)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertDontSee('SEC-RM-1')
            ->assertDontSee('Dokumen Rahasia Khusus')
            ->assertSee('50%'); // Hanya 1 dari 2 wajib visible (publicEntry) yang terhitung

        $this->actingAs($officerA2)->withHeaders($headersA)->deleteJson(route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $secretEntry]), [
            'remove_slot' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertForbidden();
        $this->assertSame($secretItem->id, (int) $secretEntry->fresh()->archive_item_id);

        $this->actingAs($officerA2)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossiers.entries.update', [$dossier, $secretEntry]), [
            'expected_label' => 'Coba Ubah Slot Rahasia',
            'required' => false,
            'sort_order' => 9,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertForbidden();
        $this->assertSame('Slot Tertaut Rahasia', $secretEntry->fresh()->expected_label);
    }

    public function test_a611_close_confirmation_three_conditions_physical_status_badges_and_informative_history(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Konfirmasi Tutup',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $this->flushHeaders();

        // Kondisi 1: Belum Dinilai -> data-focus-cancel="1" dan pesan peringatan belum ada persyaratan wajib
        $htmlUnrated = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Belum Ada Persyaratan Wajib — Tetap Tutup?')
            ->assertSee('belum memiliki persyaratan wajib')
            ->getContent();
        $this->assertMatchesRegularExpression('/dossiers\/'.$dossier->id.'\/close"[^>]*data-focus-cancel="1"/s', $htmlUnrated);

        // Tambah 2 persyaratan wajib + tautkan 1 dokumen keluar & 1 dokumen dipinjam
        $e1 = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Surat Tugas',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $e2 = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Laporan Hasil',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $itemKeluar = $this->registerElectronicItem($officerA, $unitA, $ctx['typeA']->id, 'ND-KLR-1', 'Surat Tugas Keluar', 'internal');
        $itemKeluar->update(['lifecycle' => 'keluar']);

        $itemPinjam = $this->registerElectronicItem($officerA, $unitA, $ctx['typeA']->id, 'ND-PNJ-1', 'Laporan Dipinjam Rahasia', 'rahasia');
        app(ArchiveGrantService::class)->syncUserGrants($itemPinjam, $officerA, ['view_metadata'], $ctx['superadmin']);
        ArchiveLoan::create([
            'archive_item_id' => $itemPinjam->id,
            'user_id' => $officerA->id,
            'requester_name' => 'Petugas Peminjam',
            'jenis_layanan' => 'pinjam_fisik',
            'tanggal_pinjam' => now()->toDateString(),
            'status_persetujuan' => 'approved',
            'approved_by' => $officerA->id,
            'approved_at' => now()->utc(),
            'returned_at' => null,
        ]);

        // Tautkan hanya e1 (50% Belum Lengkap)
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $e1]), [
            'archive_item_id' => $itemKeluar->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->flushHeaders();

        // Kondisi 2: Belum Lengkap -> data-focus-cancel="1", persentase 50%, sisa 1 persyaratan wajib, badge Dokumen Keluar
        $htmlIncomplete = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Kegiatan Belum Lengkap — Tetap Tutup?')
            ->assertSee('Kelengkapan kegiatan baru mencapai 50%. Masih terdapat 1 persyaratan wajib yang belum terpenuhi.')
            ->assertSee('Dokumen Keluar')
            ->assertSee('Membuat berkas kegiatan')
            ->assertSee('Menambahkan persyaratan')
            ->assertSee('Menautkan dokumen')
            ->assertSee('ND-KLR-1')
            ->getContent();
        $this->assertMatchesRegularExpression('/dossiers\/'.$dossier->id.'\/close"[^>]*data-focus-cancel="1"/s', $htmlIncomplete);

        // Tautkan e2 (dokumen rahasia sedang dipinjam) -> 100% Lengkap bagi officerA
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $e2]), [
            'archive_item_id' => $itemPinjam->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->flushHeaders();

        // Kondisi 3: Lengkap -> data-focus-cancel="0", badge Sedang Dipinjam terlihat bagi officerA (pemilik grant/pembuat)
        $htmlComplete = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('Tutup dan Kunci Berkas Kegiatan?')
            ->assertSee('Seluruh 2 persyaratan wajib dalam cakupan Anda telah terpenuhi (100%).')
            ->assertSee('<i class="bi bi-arrow-left-right me-1"></i>Sedang Dipinjam', false)
            ->assertSee('ND-PNJ-1')
            ->getContent();
        $this->assertMatchesRegularExpression('/dossiers\/'.$dossier->id.'\/close"[^>]*data-focus-cancel="0"/s', $htmlComplete);

        // officerA2 (tanpa grant rahasia): TIDAK boleh melihat badge Sedang Dipinjam atau nama/nomor ND-PNJ-1
        $this->actingAs($officerA2)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertDontSee('<i class="bi bi-arrow-left-right me-1"></i>Sedang Dipinjam', false)
            ->assertDontSee('ND-PNJ-1')
            ->assertDontSee('Laporan Dipinjam Rahasia')
            ->assertSee('<i class="bi bi-box-arrow-up-right me-1"></i>Dokumen Keluar', false);
    }

    public function test_a611_v2_neutral_403_on_hidden_sensitive_slot_mutations_before_and_after_revocation_json_and_html(): void
    {
        $ctx = $this->seedTwoUnits();
        $superadmin = $ctx['superadmin'];
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];
        $grants = app(ArchiveGrantService::class);

        $publicItem = $this->registerElectronicItem($officerA, $unitA, $ctx['typeA']->id, 'PUB-V2-1', 'Dokumen Internal V2', 'internal');
        $secretItem = $this->registerElectronicItem($officerA, $unitA, $ctx['typeA']->id, 'SEC-V2-1', 'Dokumen Rahasia V2', 'rahasia');
        $grants->syncUserGrants($secretItem, $officerA, ['view_metadata'], $superadmin);

        $dossier = ArchiveDossier::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Uji Pesan Netral V2',
            'tahun' => 2026,
            'status' => 'aktif',
        ])->assertCreated()->json('data.id'));

        $secretEntry = ArchiveDossierEntry::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.store', $dossier), [
            'expected_label' => 'Slot Rahasia Netral',
            'required' => true,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertCreated()->json('data.id'));

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $secretEntry]), [
            'archive_item_id' => $secretItem->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $neutralMessage = 'Anda tidak memiliki izin untuk melakukan tindakan ini.';

        $assertAllMutationsNeutral403 = function (User $actor) use ($dossier, $secretEntry, $publicItem, $unitA, $headersA, $neutralMessage): void {
            $versionBefore = (int) $dossier->fresh()->lock_version;
            $eventsBefore = ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count();
            $entryBefore = $secretEntry->fresh();

            // 1. JSON Edit, Hapus (remove_slot=1), Tautkan, Lepas Tautan
            $jsonResponses = [
                $this->actingAs($actor)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossiers.entries.update', [$dossier, $secretEntry]), [
                    'expected_label' => 'Ubah Ilegal',
                    'required' => false,
                    'sort_order' => 9,
                    'lock_version' => $versionBefore,
                ]),
                $this->actingAs($actor)->withHeaders($headersA)->deleteJson(route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $secretEntry]), [
                    'remove_slot' => true,
                    'lock_version' => $versionBefore,
                ]),
                $this->actingAs($actor)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $secretEntry]), [
                    'archive_item_id' => $publicItem->id,
                    'lock_version' => $versionBefore,
                ]),
                $this->actingAs($actor)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $secretEntry]), [
                    'lock_version' => $versionBefore,
                ]),
            ];

            foreach ($jsonResponses as $resp) {
                $resp->assertForbidden();
                $msg = (string) $resp->json('message');
                $this->assertSame($neutralMessage, $msg);
                $this->assertStringNotContainsString('tertaut', strtolower($msg));
                $this->assertStringNotContainsString('di luar izin', strtolower($msg));
                $this->assertStringNotContainsString('SEC-V2-1', $msg);
                $this->assertStringNotContainsString('Dokumen Rahasia V2', $msg);
            }

            // 2. HTML/Web Edit, Hapus (remove_slot=1), Tautkan, Lepas Tautan
            $this->flushHeaders();
            $webResponses = [
                $this->actingAs($actor)->patch(route('elabel.dynamic.dossiers.entries.update', [$dossier, $secretEntry]), [
                    '_archive_unit_id' => $unitA->id,
                    'expected_label' => 'Ubah Web Ilegal',
                    'required' => '0',
                    'sort_order' => '9',
                    'lock_version' => $versionBefore,
                ]),
                $this->actingAs($actor)->delete(route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $secretEntry]), [
                    '_archive_unit_id' => $unitA->id,
                    'remove_slot' => '1',
                    'lock_version' => $versionBefore,
                ]),
                $this->actingAs($actor)->post(route('elabel.dynamic.dossiers.entries.link', [$dossier, $secretEntry]), [
                    '_archive_unit_id' => $unitA->id,
                    'archive_item_id' => $publicItem->id,
                    'lock_version' => $versionBefore,
                ]),
                $this->actingAs($actor)->post(route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $secretEntry]), [
                    '_archive_unit_id' => $unitA->id,
                    'lock_version' => $versionBefore,
                ]),
            ];

            foreach ($webResponses as $resp) {
                $resp->assertForbidden();
                $body = (string) $resp->getContent();
                $this->assertStringContainsString('Akses Ditolak', $body);
                $this->assertStringNotContainsString('tertaut', strtolower($body));
                $this->assertStringNotContainsString('di luar izin', strtolower($body));
                $this->assertStringNotContainsString('SEC-V2-1', $body);
                $this->assertStringNotContainsString('Dokumen Rahasia V2', $body);
            }

            // Pastikan data, lock_version, dan jumlah event TIDAK berubah sama sekali
            $this->assertSame($versionBefore, (int) $dossier->fresh()->lock_version);
            $this->assertSame($eventsBefore, ArchiveEvent::where('subject_type', ArchiveDossier::class)->where('subject_id', $dossier->id)->count());
            $this->assertSame($entryBefore->expected_label, $secretEntry->fresh()->expected_label);
            $this->assertSame((int) $entryBefore->archive_item_id, (int) $secretEntry->fresh()->archive_item_id);
        };

        // Kasus A: Petugas tanpa grant sejak awal
        $assertAllMutationsNeutral403($officerA2);

        // Kasus B: Petugas sempat diberi grant lalu dicabut di tengah sesi
        $grants->syncUserGrants($secretItem, $officerA2, ['view_metadata'], $superadmin);
        $this->actingAs($officerA2)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.entries.0.is_linked', true);

        $grants->syncUserGrants($secretItem, $officerA2, [], $superadmin);
        $assertAllMutationsNeutral403($officerA2);

        // Verifikasi kontrak pencegahan race pencarian & perbaikan responsif tablet/mobile di HTML detail
        $this->flushHeaders();
        $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertSee('cancelPendingSearch', false)
            ->assertSee('AbortController', false)
            ->assertSee('reqSeq !== searchSeq', false)
            ->assertSee('syncLinkSubmitState', false)
            ->assertSee('hidden.bs.modal', false)
            ->assertSee('d-lg-none', false)
            ->assertSee('btn-outline-primary', false);
    }
}
