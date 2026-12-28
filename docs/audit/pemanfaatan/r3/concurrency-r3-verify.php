<?php

/**
 * Orkestrator pengujian konkurensi R3-04 lintas platform (Linux & Windows) pada database uji terisolasi.
 *
 * Menjalankan:
 * 1. Putaran 1 (prefix baru): 4 proses paralel x 20 alokasi generateKode(KSP) -> target 80 sukses, 80 unik, 0 gagal.
 * 2. Putaran 2 (prefix existing): 4 proses paralel x 20 alokasi generateKode(KSP) -> target 80 sukses, 80 unik, 0 gagal, 160 unik lintas putaran.
 * 3. Penyimpanan kontrak paralel dengan objek berbeda: 4 proses paralel x 5 createPemanfaatan -> target 20 sukses, 20 unik, 0 gagal.
 * 4. Perebutan objek yang sama (seluruhnya): 4 proses paralel -> target tepat 1 sukses, 3 ditolak validasi bisnis, 0 kegagalan tak terduga.
 */

$root = dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';

$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\UserRole;
use App\Models\AsetTanah;
use App\Models\Opd;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Pemanfaatan\PemanfaatanMitra;
use App\Models\User;
use App\Services\Pemanfaatan\PemanfaatanService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

$dbName = (string) config('database.connections.mysql.database');
if ($dbName !== 'e_randis_php_testing') {
    fwrite(STDERR, "ABORT: Database aktif ({$dbName}) bukan e_randis_php_testing.\n");
    exit(1);
}

$mode = $argv[1] ?? 'orchestrate';

if ($mode === 'worker-distinct') {
    $workerId = (int) ($argv[2] ?? 1);
    $count = (int) ($argv[3] ?? 5);
    $opdId = (int) ($argv[4] ?? 0);
    $mitraId = (int) ($argv[5] ?? 0);
    $userId = (int) ($argv[6] ?? 0);
    $assetIds = array_map('intval', explode(',', (string) ($argv[7] ?? '')));

    $user = User::findOrFail($userId);
    $service = app(PemanfaatanService::class);

    for ($i = 0; $i < $count; $i++) {
        $assetId = $assetIds[$i];
        $exitCode = 0;

try {
            $contract = $service->createPemanfaatan([
                'opd_id' => $opdId,
                'status_penguasaan' => 'pengguna_barang',
                'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
                'mitra_id' => $mitraId,
                'judul_peruntukan' => "R3-CONC-DIST-W{$workerId}-{$i}",
                'nomor_perjanjian' => "R3-DIST-W{$workerId}-{$i}",
                'tanggal_perjanjian' => '2026-01-01',
                'tanggal_mulai' => '2026-01-01',
                'tanggal_selesai' => '2027-12-31',
                'nilai_sewa_atau_kontribusi' => 500000,
                'pola_pembayaran' => 'sekaligus',
                'status' => StatusPemanfaatan::AKTIF->value,
            ], [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $assetId,
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]], $user);
            $stats = $service->getLastTransactionStats();
            echo json_encode([
                'status' => 'ok',
                'kode' => $contract->kode_pemanfaatan,
                'id' => $contract->id,
                'attempts' => $stats['attempts'],
                'retries' => $stats['retries'],
                'deadlocks' => $stats['deadlocks'],
            ]) . "\n";
        } catch (Throwable $e) {
            $stats = $service->getLastTransactionStats();
            echo json_encode([
                'status' => 'error',
                'exception' => get_class($e),
                'code' => (string) $e->getCode(),
                'message' => substr($e->getMessage(), 0, 140),
                'attempts' => $stats['attempts'],
                'retries' => $stats['retries'],
                'deadlocks' => $stats['deadlocks'],
            ]) . "\n";
        }
    }
    exit(0);
}

if ($mode === 'worker-contended') {
    $workerId = (int) ($argv[2] ?? 1);
    $opdId = (int) ($argv[3] ?? 0);
    $mitraId = (int) ($argv[4] ?? 0);
    $userId = (int) ($argv[5] ?? 0);
    $assetId = (int) ($argv[6] ?? 0);

    $user = User::findOrFail($userId);
    $service = app(PemanfaatanService::class);

    $exitCode = 0;

try {
        $contract = $service->createPemanfaatan([
            'opd_id' => $opdId,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $mitraId,
            'judul_peruntukan' => "R3-CONC-CONTEND-W{$workerId}",
            'nomor_perjanjian' => "R3-CONTEND-W{$workerId}",
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 500000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
        ], [[
            'jenis_aset' => 'tanah',
            'aset_tanah_id' => $assetId,
            'lingkup_pemanfaatan' => 'seluruhnya',
        ]], $user);
        $stats = $service->getLastTransactionStats();
        echo json_encode([
            'status' => 'ok',
            'kode' => $contract->kode_pemanfaatan,
            'id' => $contract->id,
            'attempts' => $stats['attempts'],
            'retries' => $stats['retries'],
            'deadlocks' => $stats['deadlocks'],
        ]) . "\n";
    } catch (ValidationException $e) {
        $stats = $service->getLastTransactionStats();
        echo json_encode([
            'status' => 'rejected_business',
            'message' => substr($e->getMessage(), 0, 140),
            'attempts' => $stats['attempts'],
            'retries' => $stats['retries'],
            'deadlocks' => $stats['deadlocks'],
        ]) . "\n";
    } catch (Throwable $e) {
        $stats = $service->getLastTransactionStats();
        echo json_encode([
            'status' => 'error',
            'exception' => get_class($e),
            'code' => (string) $e->getCode(),
            'message' => substr($e->getMessage(), 0, 140),
            'attempts' => $stats['attempts'],
            'retries' => $stats['retries'],
            'deadlocks' => $stats['deadlocks'],
        ]) . "\n";
    }
    exit(0);
}

/**
 * Jalankan sekumpulan perintah PHP secara paralel lintas platform via proc_open.
 *
 * @param array<int, array<int, string>> $commands
 * @return array<int, array<string, mixed>>
 */
function runParallel(array $commands): array
{
    $procs = [];
    $pipesList = [];
    foreach ($commands as $idx => $cmd) {
        $spec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $spec, $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException("Gagal menjalankan worker #{$idx}");
        }
        fclose($pipes[0]);
        $procs[$idx] = $proc;
        $pipesList[$idx] = $pipes;
    }

    $records = [];
    foreach ($procs as $idx => $proc) {
        $stdout = stream_get_contents($pipesList[$idx][1]);
        $stderr = stream_get_contents($pipesList[$idx][2]);
        fclose($pipesList[$idx][1]);
        fclose($pipesList[$idx][2]);
        $exitCode = proc_close($proc);

        if ($exitCode !== 0 && trim($stderr) !== '') {
            $records[] = ['status' => 'error', 'message' => trim($stderr), 'attempts' => 1, 'retries' => 0, 'deadlocks' => 0];
            continue;
        }

        foreach (preg_split('/\r?\n/', trim($stdout)) as $line) {
            if ($line === '') {
                continue;
            }
            $decoded = json_decode($line, true);
            $records[] = is_array($decoded) ? $decoded : ['status' => 'error', 'message' => $line, 'attempts' => 1, 'retries' => 0, 'deadlocks' => 0];
        }
    }

    return $records;
}

function summarize(string $label, array $records): array
{
    $ok = array_values(array_filter($records, fn ($r) => ($r['status'] ?? '') === 'ok'));
    $rejected = array_values(array_filter($records, fn ($r) => ($r['status'] ?? '') === 'rejected_business'));
    $errors = array_values(array_filter($records, fn ($r) => ($r['status'] ?? '') === 'error'));
    $codes = array_values(array_filter(array_column($ok, 'kode')));
    $uniqueCodes = array_values(array_unique($codes));

    $deadlocks = array_sum(array_map(fn ($r) => (int) ($r['deadlocks'] ?? 0), $records));
    $retries = array_sum(array_map(fn ($r) => (int) ($r['retries'] ?? 0), $records));

    return [
        'label' => $label,
        'total_requests' => count($records),
        'success' => count($ok),
        'unique_codes' => count($uniqueCodes),
        'rejected_business' => count($rejected),
        'internal_deadlocks' => $deadlocks,
        'retries' => $retries,
        'final_failures' => count($errors),
        'codes' => $uniqueCodes,
        'sample_errors' => array_slice($errors, 0, 3),
    ];
}

$phpBin = PHP_BINARY;
$seqScript = __DIR__ . '/sequence-r3-adapted.php';
$selfScript = __FILE__;

$tahun = Carbon::now(config('app.timezone', 'Asia/Makassar'))->format('Y');
$kspPrefix = "PMF-KSP-{$tahun}-";
$sewaPrefix = "PMF-SEWA-{$tahun}-";

// Simpan state awal sequence untuk pembersihan
$origKspSeq = DB::table('pemanfaatan_sequences')->where('prefix', $kspPrefix)->first();
$origSewaSeq = DB::table('pemanfaatan_sequences')->where('prefix', $sewaPrefix)->first();

$createdOpdId = null;
$createdUserId = null;
$createdMitraId = null;
$createdAssetIds = [];
$createdContractIds = [];

$exitCode = 0;

try {
    // 1. Putaran 1: Prefix BARU (4 proses x 20 alokasi)
    DB::table('pemanfaatan_sequences')->where('prefix', $kspPrefix)->delete();
    $round1Records = runParallel([
        [$phpBin, $seqScript, '20', 'ksp'],
        [$phpBin, $seqScript, '20', 'ksp'],
        [$phpBin, $seqScript, '20', 'ksp'],
        [$phpBin, $seqScript, '20', 'ksp'],
    ]);
    $r1 = summarize('Putaran 1: 4x20 generateKode(KSP) - Prefix Baru', $round1Records);

    // 2. Putaran 2: Prefix EXISTING (4 proses x 20 alokasi)
    $round2Records = runParallel([
        [$phpBin, $seqScript, '20', 'ksp'],
        [$phpBin, $seqScript, '20', 'ksp'],
        [$phpBin, $seqScript, '20', 'ksp'],
        [$phpBin, $seqScript, '20', 'ksp'],
    ]);
    $r2 = summarize('Putaran 2: 4x20 generateKode(KSP) - Prefix Existing', $round2Records);

    $combinedKsp = array_unique(array_merge($r1['codes'], $r2['codes']));
    $crossDuplicates = (count($r1['codes']) + count($r2['codes'])) - count($combinedKsp);

    // Siapkan fixture terisolasi untuk uji kontrak paralel
    $opdSuffix = random_int(1000, 9999);
    $opd = Opd::create(['nama' => "OPD Uji Konkurensi R3 {$opdSuffix}", 'singkatan' => "CONC-{$opdSuffix}", 'aktif' => true]);
    $createdOpdId = $opd->id;

    $admin = User::create([
        'name' => 'Admin Uji Konkurensi R3',
        'email' => 'conc.r3.' . random_int(1000, 9999) . '@test.local',
        'password' => Hash::make('secret123'),
        'role' => UserRole::ADMIN,
    ]);
    $createdUserId = $admin->id;

    $mitra = PemanfaatanMitra::create([
        'jenis_mitra' => 'swasta_badan_usaha',
        'nama_mitra' => 'PT Uji Konkurensi R3',
        'aktif' => true,
        'created_by' => $admin->id,
    ]);
    $createdMitraId = $mitra->id;

    // 3. Penyimpanan kontrak paralel dengan objek berbeda (4 proses x 5 kontrak = 20 kontrak)
    $workerAssetChunks = [];
    for ($w = 1; $w <= 4; $w++) {
        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $asset = AsetTanah::withoutGlobalScopes()->create([
                'kode_aset' => "R3-CONC-D-{$w}-{$i}-" . random_int(100, 999),
                'nama_aset' => "Tanah Konkurensi W{$w}-{$i}",
                'luas' => 500,
                'opd_id' => $opd->id,
                'opd' => $opd->nama,
            ]);
            $ids[] = $asset->id_aset;
            $createdAssetIds[] = $asset->id_aset;
        }
        $workerAssetChunks[$w] = $ids;
    }

    $distinctCmds = [];
    for ($w = 1; $w <= 4; $w++) {
        $distinctCmds[] = [
            $phpBin,
            $selfScript,
            'worker-distinct',
            (string) $w,
            '5',
            (string) $opd->id,
            (string) $mitra->id,
            (string) $admin->id,
            implode(',', $workerAssetChunks[$w]),
        ];
    }
    $distinctRecords = runParallel($distinctCmds);
    foreach ($distinctRecords as $rec) {
        if (!empty($rec['id'])) {
            $createdContractIds[] = (int) $rec['id'];
        }
    }
    $r3 = summarize('Skenario 3: 4x5 Kontrak Paralel (Objek Berbeda)', $distinctRecords);

    // 4. Perebutan objek yang sama (4 proses paralel memperebutkan 1 Tanah lingkup seluruhnya)
    $contendedAsset = AsetTanah::withoutGlobalScopes()->create([
        'kode_aset' => 'R3-CONC-CONTEND-' . random_int(100, 999),
        'nama_aset' => 'Tanah Perebutan Konkurensi R3',
        'luas' => 800,
        'opd_id' => $opd->id,
        'opd' => $opd->nama,
    ]);
    $createdAssetIds[] = $contendedAsset->id_aset;

    $contendCmds = [];
    for ($w = 1; $w <= 4; $w++) {
        $contendCmds[] = [
            $phpBin,
            $selfScript,
            'worker-contended',
            (string) $w,
            (string) $opd->id,
            (string) $mitra->id,
            (string) $admin->id,
            (string) $contendedAsset->id_aset,
        ];
    }
    $contendRecords = runParallel($contendCmds);
    foreach ($contendRecords as $rec) {
        if (!empty($rec['id'])) {
            $createdContractIds[] = (int) $rec['id'];
        }
    }
    $r4 = summarize('Skenario 4: 4 Proses Perebutan Objek Sama (Seluruhnya)', $contendRecords);

    $report = [
        'database' => $dbName,
        'round_1' => array_diff_key($r1, ['codes' => true]),
        'round_2' => array_diff_key($r2, ['codes' => true]),
        'cross_round_unique_total' => count($combinedKsp),
        'cross_round_duplicates' => $crossDuplicates,
        'parallel_distinct_contracts' => array_diff_key($r3, ['codes' => true]),
        'parallel_contended_object' => array_diff_key($r4, ['codes' => true]),
    ];

    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

    $passed = $r1['success'] === 80 && $r1['unique_codes'] === 80 && $r1['final_failures'] === 0
        && $r2['success'] === 80 && $r2['unique_codes'] === 80 && $r2['final_failures'] === 0
        && $crossDuplicates === 0 && count($combinedKsp) === 160
        && $r3['success'] === 20 && $r3['unique_codes'] === 20 && $r3['final_failures'] === 0
        && $r4['success'] === 1 && $r4['rejected_business'] === 3 && $r4['final_failures'] === 0;

    if (!$passed) {
        fwrite(STDERR, "FAILED: Salah satu target konkurensi R3-04 tidak terpenuhi.\n");
        $exitCode = 2;
    }
} finally {
    // Bersihkan seluruh data uji agar database uji tetap bersih
    if (!empty($createdContractIds)) {
        DB::table('pemanfaatan_tahapan')->whereIn('pemanfaatan_id', $createdContractIds)->delete();
        DB::table('pemanfaatan_objek')->whereIn('pemanfaatan_id', $createdContractIds)->delete();
        DB::table('pemanfaatan_bmd')->whereIn('id', $createdContractIds)->delete();
    }
    if (!empty($createdAssetIds)) {
        DB::table('aset_tanah')->whereIn('id_aset', $createdAssetIds)->delete();
    }
    if ($createdMitraId) {
        DB::table('pemanfaatan_mitra')->where('id', $createdMitraId)->delete();
    }
    if ($createdUserId) {
        DB::table('users')->where('id', $createdUserId)->delete();
    }
    if ($createdOpdId) {
        DB::table('opds')->where('id', $createdOpdId)->delete();
    }

    // Kembalikan state sequence awal
    DB::table('pemanfaatan_sequences')->where('prefix', $kspPrefix)->delete();
    if ($origKspSeq) {
        DB::table('pemanfaatan_sequences')->insert((array) $origKspSeq);
    }
    DB::table('pemanfaatan_sequences')->where('prefix', $sewaPrefix)->delete();
    if ($origSewaSeq) {
        DB::table('pemanfaatan_sequences')->insert((array) $origSewaSeq);
    }
}

exit($exitCode);
