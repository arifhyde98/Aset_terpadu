<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MasterNavigationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_app_controller_routes_have_public_actions(): void
    {
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            $controller = $route->getControllerClass();
            if (!$controller || !str_starts_with($controller, 'App\\Http\\Controllers\\')) {
                continue;
            }
            $method = $route->getActionMethod();
            if (!method_exists($controller, $method) || !(new \ReflectionMethod($controller, $method))->isPublic()) {
                $missing[] = $route->getActionName();
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_legacy_opd_urls_only_redirect_read_requests(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1, 'role' => UserRole::SUPERADMIN]));

        foreach (['opd-mapping', 'opd-sipat', 'opd-sipat-list'] as $path) {
            $this->get('/master-data/'.$path)->assertRedirect(route('opds.index'));
        }

        $this->postJson('/master-data/opd-mapping/refresh')->assertNotFound();
        $this->deleteJson('/master-data/opd-mapping/1')->assertNotFound();
        $this->postJson('/master-data/opd-sipat')->assertStatus(405);
        $this->putJson('/master-data/opd-sipat/1')->assertNotFound();
        $this->patchJson('/master-data/opd-sipat/1')->assertNotFound();
        $this->deleteJson('/master-data/opd-sipat/1')->assertNotFound();
    }

    public function test_horizontal_menu_and_master_pages_are_accessible(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERADMIN]));
        $this->view('layouts.partials.horizontal-topbar')
            ->assertSee('href="'.route('master.wilayah.index').'"', false)
            ->assertSee('href="'.route('master.import.index').'"', false);
        foreach (['master.wilayah.index', 'master.import.index', 'master.nama-aset.index', 'status-proses.index', 'elabel.sertifikat-boxes.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('opd-sipat.index'))->assertRedirect(route('opds.index'));
        $this->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }

    public function test_public_landing_and_vehicle_search_remain_available(): void
    {
        $this->get(route('landing'))->assertOk()->assertViewIs('landing.index');
        foreach (['landing.search.vehicles', 'landing.vehicle-search'] as $name) {
            $this->getJson(route($name, ['q' => 'DN 9999 AB']))->assertOk();
        }
    }
}
