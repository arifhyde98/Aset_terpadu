<?php

/**
 * Reproducible Benchmark & Parity Harness — Tahap 1B Paket B2.4
 *
 * Hanya boleh berjalan terhadap instance MySQL privat terisolasi
 * (/tmp/sipat_1a_mysql/, database sipat_1a_isolated_test, --skip-networking).
 * Diproteksi penuh oleh IsolatedDatabaseGuard.
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\ActivityLogService;
use App\Services\Phase1bB2\ActivityProjectionSearchService;
use App\Services\Phase1bB2\ActivityProjectionService;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedDatabaseGuard;

// WAJIB: verifikasi isolasi sebelum membuat tabel/menulis satu baris pun.
IsolatedDatabaseGuard::assertCurrentConnectionSafe();

$opts = getopt('', ['scales:', 'output:']);
$scales = isset($opts['scales'])
    ? array_map('intval', array_filter(explode(',', (string) $opts['scales'])))
    : [100, 10000, 100000];
$outputPath = (string) ($opts['output'] ?? (__DIR__ . '/../benchmark_b2_results.json'));

$mysqlVersion = (string) (DB::selectOne('SELECT VERSION() AS v')->v ?? 'unknown');
$results = [
    'meta' => [
        'generated_at' => gmdate('c'),
        'php_version' => PHP_VERSION,
        'mysql_version' => $mysqlVersion,
        'database' => DB::getDatabaseName(),
        'scales' => $scales,
        'warmup_runs' => 1,
        'measured_runs' => 5,
    ],
    'scales' => [],
];

function medianMs(array $times): float
{
    sort($times);
    $n = count($times);
    if ($n === 0) {
        return 0.0;
    }
    $mid = intdiv($n, 2);
    return ($n % 2 === 1) ? $times[$mid] : ($times[$mid - 1] + $times[$mid]) / 2.0;
}

function measureRuns(callable $fn, int $warmup = 1, int $runs = 5): array
{
    for ($i = 0; $i < $warmup; $i++) {
        $fn();
    }
    $raw = [];
    for ($i = 0; $i < $runs; $i++) {
        $t0 = hrtime(true);
        $fn();
        $raw[] = round((hrtime(true) - $t0) / 1_000_000, 3);
    }

    return [
        'raw_times_ms' => $raw,
        'median_ms' => round(medianMs($raw), 3),
        'max_ms' => round(max($raw), 3),
    ];
}

function getInnoDbCounters(): array
{
    $dirty = DB::selectOne("SHOW GLOBAL STATUS LIKE 'Innodb_buffer_pool_pages_dirty'");
    $flushed = DB::selectOne("SHOW GLOBAL STATUS LIKE 'Innodb_buffer_pool_pages_flushed'");

    return [
        'pages_dirty' => (int) ($dirty->Value ?? 0),
        'pages_flushed' => (int) ($flushed->Value ?? 0),
    ];
}

function getTableSizesMb(array $tables): array
{
    $placeholders = implode(',', array_fill(0, count($tables), '?'));
    $rows = DB::select(
        "SELECT TABLE_NAME, DATA_LENGTH, INDEX_LENGTH, TABLE_ROWS
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$placeholders})",
        $tables
    );
    $out = [];
    foreach ($rows as $r) {
        $out[$r->TABLE_NAME] = [
            'data_mb' => round(((int) $r->DATA_LENGTH) / 1048576, 3),
            'index_mb' => round(((int) $r->INDEX_LENGTH) / 1048576, 3),
            'total_mb' => round((((int) $r->DATA_LENGTH) + ((int) $r->INDEX_LENGTH)) / 1048576, 3),
            'approx_rows' => (int) $r->TABLE_ROWS,
        ];
    }

    return $out;
}

function waitAndAnalyze(array $tables): array
{
    foreach ($tables as $t) {
        DB::statement("ANALYZE TABLE `{$t}`");
    }
    // Beri jeda singkat agar InnoDB flushing mereda untuk steady_state.
    usleep(300_000);
    return getInnoDbCounters();
}

function recreateSourceTables(): void
{
    B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
    foreach (['elabel_activity_logs', 'audit_logs', 'activities', 'users'] as $t) {
        Schema::dropIfExists($t);
    }

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password')->default('hashed');
        $table->timestamps();
    });

    Schema::create('activities', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id')->nullable()->index();
        $table->unsignedTinyInteger('module_id')->default(1);
        $table->string('module_key', 32)->default('erandis');
        $table->string('type')->default('info');
        $table->text('description')->nullable();
        $table->longText('old_data')->nullable();
        $table->longText('new_data')->nullable();
        $table->timestamps();

        $table->index(['module_id', 'created_at']);
        $table->index(['module_key', 'created_at']);
    });

    Schema::create('audit_logs', function (Blueprint $table) {
        $table->increments('id');
        $table->unsignedInteger('user_id')->nullable()->index('user_id');
        $table->string('action', 50);
        $table->string('entity', 50);
        $table->integer('entity_id')->nullable();
        $table->text('old_data')->nullable();
        $table->text('new_data')->nullable();
        $table->string('ip_address', 45)->nullable();
        $table->text('user_agent')->nullable();
        $table->dateTime('created_at')->nullable();
    });

    Schema::create('elabel_activity_logs', function (Blueprint $table) {
        $table->increments('id');
        $table->unsignedBigInteger('user_id')->nullable()->index();
        $table->string('action', 40)->index();
        $table->string('module', 80)->index();
        $table->string('description', 255);
        $table->longText('old_data')->nullable();
        $table->longText('new_data')->nullable();
        $table->dateTime('created_at')->nullable()->index();
    });
}

function seedScaleData(int $total): void
{
    $nowTs = strtotime('2026-12-30 10:00:00');
    $users = [];
    for ($u = 1; $u <= 10; $u++) {
        $users[] = [
            'id' => $u,
            'name' => $u === 1 ? 'Ahmad Fauzi' : "Pegawai Uji {$u}",
            'email' => "pegawai{$u}@pemda.test",
            'password' => 'hashed',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ];
    }
    DB::table('users')->insert($users);

    $nAct = intdiv($total, 2);
    $nAudit = intdiv($total, 4);
    $nElabel = $total - $nAct - $nAudit;

    $chunkSize = 1000;
    $batch = [];
    $modules = [
        ['key' => 'erandis', 'id' => 1],
        ['key' => 'sipat', 'id' => 2],
        ['key' => 'elabel', 'id' => 3],
        ['key' => 'pemanfaatan', 'id' => 1],
        ['key' => 'other', 'id' => 9],
    ];

    for ($i = 1; $i <= $nAct; $i++) {
        $m = $modules[$i % count($modules)];
        $dt = date('Y-m-d H:i:s', $nowTs - $i);
        $desc = "Aktivitas rutin modul {$m['key']} nomor {$i}";
        if ($i === 1) {
            $desc = 'Verifikasi NIBAR 12.01.01.01.0001 sertifikasi BPN target khusus';
        } elseif ($i === 2) {
            $desc = 'Mutasi kendaraan DN 1234 AB nomor rangka 0007';
        } elseif ($i === 3) {
            $desc = 'Persetujuan SK A1 tarif 100% potongan_khusus!';
        } elseif ($i === 4) {
            $desc = 'Sync gagal token=SECRET_BENCH_99 sessionId=SID_BENCH_88 privateKey=PK_BENCH_77';
        } elseif ($i % 500 === 0) {
            $desc = "Pembaruan berkas SK A1 kendaraan DN 1234 AB kode 0007 batch {$i}";
        } elseif ($i % 700 === 0) {
            $desc = "Audit token=RAHASIA_SAMPLE_{$i} pemeriksaan rutin";
        }

        $batch[] = [
            'id' => $i,
            'user_id' => ($i % 10) + 1,
            'module_id' => $m['id'],
            'module_key' => $m['key'],
            'type' => ($i % 3 === 0) ? 'create' : 'update',
            'description' => $desc,
            'old_data' => ($i % 4 === 0) ? '{"nilai":100}' : null,
            'new_data' => ($i % 4 === 0) ? '{"nilai":200}' : null,
            'created_at' => $dt,
            'updated_at' => $dt,
        ];
        if (count($batch) >= $chunkSize) {
            DB::table('activities')->insert($batch);
            $batch = [];
        }
    }
    if (!empty($batch)) {
        DB::table('activities')->insert($batch);
        $batch = [];
    }

    for ($i = 1; $i <= $nAudit; $i++) {
        $dt = date('Y-m-d H:i:s', $nowTs - $i);
        $namaAset = ($i === 1) ? 'Tanah SDN 0007 NIBAR 12.01.01.01.0001' : "Tanah Kantor Wilayah {$i}";
        $batch[] = [
            'id' => $i,
            'user_id' => ($i % 10) + 1,
            'action' => ($i % 2 === 0) ? 'update' : 'create',
            'entity' => 'aset_tanah',
            'entity_id' => $i,
            'old_data' => null,
            'new_data' => json_encode(['nama_aset' => $namaAset]),
            'created_at' => $dt,
        ];
        if (count($batch) >= $chunkSize) {
            DB::table('audit_logs')->insert($batch);
            $batch = [];
        }
    }
    if (!empty($batch)) {
        DB::table('audit_logs')->insert($batch);
        $batch = [];
    }

    for ($i = 1; $i <= $nElabel; $i++) {
        $dt = date('Y-m-d H:i:s', $nowTs - $i);
        $desc = ($i === 1)
            ? 'Pinjam arsip BPKB DN 1234 AB kode_map=A1'
            : "Pengelolaan arsip BPKB nomor {$i}";
        $batch[] = [
            'id' => $i,
            'user_id' => ($i % 10) + 1,
            'action' => 'create',
            'module' => 'bpkb',
            'description' => $desc,
            'old_data' => null,
            'new_data' => null,
            'created_at' => $dt,
        ];
        if (count($batch) >= $chunkSize) {
            DB::table('elabel_activity_logs')->insert($batch);
            $batch = [];
        }
    }
    if (!empty($batch)) {
        DB::table('elabel_activity_logs')->insert($batch);
    }
}

function populateProjectionsBulk(ActivityLogService $b1): float
{
    B2CandidateSchemaManager::install(['projections']);
    $t0 = hrtime(true);
    $now = '2026-12-30 10:00:00';
    $userNames = DB::table('users')->pluck('name', 'id')->all();

    // Gunakan INSERT batch cepat untuk membangun proyeksi sintetis (setara dengan ActivityProjectionService)
    $chunkSize = 1000;
    $lastId = 0;
    while (true) {
        $rows = DB::table('activities')->where('id', '>', $lastId)->orderBy('id')->limit($chunkSize)->get();
        if ($rows->isEmpty()) {
            break;
        }
        $batch = [];
        foreach ($rows as $r) {
            $lastId = (int) $r->id;
            $desc = $b1->sanitizeInlineText((string) ($r->description ?? ''));
            $mk = $b1->resolveActivityModuleKey($r->module_key, (int) $r->module_id);
            $batch[] = [
                'event_uuid' => sprintf('00000000-0000-4000-8000-%012d', $r->id),
                'correlation_id' => null,
                'source_table' => 'activities',
                'source_id' => (int) $r->id,
                'module_key' => $mk,
                'activity_type' => (string) $r->type,
                'source_created_at' => $r->created_at,
                'has_before' => !empty($r->old_data) ? 1 : 0,
                'has_after' => !empty($r->new_data) ? 1 : 0,
                'actor_identity_status' => 'unavailable',
                'actor_id' => $r->user_id,
                'actor_name' => null,
                'actor_role' => null,
                'actor_opd_id' => null,
                'actor_opd_name' => null,
                'actor_opd_source' => null,
                'actor_type' => 'unknown',
                'identity_recorded_at' => null,
                'sanitized_description' => $desc,
                'sanitized_search_text' => $desc,
                'sanitizer_version' => 'r2.1-v1',
                'projected_at' => $now,
                'search_rebuilt_at' => null,
            ];
        }
        DB::table('activity_event_projections')->insert($batch);
    }

    $lastId = 0;
    while (true) {
        $rows = DB::table('audit_logs')->where('id', '>', $lastId)->orderBy('id')->limit($chunkSize)->get();
        if ($rows->isEmpty()) {
            break;
        }
        $batch = [];
        foreach ($rows as $r) {
            $lastId = (int) $r->id;
            $desc = $b1->sanitizeInlineText($b1->formatAuditLogDescription($r));
            $batch[] = [
                'event_uuid' => sprintf('00000000-0000-4000-9000-%012d', $r->id),
                'correlation_id' => null,
                'source_table' => 'audit_logs',
                'source_id' => (int) $r->id,
                'module_key' => 'sipat',
                'activity_type' => (string) $r->action,
                'source_created_at' => $r->created_at,
                'has_before' => !empty($r->old_data) ? 1 : 0,
                'has_after' => !empty($r->new_data) ? 1 : 0,
                'actor_identity_status' => 'unavailable',
                'actor_id' => $r->user_id,
                'actor_name' => null,
                'actor_role' => null,
                'actor_opd_id' => null,
                'actor_opd_name' => null,
                'actor_opd_source' => null,
                'actor_type' => 'unknown',
                'identity_recorded_at' => null,
                'sanitized_description' => $desc,
                'sanitized_search_text' => $desc,
                'sanitizer_version' => 'r2.1-v1',
                'projected_at' => $now,
                'search_rebuilt_at' => null,
            ];
        }
        DB::table('activity_event_projections')->insert($batch);
    }

    $lastId = 0;
    while (true) {
        $rows = DB::table('elabel_activity_logs')->where('id', '>', $lastId)->orderBy('id')->limit($chunkSize)->get();
        if ($rows->isEmpty()) {
            break;
        }
        $batch = [];
        foreach ($rows as $r) {
            $lastId = (int) $r->id;
            $desc = $b1->sanitizeInlineText((string) ($r->description ?? ''));
            $batch[] = [
                'event_uuid' => sprintf('00000000-0000-4000-a000-%012d', $r->id),
                'correlation_id' => null,
                'source_table' => 'elabel_activity_logs',
                'source_id' => (int) $r->id,
                'module_key' => 'elabel',
                'activity_type' => (string) $r->action,
                'source_created_at' => $r->created_at,
                'has_before' => !empty($r->old_data) ? 1 : 0,
                'has_after' => !empty($r->new_data) ? 1 : 0,
                'actor_identity_status' => 'unavailable',
                'actor_id' => $r->user_id,
                'actor_name' => null,
                'actor_role' => null,
                'actor_opd_id' => null,
                'actor_opd_name' => null,
                'actor_opd_source' => null,
                'actor_type' => 'unknown',
                'identity_recorded_at' => null,
                'sanitized_description' => $desc,
                'sanitized_search_text' => $desc,
                'sanitizer_version' => 'r2.1-v1',
                'projected_at' => $now,
                'search_rebuilt_at' => null,
            ];
        }
        DB::table('activity_event_projections')->insert($batch);
    }

    unset($userNames);
    return round((hrtime(true) - $t0) / 1_000_000, 2);
}

function addDdlTimed(string $sql): array
{
    $t0 = hrtime(true);
    try {
        DB::statement($sql);
        return ['ok' => true, 'duration_ms' => round((hrtime(true) - $t0) / 1_000_000, 2), 'error' => null];
    } catch (\Throwable $e) {
        return ['ok' => false, 'duration_ms' => round((hrtime(true) - $t0) / 1_000_000, 2), 'error' => $e->getMessage()];
    }
}

function runSourceQueries(ActivityLogService $b1): array
{
    return [
        'page_1' => measureRuns(fn () => $b1->getPaginatedActivities('all', '', 1, '/activities')),
        'page_2' => measureRuns(fn () => $b1->getPaginatedActivities('all', '', 2, '/activities')),
        'filter_sipat' => measureRuns(fn () => $b1->getPaginatedActivities('sipat', '', 1, '/activities')),
        'filter_pemanfaatan' => measureRuns(fn () => $b1->getPaginatedActivities('pemanfaatan', '', 1, '/activities')),
        'search_common' => measureRuns(fn () => $b1->getPaginatedActivities('all', 'Aktivitas rutin', 1, '/activities')),
        'search_nibar' => measureRuns(fn () => $b1->getPaginatedActivities('all', '12.01.01.01.0001', 1, '/activities')),
        'search_plate' => measureRuns(fn () => $b1->getPaginatedActivities('all', 'DN 1234 AB', 1, '/activities')),
        'search_short' => measureRuns(fn () => $b1->getPaginatedActivities('all', 'SK', 1, '/activities')),
        'search_secret' => measureRuns(fn () => $b1->getPaginatedActivities('all', 'SECRET_BENCH_99', 1, '/activities')),
        'detail' => measureRuns(fn () => $b1->findDetail('activities', 1)),
    ];
}

function runProjectionQueries(ActivityProjectionSearchService $b2, ActivityLogService $b1, string $mode): array
{
    return [
        'page_1' => measureRuns(fn () => $b2->search('all', '', 1, '/activities', [], 20, $mode, true)),
        'page_2' => measureRuns(fn () => $b2->search('all', '', 2, '/activities', [], 20, $mode, true)),
        'filter_sipat' => measureRuns(fn () => $b2->search('sipat', '', 1, '/activities', [], 20, $mode, true)),
        'filter_pemanfaatan' => measureRuns(fn () => $b2->search('pemanfaatan', '', 1, '/activities', [], 20, $mode, true)),
        'search_common' => measureRuns(fn () => $b2->search('all', 'Aktivitas rutin', 1, '/activities', [], 20, $mode, true)),
        'search_nibar' => measureRuns(fn () => $b2->search('all', '12.01.01.01.0001', 1, '/activities', [], 20, $mode, true)),
        'search_plate' => measureRuns(fn () => $b2->search('all', 'DN 1234 AB', 1, '/activities', [], 20, $mode, true)),
        'search_short' => measureRuns(fn () => $b2->search('all', 'SK', 1, '/activities', [], 20, $mode, true)),
        'search_secret' => measureRuns(fn () => $b2->search('all', 'SECRET_BENCH_99', 1, '/activities', [], 20, $mode, true)),
        'detail' => measureRuns(fn () => $b1->findDetail('activities', 1)),
    ];
}

function checkParityVsB1(ActivityLogService $b1, ActivityProjectionSearchService $b2, string $mode): array
{
    $queries = [
        'sertifi', 'BPN', '12.01.01.01.0001', 'DN 1234 AB', '0007',
        '100%', 'potongan_khusus!', 'DN', 'SK', 'A1',
        'Ahmad Fauzi', 'token=', 'SECRET_BENCH_99', 'SID_BENCH_88', 'PK_BENCH_77',
    ];
    $report = [];
    foreach ($queries as $q) {
        $r1 = $b1->getPaginatedActivities('all', $q, 1, '/activities');
        $r2 = $b2->search('all', $q, 1, '/activities', [], 20, $mode, true);
        $p1 = collect($r1['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
        $p2 = collect($r2['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
        $match = ($p1 === $p2 && $r1['counts'] === $r2['counts']);
        $report[$q] = [
            'match' => $match,
            'b1_total' => $r1['counts']['all'],
            'b2_total' => $r2['counts']['all'],
        ];
    }

    return $report;
}

function measureWriteCost1000(string $table, bool $withProjection = false): float
{
    $startId = (int) DB::table($table)->max('id') + 1000;
    $t0 = hrtime(true);
    DB::beginTransaction();
    try {
        for ($i = 0; $i < 1000; $i++) {
            $id = $startId + $i;
            DB::table($table)->insert([
                'id' => $id,
                'user_id' => 1,
                'module_id' => 1,
                'module_key' => 'erandis',
                'type' => 'info',
                'description' => "Benchmark write cost row {$id}",
                'created_at' => '2026-12-30 12:00:00',
                'updated_at' => '2026-12-30 12:00:00',
            ]);
            if ($withProjection) {
                DB::table('activity_event_projections')->insert([
                    'event_uuid' => sprintf('11111111-1111-4111-8111-%012d', $id),
                    'source_table' => 'activities',
                    'source_id' => $id,
                    'module_key' => 'erandis',
                    'activity_type' => 'info',
                    'source_created_at' => '2026-12-30 12:00:00',
                    'actor_identity_status' => 'unavailable',
                    'actor_type' => 'unknown',
                    'sanitized_description' => "Benchmark write cost row {$id}",
                    'sanitized_search_text' => "Benchmark write cost row {$id}",
                    'sanitizer_version' => 'r2.1-v1',
                    'projected_at' => '2026-12-30 12:00:00',
                ]);
            }
        }
        DB::commit();
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
    $elapsedMs = round((hrtime(true) - $t0) / 1_000_000, 2);

    // Bersihkan baris uji biaya tulis agar tidak mengotori skala
    if ($withProjection) {
        DB::table('activity_event_projections')->where('source_table', 'activities')->where('source_id', '>=', $startId)->delete();
    }
    DB::table($table)->where('id', '>=', $startId)->delete();

    return $elapsedMs;
}

foreach ($scales as $scale) {
    fwrite(STDERR, "=== Scale {$scale} ===\n");
    recreateSourceTables();
    seedScaleData($scale);

    $b1 = app(ActivityLogService::class);
    $b1->resetSchemaCache();
    $b2 = app(ActivityProjectionSearchService::class);

    $scaleData = [
        'post_seed_counters' => getInnoDbCounters(),
        'variants' => [],
        'ddl' => [],
        'write_cost_1000_ms' => [],
        'sizes_mb' => [],
        'explain' => [],
        'parity' => [],
    ];

    $sourceTables = ['activities', 'audit_logs', 'elabel_activity_logs'];

    // V0: Baseline B1 (post_seed lalu steady_state)
    $scaleData['sizes_mb']['baseline'] = getTableSizesMb($sourceTables);
    $scaleData['variants']['V0_B1_BASELINE_POST_SEED'] = runSourceQueries($b1);
    $scaleData['steady_state_counters'] = waitAndAnalyze($sourceTables);
    $scaleData['variants']['V0_B1_BASELINE_STEADY'] = runSourceQueries($b1);
    $scaleData['write_cost_1000_ms']['V0_baseline'] = measureWriteCost1000('activities', false);
    $scaleData['explain']['V0_activities_list'] = DB::select('EXPLAIN SELECT id, created_at FROM activities ORDER BY created_at DESC, id DESC LIMIT 20');
    $scaleData['explain']['V0_audit_list'] = DB::select('EXPLAIN SELECT id, created_at FROM audit_logs ORDER BY created_at DESC, id DESC LIMIT 20');

    // V1A: activities(created_at) tunggal
    $scaleData['ddl']['V1A_act_created_single'] = addDdlTimed('ALTER TABLE activities ADD INDEX idx_b2_act_created (created_at), ALGORITHM=INPLACE, LOCK=NONE');
    DB::statement('ANALYZE TABLE activities');
    $scaleData['variants']['V1A_ACT_CREATED_SINGLE'] = runSourceQueries($b1);
    $scaleData['explain']['V1A_activities_list'] = DB::select('EXPLAIN SELECT id, created_at FROM activities ORDER BY created_at DESC, id DESC LIMIT 20');
    DB::statement('ALTER TABLE activities DROP INDEX idx_b2_act_created');

    // V1A2: activities(created_at, id)
    $scaleData['ddl']['V1A2_act_created_id'] = addDdlTimed('ALTER TABLE activities ADD INDEX idx_b2_act_created_id (created_at, id), ALGORITHM=INPLACE, LOCK=NONE');
    DB::statement('ANALYZE TABLE activities');
    $scaleData['variants']['V1A2_ACT_CREATED_ID'] = runSourceQueries($b1);
    DB::statement('ALTER TABLE activities DROP INDEX idx_b2_act_created_id');

    // V1B: activities(module_key, module_id, created_at, id)
    $scaleData['ddl']['V1B_act_mod_created'] = addDdlTimed('ALTER TABLE activities ADD INDEX idx_b2_act_mod_created (module_key, module_id, created_at, id), ALGORITHM=INPLACE, LOCK=NONE');
    DB::statement('ANALYZE TABLE activities');
    $scaleData['variants']['V1B_ACT_MOD_CREATED'] = runSourceQueries($b1);
    DB::statement('ALTER TABLE activities DROP INDEX idx_b2_act_mod_created');

    // V1C: audit_logs(created_at) tunggal
    $scaleData['ddl']['V1C_audit_created_single'] = addDdlTimed('ALTER TABLE audit_logs ADD INDEX idx_b2_audit_created (created_at), ALGORITHM=INPLACE, LOCK=NONE');
    DB::statement('ANALYZE TABLE audit_logs');
    $scaleData['variants']['V1C_AUDIT_CREATED_SINGLE'] = runSourceQueries($b1);
    $scaleData['explain']['V1C_audit_list'] = DB::select('EXPLAIN SELECT id, created_at FROM audit_logs ORDER BY created_at DESC, id DESC LIMIT 20');
    DB::statement('ALTER TABLE audit_logs DROP INDEX idx_b2_audit_created');

    // V1C2: audit_logs(created_at, id)
    $scaleData['ddl']['V1C2_audit_created_id'] = addDdlTimed('ALTER TABLE audit_logs ADD INDEX idx_b2_audit_created_id (created_at, id), ALGORITHM=INPLACE, LOCK=NONE');
    DB::statement('ANALYZE TABLE audit_logs');
    $scaleData['variants']['V1C2_AUDIT_CREATED_ID'] = runSourceQueries($b1);
    DB::statement('ALTER TABLE audit_logs DROP INDEX idx_b2_audit_created_id');

    // V1D: Kombinasi indeks sumber non-redundan terbaik
    fwrite(STDERR, "  [{$scale}] V1D winning indexes\n");
    addDdlTimed('ALTER TABLE activities ADD INDEX idx_act_created_at (created_at), ALGORITHM=INPLACE, LOCK=NONE');
    addDdlTimed('ALTER TABLE activities ADD INDEX idx_act_mod_key_id_created (module_key, module_id, created_at), ALGORITHM=INPLACE, LOCK=NONE');
    addDdlTimed('ALTER TABLE audit_logs ADD INDEX idx_audit_created_at (created_at), ALGORITHM=INPLACE, LOCK=NONE');
    waitAndAnalyze($sourceTables);
    $scaleData['sizes_mb']['with_source_indexes'] = getTableSizesMb($sourceTables);
    $scaleData['variants']['V1D_WINNING_SOURCE_INDEXES'] = runSourceQueries($b1);
    $scaleData['write_cost_1000_ms']['V1D_source_indexes'] = measureWriteCost1000('activities', false);

    // V2: Proyeksi TANPA FULLTEXT (LIKE)
    fwrite(STDERR, "  [{$scale}] V2 projection LIKE\n");
    $scaleData['ddl']['V2_projection_backfill_ms'] = populateProjectionsBulk($b1);
    waitAndAnalyze(['activity_event_projections']);
    $scaleData['sizes_mb']['projection_like'] = getTableSizesMb(['activity_event_projections']);
    $scaleData['variants']['V2_PROJECTION_LIKE'] = runProjectionQueries($b2, $b1, 'like');
    $scaleData['write_cost_1000_ms']['V2_projection_like'] = measureWriteCost1000('activities', true);
    $scaleData['explain']['V2_projection_search'] = DB::select("EXPLAIN SELECT source_table, source_id FROM activity_event_projections WHERE LOWER(COALESCE(sanitized_search_text, '')) LIKE '%12.01.01.01.0001%' ESCAPE '!' ORDER BY source_created_at DESC LIMIT 20");
    if ($scale <= 10000) {
        $scaleData['parity']['V2_PROJECTION_LIKE'] = checkParityVsB1($b1, $b2, 'like');
    }

    // V3A: Proyeksi dengan FULLTEXT standar (uji apakah LOCK=NONE diterima!)
    fwrite(STDERR, "  [{$scale}] V3A projection FT standard\n");
    $ftStdInplace = addDdlTimed('ALTER TABLE activity_event_projections ADD FULLTEXT INDEX ft_aep_std (sanitized_search_text), ALGORITHM=INPLACE, LOCK=NONE');
    if (!$ftStdInplace['ok']) {
        $ftStdFallback = addDdlTimed('ALTER TABLE activity_event_projections ADD FULLTEXT INDEX ft_aep_std (sanitized_search_text)');
        $scaleData['ddl']['V3A_ft_standard'] = ['lock_none_attempt' => $ftStdInplace, 'default_attempt' => $ftStdFallback];
    } else {
        $scaleData['ddl']['V3A_ft_standard'] = ['lock_none_attempt' => $ftStdInplace];
    }
    waitAndAnalyze(['activity_event_projections']);
    $scaleData['sizes_mb']['projection_ft_std'] = getTableSizesMb(['activity_event_projections']);
    $scaleData['variants']['V3A_PROJECTION_FT_STANDARD'] = runProjectionQueries($b2, $b1, 'ft_standard');
    if ($scale <= 10000) {
        $scaleData['parity']['V3A_PROJECTION_FT_STANDARD'] = checkParityVsB1($b1, $b2, 'ft_standard');
    }
    DB::statement('ALTER TABLE activity_event_projections DROP INDEX ft_aep_std');

    // V3B: Proyeksi dengan FULLTEXT ngram hybrid (prefilter + LIKE eksak + fallback)
    fwrite(STDERR, "  [{$scale}] V3B projection FT ngram hybrid\n");
    $ftNgramInplace = addDdlTimed('ALTER TABLE activity_event_projections ADD FULLTEXT INDEX ft_aep_ngram (sanitized_search_text) WITH PARSER ngram, ALGORITHM=INPLACE, LOCK=NONE');
    if (!$ftNgramInplace['ok']) {
        $ftNgramFallback = addDdlTimed('ALTER TABLE activity_event_projections ADD FULLTEXT INDEX ft_aep_ngram (sanitized_search_text) WITH PARSER ngram');
        $scaleData['ddl']['V3B_ft_ngram'] = ['lock_none_attempt' => $ftNgramInplace, 'default_attempt' => $ftNgramFallback];
    } else {
        $scaleData['ddl']['V3B_ft_ngram'] = ['lock_none_attempt' => $ftNgramInplace];
    }
    waitAndAnalyze(['activity_event_projections']);
    $scaleData['sizes_mb']['projection_ft_ngram'] = getTableSizesMb(['activity_event_projections']);
    $scaleData['variants']['V3B_PROJECTION_FT_NGRAM_HYBRID'] = runProjectionQueries($b2, $b1, 'ft_ngram_hybrid');
    $scaleData['write_cost_1000_ms']['V3B_projection_ft_ngram'] = measureWriteCost1000('activities', true);
    $scaleData['explain']['V3B_projection_ft_ngram_nibar'] = DB::select('EXPLAIN SELECT source_table, source_id FROM activity_event_projections WHERE MATCH(sanitized_search_text) AGAINST(\'"0001"\' IN BOOLEAN MODE)');
    if ($scale <= 10000) {
        $scaleData['parity']['V3B_PROJECTION_FT_NGRAM_HYBRID'] = checkParityVsB1($b1, $b2, 'ft_ngram_hybrid');
    }

    $results['scales'][(string) $scale] = $scaleData;
}

file_put_contents($outputPath, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
fwrite(STDERR, "Saved benchmark results to {$outputPath}\n");
