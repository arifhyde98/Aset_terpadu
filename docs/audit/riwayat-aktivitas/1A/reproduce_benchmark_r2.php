<?php

declare(strict_types=1);

/**
 * Skrip reproduksi sintetis & benchmark Riwayat Aktivitas Terpadu (Revisi R2 / R2.4).
 *
 * Fitur:
 * - Memakai IsolatedDatabaseGuard (R2.3: tolak DB_URL, read/write split, verifikasi PDO tulis).
 * - Menyimpan urutan asli pengukuran (raw_times_ms) SEBELUM menghitung median/min/max.
 * - Memisahkan fase post_seed (segera pasca-insert) vs steady_state (pasca ANALYZE TABLE &
 *   saat dirty pages mereda) beserta snapshot metrik InnoDB untuk investigasi outlier 31s.
 */

$scale = (int) ($argv[1] ?? 100);
$outputFile = $argv[2] ?? null;

$root = dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';

$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Enums\UserRole;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Requests\Admin\ActivityDetailRequest;
use App\Http\Requests\Admin\ActivityIndexRequest;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\IsolatedDatabaseGuard;

// Guard isolasi ketat (R2.3)
IsolatedDatabaseGuard::assertCurrentConnectionSafe();

$driver = DB::getDriverName();
$dbName = (string) config("database.connections.{$driver}.database");
echo "Verified write PDO via IsolatedDatabaseGuard: driver={$driver}, db={$dbName}, scale={$scale}\n";

$user = User::query()->where('email', 'bench.superadmin@isolated.local')->first();
if (!$user) {
    $userId = DB::table('users')->insertGetId([
        'name' => 'Superadmin Benchmark',
        'email' => 'bench.superadmin@isolated.local',
        'password' => '$2y$04$dummyhashforbenchmarkonly00000000000000000000000000000',
        'role' => UserRole::SUPERADMIN->value,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::query()->findOrFail($userId);
}
Auth::setUser($user);
View::share('errors', new ViewErrorBag());

$otherUserIds = DB::table('users')->where('email', 'like', 'bench.user.%@isolated.local')->pluck('id')->all();
if (count($otherUserIds) < 5) {
    for ($i = count($otherUserIds) + 1; $i <= 5; $i++) {
        $otherUserIds[] = DB::table('users')->insertGetId([
            'name' => "Operator Bench {$i}",
            'email' => "bench.user.{$i}@isolated.local",
            'password' => '$2y$04$dummyhashforbenchmarkonly00000000000000000000000000000',
            'role' => UserRole::ADMIN->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
$allUserIds = array_merge([$user->id], $otherUserIds);

$actCount = (int) floor($scale * 0.50);
$audCount = (int) floor($scale * 0.25);
$elaCount = $scale - $actCount - $audCount;

$existingAct = (int) DB::table('activities')->count();
$existingAud = Schema::hasTable('audit_logs') ? (int) DB::table('audit_logs')->count() : 0;
$existingEla = Schema::hasTable('elabel_activity_logs') ? (int) DB::table('elabel_activity_logs')->count() : 0;
$didSeed = false;

if (!($existingAct === $actCount && $existingAud === $audCount && $existingEla === $elaCount)) {
    $didSeed = true;
    DB::table('activities')->delete();
    if (Schema::hasTable('audit_logs')) {
        DB::table('audit_logs')->delete();
    }
    if (Schema::hasTable('elabel_activity_logs')) {
        DB::table('elabel_activity_logs')->delete();
    }

    $padding = str_repeat('X', 700);
    $baseTime = strtotime('2026-12-01 08:00:00');
    $batchSize = 500;
    $seedStart = microtime(true);

    $batch = [];
    $moduleConfigs = [
        [1, 'erandis', 'Memperbarui kendaraan dinas Nopol DN'],
        [2, 'sipat', 'Memperbarui aset tanah KIB A NIBAR'],
        [2, 'pemanfaatan', 'Memverifikasi setoran RKUD kontrak'],
        [4, 'bangunan', 'Memperbarui gedung kantor KIB C'],
    ];
    for ($i = 1; $i <= $actCount; $i++) {
        $cfg = $moduleConfigs[$i % count($moduleConfigs)];
        $ts = date('Y-m-d H:i:s', $baseTime + $i);
        $uid = $allUserIds[$i % count($allUserIds)];
        $batch[] = [
            'user_id' => ($i % 50 === 0) ? null : $uid,
            'module_id' => $cfg[0],
            'module_key' => $cfg[1],
            'description' => "{$cfg[2]} #{$i}" . ($i % 17 === 0 ? ' sertifikat' : ''),
            'type' => ['info', 'create', 'update', 'delete'][$i % 4],
            'old_data' => json_encode(['id' => $i, 'kode' => "OLD-{$i}", 'notes' => $padding, 'password' => 'secret-' . $i]),
            'new_data' => json_encode(['id' => $i, 'kode' => "NEW-{$i}", 'notes' => $padding, 'api_token' => 'tok-' . $i]),
            'created_at' => ($i % 100 === 0) ? null : $ts,
            'updated_at' => $ts,
        ];
        if (count($batch) >= $batchSize) {
            DB::table('activities')->insert($batch);
            $batch = [];
        }
    }
    if (!empty($batch)) {
        DB::table('activities')->insert($batch);
    }

    $batch = [];
    for ($i = 1; $i <= $audCount; $i++) {
        $ts = date('Y-m-d H:i:s', $baseTime + $i);
        $uid = $allUserIds[$i % count($allUserIds)];
        $batch[] = [
            'user_id' => $uid,
            'action' => ['create', 'update', 'delete'][$i % 3],
            'entity' => ['aset_tanah', 'proses_aset', 'dokumen_aset', 'opd'][$i % 4],
            'entity_id' => $i,
            'old_data' => ($i % 3 === 2)
                ? json_encode(['nama_aset' => "Tanah Lama {$i}", 'id_aset' => $i, 'jenis_dokumen' => 'SHP', 'nama' => "OPD {$i}", 'notes' => $padding])
                : json_encode(['notes' => $padding]),
            'new_data' => ($i % 19 === 0)
                ? '{broken-json-' . $i
                : json_encode(['nama_aset' => "Tanah Baru {$i}", 'id_aset' => $i, 'jenis_dokumen' => 'SHP', 'nama' => "OPD {$i}", 'notes' => $padding]),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'BenchmarkAgent/1.0',
            'created_at' => $ts,
        ];
        if (count($batch) >= $batchSize) {
            DB::table('audit_logs')->insert($batch);
            $batch = [];
        }
    }
    if (!empty($batch)) {
        DB::table('audit_logs')->insert($batch);
    }

    $batch = [];
    for ($i = 1; $i <= $elaCount; $i++) {
        $ts = date('Y-m-d H:i:s', $baseTime + $i);
        $uid = $allUserIds[$i % count($allUserIds)];
        $batch[] = [
            'user_id' => $uid,
            'action' => ['create', 'update', 'delete'][$i % 3],
            'module' => 'BPKB',
            'description' => "Mengelola arsip BPKB eLABEL #{$i}",
            'old_data' => json_encode(['id' => $i, 'box' => "BOX-{$i}", 'notes' => $padding]),
            'new_data' => json_encode(['id' => $i, 'box' => "BOX-{$i}-NEW", 'notes' => $padding]),
            'reference_type' => 'bpkb',
            'reference_id' => $i,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'BenchmarkAgent/1.0',
            'created_at' => $ts,
        ];
        if (count($batch) >= $batchSize) {
            DB::table('elabel_activity_logs')->insert($batch);
            $batch = [];
        }
    }
    if (!empty($batch)) {
        DB::table('elabel_activity_logs')->insert($batch);
    }

    echo 'Seeded ' . $scale . ' rows in ' . round(microtime(true) - $seedStart, 2) . "s\n";
} else {
    echo "Reusing existing {$scale} rows\n";
}

function innodbStatusSnapshot(): array
{
    if (DB::getDriverName() !== 'mysql') {
        return [];
    }
    $keys = [
        'Innodb_buffer_pool_pages_dirty',
        'Innodb_pages_written',
        'Innodb_log_waits',
        'Innodb_os_log_written',
        'Innodb_data_fsyncs',
    ];
    $snapshot = [];
    foreach ($keys as $key) {
        $row = DB::selectOne("SHOW GLOBAL STATUS LIKE '{$key}'");
        $snapshot[$key] = $row ? (int) $row->Value : null;
    }
    return $snapshot;
}

function runScenario(string $name, callable $fn, int $runs = 5): array
{
    $warmupT0 = hrtime(true);
    $fn();
    $warmupMs = round((hrtime(true) - $warmupT0) / 1_000_000, 2);
    gc_collect_cycles();

    $rawTimes = [];
    $queryCounts = [];
    $sizes = [];

    for ($r = 0; $r < $runs; $r++) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $t0 = hrtime(true);
        $payload = $fn();
        $elapsedMs = (hrtime(true) - $t0) / 1_000_000;
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $rawTimes[] = round($elapsedMs, 2);
        $queryCounts[] = $queries;
        $sizes[] = strlen($payload);
    }

    $sorted = $rawTimes;
    sort($sorted);

    return [
        'scenario' => $name,
        'runs' => $runs,
        'warmup_ms' => $warmupMs,
        'raw_times_ms' => $rawTimes,
        'sorted_times_ms' => $sorted,
        'median_ms' => $sorted[(int) floor(count($sorted) / 2)],
        'min_ms' => $sorted[0],
        'max_ms' => $sorted[count($sorted) - 1],
        'queries' => $queryCounts[0],
        'response_bytes' => $sizes[0],
        'peak_memory_real_mb' => round(memory_get_peak_usage(false) / (1024 * 1024), 2),
        'peak_memory_alloc_mb' => round(memory_get_peak_usage(true) / (1024 * 1024), 2),
    ];
}

$controller = $app->make(ActivityController::class);
$dispatchIndex = function (array $params) use ($app, $controller, $user): string {
    $request = Request::create('/activities', 'GET', $params);
    $request->setUserResolver(fn () => $user);
    $app->instance('request', $request);
    $formReq = ActivityIndexRequest::createFrom($request);
    $formReq->setContainer($app)->setRedirector($app->make('redirect'));
    $formReq->validateResolved();
    return $controller->index($formReq)->render();
};

$sampleId = (int) DB::table('activities')->min('id');
$dispatchShow = function (string $source, int $id) use ($app, $controller, $user): string {
    $request = Request::create("/activities/{$source}/{$id}", 'GET');
    $route = new Route('GET', 'activities/{source}/{id}', []);
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);
    $request->setUserResolver(fn () => $user);
    $app->instance('request', $request);
    $formReq = ActivityDetailRequest::createFrom($request);
    $formReq->setRouteResolver(fn () => $route);
    $formReq->setUserResolver(fn () => $user);
    $formReq->setContainer($app)->setRedirector($app->make('redirect'));
    $formReq->validateResolved();
    return (string) $controller->show($formReq, $source, (string) $id)->getContent();
};

$postSeed = null;
if ($didSeed && $driver === 'mysql' && $scale >= 10000) {
    $snapBefore = innodbStatusSnapshot();
    $postSeedList = runScenario('post_seed_list_all_page_1', fn () => $dispatchIndex(['module' => 'all']));
    $snapAfter = innodbStatusSnapshot();
    $postSeed = [
        'innodb_before' => $snapBefore,
        'innodb_after' => $snapAfter,
        'result' => $postSeedList,
    ];
}

// Kondisi stabil: perbarui statistik & tunggu InnoDB dirty pages mereda (maks 15 detik)
if ($driver === 'mysql') {
    DB::statement('ANALYZE TABLE activities, audit_logs, elabel_activity_logs');
    for ($wait = 0; $wait < 15; $wait++) {
        $snap = innodbStatusSnapshot();
        if (($snap['Innodb_buffer_pool_pages_dirty'] ?? 0) === 0) {
            break;
        }
        sleep(1);
    }
}

$steadyBefore = innodbStatusSnapshot();
$steadyScenarios = [
    runScenario('list_all_page_1', fn () => $dispatchIndex(['module' => 'all'])),
    runScenario('list_all_page_2', fn () => $dispatchIndex(['module' => 'all', 'page' => 2])),
    runScenario('filter_sipat', fn () => $dispatchIndex(['module' => 'sipat'])),
    runScenario('filter_pemanfaatan', fn () => $dispatchIndex(['module' => 'pemanfaatan'])),
    runScenario('search_description', fn () => $dispatchIndex(['module' => 'all', 'search' => 'Tanah Baru 1'])),
    runScenario('detail_activities', fn () => $dispatchShow('activities', $sampleId)),
];
$steadyAfter = innodbStatusSnapshot();

$explain = [];
if ($driver === 'mysql') {
    $svc = new ActivityLogService();
    foreach (['list_all_page_1' => ['all', ''], 'filter_pemanfaatan' => ['pemanfaatan', ''], 'search_description' => ['all', 'Tanah Baru 1']] as $label => [$m, $s]) {
        $svc->resetSchemaCache();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $svc->getPaginatedActivities($m, $s, 1, '/activities', []);
        $qLog = DB::getQueryLog();
        DB::disableQueryLog();

        $plans = [];
        foreach ($qLog as $entry) {
            $sql = $entry['query'];
            if (!str_starts_with(strtolower(ltrim($sql)), 'select ') || str_contains($sql, 'information_schema')) {
                continue;
            }
            $rows = DB::select('EXPLAIN ' . $sql, $entry['bindings']);
            $plans[] = [
                'query_time_ms' => $entry['time'],
                'plan' => array_map(static fn ($r) => (array) $r, $rows),
            ];
        }
        $explain[$label] = $plans;
    }
}

$results = [
    'meta' => [
        'revision' => 'R2',
        'driver' => $driver,
        'mysql_version' => $driver === 'mysql' ? DB::selectOne('SELECT VERSION() AS v')->v : null,
        'scale' => $scale,
        'did_seed' => $didSeed,
        'counts' => ['activities' => $actCount, 'audit_logs' => $audCount, 'elabel_activity_logs' => $elaCount],
        'php_version' => PHP_VERSION,
        'laravel_version' => $app->version(),
        'timestamp' => date('c'),
    ],
    'post_seed' => $postSeed,
    'steady_state' => [
        'innodb_before' => $steadyBefore,
        'innodb_after' => $steadyAfter,
        'scenarios' => $steadyScenarios,
    ],
    'explain' => $explain,
];

$json = json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
echo $json;
if ($outputFile) {
    file_put_contents($outputFile, $json);
}
