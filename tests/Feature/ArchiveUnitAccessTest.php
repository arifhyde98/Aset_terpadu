<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Elabel\Dynamic\ArchiveUnitUser;
use App\Models\Opd;
use App\Models\User;
use App\Policies\Elabel\Dynamic\ArchiveUnitPolicy;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ArchiveUnitAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    public function test_archive_unit_policy_is_explicitly_registered(): void
    {
        $this->assertInstanceOf(ArchiveUnitPolicy::class, Gate::getPolicyFor(ArchiveUnit::class));
    }

    public function test_superadmin_can_crud_units_and_sync_members_with_audit_events(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opdUser = User::factory()->create(['role' => UserRole::OPD]);
        $opd = Opd::create(['nama' => 'BPKAD Donggala', 'singkatan' => 'BPKAD']);

        // Menu 29 halaman daftar unit
        $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.units.index'))
            ->assertOk();

        // Buat Unit A
        $this->actingAs($superadmin)
            ->post(route('elabel.dynamic.units.store'), [
                'opd_id' => $opd->id,
                'kode' => 'bid-aset',
                'nama' => 'Bidang Aset',
                'active' => true,
            ])
            ->assertRedirect(route('elabel.dynamic.units.index'));

        $unitA = ArchiveUnit::where('opd_id', $opd->id)->where('kode', 'BID-ASET')->firstOrFail();
        $this->assertTrue(ArchiveEvent::where('action', 'unit_created')->where('subject_id', $unitA->id)->exists());

        // Ubah nama Unit A
        $this->actingAs($superadmin)
            ->patch(route('elabel.dynamic.units.update', $unitA), [
                'nama' => 'Bidang Aset Daerah',
            ])
            ->assertRedirect(route('elabel.dynamic.units.index'));

        $this->assertSame('Bidang Aset Daerah', $unitA->fresh()->nama);
        $this->assertTrue(ArchiveEvent::where('action', 'unit_updated')->where('subject_id', $unitA->id)->exists());

        // Tolak penugasan role OPD ke unit arsip
        $this->actingAs($superadmin)
            ->putJson(route('elabel.dynamic.units.members.sync', $unitA), [
                'user_ids' => [$opdUser->id],
            ])
            ->assertStatus(422);

        // Tugaskan Admin Arsip ke Unit A
        $this->actingAs($superadmin)
            ->putJson(route('elabel.dynamic.units.members.sync', $unitA), [
                'user_ids' => [$adminArsip->id],
            ])
            ->assertOk();

        $this->assertDatabaseHas('archive_unit_users', [
            'unit_id' => $unitA->id,
            'user_id' => $adminArsip->id,
            'revoked_at' => null,
        ]);

        // Ambil daftar anggota via JSON
        $this->actingAs($superadmin)
            ->getJson(route('elabel.dynamic.units.members', $unitA))
            ->assertOk()
            ->assertJsonPath('members.0.user_id', $adminArsip->id)
            ->assertJsonPath('members.0.active', true);

        // Cabut lalu tugaskan kembali -> memperbarui baris yang sama tanpa duplikasi
        $this->actingAs($superadmin)
            ->putJson(route('elabel.dynamic.units.members.sync', $unitA), ['user_ids' => []])
            ->assertOk();

        $this->assertNotNull(ArchiveUnitUser::where('unit_id', $unitA->id)->where('user_id', $adminArsip->id)->value('revoked_at'));
        $this->assertTrue(ArchiveEvent::where('action', 'unit_member_revoked')->where('unit_id', $unitA->id)->exists());

        $this->actingAs($superadmin)
            ->putJson(route('elabel.dynamic.units.members.sync', $unitA), ['user_ids' => [$adminArsip->id]])
            ->assertOk();

        $this->assertSame(1, ArchiveUnitUser::where('unit_id', $unitA->id)->where('user_id', $adminArsip->id)->count());
        $this->assertNull(ArchiveUnitUser::where('unit_id', $unitA->id)->where('user_id', $adminArsip->id)->value('revoked_at'));
        $this->assertTrue(ArchiveEvent::where('action', 'unit_member_reassigned')->where('unit_id', $unitA->id)->exists());
    }

    public function test_two_units_isolation_unassigned_user_and_immediate_revocation_with_warm_cache(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $userA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $userB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $unassigned = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Donggala', 'singkatan' => 'BPKAD']);

        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-B', 'nama' => 'Bidang Anggaran', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $this->actingAs($superadmin)->putJson(route('elabel.dynamic.units.members.sync', $unitA), ['user_ids' => [$userA->id]])->assertOk();
        $this->actingAs($superadmin)->putJson(route('elabel.dynamic.units.members.sync', $unitB), ['user_ids' => [$userB->id]])->assertOk();

        // Hangatkan cache kategori terlebih dahulu
        app(ArchiveTypeQuery::class)->activeForNavigation($superadmin, $unitA->id);

        // User A hanya dapat memilih Unit A, ditolak saat mencoba Unit B
        $this->actingAs($userA)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])
            ->assertOk()
            ->assertJsonPath('data.unit_id', $unitA->id);

        $this->actingAs($userA)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id])
            ->assertForbidden();

        $this->assertTrue(ArchiveEvent::where('action', 'active_unit_denied')->where('actor_id', $userA->id)->exists());

        // User B hanya dapat memilih Unit B, ditolak saat mencoba Unit A
        $this->actingAs($userB)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id])
            ->assertOk()
            ->assertJsonPath('data.unit_id', $unitB->id);

        $this->actingAs($userB)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])
            ->assertForbidden();

        // Akun tanpa penugasan melihat keadaan kosong dan ditolak memilih unit mana pun
        $this->actingAs($unassigned)
            ->get(route('elabel.dashboard'))
            ->assertOk()
            ->assertSee('Belum Ada Penugasan Unit Pengelola Arsip');

        $this->actingAs($unassigned)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])
            ->assertForbidden();

        // Pencabutan penugasan berlaku segera pada permintaan berikutnya walau sesi Unit A masih aktif
        $this->actingAs($superadmin)->putJson(route('elabel.dynamic.units.members.sync', $unitA), ['user_ids' => []])->assertOk();

        $this->actingAs($userA)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->get(route('elabel.dashboard'))
            ->assertOk()
            ->assertSee('Belum Ada Penugasan Unit Pengelola Arsip')
            ->assertDontSee('Bidang Aset');
    }

    public function test_opd_with_archive_unit_cannot_be_deleted(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'OPD Berunit Arsip', 'singkatan' => 'OBA']);
        ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-X', 'nama' => 'Unit X', 'active' => true]);

        $this->actingAs($superadmin)
            ->delete(route('opds.destroy', $opd))
            ->assertRedirect(route('opds.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('opds', ['id' => $opd->id]);
    }

    public function test_archive_event_logger_sanitizes_credentials_and_raw_file_contents(): void
    {
        $actor = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        $event = app(ArchiveEventLogger::class)->log(
            action: 'security_check',
            subjectType: 'test',
            subjectId: 1,
            unitId: null,
            oldData: ['password' => 'rahasia', 'plain_password' => 'rahasia2', 'safe' => 'ok'],
            newData: ['token' => 'abc', 'file_contents' => 'binary', 'nama' => 'Unit A'],
            actor: $actor
        );

        $this->assertSame(['safe' => 'ok'], $event->old_data);
        $this->assertSame(['nama' => 'Unit A'], $event->new_data);
    }

    public function test_menu_29_routes_return_404_when_feature_flag_is_disabled(): void
    {
        config()->set('archives.enabled', false);
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        $this->actingAs($superadmin)
            ->get(route('elabel.dynamic.units.index'))
            ->assertNotFound();
    }
}
