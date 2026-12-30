<?php

namespace Tests\Feature\Phase1bB2;

use App\Models\ActivityEventProjection;
use App\Services\ActivityLogService;
use App\Services\Phase1bB2\ActivityProjectionSearchService;
use App\Services\Phase1bB2\ActivityProjectionService;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class ActivityProjectionIdentityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->ensureMinimalSourceSchema();
        B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
        B2CandidateSchemaManager::install(['projections']);
    }

    protected function tearDown(): void
    {
        if (config('app.env') === 'testing') {
            DB::table('activity_event_projections')->delete();
            DB::table('activities')->delete();
            DB::table('audit_logs')->delete();
            DB::table('elabel_activity_logs')->delete();
            DB::table('users')->delete();
        }
        parent::tearDown();
    }

    private function ensureMinimalSourceSchema(): void
    {
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password')->default('hashed');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('activities')) {
            Schema::create('activities', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedTinyInteger('module_id')->default(1);
                $table->string('module_key', 32)->default('erandis');
                $table->string('type')->default('info');
                $table->text('description')->nullable();
                $table->longText('old_data')->nullable();
                $table->longText('new_data')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('action', 50);
                $table->string('entity', 50);
                $table->integer('entity_id')->nullable();
                $table->text('old_data')->nullable();
                $table->text('new_data')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }
        if (!Schema::hasTable('elabel_activity_logs')) {
            Schema::create('elabel_activity_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action', 40);
                $table->string('module', 80)->default('bpkb');
                $table->string('description', 255);
                $table->longText('old_data')->nullable();
                $table->longText('new_data')->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }
    }

    public function test_projection_schema_omits_actor_email_and_enforces_unique_source_pair(): void
    {
        $this->assertFalse(
            Schema::hasColumn('activity_event_projections', 'actor_email'),
            'Kolom actor_email tidak boleh ada pada tabel proyeksi B2.1 tanpa justifikasi.'
        );

        $service = app(ActivityProjectionService::class);
        $correlationId = (string) Str::uuid();

        // ID=7 bertabrakan lintas 3 tabel sumber -> ketiganya wajib masuk sebagai baris terpisah!
        $p1 = $service->projectRecord('activities', (object) [
            'id' => 7, 'user_id' => 1, 'module_key' => 'erandis', 'module_id' => 1,
            'type' => 'update', 'description' => 'Ubah kendaraan DN 1007 AB', 'created_at' => '2026-12-01 10:00:00',
        ], ['actor_id' => 1, 'actor_name' => 'Budi Santoso', 'actor_role' => 'admin_opd', 'actor_opd_id' => 10, 'actor_opd_name' => 'Dinas Perhubungan', 'actor_opd_source' => 'opds', 'actor_type' => 'user'], $correlationId);

        $p2 = $service->projectRecord('audit_logs', (object) [
            'id' => 7, 'user_id' => 1, 'action' => 'update', 'entity' => 'aset_tanah',
            'entity_id' => 99, 'new_data' => '{"nama_aset":"Tanah Kantor"}', 'created_at' => '2026-12-01 10:01:00',
        ], null, $correlationId);

        $p3 = $service->projectRecord('elabel_activity_logs', (object) [
            'id' => 7, 'user_id' => 1, 'action' => 'create', 'description' => 'Registrasi BPKB 0007', 'created_at' => '2026-12-01 10:02:00',
        ], null, $correlationId);

        $this->assertSame(3, ActivityEventProjection::query()->count());
        $this->assertNotSame($p1->event_uuid, $p2->event_uuid);
        $this->assertNotSame($p2->event_uuid, $p3->event_uuid);
        $this->assertSame($correlationId, $p1->correlation_id);
        $this->assertNotSame($p1->event_uuid, $p1->correlation_id);

        // Upsert unik pada DB harus menolak duplikat langsung (source_table, source_id)
        $this->expectException(QueryException::class);
        DB::table('activity_event_projections')->insert([
            'event_uuid' => (string) Str::uuid(),
            'source_table' => 'activities',
            'source_id' => 7,
            'module_key' => 'erandis',
            'projected_at' => now(),
        ]);
    }

    public function test_historical_identity_survives_user_mutation_deletion_and_search_rebuild(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Siti Aminah',
            'email' => 'siti.lama@pemda.test',
            'password' => 'hashed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $record = (object) [
            'id' => 101,
            'user_id' => $userId,
            'module_key' => 'sipat',
            'module_id' => 2,
            'type' => 'update',
            'description' => 'Perbarui NIBAR 12.01.01.01.0001 token=RAHASIA_B2_TEST_99',
            'created_at' => '2026-12-05 08:30:00',
        ];

        $service = app(ActivityProjectionService::class);
        $proj = $service->projectRecord('activities', $record, [
            'actor_id' => $userId,
            'actor_name' => 'Siti Aminah',
            'actor_role' => 'operator_opd',
            'actor_opd_id' => 42,
            'actor_opd_name' => 'Dinas Pekerjaan Umum',
            'actor_opd_source' => 'opds',
            'actor_type' => 'user',
        ]);

        $originalUuid = $proj->event_uuid;
        $this->assertStringNotContainsString('RAHASIA_B2_TEST_99', (string) $proj->sanitized_description);
        $this->assertStringNotContainsString('RAHASIA_B2_TEST_99', (string) $proj->sanitized_search_text);
        $this->assertStringContainsString('[DISAMARKAN]', (string) $proj->sanitized_description);

        // Mutasi profil user lalu hapus akun user!
        DB::table('users')->where('id', $userId)->update(['name' => 'Nama Baru Pindahan', 'email' => 'baru@pemda.test']);
        DB::table('users')->where('id', $userId)->delete();

        // Upsert ulang & rebuild search text dengan versi sanitizer baru
        $rebuilt = $service->rebuildSearchText($proj->fresh(), $record, 'r2.1-v2');

        $this->assertSame($originalUuid, $rebuilt->event_uuid);
        $this->assertSame('captured', $rebuilt->actor_identity_status);
        $this->assertSame($userId, $rebuilt->actor_id);
        $this->assertSame('Siti Aminah', $rebuilt->actor_name);
        $this->assertSame('operator_opd', $rebuilt->actor_role);
        $this->assertSame(42, $rebuilt->actor_opd_id);
        $this->assertSame('Dinas Pekerjaan Umum', $rebuilt->actor_opd_name);
        $this->assertSame('r2.1-v2', $rebuilt->sanitizer_version);
        $this->assertNotNull($rebuilt->search_rebuilt_at);
        $this->assertStringContainsString('Siti Aminah', (string) $rebuilt->sanitized_search_text);
        $this->assertStringNotContainsString('Nama Baru Pindahan', (string) $rebuilt->sanitized_search_text);
        $this->assertStringNotContainsString('RAHASIA_B2_TEST_99', (string) $rebuilt->sanitized_search_text);
    }

    public function test_legacy_record_without_snapshot_uses_unavailable_and_never_backfills_from_users(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Profil Saat Ini Bukan Bukti',
            'email' => 'current@pemda.test',
            'password' => 'hashed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(ActivityProjectionService::class);
        $proj = $service->projectRecord('activities', (object) [
            'id' => 202,
            'user_id' => $userId,
            'module_key' => 'erandis',
            'module_id' => 1,
            'type' => 'create',
            'description' => 'Data historis lama tanpa snapshot',
            'created_at' => '2024-01-10 09:00:00',
        ], null);

        $this->assertSame('unavailable', $proj->actor_identity_status);
        $this->assertSame($userId, $proj->actor_id);
        $this->assertNull($proj->actor_name);
        $this->assertNull($proj->actor_role);
        $this->assertNull($proj->actor_opd_id);
        $this->assertNull($proj->actor_opd_name);
        $this->assertSame('unknown', $proj->actor_type);
        $this->assertNull($proj->identity_recorded_at);
        $this->assertStringNotContainsString('Profil Saat Ini', (string) $proj->sanitized_search_text);
    }

    public function test_search_falls_back_to_b1_when_projection_disabled_or_lagging(): void
    {
        DB::table('activities')->insert([
            'id' => 501,
            'user_id' => null,
            'module_key' => 'sipat',
            'module_id' => 2,
            'type' => 'create',
            'description' => 'Aset tanah lag proyeksi secret=JANGAN_BOCOR_KE_PENCARIAN',
            'created_at' => '2026-12-10 10:00:00',
            'updated_at' => '2026-12-10 10:00:00',
        ]);

        $searchService = app(ActivityProjectionSearchService::class);

        // 1. Flag default disabled -> memakai B1 ActivityLogService
        config()->set('activity_b2.enabled', false);
        $resDisabled = $searchService->search('all', 'lag proyeksi');
        $this->assertArrayNotHasKey('engine', $resDisabled);
        $this->assertSame(1, $resDisabled['counts']['sipat']);

        // 2. Flag enabled tetapi tabel proyeksi belum lengkap (lag = 1) -> fallback otomatis ke B1
        config()->set('activity_b2.enabled', true);
        $resLag = $searchService->search('all', 'lag proyeksi');
        $this->assertArrayNotHasKey('engine', $resLag);
        $this->assertSame(1, $resLag['counts']['sipat']);

        // 3. Rahasia tersamarkan tidak pernah cocok di pencarian B1 maupun proyeksi
        $resSecret = $searchService->search('all', 'JANGAN_BOCOR_KE_PENCARIAN');
        $this->assertSame(0, $resSecret['counts']['all']);
    }
}
