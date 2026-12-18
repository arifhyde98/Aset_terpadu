<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ElabelAccessControlTest extends TestCase
{
    use DatabaseTransactions;

    protected array $elabelGetRoutes = [
        'elabel.dashboard',
        'elabel.bpkb.index',
        'elabel.bpkb.create',
        'elabel.bpkb.smart-extractor.index',
        'elabel.bpkb-deleted.index',
        'elabel.boxes.index',
        'elabel.sertifikat.index',
        'elabel.sertifikat-boxes.index',
        'elabel.surat-penyerahan.index',
        'elabel.surat-penyerahan-boxes.index',
        'elabel.peminjaman.index',
        'elabel.dynamic.boxes.index',
        'elabel.dynamic.items.index',
        'elabel.dynamic.loans.index',
    ];

    public function test_guest_is_redirected_to_login_on_elabel_routes(): void
    {
        foreach ($this->elabelGetRoutes as $routeName) {
            $response = $this->get(route($routeName));
            $response->assertRedirect(route('login'));
        }
    }

    public function test_opd_user_cannot_access_any_elabel_routes(): void
    {
        $opdUser = User::factory()->make([
            'id' => 999901,
            'role' => UserRole::OPD,
            'opd_id' => 1,
        ]);

        foreach ($this->elabelGetRoutes as $routeName) {
            $response = $this->actingAs($opdUser)->get(route($routeName));
            $response->assertRedirect(route('home'));
            $response->assertSessionHas('error');
        }

        // Dynamic archive types (superadmin only)
        $response = $this->actingAs($opdUser)->get(route('elabel.dynamic.types.index'));
        $response->assertRedirect(route('home'));
        $response->assertSessionHas('error');

        // Write action attempt (e.g. approve loan)
        $postResponse = $this->actingAs($opdUser)->post(route('elabel.peminjaman.approve', 1));
        $postResponse->assertRedirect(route('home'));
        $postResponse->assertSessionHas('error');
    }

    public function test_kpb_user_cannot_access_any_elabel_routes(): void
    {
        $kpbUser = User::factory()->make([
            'id' => 999902,
            'role' => UserRole::KPB,
            'opd_id' => 1,
            'sub_opd_id' => 1,
        ]);

        foreach ($this->elabelGetRoutes as $routeName) {
            $response = $this->actingAs($kpbUser)->get(route($routeName));
            $response->assertRedirect(route('home'));
            $response->assertSessionHas('error');
        }
    }

    public function test_admin_user_can_access_elabel_routes_except_dynamic_types(): void
    {
        $adminUser = User::factory()->make([
            'id' => 999903,
            'role' => UserRole::ADMIN,
        ]);

        $response = $this->actingAs($adminUser)->get(route('elabel.dashboard'));
        $this->assertNotEquals(route('home'), $response->headers->get('Location'));

        // Dynamic types tetap khusus Superadmin
        $typesResponse = $this->actingAs($adminUser)->get(route('elabel.dynamic.types.index'));
        $typesResponse->assertRedirect(route('home'));
        $typesResponse->assertSessionHas('error');
    }

    public function test_superadmin_can_access_elabel_and_dynamic_types(): void
    {
        $superadmin = User::factory()->make([
            'id' => 999904,
            'role' => UserRole::SUPERADMIN,
        ]);

        $response = $this->actingAs($superadmin)->get(route('elabel.dashboard'));
        $this->assertNotEquals(route('home'), $response->headers->get('Location'));

        $typesResponse = $this->actingAs($superadmin)->get(route('elabel.dynamic.types.index'));
        $this->assertNotEquals(route('home'), $typesResponse->headers->get('Location'));
    }
}
