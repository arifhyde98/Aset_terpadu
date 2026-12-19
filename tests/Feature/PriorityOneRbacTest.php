<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PriorityOneRbacTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_cannot_access_settings_or_pinjam_pakai(): void
    {
        $this->get(route('settings.index'))->assertRedirect(route('login'));
        $this->get(route('vehicles.pinjam-pakai.index'))->assertRedirect(route('login'));
        $this->get(route('vehicles.pinjam-pakai.import.template'))->assertRedirect(route('login'));
        $this->get(route('vehicles.template'))->assertRedirect(route('login'));
    }

    public function test_non_superadmin_cannot_access_settings(): void
    {
        foreach ([UserRole::OPD, UserRole::KPB, UserRole::ADMIN] as $role) {
            $user = User::factory()->make([
                'id' => 999800 + random_int(1, 90),
                'role' => $role,
                'opd_id' => 1,
                'sub_opd_id' => 1,
            ]);

            $this->actingAs($user)
                ->get(route('settings.index'))
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');

            $this->actingAs($user)
                ->post(route('settings.update'), ['settings' => []])
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');
        }
    }

    public function test_opd_and_kpb_cannot_access_vehicle_and_pinjam_pakai_imports(): void
    {
        foreach ([UserRole::OPD, UserRole::KPB] as $role) {
            $user = User::factory()->make([
                'id' => 999700 + random_int(1, 90),
                'role' => $role,
                'opd_id' => 1,
                'sub_opd_id' => 1,
            ]);

            $this->actingAs($user)->get(route('vehicles.template'))->assertRedirect(route('home'));
            $this->actingAs($user)->post(route('vehicles.import'))->assertRedirect(route('home'));
            $this->actingAs($user)->post(route('vehicles.import-legacy'))->assertRedirect(route('home'));
            $this->actingAs($user)->post(route('vehicles.import-preview'))->assertRedirect(route('home'));

            $this->actingAs($user)->get(route('vehicles.pinjam-pakai.import.template'))->assertRedirect(route('home'));
            $this->actingAs($user)->post(route('vehicles.pinjam-pakai.import'))->assertRedirect(route('home'));
        }
    }
}
