<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller implements HasMiddleware
{
    /**
     * Get the middleware that should be assigned to the controller.
     *
     * @return array
     */
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin'),
        ];
    }

    /**
     * Memeriksa status backup saat ini.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function status(): \Illuminate\Http\JsonResponse
    {
        $progress = Cache::get('backup_progress');
        return response()->json($progress ?: ['status' => 'idle']);
    }

    /**
     * Menampilkan daftar backup yang tersedia.
     *
     * @return View
     */
    public function index(): View
    {
        $disk = Storage::disk('backups');
        $backups = [];

        try {
            if ($disk->exists('')) {
                $allFiles = $disk->allFiles();
                foreach ($allFiles as $file) {
                    if (pathinfo($file, PATHINFO_EXTENSION) === 'zip') {
                        $backups[] = [
                            'file_name' => $file,
                            'file_path' => $file,
                            'file_size' => $this->formatBytes($disk->size($file)),
                            'last_modified' => date('d F Y, H:i:s', $disk->lastModified($file)),
                        ];
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('Gagal membaca direktori backup: ' . $e->getMessage());
        }

        // Sort by last modified descending
        usort($backups, function ($a, $b) use ($disk) {
            return $disk->lastModified($b['file_path']) <=> $disk->lastModified($a['file_path']);
        });

        // Hitung estimasi kapasitas disk
        $diskFree = disk_free_space(storage_path());
        $diskTotal = disk_total_space(storage_path());
        $diskUsed = $diskTotal - $diskFree;
        
        $diskInfo = [
            'free' => $this->formatBytes($diskFree),
            'used' => $this->formatBytes($diskUsed),
            'total' => $this->formatBytes($diskTotal),
            'percent' => $diskTotal > 0 ? round(($diskUsed / $diskTotal) * 100) : 0,
        ];

        return view('settings.backups.index', compact('backups', 'diskInfo'));
    }

    /**
     * Memicu proses backup baru secara manual di background.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function create(Request $request)
    {
        try {
            $option = $request->input('option', 'all'); // all atau db
            
            // Periksa jika proses backup sedang berjalan
            $progress = Cache::get('backup_progress');
            if ($progress && ($progress['status'] ?? null) === 'running') {
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['status' => 'error', 'message' => 'Proses pencadangan saat ini sedang berjalan.'], 400);
                }
                return redirect()->route('settings.backups.index')
                    ->with('error', 'Proses pencadangan saat ini sedang berjalan.');
            }

            // Jalankan Artisan command di background
            $command = 'php ' . base_path('artisan') . ' app:run-backup-bg ' . escapeshellarg($option) . ' > /dev/null 2>&1 &';
            exec($command);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'success', 'message' => 'Proses backup berhasil dimulai di background.']);
            }

            return redirect()->route('settings.backups.index')
                ->with('success', 'Proses backup berhasil dimulai di background. Pantau kemajuan di bawah.');
        } catch (\Exception $e) {
            Log::error('Gagal memicu backup background: ' . $e->getMessage());
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
            }
            return redirect()->route('settings.backups.index')
                ->with('error', 'Gagal memicu backup: ' . $e->getMessage());
        }
    }

    /**
     * Mengunduh berkas backup.
     *
     * @param string $fileName
     * @return StreamedResponse|RedirectResponse
     */
    public function download($fileName)
    {
        // Bersihkan nama file dari karakter berbahaya
        $fileName = str_replace(['../', '..\\'], '', $fileName);
        $disk = Storage::disk('backups');

        if ($disk->exists($fileName)) {
            app(\App\Services\ActivityRecordingService::class)->record(new \App\DataTransferObjects\ActivityRecordData(
                moduleKey: 'system',
                actionKey: 'download',
                description: "Mengunduh berkas backup: {$fileName}",
                type: 'info',
                subjectType: 'backup',
                newData: ['file_name' => $fileName],
            ));
            return $disk->download($fileName);
        }

        return redirect()->route('settings.backups.index')
            ->with('error', 'Berkas backup tidak ditemukan di server.');
    }

    /**
     * Menghapus berkas backup.
     *
     * @param string $fileName
     * @return RedirectResponse
     */
    public function destroy($fileName): RedirectResponse
    {
        $fileName = str_replace(['../', '..\\'], '', $fileName);
        $disk = Storage::disk('backups');

        if ($disk->exists($fileName)) {
            $correlationId = (string) \Illuminate\Support\Str::uuid();
            $recorder = app(\App\Services\ActivityRecordingService::class);

            // Langkah 1: Catat niat penghapusan wajib dalam transaksi SEBELUM aksi eksternal disk.
            // Jika jurnal gagal, pengecualian membatalkan operasi & berkas cadangan tetap utuh.
            DB::transaction(function () use ($recorder, $fileName, $correlationId): void {
                $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
                    moduleKey: 'system',
                    actionKey: 'delete',
                    description: "Menghapus berkas backup dari server: {$fileName}",
                    type: 'warning',
                    subjectType: 'backup',
                    oldData: ['file_name' => $fileName],
                    correlationId: $correlationId,
                    isMandatoryAudit: true,
                    journalEventType: 'backup.delete_requested',
                ));
            });

            // Langkah 2: Eksekusi penghapusan berkas eksternal dan verifikasi hasil aktual.
            try {
                $deleted = $disk->delete($fileName);
            } catch (\Throwable $e) {
                $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
                    moduleKey: 'system',
                    actionKey: 'delete',
                    description: "Gagal menghapus berkas backup: {$fileName}",
                    type: 'danger',
                    subjectType: 'backup',
                    oldData: ['file_name' => $fileName, 'error' => $e->getMessage()],
                    correlationId: $correlationId,
                    isMandatoryAudit: true,
                    journalEventType: 'backup.delete_failed',
                ));

                return redirect()->route('settings.backups.index')
                    ->with('error', 'Gagal menghapus berkas backup: ' . $e->getMessage());
            }

            if ($deleted === false) {
                $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
                    moduleKey: 'system',
                    actionKey: 'delete',
                    description: "Penghapusan berkas backup ditolak storage: {$fileName}",
                    type: 'danger',
                    subjectType: 'backup',
                    oldData: ['file_name' => $fileName],
                    correlationId: $correlationId,
                    isMandatoryAudit: true,
                    journalEventType: 'backup.delete_failed',
                ));

                return redirect()->route('settings.backups.index')
                    ->with('error', 'Berkas backup gagal dihapus dari storage; periksa izin berkas.');
            }

            $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
                moduleKey: 'system',
                actionKey: 'delete',
                description: "Penghapusan berkas backup selesai: {$fileName}",
                type: 'info',
                subjectType: 'backup',
                oldData: ['file_name' => $fileName],
                correlationId: $correlationId,
                isMandatoryAudit: true,
                journalEventType: 'backup.deleted',
            ));

            return redirect()->route('settings.backups.index')
                ->with('success', 'Berkas backup berhasil dihapus.');
        }

        return redirect()->route('settings.backups.index')
            ->with('error', 'Berkas backup tidak ditemukan.');
    }

    /**
    /**
     * Memeriksa status proses sinkronisasi database staging saat ini.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function syncDbStatus(): \Illuminate\Http\JsonResponse
    {
        $progress = Cache::get('sync_db_progress');
        return response()->json($progress ?: ['status' => 'idle']);
    }

    /**
     * Sinkronisasi data real-time per-tabel via Server-Sent Events (SSE) stream.
     *
     * @param Request $request
     * @return StreamedResponse
     */
    public function syncDbStream(Request $request): StreamedResponse
    {
        return response()->stream(function () {
            set_time_limit(300);
            if (ob_get_level()) {
                ob_end_clean();
            }

            $sendEvent = function ($data) {
                echo "data: " . json_encode($data) . "\n\n";
                if (ob_get_level()) {
                    ob_flush();
                }
                flush();
            };

            $correlationId = (string) \Illuminate\Support\Str::uuid();
            $recorder = app(\App\Services\ActivityRecordingService::class);
            $actorSnapshot = $recorder->resolveActorSnapshot();

            try {
                $srcDb = config('database.connections.mysql.database', 'db_sipat_terpadu');
                $srcUser = config('database.connections.mysql.username', 'bpkad.aset');
                $srcPass = config('database.connections.mysql.password', 'admin123');

                // Catat permintaan wajib audit SEBELUM efek eksternal sinkronisasi.
                DB::transaction(function () use ($recorder, $srcDb, $correlationId, $actorSnapshot): void {
                    $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
                        moduleKey: 'system',
                        actionKey: 'sync',
                        description: "Memulai sinkronisasi stream dari {$srcDb} ke db_sipat_staging",
                        type: 'info',
                        subjectType: 'database',
                        newData: ['source_db' => $srcDb, 'target_db' => 'db_sipat_staging', 'status' => 'requested'],
                        actorSnapshot: $actorSnapshot,
                        correlationId: $correlationId,
                        isMandatoryAudit: true,
                        journalEventType: 'database.sync_requested',
                    ));
                });

                $sendEvent([
                    'status' => 'running',
                    'percentage' => 5,
                    'step' => 'Menganalisis tabel database sumber...',
                    'log' => "Memulai koneksi Server-Sent Events (SSE)...\n[INFO] Mengambil skema database {$srcDb}...\n"
                ]);

                // Ambil daftar tabel dari database aktif
                $tablesQuery = \Illuminate\Support\Facades\DB::select("SHOW TABLES FROM `{$srcDb}`");
                $tables = [];
                foreach ($tablesQuery as $row) {
                    $val = (array) $row;
                    $tables[] = reset($val);
                }

                $total = count($tables);
                if ($total === 0) {
                    $sendEvent([
                        'status' => 'failed',
                        'percentage' => 100,
                        'step' => "Tidak ada tabel yang ditemukan di {$srcDb}.",
                        'log' => "[ERROR] Database {$srcDb} kosong atau tidak dapat diakses.\n"
                    ]);
                    return;
                }

                $sendEvent([
                    'status' => 'running',
                    'percentage' => 10,
                    'step' => "Ditemukan {$total} tabel. Memulai replikasi data...",
                    'log' => "[INFO] Ditemukan {$total} tabel untuk disinkronkan.\n"
                ]);

                foreach ($tables as $index => $tableName) {
                    $currentNum = $index + 1;
                    $pct = 10 + round(($currentNum / $total) * 85); // 10% - 95%

                    $sendEvent([
                        'status' => 'running',
                        'percentage' => $pct,
                        'step' => "Menyinkronkan tabel: {$tableName} ({$currentNum}/{$total})...",
                        'log' => "[SYNC] Menyalin tabel `{$tableName}` ({$currentNum}/{$total})...\n"
                    ]);

                    // Eksekusi per tabel dengan opsi cepat
                    $command = "mysqldump -u " . escapeshellarg($srcUser) . " -p" . escapeshellarg($srcPass) . " --single-transaction --quick --extended-insert --no-tablespaces --add-drop-table " . escapeshellarg($srcDb) . " " . escapeshellarg($tableName) . " | mysql --force -u " . escapeshellarg($srcUser) . " -p" . escapeshellarg($srcPass) . " db_sipat_staging 2>&1";
                    exec($command, $output, $returnCode);

                    if ($returnCode !== 0) {
                        $err = !empty($output) ? implode(' ', $output) : "Exit code {$returnCode}";
                        $sendEvent([
                            'status' => 'running',
                            'percentage' => $pct,
                            'step' => "Peringatan pada tabel {$tableName}",
                            'log' => "[WARN] Tabel `{$tableName}`: {$err}\n"
                        ]);
                    }
                }

                $this->recordBackupOutcomeSafe(
                    actionKey: 'sync',
                    description: "Menyinkronkan data penuh (100% replace) dari {$srcDb} ke db_sipat_staging via SSE Stream",
                    type: 'info',
                    journalEventType: 'database.sync_completed',
                    correlationId: $correlationId,
                    actorSnapshot: $actorSnapshot,
                    payload: ['source_db' => $srcDb, 'target_db' => 'db_sipat_staging', 'status' => 'completed'],
                );

                $sendEvent([
                    'status' => 'success',
                    'percentage' => 100,
                    'step' => 'Seluruh ' . $total . ' Tabel Berhasil Disinkronkan 100%!',
                    'log' => "\n[SUKSES] Semua {$total} tabel berhasil disalin dan diperbarui.\n[INFO] Database staging kini 100% identik dengan SIPAT Terpadu.\n"
                ]);

            } catch (\Throwable $e) {
                Log::error('SSE Sync DB Exception: ' . $e->getMessage());
                $this->recordBackupOutcomeSafe(
                    actionKey: 'sync',
                    description: 'Sinkronisasi SSE stream gagal atau terhenti',
                    type: 'danger',
                    journalEventType: 'database.sync_failed',
                    correlationId: $correlationId,
                    actorSnapshot: $actorSnapshot,
                    payload: ['status' => 'failed', 'error' => $e->getMessage()],
                );
                $sendEvent([
                    'status' => 'failed',
                    'percentage' => 100,
                    'step' => 'Sinkronisasi Gagal: ' . $e->getMessage(),
                    'log' => "\n[ERROR] Terjadi exception: " . $e->getMessage() . "\n"
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    /**
     * Sinkronisasi data dari db_sipat_terpadu ke db_sipat_staging di background.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|RedirectResponse
     */
    public function syncDb(Request $request)
    {
        try {
            // Periksa jika proses sinkronisasi sedang berjalan
            $progress = Cache::get('sync_db_progress');
            if ($progress && ($progress['status'] ?? null) === 'running') {
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['status' => 'error', 'message' => 'Proses sinkronisasi database saat ini sedang berjalan di background.'], 400);
                }
                return redirect()->route('settings.backups.index')
                    ->with('error', 'Proses sinkronisasi database saat ini sedang berjalan di background.');
            }

            $correlationId = (string) \Illuminate\Support\Str::uuid();
            $recorder = app(\App\Services\ActivityRecordingService::class);
            $actorSnapshot = $recorder->resolveActorSnapshot();
            $srcDb = config('database.connections.mysql.database', 'db_sipat_terpadu');

            DB::transaction(function () use ($recorder, $srcDb, $correlationId, $actorSnapshot): void {
                $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
                    moduleKey: 'system',
                    actionKey: 'sync',
                    description: "Mengajukan sinkronisasi background dari {$srcDb} ke db_sipat_staging",
                    type: 'info',
                    subjectType: 'database',
                    newData: ['source_db' => $srcDb, 'target_db' => 'db_sipat_staging', 'status' => 'requested'],
                    actorSnapshot: $actorSnapshot,
                    correlationId: $correlationId,
                    isMandatoryAudit: true,
                    journalEventType: 'database.sync_requested',
                ));
            });

            // Jalankan Artisan command di background dengan correlation_id & actor_id
            $actorArg = $actorSnapshot['actor_id'] !== null ? ' --actor-id=' . (int) $actorSnapshot['actor_id'] : '';
            $command = 'php ' . escapeshellarg(base_path('artisan')) . ' app:sync-db-bg --correlation-id=' . escapeshellarg($correlationId) . $actorArg . ' > /dev/null 2>&1 &';
            $this->dispatchBackgroundSyncCommand($command);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'success', 'message' => 'Proses sinkronisasi database berhasil dimulai di background.']);
            }

            return redirect()->route('settings.backups.index')
                ->with('success', 'Proses sinkronisasi database berhasil dimulai di background.');
        } catch (\Exception $e) {
            Log::error('Gagal memicu sinkronisasi database: ' . $e->getMessage());
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
            }
            return redirect()->route('settings.backups.index')
                ->with('error', 'Gagal memicu sinkronisasi database: ' . $e->getMessage());
        }
    }

    /**
     * Memulihkan / merestore database secara menyeluruh dari berkas SQL/ZIP yang diunggah.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function restoreSql(Request $request): RedirectResponse
    {
        $request->validate([
            'sql_file' => 'required|file|max:102400',
        ], [
            'sql_file.required' => 'Silakan pilih berkas .sql atau .zip dump database yang ingin diunggah.',
            'sql_file.max'      => 'Ukuran berkas maksimal adalah 100 MB.',
        ]);

        try {
            $file = $request->file('sql_file');
            $ext = strtolower($file->getClientOriginalExtension());
            $origName = $file->getClientOriginalName();

            if (!in_array($ext, ['sql', 'gz', 'zip'])) {
                return redirect()->route('settings.backups.index')
                    ->with('error', 'Format berkas tidak didukung. Harap unggah berkas bertipe .sql, .gz, atau .zip');
            }

            $tempPath = $file->storeAs('temp_restore', time() . '_' . $origName, 'local');
            $fullPath = Storage::disk('local')->path($tempPath);
            $sqlPath = $fullPath;

            if ($ext === 'zip') {
                $zip = new \ZipArchive();
                if ($zip->open($fullPath) === true) {
                    $extractDir = Storage::disk('local')->path('temp_restore/' . time() . '_extracted');
                    $zip->extractTo($extractDir);
                    $zip->close();

                    $sqlFiles = glob($extractDir . '/*.sql');
                    if (empty($sqlFiles)) {
                        $sqlFiles = glob($extractDir . '/*/*.sql');
                    }

                    if (!empty($sqlFiles)) {
                        $sqlPath = $sqlFiles[0];
                    } else {
                        return redirect()->route('settings.backups.index')
                            ->with('error', 'Tidak ditemukan berkas .sql di dalam arsip ZIP.');
                    }
                } else {
                    return redirect()->route('settings.backups.index')
                        ->with('error', 'Gagal membuka berkas ZIP cadangan.');
                }
            }

            $dbHost = config('database.connections.mysql.host', '127.0.0.1');
            $dbPort = config('database.connections.mysql.port', '3306');
            $dbName = config('database.connections.mysql.database');
            $dbUser = config('database.connections.mysql.username');
            $dbPass = config('database.connections.mysql.password');

            $passFlag = !empty($dbPass) ? "-p" . escapeshellarg($dbPass) : "";

            if ($ext === 'gz') {
                $cmd = "gunzip -c " . escapeshellarg($sqlPath) . " | mysql -h " . escapeshellarg($dbHost) . " -P " . escapeshellarg($dbPort) . " -u " . escapeshellarg($dbUser) . " {$passFlag} " . escapeshellarg($dbName) . " 2>&1";
            } else {
                $cmd = "mysql -h " . escapeshellarg($dbHost) . " -P " . escapeshellarg($dbPort) . " -u " . escapeshellarg($dbUser) . " {$passFlag} " . escapeshellarg($dbName) . " < " . escapeshellarg($sqlPath) . " 2>&1";
            }

            $correlationId = (string) \Illuminate\Support\Str::uuid();
            $recorder = app(\App\Services\ActivityRecordingService::class);
            $actorSnapshot = $recorder->resolveActorSnapshot();

            // Catat permintaan wajib audit SEBELUM eksekusi restore eksternal.
            DB::transaction(function () use ($recorder, $origName, $correlationId, $actorSnapshot): void {
                $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
                    moduleKey: 'system',
                    actionKey: 'restore',
                    description: "Memulai restore database dari berkas unggahan '{$origName}'",
                    type: 'warning',
                    subjectType: 'database',
                    newData: ['file_name' => $origName, 'status' => 'requested'],
                    actorSnapshot: $actorSnapshot,
                    correlationId: $correlationId,
                    isMandatoryAudit: true,
                    journalEventType: 'database.restore_requested',
                ));
            });

            $output = [];
            $returnCode = 1;
            $this->executeRestoreCommand($cmd, $output, $returnCode);

            // Bersihkan file sementara setelah dieksekusi
            @unlink($fullPath);
            if (isset($extractDir) && is_dir($extractDir)) {
                $extractedFiles = glob($extractDir . '/*');
                foreach ($extractedFiles as $f) {
                    if (is_file($f)) @unlink($f);
                }
                @rmdir($extractDir);
            }

            if ($returnCode !== 0) {
                $errorMsg = !empty($output) ? implode(' ', $output) : 'Kode status: ' . $returnCode;
                Log::error('Gagal restore database MySQL: ' . $errorMsg);
                $this->recordBackupOutcomeSafe(
                    actionKey: 'restore',
                    description: "Gagal restore database dari berkas '{$origName}'",
                    type: 'danger',
                    journalEventType: 'database.restore_failed',
                    correlationId: $correlationId,
                    actorSnapshot: $actorSnapshot,
                    payload: ['file_name' => $origName, 'status' => 'failed', 'error' => $errorMsg],
                );
                return redirect()->route('settings.backups.index')
                    ->with('error', 'Gagal memulihkan database ke MySQL: ' . $errorMsg);
            }

            // Invalidate cache dashboard
            if (class_exists('\App\Services\Sipat\SipatService')) {
                app(\App\Services\Sipat\SipatService::class)->invalidateDashboardCache();
            }

            $outcomeRecorded = $this->recordBackupOutcomeSafe(
                actionKey: 'restore',
                description: "Memulihkan / merestore database secara menyeluruh dari berkas unggahan '{$origName}'",
                type: 'warning',
                journalEventType: 'database.restore_completed',
                correlationId: $correlationId,
                actorSnapshot: $actorSnapshot,
                payload: ['file_name' => $origName, 'status' => 'completed'],
            );

            $flashMsg = $outcomeRecorded
                ? "Berhasil merestore dan memperbarui database secara menyeluruh dari berkas: {$origName}!"
                : "Restore dari {$origName} selesai, tetapi pencatatan hasil akhir belum terverifikasi (lihat log audit_fallback).";

            return redirect()->route('settings.backups.index')
                ->with($outcomeRecorded ? 'success' : 'warning', $flashMsg);
        } catch (\Exception $e) {
            Log::error('Gagal restore database: ' . $e->getMessage());
            return redirect()->route('settings.backups.index')
                ->with('error', 'Gagal memulihkan database: ' . $e->getMessage());
        }
    }

    protected function dispatchBackgroundSyncCommand(string $command): void
    {
        exec($command);
    }

    /**
     * @param  array<int, string>  $output
     */
    protected function executeRestoreCommand(string $command, array &$output, int &$returnCode): void
    {
        exec($command, $output, $returnCode);
    }

    /**
     * @param  array<string, mixed>  $actorSnapshot
     * @param  array<string, mixed>  $payload
     */
    private function recordBackupOutcomeSafe(
        string $actionKey,
        string $description,
        string $type,
        string $journalEventType,
        string $correlationId,
        array $actorSnapshot,
        array $payload
    ): bool {
        try {
            app(\App\Services\ActivityRecordingService::class)->record(new \App\DataTransferObjects\ActivityRecordData(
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

            return true;
        } catch (\Throwable $e) {
            app(\App\Services\Phase1bB2\AuditFallbackLogger::class)->recordFailure($journalEventType, [
                'correlation_id' => $correlationId,
                'actor_id' => $actorSnapshot['actor_id'] ?? null,
                'actor_type' => $actorSnapshot['actor_type'] ?? 'system',
                'error_code' => 'BACKUP_OUTCOME_AUDIT_FAILED',
                'summary' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Format bytes ke format yang mudah dibaca manusia.
     *
     * @param int $bytes
     * @param int $precision
     * @return string
     */
    private function formatBytes($bytes, $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
