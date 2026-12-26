<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRetentionReview;
use App\Models\Elabel\Dynamic\ArchiveRetentionRule;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveRetentionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.features.reports', true);
        config()->set('archives.features.retention', true);
        Storage::fake('local');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedRetentionContext(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $officerA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerA2 = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $officerB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD Uji Retensi', 'singkatan' => 'BPKAD-RET']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-RET-A',
            'nama' => 'Bidang Aset Retensi A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-RET-B',
            'nama' => 'Bidang Keuangan Retensi B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$admin->id, $officerA->id, $officerA2->id], $superadmin);
        $unitService->syncMembers($unitB, [$officerB->id], $superadmin);

        $typeService = app(ArchiveTypeVersionService::class);
        $typeA = $typeService->createType($unitA, [
            'kode' => 'RET-A-'.substr(uniqid(), -4),
            'nama' => 'Arsip Uji Retensi',
            'schema_fields' => [],
        ], $officerA);

        $roomA = ArchiveRoom::create(['unit_id' => $unitA->id, 'kode' => 'R-RET-01', 'nama' => 'Ruang Retensi', 'active' => true]);
        $rackA = ArchiveRack::create(['room_id' => $roomA->id, 'kode' => 'RK-RET-01', 'levels' => 4, 'active' => true]);
        $boxA = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'rack_id' => $rackA->id,
            'shelf_no' => 1,
            'nomor_box' => 'BOX-RET-01',
            'barcode_code' => 'BC-RET-01',
            'kapasitas_maksimal' => 10,
            'active' => true,
        ]);

        return [
            'superadmin' => $superadmin,
            'admin' => $admin,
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

    public function test_feature_flag_off_blocks_routes_and_hides_integration_tabs(): void
    {
        $ctx = $this->seedRetentionContext();

        config()->set('archives.features.retention', false);
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.retention-rules.index'))->assertNotFound();
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.retention-reviews.index'))->assertNotFound();

        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertDontSee('Aturan Retensi (JRA)');
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.reports.items'))
            ->assertOk()
            ->assertDontSee('Tinjauan Retensi');

        config()->set('archives.features.retention', true);
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->assertSee('Aturan Retensi (JRA)');
        $this->actingAs($ctx['officerA'])->get(route('elabel.dynamic.reports.items'))
            ->assertOk()
            ->assertSee('Tinjauan Retensi');
    }

    public function test_rule_versioning_approval_gate_and_evaluation_skips_unapproved(): void
    {
        $ctx = $this->seedRetentionContext();

        $item = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-RET-01',
            'nomor_dokumen' => 'RET-01',
            'nama_dokumen' => 'Dokumen Retensi 01',
            'tahun_dokumen' => 2020,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'created_by' => $ctx['officerA']->id,
        ]);

        // 1. Admin Arsip membuat aturan v1 (otomatis draft, tidak langsung approved)
        $ruleV1Id = (int) $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-rules.store'), [
                'archive_type_id' => $ctx['typeA']->id,
                'basis' => 'Simulasi JRA v1',
                'trigger_event' => 'tahun_dokumen',
                'active_months' => 12,
                'inactive_months' => 12,
                'final_disposition' => 'musnah',
                'approve_now' => true,
            ])->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.is_approved', false)
            ->json('data.id');

        // 2. Admin Arsip ditolak 403 saat mencoba mengesahkan aturan
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-rules.approve', $ruleV1Id))
            ->assertForbidden();

        // 3. Evaluasi saat belum ada aturan disahkan -> skipped_no_rule = 1, 0 review dibuat
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.evaluate'))
            ->assertOk()
            ->assertJsonPath('summary.created_count', 0)
            ->assertJsonPath('summary.skipped_no_rule', 1);

        // 4. Admin mengesahkan v1 -> evaluasi berhasil membuat review
        $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-rules.approve', $ruleV1Id))
            ->assertOk()
            ->assertJsonPath('data.is_approved', true);

        // 5. Buat aturan v2 oleh superadmin (pilih unit aktif dulu karena superadmin punya akses ke 2 unit)
        $this->actingAs($ctx['superadmin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $ctx['unitA']->id])
            ->assertOk();

        $this->actingAs($ctx['superadmin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-rules.store'), [
                'archive_type_id' => $ctx['typeA']->id,
                'basis' => 'Simulasi JRA v2',
                'trigger_event' => 'exited_at',
                'active_months' => 24,
                'inactive_months' => 24,
                'final_disposition' => 'permanen',
                'approve_now' => true,
            ])->assertCreated()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.is_approved', true);

        $this->assertSame(2, ArchiveRetentionRule::where('archive_type_id', $ctx['typeA']->id)->count());

        // Karena v2 memakai trigger exited_at sementara item belum keluar -> skipped_no_trigger = 1
        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.evaluate'))
            ->assertOk()
            ->assertJsonPath('summary.skipped_no_trigger', 1);
    }

    public function test_lifecycle_hold_blocks_decision_lock_conflict_evidence_and_intact_item(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);
        Carbon::setTestNow(Carbon::create(2026, 12, 25, 10, 0, 0, 'Asia/Makassar'));

        try {
            $ctx = $this->seedRetentionContext();

            // Tahun 2026: aktif 24 bln (inaktif 2028) -> status aktif
            $itemAktif = ArchiveItem::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
                'archive_box_id' => $ctx['boxA']->id,
                'register_no' => 'REG-ST-AKTIF',
                'nomor_dokumen' => 'ST-AKTIF',
                'nama_dokumen' => 'Dokumen Aktif',
                'tahun_dokumen' => 2026,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'created_by' => $ctx['officerA']->id,
            ]);

            // Tahun 2024: aktif 24 bln (inaktif 2026-01-01), inaktif 24 bln (due 2028-01-01) -> status inaktif
            $itemInaktif = ArchiveItem::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
                'archive_box_id' => $ctx['boxA']->id,
                'register_no' => 'REG-ST-INAKTIF',
                'nomor_dokumen' => 'ST-INAKTIF',
                'nama_dokumen' => 'Dokumen Inaktif',
                'tahun_dokumen' => 2024,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'created_by' => $ctx['officerA']->id,
            ]);

            // Tahun 2020: aktif 24 bln (2022), inaktif 24 bln (due 2024) -> status usulan
            $itemUsulan = ArchiveItem::create([
                'unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
                'archive_box_id' => $ctx['boxA']->id,
                'register_no' => 'REG-ST-USULAN',
                'nomor_dokumen' => 'ST-USULAN',
                'nama_dokumen' => 'Dokumen Usulan',
                'tahun_dokumen' => 2020,
                'medium' => 'fisik',
                'access_level' => 'internal',
                'lifecycle' => 'aktif',
                'created_by' => $ctx['officerA']->id,
            ]);

            $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-rules.store'), [
                    'archive_type_id' => $ctx['typeA']->id,
                    'basis' => 'JRA Uji Siklus',
                    'trigger_event' => 'tahun_dokumen',
                    'active_months' => 24,
                    'inactive_months' => 24,
                    'final_disposition' => 'musnah',
                    'approve_now' => true,
                ])->assertCreated();

            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.evaluate'))
                ->assertOk()
                ->assertJsonPath('summary.created_count', 3);

            $reviewsRes = $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->getJson(route('elabel.dynamic.retention-reviews.index'))
                ->assertOk()
                ->assertJsonPath('counts.aktif', 1)
                ->assertJsonPath('counts.inaktif', 1)
                ->assertJsonPath('counts.usulan', 1);

            $usulanRev = ArchiveRetentionReview::where('archive_item_id', $itemUsulan->id)->firstOrFail();

            // 1. Lock version konflik (409) saat hold
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.hold', $usulanRev->id), [
                    'hold_reason' => 'Sengketa',
                    'lock_version' => 99,
                ])->assertStatus(409);

            // 2. Hold sah -> lock_version naik ke 2
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.hold', $usulanRev->id), [
                    'hold_reason' => 'Sedang diperiksa BPK',
                    'lock_version' => 1,
                ])->assertOk()
                ->assertJsonPath('data.status', 'ditahan')
                ->assertJsonPath('data.lock_version', 2);

            // Versi JRA baru tidak boleh melewati penahanan pada dokumen yang sama.
            $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-rules.store'), [
                    'archive_type_id' => $ctx['typeA']->id,
                    'basis' => 'JRA Uji Siklus',
                    'trigger_event' => 'tahun_dokumen',
                    'active_months' => 24,
                    'inactive_months' => 24,
                    'final_disposition' => 'musnah',
                    'approve_now' => true,
                ])->assertCreated();

            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.evaluate'))
                ->assertOk()
                ->assertJsonPath('summary.created_count', 3);

            $nextReview = ArchiveRetentionReview::where('archive_item_id', $itemUsulan->id)->latest('id')->firstOrFail();
            $this->assertNotEquals($nextReview->id, $usulanRev->id);
            $this->postJson(route('elabel.dynamic.retention-reviews.decision', $nextReview->id), [
                'decision' => 'usulkan_musnah',
                'lock_version' => 1,
            ])->assertStatus(422);
            $this->assertTrue($usulanRev->fresh()->isHeld());

            // 3. Hold memblokir keputusan -> 422
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.decision', $usulanRev->id), [
                    'decision' => 'usulkan_musnah',
                    'lock_version' => 2,
                ])->assertStatus(422);

            // 4. Release hold dengan lock_version usang -> 409, lalu lock_version 2 -> OK (kembali ke usulan)
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.release-hold', $usulanRev->id), ['lock_version' => 1])
                ->assertStatus(409);

            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.release-hold', $usulanRev->id), ['lock_version' => 2])
                ->assertOk()
                ->assertJsonPath('data.status', 'usulan')
                ->assertJsonPath('data.lock_version', 3);

            // 5. Catat keputusan dengan upload bukti PDF privat
            $evidence = UploadedFile::fake()->createWithContent('ba-pemusnahan.pdf', "%PDF-1.4\n%bukti\n");
            $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
                ->postJson(route('elabel.dynamic.retention-reviews.decision', $usulanRev->id), [
                    'decision' => 'usulkan_musnah',
                    'decision_notes' => 'Disetujui masuk daftar usulan musnah',
                    'lock_version' => 3,
                    'evidence' => $evidence,
                ])->assertOk()
                ->assertJsonPath('data.status', 'diputuskan')
                ->assertJsonPath('data.has_evidence', true)
                ->assertJsonPath('data.decided_at_wita', '2026-12-25 10:00:00');

            // Unduh bukti berhasil
            $this->flushHeaders();
            $this->actingAs($ctx['officerA'])
                ->get(route('elabel.dynamic.retention-reviews.evidence', $usulanRev->id))
                ->assertOk();

            // Item induk tetap utuh (tidak dihapus/dipindah)
            $this->assertDatabaseHas('archive_items', [
                'id' => $itemUsulan->id,
                'unit_id' => $ctx['unitA']->id,
                'lifecycle' => 'aktif',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_sensitive_privacy_u08_cross_unit_and_non_flash_alerts(): void
    {
        $ctx = $this->seedRetentionContext();

        ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-RET-PUB',
            'nomor_dokumen' => 'RET-PUB',
            'nama_dokumen' => 'Dokumen Retensi Publik',
            'tahun_dokumen' => 2020,
            'medium' => 'fisik',
            'access_level' => 'internal',
            'lifecycle' => 'aktif',
            'created_by' => $ctx['officerA']->id,
        ]);

        $secretItem = ArchiveItem::create([
            'unit_id' => $ctx['unitA']->id,
            'archive_type_id' => $ctx['typeA']->id,
            'archive_type_version_id' => $ctx['typeA']->latestVersion->id,
            'archive_box_id' => $ctx['boxA']->id,
            'register_no' => 'REG-RET-SEC',
            'nomor_dokumen' => 'RET-SEC',
            'nama_dokumen' => 'Dokumen Retensi Rahasia',
            'tahun_dokumen' => 2020,
            'medium' => 'fisik',
            'access_level' => 'rahasia',
            'lifecycle' => 'aktif',
            'created_by' => $ctx['officerA']->id,
        ]);

        $this->actingAs($ctx['admin'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-rules.store'), [
                'archive_type_id' => $ctx['typeA']->id,
                'basis' => 'JRA Uji Privasi',
                'trigger_event' => 'tahun_dokumen',
                'active_months' => 12,
                'inactive_months' => 12,
                'final_disposition' => 'permanen',
                'approve_now' => true,
            ])->assertCreated();

        // officerA2 tanpa grant tidak boleh melihat atau mengevaluasi dokumen sensitif (nol kebocoran hitungan)
        $this->actingAs($ctx['officerA2'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.evaluate'))
            ->assertOk()
            ->assertJsonPath('summary.evaluated_total', 1)
            ->assertJsonPath('summary.created_count', 1);

        // Beri grant view_metadata kepada officerA agar dapat mengevaluasi dokumen sensitif tersebut
        app(ArchiveGrantService::class)->syncUserGrants($secretItem, $ctx['officerA'], ['view_metadata'], $ctx['superadmin']);

        $this->actingAs($ctx['officerA'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.evaluate'))
            ->assertOk()
            ->assertJsonPath('summary.evaluated_total', 2)
            ->assertJsonPath('summary.created_count', 1);

        $secretRev = ArchiveRetentionReview::where('archive_item_id', $secretItem->id)->firstOrFail();

        // officerA2 tanpa grant view_metadata tidak melihat secretItem di daftar & hitungan = 1
        $resBefore = $this->actingAs($ctx['officerA2'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.retention-reviews.index'))
            ->assertOk()
            ->assertJsonPath('counts.total', 1)
            ->assertJsonPath('counts.usulan', 1);
        $this->assertStringNotContainsString('Dokumen Retensi Rahasia', $resBefore->getContent());

        // officerA2 ditolak 403 saat mencoba hold / decision pada secretRev
        $this->actingAs($ctx['officerA2'])->withHeaders($ctx['headersA'])
            ->postJson(route('elabel.dynamic.retention-reviews.hold', $secretRev->id), [
                'hold_reason' => 'Coba hold ilegal',
                'lock_version' => 1,
            ])->assertForbidden();

        // officerB (lintas unit) juga ditolak 403
        $this->actingAs($ctx['officerB'])->withHeaders($ctx['headersB'])
            ->postJson(route('elabel.dynamic.retention-reviews.hold', $secretRev->id), [
                'hold_reason' => 'Lintas unit',
                'lock_version' => 1,
            ])->assertForbidden();

        // Setelah grant view_metadata diberikan -> secretItem terlihat
        app(ArchiveGrantService::class)->syncUserGrants($secretItem, $ctx['officerA2'], ['view_metadata'], $ctx['superadmin']);
        $resAfter = $this->actingAs($ctx['officerA2'])->withHeaders($ctx['headersA'])
            ->getJson(route('elabel.dynamic.retention-reviews.index'))
            ->assertOk()
            ->assertJsonPath('counts.total', 2)
            ->assertJsonPath('counts.usulan', 2);
        $this->assertStringContainsString('Dokumen Retensi Rahasia', $resAfter->getContent());

        // Verifikasi HTML rules & reviews bebas elemen .alert non-flash
        $this->flushHeaders();
        foreach ([route('elabel.dynamic.retention-rules.index'), route('elabel.dynamic.retention-reviews.index')] as $url) {
            $html = $this->actingAs($ctx['officerA'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/<[^>]*\bclass="[^"]*\balert\b[^"]*"[^>]*>/', $html);
        }
    }
}
