<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeQuery;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ArchiveSchemaCompatibilityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_opd_destroy_and_truncate_remain_compatible_on_legacy_schema_without_archive_units(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::withoutEvents(static fn () => Opd::create(['nama' => 'OPD Skema Lama', 'singkatan' => 'OSL']));

        // Simulasikan skema lama sebelum migrasi A2 (tabel archive_units belum ada)
        Schema::shouldReceive('hasTable')
            ->with('archive_units')
            ->andReturn(false);
        Schema::shouldReceive('hasTable')
            ->andReturn(true);

        $this->actingAs($superadmin)
            ->delete(route('opds.destroy', $opd))
            ->assertRedirect(route('opds.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('opds', ['id' => $opd->id]);
    }

    public function test_opd_with_archive_unit_is_protected_even_when_feature_flag_is_disabled(): void
    {
        config()->set('archives.enabled', false);
        config()->set('archives.pilot_unit_ids', []);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'OPD Terlindung Unit', 'singkatan' => 'OTU']);
        ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-GUARD',
            'nama' => 'Unit Guard',
            'active' => true,
        ]);

        $this->actingAs($superadmin)
            ->delete(route('opds.destroy', $opd))
            ->assertRedirect(route('opds.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('opds', ['id' => $opd->id]);
    }

    public function test_archive_type_controller_destroy_and_type_query_handle_pre_a3_schema(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $type = ArchiveType::create([
            'kode' => 'PRE-A3',
            'nama' => 'Jenis Sebelum A3',
            'is_active' => true,
        ]);

        Schema::shouldReceive('hasColumn')
            ->with('archive_types', 'unit_id')
            ->andReturn(false);
        Schema::shouldReceive('hasTable')
            ->with('archive_type_versions')
            ->andReturn(false);
        Schema::shouldReceive('hasTable')
            ->andReturn(true);
        Schema::shouldReceive('hasColumn')
            ->andReturn(true);

        // ArchiveTypeQuery global tetap berjalan tanpa kolom unit_id
        $globalTypes = app(ArchiveTypeQuery::class)->activeForNavigation($superadmin, null);
        $this->assertTrue($globalTypes->contains('id', $type->id));

        // ArchiveTypeQuery dengan unitId saat kolom unit_id belum ada mengembalikan koleksi kosong secara aman
        $unitTypes = app(ArchiveTypeQuery::class)->activeForNavigation($superadmin, 1);
        $this->assertCount(0, $unitTypes);

        // ArchiveTypeController::destroy tetap berjalan tanpa tabel archive_type_versions
        $this->actingAs($superadmin)
            ->delete(route('elabel.dynamic.types.destroy', $type->id))
            ->assertRedirect(route('elabel.dynamic.types.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('archive_types', ['id' => $type->id]);
    }

    public function test_opd_truncate_deletes_empty_opds_and_protects_opds_with_archive_units_when_feature_disabled(): void
    {
        config()->set('archives.enabled', false);
        config()->set('archives.pilot_unit_ids', []);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $emptyOpd = Opd::withoutEvents(static fn () => Opd::create(['nama' => 'OPD Kosong Truncate', 'singkatan' => 'OKT']));
        $protectedOpd = Opd::withoutEvents(static fn () => Opd::create(['nama' => 'OPD Unit Truncate', 'singkatan' => 'OUT']));

        ArchiveUnit::create([
            'opd_id' => $protectedOpd->id,
            'kode' => 'UNIT-TRUNC',
            'nama' => 'Unit Truncate Guard',
            'active' => true,
        ]);

        $this->actingAs($superadmin)
            ->delete(route('opds.truncate'))
            ->assertRedirect(route('opds.index'));

        $this->assertDatabaseMissing('opds', ['id' => $emptyOpd->id]);
        $this->assertDatabaseHas('opds', ['id' => $protectedOpd->id]);
    }

    public function test_opd_truncate_remains_compatible_on_legacy_schema_without_archive_units(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $emptyOpd = Opd::withoutEvents(static fn () => Opd::create(['nama' => 'OPD Legacy Truncate', 'singkatan' => 'OLT']));

        Schema::shouldReceive('hasTable')
            ->with('archive_units')
            ->andReturn(false);
        Schema::shouldReceive('hasTable')
            ->andReturn(true);

        $this->actingAs($superadmin)
            ->delete(route('opds.truncate'))
            ->assertRedirect(route('opds.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('opds', ['id' => $emptyOpd->id]);
    }

    public function test_f2_schema_readiness_guards_pre_a2_a2_a3_a4_and_full_a5_stages(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD F2', 'singkatan' => 'BF2']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'F2-UNIT',
            'nama' => 'Unit F2',
            'active' => true,
        ]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $allOperationalTables = array_values(array_unique(array_merge(
            ArchiveSchemaReadiness::OPERATIONAL_TABLES,
            array_keys(ArchiveSchemaReadiness::OPERATIONAL_COLUMNS)
        )));

        $missingTables = [];
        Schema::shouldReceive('getTableListing')
            ->andReturnUsing(static function () use ($allOperationalTables, &$missingTables): array {
                return array_values(array_diff($allOperationalTables, $missingTables));
            });
        Schema::shouldReceive('getColumnListing')
            ->andReturnUsing(static function (string $table) use (&$missingTables): array {
                if (in_array($table, $missingTables, true)) {
                    return [];
                }

                return ArchiveSchemaReadiness::OPERATIONAL_COLUMNS[$table] ?? [];
            });
        Schema::shouldReceive('hasTable')
            ->andReturnUsing(static fn (string $table): bool => ! in_array($table, $missingTables, true));
        Schema::shouldReceive('hasColumn')
            ->andReturnUsing(static fn (string $table, string $column): bool => ! in_array($table, $missingTables, true));

        // --- Tahap 1: Pra-A2 (tabel A2–A5 belum ada) ---
        $missingTables = ArchiveSchemaReadiness::OPERATIONAL_TABLES;

        // Fitur OFF: dashboard & jenis arsip lama tetap 200; rute baru 404
        config()->set('archives.enabled', false);
        $this->actingAs($superadmin)->get(route('elabel.dashboard'))->assertOk();
        $this->actingAs($superadmin)->get(route('elabel.dynamic.types.index'))->assertOk();
        $this->actingAs($superadmin)->get(route('elabel.dynamic.units.index'))->assertNotFound();

        // Fitur ON: rute persiapan & operasional ditolak terkendali (503 / redirect), tanpa HTTP 500
        config()->set('archives.enabled', true);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        $this->actingAs($superadmin)->getJson(route('elabel.dynamic.units.index'))->assertStatus(503);
        $this->actingAs($superadmin)->get(route('elabel.dynamic.units.index'))->assertRedirect(route('elabel.dashboard'));
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.catalog.index'))->assertStatus(503);
        $this->actingAs($petugas)->get(route('elabel.dashboard'))->assertOk();

        // --- Tahap 2: A2 saja (persiapan unit tersedia, tabel A3–A5 belum ada) ---
        $missingTables = array_values(array_diff(
            ArchiveSchemaReadiness::OPERATIONAL_TABLES,
            ArchiveSchemaReadiness::PREPARATION_TABLES
        ));

        // Persiapan unit Superadmin tetap berjalan
        $this->actingAs($superadmin)->get(route('elabel.dynamic.units.index'))->assertOk();
        $this->actingAs($superadmin)
            ->patchJson(route('elabel.dynamic.units.update', $unit), ['nama' => 'Unit F2 Revisi'])
            ->assertOk();

        // Aktivasi & rute operasional ditolak terkendali tanpa mengubah data dan tanpa 500
        $this->actingAs($superadmin)->postJson(route('elabel.dynamic.units.activate', $unit))->assertStatus(503);
        $this->assertNull($unit->fresh()->activated_at);
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.rooms.index'))->assertStatus(503);
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.catalog.index'))->assertStatus(503);

        // --- Tahap 3: A3 saja (A4 & A5 belum ada) ---
        $missingTables = [
            'archive_type_versions',
            'archive_item_permissions',
            'archive_movements',
            'archive_exits',
        ];
        $this->actingAs($superadmin)->postJson(route('elabel.dynamic.units.activate', $unit))->assertStatus(503);
        $this->assertNull($unit->fresh()->activated_at);
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.catalog.index'))->assertStatus(503);

        // --- Tahap 4: A4 saja (A5 belum ada) ---
        $missingTables = [
            'archive_movements',
            'archive_exits',
        ];
        $this->actingAs($superadmin)->postJson(route('elabel.dynamic.units.activate', $unit))->assertStatus(503);
        $this->assertNull($unit->fresh()->activated_at);
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.movements.index'))->assertStatus(503);

        // --- Tahap 5: A5 lengkap (seluruh tabel & kolom tersedia) ---
        $missingTables = [];
        $this->actingAs($superadmin)
            ->postJson(route('elabel.dynamic.units.activate', $unit))
            ->assertOk()
            ->assertJsonPath('already_activated', false);
        $this->assertNotNull($unit->fresh()->activated_at);

        $this->actingAs($petugas)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unit->id])->assertOk();
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.catalog.index'))->assertOk();
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.rooms.index'))->assertOk();
        $this->actingAs($petugas)->getJson(route('elabel.dynamic.movements.index'))->assertOk();
    }

    public function test_f2_real_pre_a2_database_without_archive_units_table_returns_404_when_feature_off_and_503_when_on(): void
    {
        $originalDefault = DB::getDefaultConnection();

        config()->set('database.connections.pre_a2_isolated', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('pre_a2_isolated');
        DB::setDefaultConnection('pre_a2_isolated');

        try {
            // Hanya buat tabel users — tabel archive_units benar-benar tidak ada pada DB uji
            Schema::connection('pre_a2_isolated')->create('users', function ($table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->string('role')->default('opd');
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });

            $this->assertFalse(Schema::hasTable('archive_units'));

            $superadmin = User::withoutEvents(static fn () => User::factory()->create(['role' => UserRole::SUPERADMIN]));
            $opdUser = User::withoutEvents(static fn () => User::factory()->create(['role' => UserRole::OPD]));

            // Fitur OFF: rute baru dengan model binding {unit} WAJIB 404 (tidak pernah 500)
            config()->set('archives.enabled', false);
            $this->actingAs($superadmin)->post('/elabel/dynamic/units/999/activate')->assertNotFound();
            $this->actingAs($superadmin)->postJson('/elabel/dynamic/units/999/activate')->assertNotFound();
            $this->actingAs($superadmin)->patchJson('/elabel/dynamic/units/999', ['nama' => 'X'])->assertNotFound();

            // Role tidak berizin tetap ditolak oleh CheckRole (redirect home)
            $this->actingAs($opdUser)->post('/elabel/dynamic/units/999/activate')->assertRedirect(route('home'));

            // Fitur ON pada DB tanpa archive_units: ditolak terkendali 503 sebelum model binding (tidak pernah 500)
            config()->set('archives.enabled', true);
            $this->actingAs($superadmin)->postJson('/elabel/dynamic/units/999/activate')->assertStatus(503);
            $this->actingAs($superadmin)->getJson('/elabel/dynamic/units')->assertStatus(503);
        } finally {
            DB::setDefaultConnection($originalDefault);
            DB::purge('pre_a2_isolated');
            app(ArchiveSchemaReadiness::class)->flushMemoized();
        }
    }

    public function test_f4_schema_readiness_query_count_stays_constant_for_1_2_and_5_units(): void
    {
        config()->set('archives.enabled', true);

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Perf', 'singkatan' => 'BPRF']);
        $unitService = app(ArchiveUnitService::class);

        $units = [];
        for ($i = 1; $i <= 5; $i++) {
            $units[] = ArchiveUnit::create([
                'opd_id' => $opd->id,
                'kode' => 'PERF-'.$i,
                'nama' => 'Unit Perf '.$i,
                'active' => true,
                'activated_at' => now()->utc(),
            ]);
        }
        config()->set('archives.pilot_unit_ids', array_map(static fn (ArchiveUnit $u): int => (int) $u->id, $units));

        $schemaQueriesByUnitCount = [];
        $totalQueriesByUnitCount = [];

        foreach ([1, 2, 5] as $count) {
            for ($i = 0; $i < 5; $i++) {
                $unitService->syncMembers($units[$i], $i < $count ? [$petugas->id] : [], $superadmin);
            }

            $this->actingAs($petugas)
                ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $units[0]->id])
                ->assertOk();

            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->actingAs($petugas)
                ->get(route('elabel.dashboard'))
                ->assertOk();

            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $schemaQueries = array_filter($queries, static function (array $entry): bool {
                $sql = strtolower((string) ($entry['query'] ?? ''));

                return str_contains($sql, 'information_schema')
                    || str_contains($sql, 'pragma')
                    || str_contains($sql, 'sqlite_master')
                    || str_contains($sql, 'sqlite_schema')
                    || str_contains($sql, 'show tables')
                    || str_contains($sql, 'show columns');
            });

            $schemaQueriesByUnitCount[$count] = count($schemaQueries);
            $totalQueriesByUnitCount[$count] = count($queries);
        }

        // Pemeriksaan skema wajib konstan (O(1)) untuk 1, 2, maupun 5 unit (<= 20 kueri di SQLite, ~6 kueri di MySQL)
        $this->assertGreaterThan(0, $schemaQueriesByUnitCount[1]);
        $this->assertLessThanOrEqual(20, $schemaQueriesByUnitCount[1]);
        $this->assertSame($schemaQueriesByUnitCount[1], $schemaQueriesByUnitCount[2]);
        $this->assertSame($schemaQueriesByUnitCount[1], $schemaQueriesByUnitCount[5]);

        // Total kueri dashboard 5 unit tidak membengkak linear mengikuti jumlah unit
        $this->assertLessThan(80, $totalQueriesByUnitCount[5]);
    }
}
