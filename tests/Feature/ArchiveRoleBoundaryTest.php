<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelSertifikat;
use App\Models\Elabel\ElabelSuratPenyerahan;
use App\Models\Opd;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ArchiveRoleBoundaryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_arsip_role_cannot_be_created_or_used_when_feature_flag_is_disabled(): void
    {
        config()->set('archives.enabled', false);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        // Form tambah akun menolak admin_arsip saat sakelar fitur mati
        $this->actingAs($superadmin)
            ->post(route('users.store'), [
                'name' => 'Petugas Arsip Baru',
                'email' => 'arsip.nonaktif@example.test',
                'password' => 'Password123!',
                'role' => UserRole::ADMIN_ARSIP->value,
            ])
            ->assertSessionHasErrors('role');

        // Akun admin_arsip tidak dapat membuka /home maupun /elabel/dashboard saat fitur mati
        $this->actingAs($adminArsip)->get(route('home'))->assertForbidden();
        $this->actingAs($adminArsip)->get(route('elabel.dashboard'))->assertForbidden();
    }

    public function test_superadmin_can_create_admin_arsip_with_null_opd_when_feature_enabled(): void
    {
        config()->set('archives.enabled', true);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'Dinas Contoh', 'singkatan' => 'DC']);

        $this->actingAs($superadmin)
            ->post(route('users.store'), [
                'name' => 'Admin Arsip Uji',
                'email' => 'admin.arsip.uji@example.test',
                'password' => 'Password123!',
                'role' => UserRole::ADMIN_ARSIP->value,
                'opd_id' => $opd->id, // harus dikosongkan oleh UserController
            ])
            ->assertRedirect(route('users.index'));

        $created = User::where('email', 'admin.arsip.uji@example.test')->firstOrFail();
        $this->assertSame(UserRole::ADMIN_ARSIP, $created->role);
        $this->assertNull($created->opd_id);
        $this->assertNull($created->sub_opd_id);
    }

    public function test_admin_arsip_is_strictly_bounded_across_all_modules_and_special_archives(): void
    {
        config()->set('archives.enabled', true);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'BID-ASET', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);

        // Seed data katalog khusus untuk memastikan tidak pernah muncul di dashboard admin_arsip
        $box = ElabelBox::create(['box_code' => 'BOX-BPKB-BOUNDARY', 'created_by' => $superadmin->id, 'vehicle_type' => 'R4']);
        ElabelBpkb::create([
            'input_by' => $superadmin->id,
            'plate_number' => 'DN 7777 XY',
            'year' => 2025,
            'vehicle_type' => 'R4',
            'box_id' => $box->id,
            'status' => 'Tersedia',
        ]);
        ElabelSertifikat::create(['no_sertipikat' => 'SHP-BOUNDARY', 'nama_pemilik' => 'Pemkab']);
        ElabelSuratPenyerahan::create(['no_surat' => 'BA-BOUNDARY', 'lokasi' => 'Banawa']);

        // Tugaskan admin_arsip ke Bidang Aset
        $this->actingAs($superadmin)->putJson(route('elabel.dynamic.units.members.sync', $unit), ['user_ids' => [$adminArsip->id]])->assertOk();

        // /home mengalihkan ke Dashboard Arsip (tanpa loop)
        $this->actingAs($adminArsip)
            ->get(route('home'))
            ->assertRedirect(route('elabel.dashboard'));

        // Dashboard Arsip terbatas hanya menampilkan metrik unit, tanpa data BPKB/Sertifikat/Surat Penyerahan
        $dash = $this->actingAs($adminArsip)->get(route('elabel.dashboard'));
        $dash->assertOk();
        $dash->assertSee('Dashboard Manajemen Arsip');
        $dash->assertSee('Bidang Aset');
        $dash->assertDontSee('Katalog BPKB');
        $dash->assertDontSee('Katalog Sertifikat');
        $dash->assertDontSee('Surat Penyerahan');
        $dash->assertDontSee('Smart Folder Scanner');

        // Rute akun yang diizinkan tetap bisa dibuka
        $this->actingAs($adminArsip)->get(route('profile.index'))->assertOk();

        // Rute lintas modul, publik, AI, API, dan katalog khusus WAJIB ditolak (403)
        $forbiddenGetPaths = [
            '/',
            '/search/vehicles',
            '/search/land',
            '/search/archives',
            '/api/public/stats',
            '/api/health-check',
            '/ai/status',
            '/sipat/dashboard',
            '/sipat/aset',
            '/erandis/dashboard',
            '/vehicles',
            '/bangunan',
            '/reports',
            '/opds',
            '/users',
            '/settings',
            '/activities',
            '/elabel/bpkb',
            '/elabel/sertifikat',
            '/elabel/surat-penyerahan',
            '/elabel/peminjaman',
            '/elabel/bpkb-deleted',
            '/elabel/bpkb-smart-extractor',
            '/elabel/check-duplicates',
            '/elabel/dynamic/units',
            '/elabel/dynamic/types',
        ];

        foreach ($forbiddenGetPaths as $path) {
            $this->actingAs($adminArsip)
                ->get($path)
                ->assertForbidden();
        }

        // Aksi tulis terlarang pada dashboard lama & AI
        $this->actingAs($adminArsip)->post(route('elabel.dashboard.cleanup-logs'))->assertForbidden();
        $this->actingAs($adminArsip)->postJson(route('ai.ask'), ['message' => 'halo'])->assertForbidden();
    }

    public function test_sso_handles_admin_arsip_respecting_feature_flag_and_redirect_target(): void
    {
        Route::middleware(['web', 'sso'])->get('/_test-sso-entry', static fn () => response('ok'));

        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])), '+/', '-_'), '=');
        $payload = rtrim(strtr(base64_encode(json_encode([
            'user_id' => 999,
            'email' => 'sso.arsip@example.test',
            'nama' => 'Petugas SSO Arsip',
            'exp' => time() + 300,
            'app_permissions' => [
                'E-RANDIS' => ['role' => UserRole::ADMIN_ARSIP->value],
            ],
        ])), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$payload, 'SIPAT_SSO_SECRET_KEY_JWT_2026_SECURE_TOKEN_DONGGALA', true)), '+/', '-_'), '=');
        $jwt = $header.'.'.$payload.'.'.$sig;

        // Saat fitur mati, SSO menolak admin_arsip
        config()->set('archives.enabled', false);
        $this->get('/_test-sso-entry?sso_token='.$jwt)
            ->assertRedirect('https://auth.sipat-donggala.my.id/auth/login');
        $this->assertGuest();

        // Saat fitur aktif, SSO masuk sebagai admin_arsip dan langsung diarahkan ke elabel.dashboard
        config()->set('archives.enabled', true);
        $this->get('/_test-sso-entry?sso_token='.$jwt)
            ->assertRedirect(route('elabel.dashboard'));
        $this->assertAuthenticated();
        $this->assertSame(UserRole::ADMIN_ARSIP, auth()->user()->role);
    }

    public function test_existing_roles_retain_original_boundaries(): void
    {
        config()->set('archives.enabled', true);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $opd = User::factory()->create(['role' => UserRole::OPD]);
        $kpb = User::factory()->create(['role' => UserRole::KPB]);

        // Superadmin & Admin tetap mengakses eLABEL & dashboard lama
        $this->actingAs($superadmin)->get(route('elabel.dashboard'))->assertOk()->assertSee('Katalog BPKB');
        $this->actingAs($admin)->get(route('elabel.dashboard'))->assertOk()->assertSee('Katalog BPKB');

        // Admin Aset tidak boleh mengakses Menu 29 (khusus Superadmin)
        $this->actingAs($admin)->get(route('elabel.dynamic.units.index'))->assertRedirect(route('home'));

        // OPD & KPB tetap ditolak dari dashboard arsip dan Menu 29
        $this->actingAs($opd)->get(route('elabel.dashboard'))->assertRedirect(route('home'));
        $this->actingAs($kpb)->get(route('elabel.dashboard'))->assertRedirect(route('home'));
        $this->actingAs($opd)->get(route('elabel.dynamic.units.index'))->assertRedirect(route('home'));
    }
}
