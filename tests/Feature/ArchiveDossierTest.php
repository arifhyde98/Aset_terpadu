<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveDossierEntry;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveItem;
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

        // Menu 04 menampilkan 2 tab saat A6.1 aktif dan skema siap
        $this->actingAs($officer)->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->assertSee('Daftar Dokumen')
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
            ->assertSee('Seluruh Arsip')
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
}
