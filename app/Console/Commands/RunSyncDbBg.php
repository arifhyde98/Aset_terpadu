<?php

namespace App\Console\Commands;

use App\DataTransferObjects\ActivityRecordData;
use App\Models\User;
use App\Services\ActivityRecordingService;
use App\Services\Phase1bB2\AuditFallbackLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class RunSyncDbBg extends Command
{
    /**
     * Nama dan tanda tangan dari perintah console.
     *
     * @var string
     */
    protected $signature = 'app:sync-db-bg {--correlation-id=} {--actor-id=}';

    /**
     * Deskripsi perintah console.
     *
     * @var string
     */
    protected $description = 'Menjalankan sinkronisasi database staging dari db_sipat_terpadu di background';

    /**
     * Eksekusi perintah console.
     *
     * @return int
     */
    public function handle()
    {
        $srcDb = config('database.connections.mysql.database', 'db_sipat_terpadu');
        $srcUser = config('database.connections.mysql.username', 'bpkad.aset');
        $srcPass = config('database.connections.mysql.password', 'admin123');
        $correlationId = trim((string) $this->option('correlation-id')) ?: (string) Str::uuid();
        $actorIdOpt = $this->option('actor-id');
        $actorSnapshot = null;
        if ($actorIdOpt !== null && is_numeric($actorIdOpt) && (int) $actorIdOpt > 0) {
            $user = User::find((int) $actorIdOpt);
            $actorSnapshot = $user
                ? app(ActivityRecordingService::class)->snapshotFromUser($user)
                : ['actor_id' => (int) $actorIdOpt, 'actor_type' => 'user'];
        } else {
            $actorSnapshot = ['actor_id' => null, 'actor_type' => 'cli'];
        }

        Cache::put('sync_db_progress', [
            'status' => 'running',
            'step' => 'Menginisialisasi replikasi database...',
            'percentage' => 15,
            'log' => "Memulai proses sinkronisasi dari {$srcDb} ke db_sipat_staging...\n"
        ], 600);

        try {
            Cache::put('sync_db_progress', [
                'status' => 'running',
                'step' => 'Mengekspor dan menyalin seluruh tabel database...',
                'percentage' => 45,
                'log' => "Mengeksekusi mysqldump --single-transaction --quick --add-drop-table...\nSedang menimpa seluruh tabel di database staging...\n"
            ], 600);

            $command = "mysqldump -u " . escapeshellarg($srcUser) . " -p" . escapeshellarg($srcPass) . " --single-transaction --quick --no-tablespaces --add-drop-table " . escapeshellarg($srcDb) . " | mysql --force -u " . escapeshellarg($srcUser) . " -p" . escapeshellarg($srcPass) . " db_sipat_staging 2>&1";
            
            $process = $this->runSyncProcess($command);

            if ($process->isSuccessful()) {
                $this->recordOutcomeSafe(
                    actionKey: 'sync',
                    description: "Sinkronisasi background selesai (100% replace) dari {$srcDb} ke db_sipat_staging",
                    type: 'info',
                    journalEventType: 'database.sync_completed',
                    correlationId: $correlationId,
                    actorSnapshot: $actorSnapshot,
                    payload: ['source_db' => $srcDb, 'target_db' => 'db_sipat_staging', 'status' => 'success'],
                );

                Cache::put('sync_db_progress', [
                    'status' => 'success',
                    'step' => 'Sinkronisasi Database Berhasil Selesai!',
                    'percentage' => 100,
                    'log' => "[SUKSES] Database staging kini 100% identik dengan SIPAT Terpadu.\n"
                ], 600);

                return Command::SUCCESS;
            } else {
                $errorOutput = $process->getErrorOutput() ?: $process->getOutput();
                Log::error('Gagal sinkronisasi database staging di background: ' . $errorOutput);

                $this->recordOutcomeSafe(
                    actionKey: 'sync',
                    description: "Sinkronisasi background gagal dari {$srcDb} ke db_sipat_staging",
                    type: 'danger',
                    journalEventType: 'database.sync_failed',
                    correlationId: $correlationId,
                    actorSnapshot: $actorSnapshot,
                    payload: ['source_db' => $srcDb, 'target_db' => 'db_sipat_staging', 'status' => 'failed'],
                );

                Cache::put('sync_db_progress', [
                    'status' => 'failed',
                    'step' => 'Sinkronisasi Database Gagal!',
                    'percentage' => 100,
                    'log' => "[ERROR] Terjadi kesalahan saat sinkronisasi:\n" . $errorOutput
                ], 600);

                return Command::FAILURE;
            }
        } catch (\Exception $e) {
            Log::error('Exception saat sinkronisasi database staging: ' . $e->getMessage());

            $this->recordOutcomeSafe(
                actionKey: 'sync',
                description: "Sinkronisasi background terhenti (exception) dari {$srcDb} ke db_sipat_staging",
                type: 'danger',
                journalEventType: 'database.sync_failed',
                correlationId: $correlationId,
                actorSnapshot: $actorSnapshot,
                payload: ['source_db' => $srcDb, 'target_db' => 'db_sipat_staging', 'status' => 'exception'],
            );

            Cache::put('sync_db_progress', [
                'status' => 'failed',
                'step' => 'Sinkronisasi Database Gagal!',
                'percentage' => 100,
                'log' => "[ERROR] Exception: " . $e->getMessage()
            ], 600);

            return Command::FAILURE;
        }
    }

    protected function runSyncProcess(string $command): Process
    {
        $process = Process::fromShellCommandline($command, null, null, null, 600);
        $process->run();

        return $process;
    }

    /**
     * @param  array<string, mixed>  $actorSnapshot
     * @param  array<string, mixed>  $payload
     */
    private function recordOutcomeSafe(
        string $actionKey,
        string $description,
        string $type,
        string $journalEventType,
        string $correlationId,
        array $actorSnapshot,
        array $payload
    ): void {
        try {
            app(ActivityRecordingService::class)->record(new ActivityRecordData(
                moduleKey: 'system',
                actionKey: $actionKey,
                description: $description,
                type: $type,
                subjectType: 'database',
                newData: $payload,
                actorSnapshot: $actorSnapshot,
                correlationId: $correlationId,
                isMandatoryAudit: true,
                journalEventType: $journalEventType,
            ));
        } catch (\Throwable $e) {
            app(AuditFallbackLogger::class)->recordFailure($journalEventType, [
                'correlation_id' => $correlationId,
                'actor_id' => $actorSnapshot['actor_id'] ?? null,
                'actor_type' => $actorSnapshot['actor_type'] ?? 'cli',
                'error_code' => 'SYNC_OUTCOME_AUDIT_FAILED',
                'summary' => $e->getMessage(),
            ]);
        }
    }
}
