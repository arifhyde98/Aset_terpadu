<?php

/**
 * Worker skrip uji konkurensi jurnal administratif B2.2 pada MySQL privat.
 * Dipanggil secara paralel oleh beberapa proses PHP untuk membuktikan
 * rantai SHA-256 tidak bercabang (serialized via GET_LOCK).
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\Phase1bB2\ActivityAdminJournalService;
use Tests\Support\IsolatedDatabaseGuard;

IsolatedDatabaseGuard::assertCurrentConnectionSafe();

$workerId = (int) ($argv[1] ?? 1);
$count = (int) ($argv[2] ?? 10);

$service = app(ActivityAdminJournalService::class);
for ($i = 1; $i <= $count; $i++) {
    $service->append([
        'event_type' => 'concurrency.test_write',
        'actor_id' => $workerId,
        'actor_name' => "Worker {$workerId}",
        'actor_type' => 'cli',
        'summary' => "Entri paralel worker {$workerId} iterasi {$i}",
        'metadata' => ['worker' => $workerId, 'iter' => $i],
    ]);
}

echo "worker={$workerId} wrote={$count}\n";
