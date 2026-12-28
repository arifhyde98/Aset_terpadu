<?php

/**
 * Adaptasi lintas platform (Linux & Windows) dari sequence-r3.php untuk uji konkurensi R3-04.
 * Wajib dijalankan HANYA terhadap database uji terisolasi (e_randis_php_testing).
 *
 * Contoh penggunaan:
 *   DB_CONNECTION=mysql DB_SOCKET=/tmp/sipat-r3-mysql/mysql.sock DB_DATABASE=e_randis_php_testing DB_USERNAME=root DB_PASSWORD= php docs/audit/pemanfaatan/r3/sequence-r3-adapted.php 20 ksp
 */

$root = dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';

$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Pengaman isolasi database: tolak keras bila bukan database uji e_randis_php_testing
$dbName = (string) config('database.connections.mysql.database');
$expectedSocket = getenv('AUDIT_R3_EXPECTED_SOCKET');
$actualSocket = (string) config('database.connections.mysql.unix_socket');

if ($dbName !== 'e_randis_php_testing') {
    fwrite(STDERR, "ABORT: Database aktif ({$dbName}) bukan database uji e_randis_php_testing.\n");
    exit(1);
}

if ($expectedSocket !== false && $expectedSocket !== '' && $actualSocket !== $expectedSocket) {
    fwrite(STDERR, "ABORT: Socket aktif ({$actualSocket}) tidak cocok dengan AUDIT_R3_EXPECTED_SOCKET ({$expectedSocket}).\n");
    exit(1);
}

$count = isset($argv[1]) ? max(1, (int) $argv[1]) : 20;
$bentukArg = isset($argv[2]) ? strtolower((string) $argv[2]) : 'ksp';
$bentuk = App\Enums\Pemanfaatan\BentukPemanfaatan::from($bentukArg);

$service = app(App\Services\Pemanfaatan\PemanfaatanService::class);

for ($i = 0; $i < $count; $i++) {
    try {
        $kode = $service->generateKode($bentuk);
        $stats = $service->getLastTransactionStats();
        echo json_encode([
            'status' => 'ok',
            'kode' => $kode,
            'attempts' => $stats['attempts'],
            'retries' => $stats['retries'],
            'deadlocks' => $stats['deadlocks'],
        ], JSON_UNESCAPED_SLASHES) . "\n";
    } catch (Throwable $e) {
        $stats = $service->getLastTransactionStats();
        echo json_encode([
            'status' => 'error',
            'code' => (string) $e->getCode(),
            'message' => substr($e->getMessage(), 0, 140),
            'attempts' => $stats['attempts'],
            'retries' => $stats['retries'],
            'deadlocks' => $stats['deadlocks'],
        ], JSON_UNESCAPED_SLASHES) . "\n";
    }
}
