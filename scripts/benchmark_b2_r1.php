<?php

/**
 * Skrip Benchmark & Uji Paritas Revisi B2 R1 (Pemeriksaan Kelengkapan AKTIF)
 *
 * Hanya boleh berjalan terhadap instance MySQL privat terisolasi
 * (/tmp/sipat_1a_mysql/, database sipat_1a_isolated_test, --skip-networking).
 * Diproteksi penuh oleh IsolatedDatabaseGuard.
 *
 * Perbedaan utama dari scripts/benchmark_b2.php:
 * - Berfokus pada kandidat terpilih: V0 Baseline B1, V1D, dan V2 LIKE (FULLTEXT disisihkan).
 * - Pemeriksaan kelengkapan AKTIF (bypassCompletenessCheck = false) pada 10k & 100k.
 * - Memisahkan metrik jalur proyeksi (engine = projection:like) vs jalur cadangan B1 saat tertinggal.
 * - Memverifikasi paritas pasangan (source, id), urutan, dan hitungan pada 10k DAN 100k,
 *   termasuk halaman lanjut (page 2), filter modul, email pelaku, dan batas MAX_VERIFIABLE_SET_B B1.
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

IsolatedDatabaseGuard::assertCurrentConnectionSafe();

$opts = getopt('', ['scales:', 'output:']);
$scales = isset($opts['scales'])
    ? array_map('intval', array_filter(explode(',', (string) $opts['scales'])))
    : [10000, 100000];
$outputPath = (string) ($opts['output'] ?? (__DIR__ . '/../benchmark_b2_r1_results.json'));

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
    $lastResult = null;
    for ($i = 0; $i < $warmup; $i++) {
        $lastResult = $fn();
    }
    $raw = [];
    for ($i = 0; $i < $runs; $i++) {
        $t0 = hrtime(true);
        $lastResult = $fn();
        $raw[] = round((hrtime(true) - $t0) / 1_000_000, 3);
    }

    return [
        'raw_times_ms' => $raw,
        'median_ms' => round(medianMs($raw), 3),
        'max_ms' => round(max($raw), 3),
        'engine' => is_array($lastResult) ? ($lastResult['engine'] ?? 'fallback:b1') : null,
        'search_warning' => is_array($lastResult) ? ($lastResult['search_warning'] ?? null) : null,
    ];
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
            'email' => $u === 1 ? 'ahmad.fauzi@pemda.test' : "pegawai{$u}@pemda.test",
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

function populateProjectionsBulk(ActivityLogService $b1): void
{
    B2CandidateSchemaManager::install(['projections']);
    $now = '2026-12-30 10:00:00';
    $chunkSize = 1000;

    foreach (ActivityLogService::ALLOWED_SOURCES as $source) {
        $lastId = 0;
        while (true) {
            $rows = DB::table($source)->where('id', '>', $lastId)->orderBy('id')->limit($chunkSize)->get();
            if ($rows->isEmpty()) {
                break;
            }
            $batch = [];
            foreach ($rows as $r) {
                $lastId = (int) $r->id;
                $mk = match ($source) {
                    'audit_logs' => 'sipat',
                    'elabel_activity_logs' => 'elabel',
                    default => $b1->resolveActivityModuleKey($r->module_key, (int) $r->module_id),
                };
                $desc = match ($source) {
                    'audit_logs' => $b1->sanitizeInlineText($b1->formatAuditLogDescription($r)),
                    default => $b1->sanitizeInlineText((string) ($r->description ?? '')),
                };
                $uuidPrefix = match ($source) {
                    'activities' => '00000000-0000-4000-8000-',
                    'audit_logs' => '00000000-0000-4000-9000-',
                    default => '00000000-0000-4000-a000-',
                };
                $batch[] = [
                    'event_uuid' => sprintf('%s%012d', $uuidPrefix, $r->id),
                    'correlation_id' => null,
                    'source_table' => $source,
                    'source_id' => (int) $r->id,
                    'module_key' => $mk,
                    'activity_type' => $source === 'activities' ? (string) $r->type : (string) $r->action,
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
    }
}

$results = [
    'meta' => [
        'generated_at' => gmdate('c'),
        'php_version' => PHP_VERSION,
        'mysql_version' => (string) (DB::selectOne('SELECT VERSION() AS v')->v ?? 'unknown'),
        'database' => DB::getDatabaseName(),
        'scales' => $scales,
        'completeness_check_active' => true,
        'warmup_runs' => 1,
        'measured_runs' => 5,
    ],
    'scales' => [],
];

foreach ($scales as $scale) {
    fwrite(STDERR, "=== R1 Scale {$scale} ===\n");
    recreateSourceTables();
    seedScaleData($scale);
    B2CandidateSchemaManager::install(['source_indexes']);
    populateProjectionsBulk(app(ActivityLogService::class));
    foreach (['activities', 'audit_logs', 'elabel_activity_logs', 'activity_event_projections'] as $t) {
        DB::statement("ANALYZE TABLE `{$t}`");
    }

    $b1 = app(ActivityLogService::class);
    $b1->resetSchemaCache();
    $projService = app(ActivityProjectionService::class);
    $b2 = app(ActivityProjectionSearchService::class);
    config()->set('activity_b2.enabled', true);

    $sd = [
        'completeness_check_complete' => measureRuns(fn () => $projService->countLaggingSources()),
        'v1d_listing' => [
            'page_1' => measureRuns(fn () => $b1->getPaginatedActivities('all', '', 1, '/activities')),
            'page_2' => measureRuns(fn () => $b1->getPaginatedActivities('all', '', 2, '/activities')),
            'filter_sipat' => measureRuns(fn () => $b1->getPaginatedActivities('sipat', '', 1, '/activities')),
            'filter_pemanfaatan' => measureRuns(fn () => $b1->getPaginatedActivities('pemanfaatan', '', 1, '/activities')),
        ],
        'v2_like_checked_complete' => [
            'search_common_p1' => measureRuns(fn () => $b2->search('all', 'Aktivitas rutin', 1, '/activities', [], 20, 'like', false)),
            'search_common_p2' => measureRuns(fn () => $b2->search('all', 'Aktivitas rutin', 2, '/activities', [], 20, 'like', false)),
            'search_nibar' => measureRuns(fn () => $b2->search('all', '12.01.01.01.0001', 1, '/activities', [], 20, 'like', false)),
            'search_plate' => measureRuns(fn () => $b2->search('all', 'DN 1234 AB', 1, '/activities', [], 20, 'like', false)),
            'search_short_sk' => measureRuns(fn () => $b2->search('all', 'SK', 1, '/activities', [], 20, 'like', false)),
            'search_secret' => measureRuns(fn () => $b2->search('all', 'SECRET_BENCH_99', 1, '/activities', [], 20, 'like', false)),
            'search_email' => measureRuns(fn () => $b2->search('all', 'ahmad.fauzi@pemda.test', 1, '/activities', [], 20, 'like', false)),
            'filter_sipat_search' => measureRuns(fn () => $b2->search('sipat', 'Aktivitas rutin', 1, '/activities', [], 20, 'like', false)),
            'filter_erandis_search' => measureRuns(fn () => $b2->search('erandis', 'DN 1234 AB', 1, '/activities', [], 20, 'like', false)),
            'filter_elabel_search' => measureRuns(fn () => $b2->search('elabel', 'BPKB', 1, '/activities', [], 20, 'like', false)),
            'filter_pemanfaatan_search' => measureRuns(fn () => $b2->search('pemanfaatan', 'SK', 1, '/activities', [], 20, 'like', false)),
        ],
        'parity_checked_complete' => [],
        'lagging_fallback' => [],
    ];

    // Verifikasi paritas penuh vs B1 (termasuk halaman lanjut dan filter modul)
    $parityCases = [
        ['module' => 'all', 'q' => 'sertifi', 'page' => 1],
        ['module' => 'all', 'q' => 'BPN', 'page' => 1],
        ['module' => 'all', 'q' => '12.01.01.01.0001', 'page' => 1],
        ['module' => 'all', 'q' => 'DN 1234 AB', 'page' => 1],
        ['module' => 'all', 'q' => '0007', 'page' => 1],
        ['module' => 'all', 'q' => '100%', 'page' => 1],
        ['module' => 'all', 'q' => 'potongan_khusus!', 'page' => 1],
        ['module' => 'all', 'q' => 'DN', 'page' => 1],
        ['module' => 'all', 'q' => 'SK', 'page' => 1],
        ['module' => 'all', 'q' => 'A1', 'page' => 1],
        ['module' => 'all', 'q' => 'Ahmad Fauzi', 'page' => 1],
        ['module' => 'all', 'q' => 'ahmad.fauzi@pemda.test', 'page' => 1],
        ['module' => 'all', 'q' => 'token=', 'page' => 1],
        ['module' => 'all', 'q' => 'SECRET_BENCH_99', 'page' => 1],
        ['module' => 'all', 'q' => 'Aktivitas rutin', 'page' => 1],
        ['module' => 'all', 'q' => 'Aktivitas rutin', 'page' => 2],
        ['module' => 'sipat', 'q' => 'Aktivitas rutin', 'page' => 1],
        ['module' => 'sipat', 'q' => 'Aktivitas rutin', 'page' => 2],
        ['module' => 'erandis', 'q' => 'DN 1234 AB', 'page' => 1],
        ['module' => 'elabel', 'q' => 'BPKB', 'page' => 1],
        ['module' => 'pemanfaatan', 'q' => 'SK', 'page' => 1],
    ];

    foreach ($parityCases as $case) {
        $label = "{$case['module']}:p{$case['page']}:{$case['q']}";
        $r1 = $b1->getPaginatedActivities($case['module'], $case['q'], $case['page'], '/activities');
        $r2 = $b2->search($case['module'], $case['q'], $case['page'], '/activities', [], 20, 'like', false);
        $p1 = collect($r1['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
        $p2 = collect($r2['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();

        $sd['parity_checked_complete'][$label] = [
            'match' => ($p1 === $p2 && $r1['counts'] === $r2['counts']),
            'engine' => $r2['engine'] ?? 'fallback:b1',
            'b1_total' => $r1['counts'][$case['module']] ?? 0,
            'b2_total' => $r2['counts'][$case['module']] ?? 0,
            'b1_warning' => $r1['search_warning'] ?? null,
            'b2_warning' => $r2['search_warning'] ?? null,
        ];
    }

    // Uji jalur tertinggal (tukar 1 source_id -> total tetap sama, harus terdeteksi & jatuh ke B1!)
    $origId = DB::table('activity_event_projections')->where('source_table', 'activities')->min('source_id');
    DB::table('activity_event_projections')->where('source_table', 'activities')->where('source_id', $origId)->update(['source_id' => 987654321]);

    $lagStatus = $projService->countLaggingSources();
    $sd['lagging_fallback']['lag_status'] = $lagStatus;
    $sd['lagging_fallback']['search_nibar'] = measureRuns(fn () => $b2->search('all', '12.01.01.01.0001', 1, '/activities', [], 20, 'like', false));
    $sd['lagging_fallback']['search_plate'] = measureRuns(fn () => $b2->search('all', 'DN 1234 AB', 1, '/activities', [], 20, 'like', false));

    $r1Lag = $b1->getPaginatedActivities('all', '12.01.01.01.0001', 1, '/activities');
    $r2Lag = $b2->search('all', '12.01.01.01.0001', 1, '/activities', [], 20, 'like', false);
    $p1Lag = collect($r1Lag['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
    $p2Lag = collect($r2Lag['activities']->items())->map(fn ($i) => $i->source . ':' . $i->id)->values()->all();
    $sd['lagging_fallback']['parity_with_b1'] = ($p1Lag === $p2Lag && $r1Lag['counts'] === $r2Lag['counts'] && !isset($r2Lag['engine']));

    $results['scales'][(string) $scale] = $sd;
}

file_put_contents($outputPath, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
fwrite(STDERR, "Saved R1 benchmark results to {$outputPath}\n");
