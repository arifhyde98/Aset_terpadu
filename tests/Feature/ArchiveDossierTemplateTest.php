<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveDossierEntry;
use App\Models\Elabel\Dynamic\ArchiveDossierTemplate;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ArchiveDossierTemplateTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\nTEMPLATE TEST PDF\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.dossier', true);
        config()->set('archives.features.dossier_template', true);
        Storage::fake('local');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedTwoUnits(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $unassigned = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opdUser = User::factory()->create(['role' => UserRole::OPD]);

        $opd = Opd::create(['nama' => 'BPKAD Uji Templat A6.2', 'singkatan' => 'BUT']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-TPL-A',
            'nama' => 'Bidang Aset Uji Templat A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-TPL-B',
            'nama' => 'Bidang Uji Templat B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$officerA->id, $officerA2->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $typeA = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'TPL-A-'.substr(uniqid(), -4),
            'nama' => 'Dokumen Kegiatan A',
            'schema_fields' => [],
        ], $officerA);

        return [
            'superadmin' => $superadmin,
            'officerA' => $officerA,
            'officerA2' => $officerA2,
            'officerB' => $officerB,
            'unassigned' => $unassigned,
            'opdUser' => $opdUser,
            'unitA' => $unitA,
            'unitB' => $unitB,
            'typeA' => $typeA,
            'headersA' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id],
            'headersB' => ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitB->id],
        ];
    }

    private function registerItem(User $actor, ArchiveUnit $unit, int $typeId, string $nomor, string $nama): ArchiveItem
    {
        $headers = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unit->id];

        $resp = $this->actingAs($actor)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $typeId,
            'medium' => 'elektronik',
            'access_level' => 'internal',
            'nomor_dokumen' => $nomor,
            'nama_dokumen' => $nama,
            'tahun_dokumen' => 2026,
            'file' => UploadedFile::fake()->createWithContent(strtolower($nomor).'.pdf', self::PDF),
        ], $headers)->assertCreated();

        return ArchiveItem::findOrFail((int) $resp->json('data.id'));
    }

    public function test_crud_and_deactivation_of_templates_with_audit_trail(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        // Buat 3 contoh templat sintetis pemerintahan
        $createPerjadin = $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Perjalanan Dinas Pengukuran',
            'deskripsi' => 'Standar persyaratan perjalanan dinas pengukuran aset lapangan.',
            'items' => [
                ['expected_label' => 'Surat Perjalanan Dinas', 'required' => true, 'sort_order' => 2],
                ['expected_label' => 'Surat Tugas', 'required' => true, 'sort_order' => 1],
                ['expected_label' => 'Dokumentasi Foto', 'required' => false, 'sort_order' => 3],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.nama', 'Perjalanan Dinas Pengukuran')
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.required_count', 2)
            ->assertJsonPath('data.optional_count', 1)
            ->assertJsonPath('data.items.0.expected_label', 'Surat Tugas')
            ->assertJsonPath('data.items.1.expected_label', 'Surat Perjalanan Dinas')
            ->assertJsonPath('data.items.2.expected_label', 'Dokumentasi Foto');

        $tplPerjadin = ArchiveDossierTemplate::findOrFail((int) $createPerjadin->json('data.id'));
        $this->assertStringStartsWith('TMP-', $tplPerjadin->kode);
        $this->assertSame($unitA->id, $tplPerjadin->unit_id);

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Rapat Koordinasi',
            'deskripsi' => 'Persyaratan rapat koordinasi lintas bidang.',
            'items' => [
                ['expected_label' => 'Undangan Rapat', 'required' => true, 'sort_order' => 1],
                ['expected_label' => 'Daftar Hadir', 'required' => true, 'sort_order' => 2],
                ['expected_label' => 'Notulen Rapat', 'required' => true, 'sort_order' => 3],
                ['expected_label' => 'Foto Rapat', 'required' => false, 'sort_order' => 4],
            ],
        ])->assertCreated();

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Pengadaan Peralatan',
            'deskripsi' => 'Persyaratan pengadaan peralatan kantor.',
            'items' => [
                ['expected_label' => 'KAK', 'required' => true, 'sort_order' => 1],
                ['expected_label' => 'SPK / Kontrak', 'required' => true, 'sort_order' => 2],
                ['expected_label' => 'BAST', 'required' => true, 'sort_order' => 3],
            ],
        ])->assertCreated();

        // Daftar & pratinjau JSON
        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossier-templates.index'))
            ->assertOk()
            ->assertJsonPath('total', 3);

        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossier-templates.show', $tplPerjadin))
            ->assertOk()
            ->assertJsonPath('data.kode', $tplPerjadin->kode)
            ->assertJsonPath('data.items_count', 3);

        // Edit templat (tambah persyaratan & ubah urutan)
        $this->actingAs($officerA)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tplPerjadin), [
            'nama' => 'Perjalanan Dinas Pengukuran (Revisi)',
            'deskripsi' => 'Deskripsi diperbarui.',
            'lock_version' => $tplPerjadin->fresh()->lock_version,
            'items' => [
                ['expected_label' => 'Berita Acara Pengukuran', 'required' => true, 'sort_order' => 4],
                ['expected_label' => 'Surat Tugas', 'required' => true, 'sort_order' => 1],
                ['expected_label' => 'Surat Perjalanan Dinas', 'required' => true, 'sort_order' => 2],
                ['expected_label' => 'Laporan Hasil', 'required' => true, 'sort_order' => 3],
                ['expected_label' => 'Dokumentasi Foto', 'required' => false, 'sort_order' => 5],
            ],
        ])->assertOk()
            ->assertJsonPath('data.lock_version', 2)
            ->assertJsonPath('data.required_count', 4)
            ->assertJsonPath('data.optional_count', 1)
            ->assertJsonPath('data.items.3.expected_label', 'Berita Acara Pengukuran');

        // Nonaktifkan templat
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.deactivate', $tplPerjadin), [
            'lock_version' => $tplPerjadin->fresh()->lock_version,
        ])->assertOk()
            ->assertJsonPath('data.active', false)
            ->assertJsonPath('data.lock_version', 3);

        // Nonaktifkan ulang dan edit setelah nonaktif -> ditolak 409
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.deactivate', $tplPerjadin), [
            'lock_version' => $tplPerjadin->fresh()->lock_version,
        ])->assertStatus(409);

        $this->actingAs($officerA)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tplPerjadin), [
            'nama' => 'Coba Edit Nonaktif',
            'lock_version' => $tplPerjadin->fresh()->lock_version,
            'items' => [['expected_label' => 'Surat Tugas', 'required' => true, 'sort_order' => 1]],
        ])->assertStatus(409);

        // Audit trail tercatat lengkap
        $actions = ArchiveEvent::query()
            ->where('subject_type', ArchiveDossierTemplate::class)
            ->where('subject_id', $tplPerjadin->id)
            ->pluck('action')
            ->all();
        $this->assertContains('dossier_template_created', $actions);
        $this->assertContains('dossier_template_updated', $actions);
        $this->assertContains('dossier_template_deactivated', $actions);
    }

    public function test_create_dossier_manual_and_from_template_snapshot_protection_and_completeness(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        // 1. Buat berkas MANUAL tetap berfungsi normal (0 persyaratan, Belum Dinilai)
        $manualResp = $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Manual Biasa',
            'tahun' => 2026,
            'status' => 'aktif',
            'creation_mode' => 'manual',
        ])->assertCreated();
        $manualDossier = ArchiveDossier::findOrFail((int) $manualResp->json('data.id'));
        $this->assertSame(0, $manualDossier->entries()->count());

        // 2. Buat templat aktif
        $tpl = ArchiveDossierTemplate::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Perjalanan Dinas Pengukuran',
            'deskripsi' => 'Templat standar perjadin pengukuran.',
            'items' => [
                ['expected_label' => 'Surat Tugas', 'required' => true, 'sort_order' => 1],
                ['expected_label' => 'SPD', 'required' => true, 'sort_order' => 2],
                ['expected_label' => 'Laporan Hasil', 'required' => true, 'sort_order' => 3],
                ['expected_label' => 'Dokumentasi Foto', 'required' => false, 'sort_order' => 4],
            ],
        ])->assertCreated()->json('data.id'));

        // 3. Buat Berkas Kegiatan menggunakan templat
        $fromTplResp = $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Perjadin Pengukuran Dampelas 2026',
            'tahun' => 2026,
            'status' => 'aktif',
            'creation_mode' => 'template',
            'template_id' => $tpl->id,
            'template_lock_version' => $tpl->lock_version,
        ])->assertCreated();
        $dossier = ArchiveDossier::findOrFail((int) $fromTplResp->json('data.id'));

        // Verifikasi snapshot persyaratan persis, tanpa dokumen/tautan
        $entries = $dossier->entries()->orderBy('sort_order')->orderBy('id')->get();
        $this->assertCount(4, $entries);
        $this->assertSame(['Surat Tugas', 'SPD', 'Laporan Hasil', 'Dokumentasi Foto'], $entries->pluck('expected_label')->all());
        $this->assertSame([true, true, true, false], $entries->map(fn ($e) => (bool) $e->required)->all());
        $this->assertSame([1, 2, 3, 4], $entries->pluck('sort_order')->all());
        $this->assertTrue($entries->every(fn ($e) => $e->archive_item_id === null));

        // Audit trail mencatat asal templat beserta versi sumbernya
        $createdEvent = ArchiveEvent::query()
            ->where('subject_type', ArchiveDossier::class)
            ->where('subject_id', $dossier->id)
            ->where('action', 'dossier_created')
            ->firstOrFail();
        $this->assertSame('template', $createdEvent->new_data['creation_mode'] ?? null);
        $this->assertSame($tpl->id, $createdEvent->new_data['source_template_id'] ?? null);
        $this->assertSame(1, $createdEvent->new_data['source_template_lock_version'] ?? null);
        $this->assertSame(4, $createdEvent->new_data['snapshot_entries_count'] ?? null);

        // 4. Ubah & nonaktifkan templat -> berkas yang sudah dibuat HARUS tetap utuh (snapshot)
        $this->actingAs($officerA)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tpl), [
            'nama' => 'Templat Berubah Total',
            'lock_version' => $tpl->fresh()->lock_version,
            'items' => [
                ['expected_label' => 'Hanya Satu Syarat Baru', 'required' => true, 'sort_order' => 1],
            ],
        ])->assertOk();

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.deactivate', $tpl), [
            'lock_version' => $tpl->fresh()->lock_version,
        ])->assertOk();

        $entriesAfterTplChange = $dossier->entries()->orderBy('sort_order')->orderBy('id')->get();
        $this->assertCount(4, $entriesAfterTplChange);
        $this->assertSame(['Surat Tugas', 'SPD', 'Laporan Hasil', 'Dokumentasi Foto'], $entriesAfterTplChange->pluck('expected_label')->all());

        // 5. Penolakan penggunaan templat nonaktif untuk kegiatan baru (409)
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Kegiatan Pakai Templat Nonaktif',
            'tahun' => 2026,
            'status' => 'aktif',
            'creation_mode' => 'template',
            'template_id' => $tpl->id,
            'template_lock_version' => $tpl->fresh()->lock_version,
        ])->assertStatus(409);

        // 6. Progres kelengkapan berjalan akurat pada berkas hasil templat
        $doc1 = $this->registerItem($officerA, $unitA, $ctx['typeA']->id, 'ST-TPL-1', 'Surat Tugas Dampelas');
        $docOpt = $this->registerItem($officerA, $unitA, $ctx['typeA']->id, 'FOTO-TPL-1', 'Foto Lapangan');

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entriesAfterTplChange[0]]), [
            'archive_item_id' => $doc1->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.entries.link', [$dossier, $entriesAfterTplChange[3]]), [
            'archive_item_id' => $docOpt->id,
            'lock_version' => $dossier->fresh()->lock_version,
        ])->assertOk();

        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossiers.show', $dossier))
            ->assertOk()
            ->assertJsonPath('data.progress.required_total', 3)
            ->assertJsonPath('data.progress.required_fulfilled', 1)
            ->assertJsonPath('data.progress.percent', 33);
    }

    public function test_cross_unit_isolation_unauthorized_users_and_role_boundaries(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerB = $ctx['officerB'];
        $unassigned = $ctx['unassigned'];
        $opdUser = $ctx['opdUser'];
        $headersA = $ctx['headersA'];
        $headersB = $ctx['headersB'];

        $tplA = ArchiveDossierTemplate::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Templat Unit A',
            'items' => [['expected_label' => 'Surat Tugas', 'required' => true, 'sort_order' => 1]],
        ])->assertCreated()->json('data.id'));

        // Unit B tidak dapat melihat, mengubah, menonaktifkan, atau menggunakan templat Unit A
        $this->actingAs($officerB)->withHeaders($headersB)->getJson(route('elabel.dynamic.dossier-templates.show', $tplA))->assertForbidden();
        $this->actingAs($officerB)->withHeaders($headersB)->patchJson(route('elabel.dynamic.dossier-templates.update', $tplA), [
            'nama' => 'Serangan Unit B',
            'lock_version' => $tplA->lock_version,
            'items' => [['expected_label' => 'X', 'required' => true, 'sort_order' => 1]],
        ])->assertForbidden();
        $this->actingAs($officerB)->withHeaders($headersB)->postJson(route('elabel.dynamic.dossier-templates.deactivate', $tplA), [
            'lock_version' => $tplA->lock_version,
        ])->assertForbidden();
        $this->actingAs($officerB)->withHeaders($headersB)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Coba Pakai Templat Unit A',
            'tahun' => 2026,
            'creation_mode' => 'template',
            'template_id' => $tplA->id,
            'template_lock_version' => $tplA->lock_version,
        ])->assertForbidden();

        // Petugas tanpa penugasan ditolak 403; user OPD ditolak oleh CheckRole (redirect ke home dengan error)
        $this->actingAs($unassigned)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossier-templates.index'))->assertForbidden();
        $this->flushHeaders();
        $this->actingAs($opdUser)->get(route('elabel.dynamic.dossier-templates.index'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');
    }

    public function test_optimistic_locking_and_transactional_rollback_on_snapshot_failure(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $headersA = $ctx['headersA'];

        $tpl = ArchiveDossierTemplate::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Templat Uji Konflik',
            'items' => [
                ['expected_label' => 'Syarat 1', 'required' => true, 'sort_order' => 1],
                ['expected_label' => 'Syarat 2', 'required' => true, 'sort_order' => 2],
            ],
        ])->assertCreated()->json('data.id'));

        $v1 = (int) $tpl->lock_version;

        // officerA2 memperbarui lebih dulu -> v2
        $this->actingAs($officerA2)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tpl), [
            'nama' => 'Templat Versi B',
            'lock_version' => $v1,
            'items' => [['expected_label' => 'Syarat B', 'required' => true, 'sort_order' => 1]],
        ])->assertOk();

        // officerA mencoba update & deactivate dengan v1 usang -> 409
        $this->actingAs($officerA)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tpl), [
            'nama' => 'Timpa Usang A',
            'lock_version' => $v1,
            'items' => [['expected_label' => 'Syarat A', 'required' => true, 'sort_order' => 1]],
        ])->assertStatus(409);

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.deactivate', $tpl), [
            'lock_version' => $v1,
        ])->assertStatus(409);

        // Missing lock_version -> 422
        $this->actingAs($officerA)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tpl), [
            'nama' => 'Tanpa Versi',
            'items' => [['expected_label' => 'Syarat A', 'required' => true, 'sort_order' => 1]],
        ])->assertUnprocessable();

        $this->assertSame('Templat Versi B', $tpl->fresh()->nama);
        $this->assertTrue($tpl->fresh()->isActive());

        // Simulasi kegagalan di tengah snapshot -> seluruh transaksi pembuatan berkas HARUS rollback
        $dossiersBefore = ArchiveDossier::count();
        $entriesBefore = ArchiveDossierEntry::count();
        $eventsBefore = ArchiveEvent::count();

        ArchiveDossierEntry::creating(static function (): void {
            throw new RuntimeException('Simulasi gagal snapshot entri');
        });

        try {
            $this->withoutExceptionHandling();
            $this->expectException(RuntimeException::class);
            $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
                'nama' => 'Berkas Harus Rollback',
                'tahun' => 2026,
                'creation_mode' => 'template',
                'template_id' => $tpl->id,
                'template_lock_version' => $tpl->fresh()->lock_version,
            ]);
        } finally {
            ArchiveDossierEntry::flushEventListeners();
            $this->withExceptionHandling();
        }

        $this->assertSame($dossiersBefore, ArchiveDossier::count());
        $this->assertSame($entriesBefore, ArchiveDossierEntry::count());
        $this->assertSame($eventsBefore, ArchiveEvent::count());
    }

    public function test_feature_flag_off_and_on_plus_pre_a62_schema_compatibility_and_ui_guidance(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $headersA = $ctx['headersA'];

        // 1. Saat feature flag A6.2 OFF -> rute templat 404, UI daftar berkas sembunyikan opsi templat, manual tetap jalan
        config()->set('archives.features.dossier_template', false);

        $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossier-templates.index'))
            ->assertNotFound();

        $this->flushHeaders();
        $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->assertDontSee(route('elabel.dynamic.dossier-templates.index'), false)
            ->assertDontSee('Gunakan Templat');

        // 2. Saat feature flag A6.2 ON -> halaman templat tampil dengan panduan, empty state A/B, & tab Templat di daftar berkas
        config()->set('archives.features.dossier_template', true);

        $this->actingAs($officerA)->get(route('elabel.dynamic.dossier-templates.index'))
            ->assertOk()
            ->assertSee('Templat Berkas Kegiatan')
            ->assertSee('Panduan Templat')
            ->assertSee('Belum Ada Templat Berkas Kegiatan pada Unit Ini')
            ->assertSee('Perjalanan Dinas Pengukuran')
            ->assertSee('Rapat Koordinasi')
            ->assertSee('Pengadaan Peralatan')
            ->assertSee('Buat Templat Pertama');

        $this->actingAs($officerA)->get(route('elabel.dynamic.dossier-templates.index', ['q' => 'TIDAK-ADA']))
            ->assertOk()
            ->assertSee('Tidak Ditemukan Templat')
            ->assertSee('Atur Ulang Filter');

        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Rapat Koordinasi',
            'items' => [['expected_label' => 'Undangan Rapat', 'required' => true, 'sort_order' => 1]],
        ])->assertCreated();

        $this->flushHeaders();
        $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->assertSee('Templat Berkas Kegiatan')
            ->assertSee(route('elabel.dynamic.dossier-templates.index'), false)
            ->assertSee('Buat Manual')
            ->assertSee('Gunakan Templat')
            ->assertSee('Pratinjau Persyaratan Templat')
            ->assertSee('Rapat Koordinasi');
    }

    public function test_pre_a62_schema_compatibility_does_not_break_a61(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $headersA = $ctx['headersA'];

        $fakePreA62Readiness = new class extends ArchiveSchemaReadiness
        {
            public function missingForDossierTemplate(): array
            {
                return ['archive_dossier_templates', 'archive_dossier_template_items'];
            }
        };
        $this->app->bind(ArchiveSchemaReadiness::class, static fn () => $fakePreA62Readiness);

        try {
            $this->assertTrue($fakePreA62Readiness->isDossierReady());
            $this->assertFalse($fakePreA62Readiness->isDossierTemplateReady());

            $this->actingAs($officerA)->withHeaders($headersA)->getJson(route('elabel.dynamic.dossier-templates.index'))
                ->assertStatus(503);

            $this->flushHeaders();
            $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.index'))
                ->assertOk()
                ->assertDontSee(route('elabel.dynamic.dossier-templates.index'), false)
                ->assertDontSee('Gunakan Templat');
        } finally {
            $this->app->scoped(ArchiveSchemaReadiness::class);
        }
    }

    public function test_v2_template_preview_lock_version_conflict_and_strict_manual_mode_enforcement(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        $tpl = ArchiveDossierTemplate::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Templat Uji Pratinjau V2',
            'items' => [
                ['expected_label' => 'Syarat 1', 'required' => true, 'sort_order' => 1],
                ['expected_label' => 'Syarat 2', 'required' => true, 'sort_order' => 2],
                ['expected_label' => 'Syarat 3', 'required' => true, 'sort_order' => 3],
                ['expected_label' => 'Syarat 4', 'required' => false, 'sort_order' => 4],
            ],
        ])->assertCreated()->json('data.id'));

        $previewVersion = (int) $tpl->lock_version; // 1

        // Petugas B (officerA2) mengubah templat menjadi v2 (1 persyaratan Baru B)
        $this->actingAs($officerA2)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tpl), [
            'nama' => 'Templat Uji Pratinjau V2',
            'lock_version' => $previewVersion,
            'items' => [
                ['expected_label' => 'Baru B', 'required' => true, 'sort_order' => 1],
            ],
        ])->assertOk()->assertJsonPath('data.lock_version', 2);

        $dossiersBefore = ArchiveDossier::count();
        $entriesBefore = ArchiveDossierEntry::count();
        $eventsBefore = ArchiveEvent::count();

        // 1. Petugas A submit JSON dengan versi pratinjau usang (v1) -> 409, nol berkas/entri/event
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Berkas Versi Usang',
            'tahun' => 2026,
            'creation_mode' => 'template',
            'template_id' => $tpl->id,
            'template_lock_version' => $previewVersion,
        ])->assertStatus(409);

        $this->assertSame($dossiersBefore, ArchiveDossier::count());
        $this->assertSame($entriesBefore, ArchiveDossierEntry::count());
        $this->assertSame($eventsBefore, ArchiveEvent::count());

        // 2. Versi hilang / tidak valid pada mode template -> 422
        foreach ([null, '', 0, -1, 'abc', [2]] as $badVer) {
            $payload = [
                'nama' => 'Berkas Versi Invalid',
                'tahun' => 2026,
                'creation_mode' => 'template',
                'template_id' => $tpl->id,
            ];
            if ($badVer !== null) {
                $payload['template_lock_version'] = $badVer;
            }
            $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('template_lock_version');
        }

        // 3. Submit web dengan versi pratinjau usang -> redirect ke index dengan pesan & TIDAK menimpa versi lama otomatis
        $this->flushHeaders();
        $this->actingAs($officerA)
            ->from(route('elabel.dynamic.dossiers.index'))
            ->post(route('elabel.dynamic.dossiers.store'), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'create_dossier',
                'nama' => 'Berkas Web Usang',
                'tahun' => 2026,
                'status' => 'aktif',
                'creation_mode' => 'template',
                'template_id' => $tpl->id,
                'template_lock_version' => $previewVersion,
            ])
            ->assertRedirect(route('elabel.dynamic.dossiers.index'))
            ->assertSessionHasErrors('template_lock_version');

        $htmlAfterConflict = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossiers.index'))
            ->assertOk()
            ->assertSee('Pratinjau Templat Telah Berubah')
            ->assertSee('Gunakan Pratinjau Terbaru')
            ->getContent();
        $this->assertMatchesRegularExpression('/id="create-template-lock-version"[^>]*value="1"/', $htmlAfterConflict);

        // 4. Setelah meninjau ulang dan mengirim versi terbaru (v2) -> 201 & menyalin Baru B + mencatat source_template_lock_version=2
        $okResp = $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Berkas Sesudah Tinjau Ulang',
            'tahun' => 2026,
            'creation_mode' => 'template',
            'template_id' => $tpl->id,
            'template_lock_version' => 2,
        ])->assertCreated();
        $okDossier = ArchiveDossier::findOrFail((int) $okResp->json('data.id'));
        $this->assertSame(['Baru B'], $okDossier->entries()->pluck('expected_label')->all());
        $okEvent = ArchiveEvent::where('subject_type', ArchiveDossier::class)
            ->where('subject_id', $okDossier->id)
            ->where('action', 'dossier_created')
            ->firstOrFail();
        $this->assertSame(2, $okEvent->new_data['source_template_lock_version'] ?? null);

        // 5. Penegakan mode manual ketat di server: manual + template_id / template_lock_version -> 422
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Manual Bertentangan',
            'tahun' => 2026,
            'creation_mode' => 'manual',
            'template_id' => $tpl->id,
            'template_lock_version' => 2,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['template_id', 'template_lock_version']);

        // Mode kosong + template_id -> 422
        $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Tanpa Mode Tapi Ada Templat',
            'tahun' => 2026,
            'template_id' => $tpl->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('template_id');

        // Kompatibilitas A6.1 (tanpa mode, tanpa templat) & form manual dengan kolom kosong -> 201 (0 entri)
        $compat = $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Manual Kompatibel A6.1',
            'tahun' => 2026,
        ])->assertCreated();
        $this->assertSame(0, ArchiveDossier::findOrFail((int) $compat->json('data.id'))->entries()->count());

        $emptyFieldsManual = $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossiers.store'), [
            'nama' => 'Manual Kolom Kosong',
            'tahun' => 2026,
            'creation_mode' => 'manual',
            'template_id' => '',
            'template_lock_version' => '',
        ])->assertCreated();
        $this->assertSame(0, ArchiveDossier::findOrFail((int) $emptyFieldsManual->json('data.id'))->entries()->count());
    }

    public function test_v2_template_edit_validation_recovery_stale_version_guard_and_row_limit(): void
    {
        $ctx = $this->seedTwoUnits();
        $officerA = $ctx['officerA'];
        $officerA2 = $ctx['officerA2'];
        $unitA = $ctx['unitA'];
        $headersA = $ctx['headersA'];

        $tpl = ArchiveDossierTemplate::findOrFail((int) $this->actingAs($officerA)->withHeaders($headersA)->postJson(route('elabel.dynamic.dossier-templates.store'), [
            'nama' => 'Templat Asli Edit',
            'deskripsi' => 'Deskripsi Asli',
            'items' => [
                ['expected_label' => 'Syarat Lama', 'required' => true, 'sort_order' => 1],
            ],
        ])->assertCreated()->json('data.id'));

        $this->flushHeaders();

        // 1. Validasi gagal dengan lock_version cocok -> modal edit pulih lengkap (action, deskripsi, Draft One opsional urutan 5, versi 1)
        $this->actingAs($officerA)
            ->from(route('elabel.dynamic.dossier-templates.index'))
            ->patch(route('elabel.dynamic.dossier-templates.update', $tpl), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_template',
                '_form_template_id' => $tpl->id,
                'lock_version' => 1,
                'nama' => '', // sengaja gagal validasi
                'deskripsi' => 'Deskripsi Draf Petugas A',
                'items' => [
                    ['expected_label' => 'Draft One', 'required' => '0', 'sort_order' => '5'],
                ],
            ])
            ->assertRedirect(route('elabel.dynamic.dossier-templates.index'))
            ->assertSessionHasErrors('nama');

        $htmlRecovered = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossier-templates.index'))
            ->assertOk()
            ->assertSee('Draft One')
            ->assertSee('Deskripsi Draf Petugas A')
            ->assertSee(route('elabel.dynamic.dossier-templates.update', $tpl), false)
            ->assertSee('MAX_TEMPLATE_ITEMS = 50', false)
            ->assertSee('Batas maksimal 50 persyaratan per templat telah tercapai.')
            ->assertDontSee('Versi data templat sebelumnya sudah kedaluwarsa atau tidak valid.')
            ->getContent();

        $this->assertMatchesRegularExpression('/id="editTemplateLockVersion"[^>]*value="1"/', $htmlRecovered);
        $this->assertMatchesRegularExpression('/id="editTemplateItemsBody".*?value="Draft One".*?value="0"\s+selected.*?value="5"/s', $htmlRecovered);
        // Tidak mencampur data ke modal buat
        $this->assertMatchesRegularExpression('/id="tpl-create-deskripsi"[^>]*><\/textarea>/', $htmlRecovered);

        // 2. Jika petugas lain memperbarui templat ke v2 lalu validasi A gagal dengan v1 usang -> JANGAN timpa v2 dengan draf usang!
        $this->actingAs($officerA2)->withHeaders($headersA)->patchJson(route('elabel.dynamic.dossier-templates.update', $tpl), [
            'nama' => 'Templat Mutakhir B',
            'deskripsi' => 'Deskripsi Mutakhir B',
            'lock_version' => 1,
            'items' => [
                ['expected_label' => 'Syarat Mutakhir B', 'required' => true, 'sort_order' => 1],
            ],
        ])->assertOk()->assertJsonPath('data.lock_version', 2);

        $this->flushHeaders();
        $this->actingAs($officerA)
            ->from(route('elabel.dynamic.dossier-templates.index'))
            ->patch(route('elabel.dynamic.dossier-templates.update', $tpl), [
                '_archive_unit_id' => $unitA->id,
                '_form_context' => 'edit_template',
                '_form_template_id' => $tpl->id,
                'lock_version' => 1, // usang!
                'nama' => '',
                'deskripsi' => 'Draf Usang A',
                'items' => [
                    ['expected_label' => 'Baris Usang A', 'required' => '0', 'sort_order' => '9'],
                ],
            ])
            ->assertRedirect(route('elabel.dynamic.dossier-templates.index'))
            ->assertSessionHasErrors('nama');

        $htmlStale = (string) $this->actingAs($officerA)->get(route('elabel.dynamic.dossier-templates.index'))
            ->assertOk()
            ->assertSee('Versi data templat sebelumnya sudah kedaluwarsa atau tidak valid.')
            ->assertSee('Syarat Mutakhir B')
            ->assertDontSee('Baris Usang A')
            ->assertDontSee('Draf Usang A')
            ->getContent();

        $this->assertMatchesRegularExpression('/id="editTemplateLockVersion"[^>]*value="2"/', $htmlStale);
    }
}
