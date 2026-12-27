<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ArchiveUxV41ModalRevisionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    public function test_f01_sync_grants_preserves_original_expires_at_and_blocks_stale_regrant_across_two_users(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V41 F01', 'singkatan' => 'V41-F01']);

        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V41-F01',
            'nama' => 'Bidang Aset V41',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);

        app(ArchiveUnitService::class)->syncMembers($unit, [$petugasA->id, $petugasB->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'RHS-V41',
            'nama' => 'Dokumen Rahasia V41',
            'schema_json' => ['fields' => []],
        ], $superadmin);

        $item = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-V41-SENS-001',
            'nomor_dokumen' => 'RHS/V41/001',
            'nama_dokumen' => 'Dokumen Rahasia Uji F01',
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'rahasia',
        ]);

        $exp1 = Carbon::now('UTC')->addDays(2)->startOfSecond();
        $exp2 = Carbon::now('UTC')->addDays(5)->startOfSecond();

        // Petugas A: campuran dua tanggal berbeda + satu tanpa batas waktu
        ArchiveItemGrant::create([
            'archive_item_id' => $item->id,
            'user_id' => $petugasA->id,
            'ability' => 'view_metadata',
            'granted_by' => $superadmin->id,
            'expires_at' => $exp1,
            'revoked_at' => null,
        ]);
        ArchiveItemGrant::create([
            'archive_item_id' => $item->id,
            'user_id' => $petugasA->id,
            'ability' => 'download',
            'granted_by' => $superadmin->id,
            'expires_at' => $exp2,
            'revoked_at' => null,
        ]);
        ArchiveItemGrant::create([
            'archive_item_id' => $item->id,
            'user_id' => $petugasA->id,
            'ability' => 'edit',
            'granted_by' => $superadmin->id,
            'expires_at' => null,
            'revoked_at' => null,
        ]);

        // Petugas B: hak sementara terpisah yang tidak boleh terpengaruh
        ArchiveItemGrant::create([
            'archive_item_id' => $item->id,
            'user_id' => $petugasB->id,
            'ability' => 'view_metadata',
            'granted_by' => $superadmin->id,
            'expires_at' => $exp2,
            'revoked_at' => null,
        ]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        // 1. Tambah read_file tanpa mengirim expires_at -> tanggal asli exp1, exp2, dan null wajib tetap utuh
        $eventsBefore = ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count();
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put(route('elabel.dynamic.items.grants.sync', $item), [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'abilities' => ['view_metadata', 'download', 'edit', 'read_file'],
                'known_active_abilities' => ['view_metadata', 'download', 'edit'],
            ])
            ->assertRedirect();

        $grantsA = ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasA->id)->get()->keyBy('ability');
        $this->assertSame($exp1->toIso8601String(), $grantsA['view_metadata']->expires_at?->toIso8601String());
        $this->assertSame($exp2->toIso8601String(), $grantsA['download']->expires_at?->toIso8601String());
        $this->assertNull($grantsA['edit']->expires_at);
        $this->assertNull($grantsA['read_file']->expires_at);
        $this->assertNull($grantsA['read_file']->revoked_at);
        $this->assertSame($eventsBefore + 1, ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count());

        // 2. Pencabutan sebagian (cabut download, sudah dikonfirmasi di modal JS) -> view_metadata tetap punya exp1, download tercabut
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put(route('elabel.dynamic.items.grants.sync', $item), [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'revocation_confirmed' => '1',
                'abilities' => ['view_metadata', 'edit', 'read_file'],
                'known_active_abilities' => ['view_metadata', 'download', 'edit', 'read_file'],
            ])
            ->assertRedirect();

        $grantsA = ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasA->id)->get()->keyBy('ability');
        $this->assertSame($exp1->toIso8601String(), $grantsA['view_metadata']->expires_at?->toIso8601String());
        $this->assertNotNull($grantsA['download']->revoked_at);

        // 3. Formulir lama (stale) mengirim ulang download yang sudah tercabut di known_active_abilities -> TIDAK boleh aktif kembali
        //    Sekaligus uji hak yang sudah kedaluwarsa (edit dijadikan kedaluwarsa) tidak diaktifkan ulang oleh formulir lama
        $expiredPast = Carbon::now('UTC')->subMinutes(10)->startOfSecond();
        $grantsA['edit']->update(['expires_at' => $expiredPast]);

        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put(route('elabel.dynamic.items.grants.sync', $item), [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'abilities' => ['view_metadata', 'download', 'edit', 'read_file', 'loan'],
                'known_active_abilities' => ['view_metadata', 'download', 'edit', 'read_file'],
            ])
            ->assertRedirect();

        $grantsA = ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasA->id)->get()->keyBy('ability');
        $this->assertNotNull($grantsA['download']->revoked_at);
        $this->assertSame($expiredPast->toIso8601String(), $grantsA['edit']->expires_at?->toIso8601String());
        $this->assertNull($grantsA['loan']->revoked_at);
        $this->assertSame($exp1->toIso8601String(), $grantsA['view_metadata']->expires_at?->toIso8601String());

        // 4. Cabut semua izin Petugas A (sudah dikonfirmasi di modal JS) -> Petugas B tetap utuh dengan exp2
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put(route('elabel.dynamic.items.grants.sync', $item), [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'revoke_all' => '1',
                'revocation_confirmed' => '1',
            ])
            ->assertRedirect();

        $activeCountA = ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasA->id)->active()->count();
        $this->assertSame(0, $activeCountA);

        $grantB = ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasB->id)->where('ability', 'view_metadata')->firstOrFail();
        $this->assertNull($grantB->revoked_at);
        $this->assertSame($exp2->toIso8601String(), $grantB->expires_at?->toIso8601String());
    }

    public function test_f04_quick_view_uses_distinct_attribute_and_sensitive_grants_keeps_disabled_revoke_all(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD V41 F04', 'singkatan' => 'V41-F04']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V41-F04',
            'nama' => 'Bidang Aset V41 F04',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'SK-V41',
            'nama' => 'SK V41',
            'schema_json' => ['fields' => []],
        ], $superadmin);

        $item = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-V41-QV-001',
            'nomor_dokumen' => 'SK/V41/001',
            'nama_dokumen' => 'Dokumen Uji F04',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        $catalogHtml = $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-qv-register-no="REG-V41-QV-001"', $catalogHtml);
        $this->assertStringNotContainsString('data-register-no="REG-V41-QV-001"', $catalogHtml);

        $sensHtml = $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="grantRevokeAllHidden" name="revoke_all" value="1" disabled', $sensHtml);
    }

    public function test_v42_two_tab_conflict_preserves_new_grants_including_empty_initial_and_stale_revoke_all(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V42 Conflict', 'singkatan' => 'V42-CONF']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V42-CONF',
            'nama' => 'Bidang Aset V42',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugasA->id, $petugasB->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'RHS-V42',
            'nama' => 'Rahasia V42',
            'schema_json' => ['fields' => []],
        ], $superadmin);

        $item = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-V42-CONF-001',
            'nomor_dokumen' => 'RHS/V42/001',
            'nama_dokumen' => 'Dokumen Uji Konflik Dua Tab',
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'rahasia',
        ]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];
        $syncUrl = route('elabel.dynamic.items.grants.sync', $item);

        // 1. Kasus daftar awal KOSONG ([]): Tab A menambah download, Tab B masih melihat [] dan menambah loan -> KONFLIK 409
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->putJson($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'abilities' => ['download'],
                'known_active_present' => '1',
            ])
            ->assertOk();

        $eventsBeforeConflict = ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count();

        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->putJson($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'abilities' => ['loan'],
                'known_active_present' => '1',
            ])
            ->assertStatus(409);

        // Download tetap aktif, loan tidak masuk, dan tidak ada audit sukses ditulis
        $activeAfterEmptyConflict = ArchiveItemGrant::where('archive_item_id', $item->id)
            ->where('user_id', $petugasA->id)
            ->active()
            ->pluck('ability')
            ->all();
        $this->assertSame(['download'], $activeAfterEmptyConflict);
        $this->assertSame($eventsBeforeConflict, ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count());

        // 2. Kasus dua tab mulai dari [view_metadata]: Tab A tambah download, Tab B tambah loan (web redirect) -> error flash, tanpa pesan sukses palsu
        app(ArchiveGrantService::class)->syncUserGrants($item, $petugasB, ['view_metadata'], $superadmin);

        // Tab A menyimpan [view_metadata, download]
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasB->id,
                'abilities' => ['view_metadata', 'download'],
                'known_active_present' => '1',
                'known_active_abilities' => ['view_metadata'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $eventsBeforeWebConflict = ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count();

        // Tab B masih memakai keadaan awal [view_metadata] dan mencoba menambah loan
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasB->id,
                'abilities' => ['view_metadata', 'loan'],
                'known_active_present' => '1',
                'known_active_abilities' => ['view_metadata'],
            ])
            ->assertRedirect()
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        $activeB = ArchiveItemGrant::where('archive_item_id', $item->id)
            ->where('user_id', $petugasB->id)
            ->active()
            ->pluck('ability')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['download', 'view_metadata'], $activeB);
        $this->assertSame($eventsBeforeWebConflict, ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count());

        // 3. Cabut Semua dari halaman lama (melihat [view_metadata], padahal download sudah ditambahkan) -> KONFLIK, download tetap utuh
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasB->id,
                'revoke_all' => '1',
                'known_active_present' => '1',
                'known_active_abilities' => ['view_metadata'],
            ])
            ->assertRedirect()
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        $activeBAfterStaleRevoke = ArchiveItemGrant::where('archive_item_id', $item->id)
            ->where('user_id', $petugasB->id)
            ->active()
            ->pluck('ability')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['download', 'view_metadata'], $activeBAfterStaleRevoke);
    }

    public function test_v42_detail_and_nojs_fallback_protect_expired_grant_while_allowing_fresh_regrant(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V42 Detail', 'singkatan' => 'V42-DET']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V42-DET',
            'nama' => 'Bidang Aset V42 Detail',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugasA->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'TRB-V42',
            'nama' => 'Terbatas V42',
            'schema_json' => ['fields' => []],
        ], $superadmin);

        $item = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-V42-DET-001',
            'nomor_dokumen' => 'TRB/V42/001',
            'nama_dokumen' => 'Dokumen Detail Uji Kedaluwarsa',
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'terbatas',
        ]);

        $svc = app(ArchiveGrantService::class);
        $svc->syncUserGrants($item, $superadmin, ['view_metadata'], $superadmin);
        $svc->syncUserGrants($item, $petugasA, ['view_metadata', 'download'], $superadmin);

        $dl = $item->activeGrants()->where('user_id', $petugasA->id)->where('ability', 'download')->firstOrFail();
        $dl->update(['expires_at' => now()->utc()->addMinutes(2)]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        // Render halaman Detail (catalog/show) dan ambil grant_snapshot_token (seperti skenario tanpa JS)
        $showHtml = $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/name="grant_snapshot_token"\s+value="([^"]+)"/', $showHtml);
        preg_match('/name="grant_snapshot_token"\s+value="([^"]+)"/', $showHtml, $m);
        $snapshotToken = $m[1] ?? '';
        $this->assertNotEmpty($snapshotToken);

        // Waktu maju 3 menit: hak download kedaluwarsa sebelum tombol Simpan diklik
        $this->travel(3)->minutes();
        $this->assertFalse($item->activeGrants()->whereKey($dl->id)->exists());

        // Kirim formulir Detail lama (tanpa JS, hanya mengandalkan grant_snapshot_token) dengan [view_metadata, download, loan]
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put(route('elabel.dynamic.items.grants.sync', $item), [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'grant_snapshot_token' => $snapshotToken,
                'abilities' => ['view_metadata', 'download', 'loan'],
            ])
            ->assertRedirect();

        // download yang kedaluwarsa TIDAK boleh aktif kembali; loan baru aktif
        $this->assertFalse($item->activeGrants()->whereKey($dl->id)->exists());
        $this->assertTrue($item->activeGrants()->where('user_id', $petugasA->id)->where('ability', 'loan')->exists());

        // Muat ulang halaman Detail -> snapshot baru tidak lagi memuat download -> pemberian ulang yang disengaja HARUS berhasil
        $freshShowHtml = $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->getContent();

        preg_match('/name="grant_snapshot_token"\s+value="([^"]+)"/', $freshShowHtml, $m2);
        $freshToken = $m2[1] ?? '';

        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put(route('elabel.dynamic.items.grants.sync', $item), [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'grant_snapshot_token' => $freshToken,
                'abilities' => ['view_metadata', 'download', 'loan'],
            ])
            ->assertRedirect();

        $this->assertTrue($item->activeGrants()->where('user_id', $petugasA->id)->where('ability', 'download')->exists());

        // Verifikasi halaman sensitive-grants memiliki formulir cadangan responsif (di luar d-none d-lg-block) dengan konfirmasi cabut eksplisit
        $sensHtml = $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('js-grant-fallback-form', $sensHtml);
        $this->assertSame(1, substr_count($sensHtml, 'class="card border-0 shadow-sm rounded-4 p-3 mt-3 js-grant-fallback-form"'));
        $this->assertStringContainsString('name="confirm_revoke_all" value="1" required', $sensHtml);
        $this->assertStringContainsString('name="grant_snapshot_token"', $sensHtml);
    }

    public function test_v43_nojs_html_revocation_requires_server_review_before_changing_grants_or_audit(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD V43 NoJS', 'singkatan' => 'V43-NOJS']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V43-NOJS',
            'nama' => 'Bidang Aset V43',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugasA->id, $petugasB->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'TRB-V43',
            'nama' => 'Terbatas V43',
            'schema_json' => ['fields' => []],
        ], $superadmin);

        $item = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-V43-NOJS-001',
            'nomor_dokumen' => 'TRB/V43/001',
            'nama_dokumen' => 'Dokumen Uji Tanpa JS V43',
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'terbatas',
        ]);

        $svc = app(ArchiveGrantService::class);
        $svc->syncUserGrants($item, $superadmin, ['view_metadata'], $superadmin);
        $svc->syncUserGrants($item, $petugasA, ['view_metadata', 'download', 'loan'], $superadmin);
        $svc->syncUserGrants($item, $petugasB, ['view_metadata'], $superadmin);

        $expDownload = Carbon::now('UTC')->addDays(4)->startOfSecond();
        ArchiveItemGrant::where('archive_item_id', $item->id)
            ->where('user_id', $petugasA->id)
            ->where('ability', 'download')
            ->update(['expires_at' => $expDownload]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];
        $syncUrl = route('elabel.dynamic.items.grants.sync', $item);

        // 1. Ambil snapshot token dari halaman sensitive-grants (simulasi formulir cadangan tanpa JS)
        $sensHtml = $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.sensitive-grants.index'))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($sensHtml, 'class="card border-0 shadow-sm rounded-4 p-3 mt-3 js-grant-fallback-form"'));
        preg_match('/name="grant_snapshot_token"\s+value="([^"]+)"/', $sensHtml, $m);
        $token = $m[1] ?? '';
        $this->assertNotEmpty($token);

        $eventsBefore = ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count();

        // 2. Petugas tanpa JS hanya mencentang read_file lalu klik Simpan -> WAJIB masuk tahap tinjau, TIDAK mencabut 3 izin lama, TIDAK menulis audit
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'grant_snapshot_token' => $token,
                'abilities' => ['read_file'],
            ])
            ->assertRedirect()
            ->assertSessionHas('grant_review')
            ->assertSessionMissing('success');

        $rightsA = ArchiveItemGrant::where('archive_item_id', $item->id)
            ->where('user_id', $petugasA->id)
            ->active()
            ->orderBy('ability')
            ->pluck('ability')
            ->all();
        $this->assertSame(['download', 'loan', 'view_metadata'], $rightsA);
        $this->assertSame($eventsBefore, ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count());

        // 3. Petugas memilih "Tambahkan Saja Tanpa Mencabut Hak Lama" -> read_file bertambah, 3 izin lama + tanggal kedaluwarsa download tetap utuh
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'grant_snapshot_token' => $token,
                'revocation_confirmed' => '1',
                'abilities' => ['download', 'loan', 'view_metadata', 'read_file'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $rightsAAfterAdd = ArchiveItemGrant::where('archive_item_id', $item->id)
            ->where('user_id', $petugasA->id)
            ->active()
            ->orderBy('ability')
            ->pluck('ability')
            ->all();
        $this->assertSame(['download', 'loan', 'read_file', 'view_metadata'], $rightsAAfterAdd);
        $dlAfter = ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasA->id)->where('ability', 'download')->firstOrFail();
        $this->assertSame($expDownload->toIso8601String(), $dlAfter->expires_at?->toIso8601String());

        // 4. Halaman Detail (catalog/show) tanpa JS: klik Cabut Semua langsung -> masuk tahap tinjau, TIDAK langsung mencabut
        $showHtml = $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $item))
            ->assertOk()
            ->getContent();
        preg_match('/name="grant_snapshot_token"\s+value="([^"]+)"/', $showHtml, $mShow);
        $showToken = $mShow[1] ?? '';

        $eventsBeforeRevoke = ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count();
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'grant_snapshot_token' => $showToken,
                'revoke_all' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('grant_review')
            ->assertSessionMissing('success');

        $this->assertSame(4, ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasA->id)->active()->count());
        $this->assertSame($eventsBeforeRevoke, ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count());

        // 5. Setelah konfirmasi eksplisit (revocation_confirmed=1), seluruh izin Petugas A dicabut dan Petugas B tetap utuh
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->put($syncUrl, [
                '_archive_unit_id' => $unit->id,
                'user_id' => $petugasA->id,
                'grant_snapshot_token' => $showToken,
                'revoke_all' => '1',
                'revocation_confirmed' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasA->id)->active()->count());
        $this->assertSame(1, ArchiveItemGrant::where('archive_item_id', $item->id)->where('user_id', $petugasB->id)->active()->count());
        $this->assertSame($eventsBeforeRevoke + 1, ArchiveEvent::where('action', 'item_grants_updated')->where('subject_id', $item->id)->count());
    }
}
