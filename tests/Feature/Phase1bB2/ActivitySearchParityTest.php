<?php

namespace Tests\Feature\Phase1bB2;

use App\Services\ActivityLogService;
use App\Services\Phase1bB2\ActivityProjectionSearchService;
use App\Services\Phase1bB2\ActivityProjectionService;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class ActivitySearchParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->ensureMinimalSourceSchema();
        B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
        B2CandidateSchemaManager::install(['projections']);
        $this->seedParityDataset();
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

    private function seedParityDataset(): void
    {
        $u1 = DB::table('users')->insertGetId([
            'name' => 'Ahmad Fauzi',
            'email' => 'ahmad.fauzi@pemda.test',
            'password' => 'hashed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activities = [
            ['id' => 1, 'user_id' => $u1, 'module_key' => 'erandis', 'module_id' => 1, 'type' => 'update', 'description' => 'Mutasi kendaraan DN 1234 AB nomor rangka 0007', 'created_at' => '2026-12-01 10:00:00'],
            ['id' => 2, 'user_id' => $u1, 'module_key' => 'sipat', 'module_id' => 2, 'type' => 'update', 'description' => 'Verifikasi NIBAR 12.01.01.01.0001 sertifikasi BPN', 'created_at' => '2026-12-01 10:01:00'],
            ['id' => 3, 'user_id' => null, 'module_key' => 'pemanfaatan', 'module_id' => 1, 'type' => 'approve', 'description' => 'Persetujuan SK A1 tarif 100% potongan_khusus!', 'created_at' => '2026-12-01 10:02:00'],
            ['id' => 4, 'user_id' => $u1, 'module_key' => 'sipat', 'module_id' => 2, 'type' => 'info', 'description' => 'Sync gagal token=SECRET_ALPHA sessionId=SID_BETA privateKey=PK_GAMMA', 'created_at' => '2026-12-01 10:03:00'],
            ['id' => 5, 'user_id' => $u1, 'module_key' => 'erandis', 'module_id' => 1, 'type' => 'info', 'description' => 'Pemeliharaan berkala bus dinas tanpa tanggal', 'created_at' => null],
        ];
        DB::table('activities')->insert($activities);

        $auditLogs = [
            ['id' => 1, 'user_id' => $u1, 'action' => 'create', 'entity' => 'aset_tanah', 'entity_id' => 50, 'new_data' => '{"nama_aset":"Tanah SDN 0007"}', 'created_at' => '2026-12-01 10:04:00'],
        ];
        DB::table('audit_logs')->insert($auditLogs);

        $elabelLogs = [
            ['id' => 1, 'user_id' => $u1, 'action' => 'create', 'module' => 'bpkb', 'description' => 'Pinjam arsip BPKB DN 1234 AB kode_map=A1', 'created_at' => '2026-12-01 10:05:00'],
        ];
        DB::table('elabel_activity_logs')->insert($elabelLogs);

        $projector = app(ActivityProjectionService::class);
        foreach ($activities as $row) {
            $projector->projectRecord('activities', (object) $row, null);
        }
        foreach ($auditLogs as $row) {
            $projector->projectRecord('audit_logs', (object) $row, null);
        }
        foreach ($elabelLogs as $row) {
            $projector->projectRecord('elabel_activity_logs', (object) $row, null);
        }
    }

    public function test_projection_like_matches_b1_across_all_edge_cases(): void
    {
        $b1 = app(ActivityLogService::class);
        $b1->resetSchemaCache();
        $b2 = app(ActivityProjectionSearchService::class);

        $queries = [
            'sertifi',              // potongan kata
            'BPN',                  // singkatan
            '12.01.01.01.0001',     // NIBAR dengan tanda baca
            'DN 1234 AB',           // nomor polisi
            '0007',                 // angka nol di depan
            '100%',                 // LIKE literal %
            'potongan_khusus!',     // LIKE literal _ dan !
            'DN',                   // kata pendek 2 huruf
            'SK',                   // kata pendek 2 huruf
            'A1',                   // kata pendek alfanumerik
            'Ahmad Fauzi',          // nama pelaku
            'token=',               // label kredensial yang tetap terlihat
            'SECRET_ALPHA',         // nilai rahasia -> wajib 0 hasil pada keduanya
            'SID_BETA',             // nilai rahasia sessionId -> wajib 0
            'PK_GAMMA',             // nilai rahasia privateKey -> wajib 0
            'tidak_ada_sama_sekali', // kasus batas kosong
        ];

        foreach ($queries as $q) {
            $r1 = $b1->getPaginatedActivities('all', $q, 1, '/activities');
            $r2 = $b2->search('all', $q, 1, '/activities', [], 20, 'like');

            $pairs1 = collect($r1['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
            $pairs2 = collect($r2['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();

            $this->assertSame($pairs1, $pairs2, "Paritas urutan/ID gagal untuk query '{$q}'");
            $this->assertSame($r1['counts'], $r2['counts'], "Paritas counts gagal untuk query '{$q}'");
        }
    }

    public function test_director_missing_source_and_orphan_do_not_cancel(): void
    {
        $id = DB::table('activity_event_projections')->where('source_table', 'activities')->min('source_id');
        DB::table('activity_event_projections')->where('source_table', 'activities')
            ->where('source_id', $id)->update(['source_id' => 987654]);
        $this->assertFalse(app(ActivityProjectionService::class)->countLaggingSources()['complete']);
    }

    public function test_director_actor_email_matches_b1(): void
    {
        $q = 'ahmad.fauzi@pemda.test';
        $b1 = app(ActivityLogService::class);
        $b1->resetSchemaCache();
        $expected = $b1->getPaginatedActivities('all', $q, 1, '/activities');
        $actual = app(ActivityProjectionSearchService::class)->search('all', $q, 1, '/activities', [], 20, 'like');
        $this->assertSame($expected['activities']->total(), $actual['activities']->total());
    }

    public function test_missing_and_orphan_projection_forces_fallback_to_b1_with_exact_parity(): void
    {
        $id = DB::table('activity_event_projections')->where('source_table', 'activities')->min('source_id');
        DB::table('activity_event_projections')->where('source_table', 'activities')
            ->where('source_id', $id)->update(['source_id' => 987654]);

        $lag = app(ActivityProjectionService::class)->countLaggingSources();
        $this->assertFalse($lag['complete']);
        $this->assertSame(1, $lag['total_missing']);
        $this->assertSame(1, $lag['total_orphan']);
        $this->assertArrayHasKey('check_duration_ms', $lag);

        config()->set('activity_b2.enabled', true);
        $b1 = app(ActivityLogService::class);
        $b1->resetSchemaCache();
        $expected = $b1->getPaginatedActivities('all', 'DN 1234 AB', 1, '/activities');
        $actual = app(ActivityProjectionSearchService::class)->search('all', 'DN 1234 AB', 1, '/activities', [], 20, 'like');

        // Wajib jatuh ke jalur cadangan B1 (tanpa kunci 'engine')
        $this->assertArrayNotHasKey('engine', $actual);
        $p1 = collect($expected['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
        $p2 = collect($actual['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
        $this->assertSame($p1, $p2);
        $this->assertSame($expected['counts'], $actual['counts']);
    }
}
