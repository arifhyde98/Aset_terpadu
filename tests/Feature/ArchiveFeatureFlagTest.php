<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ArchiveFeatureFlagTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Daftarkan rute uji terisolasi yang dilindungi middleware archive.feature
        Route::middleware(['web', 'auth', 'role:superadmin,admin', 'archive.feature'])
            ->get('/elabel/dynamic/_test-feature-gate', static fn () => response()->json(['status' => 'ok']))
            ->name('elabel.dynamic._test-feature-gate');
    }

    public function test_default_archive_feature_config_is_disabled_and_cache_safe(): void
    {
        $this->assertFalse(config('archives.enabled'));
        $this->assertSame([], config('archives.pilot_unit_ids'));
        $this->assertSame('local', config('archives.storage.disk'));
        $this->assertSame('dynamic', config('archives.storage.directory'));

        $flag = app(ArchiveFeatureFlag::class);
        $this->assertFalse($flag->isEnabled());
        $this->assertFalse($flag->hasActivePilot());
        $this->assertFalse($flag->isUnitEnabled(1));
    }

    public function test_pilot_unit_activation_requires_enabled_flag_and_explicit_unit_id(): void
    {
        $flag = app(ArchiveFeatureFlag::class);

        // Fitur mati + pilot terisi -> tetap mati
        config()->set('archives.enabled', false);
        config()->set('archives.pilot_unit_ids', [1, 2]);
        $this->assertFalse($flag->isUnitEnabled(1));
        $this->assertFalse($flag->hasActivePilot());

        // Fitur aktif + daftar pilot kosong -> tetap menutup akses unit
        config()->set('archives.enabled', true);
        config()->set('archives.pilot_unit_ids', []);
        $this->assertFalse($flag->isUnitEnabled(1));
        $this->assertFalse($flag->hasActivePilot());

        // Fitur aktif + daftar pilot berisi unit 1 -> hanya unit 1 aktif
        config()->set('archives.enabled', true);
        config()->set('archives.pilot_unit_ids', [1]);
        $this->assertTrue($flag->hasActivePilot());
        $this->assertTrue($flag->isUnitEnabled(1));
        $this->assertFalse($flag->isUnitEnabled(2));
        $this->assertFalse($flag->isUnitEnabled(null));
        $this->assertFalse($flag->isUnitEnabled(0));
    }

    public function test_direct_new_route_returns_404_when_feature_flag_is_disabled(): void
    {
        config()->set('archives.enabled', false);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $opd = User::factory()->create(['role' => UserRole::OPD]);

        // Superadmin dan Admin ditolak dengan 404 saat fitur mati (web & JSON)
        $this->actingAs($superadmin)
            ->get('/elabel/dynamic/_test-feature-gate')
            ->assertNotFound();

        $this->actingAs($superadmin)
            ->getJson('/elabel/dynamic/_test-feature-gate')
            ->assertNotFound()
            ->assertJson(['message' => 'Fitur Manajemen Arsip Bidang belum diaktifkan.']);

        $this->actingAs($admin)
            ->get('/elabel/dynamic/_test-feature-gate')
            ->assertNotFound();

        // Role tidak berizin tetap ditolak oleh CheckRole (pemeriksaan izin terpisah dari fitur)
        $this->actingAs($opd)
            ->get('/elabel/dynamic/_test-feature-gate')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');
    }

    public function test_direct_new_route_succeeds_for_permitted_roles_when_feature_flag_is_enabled(): void
    {
        config()->set('archives.enabled', true);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $opd = User::factory()->create(['role' => UserRole::OPD]);
        $kpb = User::factory()->create(['role' => UserRole::KPB]);

        $this->actingAs($superadmin)
            ->getJson('/elabel/dynamic/_test-feature-gate')
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        $this->actingAs($admin)
            ->getJson('/elabel/dynamic/_test-feature-gate')
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        // Mengaktifkan fitur tidak pernah membuka akses untuk OPD/KPB
        $this->actingAs($opd)
            ->get('/elabel/dynamic/_test-feature-gate')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        $this->actingAs($kpb)
            ->get('/elabel/dynamic/_test-feature-gate')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');
    }

    public function test_legacy_routes_remain_accessible_when_feature_flag_is_disabled(): void
    {
        config()->set('archives.enabled', false);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $legacyRoutesForBoth = [
            'elabel.dashboard',
            'elabel.bpkb.index',
            'elabel.sertifikat.index',
            'elabel.surat-penyerahan.index',
            'elabel.dynamic.items.index',
            'elabel.dynamic.boxes.index',
            'elabel.dynamic.loans.index',
        ];

        foreach ($legacyRoutesForBoth as $routeName) {
            $this->actingAs($superadmin)->get(route($routeName))->assertOk();
            $this->actingAs($admin)->get(route($routeName))->assertOk();
        }

        // Master jenis dinamis lama tetap hanya untuk Superadmin
        $this->actingAs($superadmin)->get(route('elabel.dynamic.types.index'))->assertOk();
        $this->actingAs($admin)->get(route('elabel.dynamic.types.index'))->assertRedirect(route('home'));
    }
}
