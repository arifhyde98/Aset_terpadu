<?php

namespace App\Services;

use App\DataTransferObjects\ActivityRecordData;
use App\Models\Activity;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\User;
use App\Services\Phase1bB2\ActivityAdminJournalService;
use App\Services\Phase1bB2\ActivityProjectionService;
use App\Services\Phase1bB2\AuditFallbackLogger;
use App\Support\ActivityBatchContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Layanan terpusat satu pintu untuk penulisan aktivitas bisnis & audit (Tahap 1B Paket B3).
 *
 * Terpisah tegas dari ActivityLogService (layanan baca-saja Tahap 1A).
 * - Mewajibkan module_key & action_key eksplisit.
 * - Menangkap snapshot identitas pelaku saat kejadian (tanpa fallback Auth::id() ?: 1).
 * - Menyamarkan data sensitif sebelum disimpan via ActivitySanitizer.
 * - Menjaga atomisitas transaksi bisnis & jurnal wajib, serta menjalankan proyeksi B2 di afterCommit().
 */
class ActivityRecordingService
{
    private const MAX_DESCRIPTION_LENGTH = 255;

    /** @var array<string, bool> */
    private static array $columnCache = [];

    public function __construct(
        private readonly ActivityBatchContext $batchContext,
        private readonly ActivityProjectionService $projectionService,
        private readonly ActivityAdminJournalService $journalService,
        private readonly AuditFallbackLogger $fallbackLogger,
    ) {}

    public static function resetColumnCache(): void
    {
        self::$columnCache = [];
    }

    /**
     * Mencatat satu aktivitas bisnis/audit secara terstandar.
     *
     * @return array{
     *     recorded: bool,
     *     suppressed: bool,
     *     event_uuid: ?string,
     *     correlation_id: ?string,
     *     source_table: string,
     *     source_id: ?int,
     *     journal_id: ?int
     * }
     */
    public function record(ActivityRecordData $data): array
    {
        if ($data->skipWhenBatchSuppressed && $this->batchContext->isSuppressed()) {
            return [
                'recorded' => false,
                'suppressed' => true,
                'event_uuid' => null,
                'correlation_id' => $this->batchContext->currentCorrelationId(),
                'source_table' => $data->sourceTable,
                'source_id' => null,
                'journal_id' => null,
            ];
        }

        $eventUuid = (string) Str::uuid();
        $correlationId = ($data->correlationId !== null && trim($data->correlationId) !== '')
            ? trim($data->correlationId)
            : $this->batchContext->currentCorrelationId();

        $idempotencyKey = ($data->idempotencyKey !== null && trim($data->idempotencyKey) !== '')
            ? mb_substr(trim($data->idempotencyKey), 0, 128, 'UTF-8')
            : null;

        if ($idempotencyKey !== null) {
            $existing = $this->findExistingIdempotentRecord($idempotencyKey, $data->sourceTable, $data->moduleKey);
            if ($existing !== null) {
                return [
                    'recorded' => false,
                    'suppressed' => false,
                    'deduplicated' => true,
                    'event_uuid' => $existing['event_uuid'],
                    'correlation_id' => $correlationId,
                    'source_table' => $data->sourceTable,
                    'source_id' => $existing['source_id'],
                    'journal_id' => null,
                ];
            }
        }

        $actorSnapshot = $this->resolveActorSnapshot($data->actorSnapshot);
        $sanitizedDesc = $this->truncateDescription(ActivitySanitizer::sanitizeInlineText(trim($data->description)));
        $sanitizedOld = $data->oldData !== null ? ActivitySanitizer::sanitizePayload($data->oldData) : null;
        $sanitizedNew = $data->newData !== null ? ActivitySanitizer::sanitizePayload($data->newData) : null;
        if ($idempotencyKey !== null && $data->sourceTable === 'activities') {
            $sanitizedNew = is_array($sanitizedNew) ? $sanitizedNew : [];
            $sanitizedNew['idempotency_key'] = $idempotencyKey;
        }

        $moduleKey = strtolower(trim($data->moduleKey));
        $moduleId = $this->resolveModuleId($moduleKey);

        $sourceId = null;
        $sourceRecord = null;

        if ($data->sourceTable === 'elabel_activity_logs') {
            $sourceRecord = ElabelActivityLog::create([
                'user_id' => $actorSnapshot['actor_id'],
                'action' => mb_substr(trim($data->actionKey), 0, 40),
                'module' => mb_substr(trim((string) ($data->elabelModule ?? 'BPKB')), 0, 80),
                'description' => $sanitizedDesc,
                'old_data' => $sanitizedOld !== null ? json_encode($sanitizedOld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'new_data' => $sanitizedNew !== null ? json_encode($sanitizedNew, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'reference_type' => $data->referenceType,
                'reference_id' => $data->referenceId,
                'ip_address' => $data->ipAddress ?? $this->safeRequestIp(),
                'user_agent' => $this->truncateUserAgent($data->userAgent ?? $this->safeUserAgent()),
                'created_at' => now(),
            ]);
            $sourceId = (int) $sourceRecord->id;
        } else {
            $payload = [
                'user_id' => $actorSnapshot['actor_id'],
                'description' => $sanitizedDesc,
                'type' => $data->type,
            ];

            if ($this->hasActivityColumn('module_id')) {
                $payload['module_id'] = $moduleId;
            }
            if ($this->hasActivityColumn('module_key')) {
                $payload['module_key'] = $moduleKey;
            }
            if ($this->hasActivityColumn('old_data') && $sanitizedOld !== null) {
                $payload['old_data'] = json_encode($sanitizedOld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if ($this->hasActivityColumn('new_data') && $sanitizedNew !== null) {
                $payload['new_data'] = json_encode($sanitizedNew, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            $sourceRecord = Activity::create($payload);
            $sourceId = (int) $sourceRecord->id;
        }

        if ($idempotencyKey !== null && Schema::hasTable('activity_idempotency_keys')) {
            try {
                DB::table('activity_idempotency_keys')->insert([
                    'idempotency_key' => $idempotencyKey,
                    'event_uuid' => $eventUuid,
                    'correlation_id' => $correlationId,
                    'source_table' => $data->sourceTable,
                    'source_id' => $sourceId,
                    'created_at' => now(),
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                if ((string) ($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                    // Balikkan insert yang baru saja dibuat bila terjadi race konkuren antar-proses.
                    DB::table($data->sourceTable)->where('id', $sourceId)->delete();
                    $existing = $this->findExistingIdempotentRecord($idempotencyKey, $data->sourceTable, $data->moduleKey);
                    return [
                        'recorded' => false,
                        'suppressed' => false,
                        'deduplicated' => true,
                        'event_uuid' => $existing['event_uuid'] ?? null,
                        'correlation_id' => $correlationId,
                        'source_table' => $data->sourceTable,
                        'source_id' => $existing['source_id'] ?? null,
                        'journal_id' => null,
                    ];
                }
                throw $e;
            }
        }

        // Bukti audit wajib: tulis ke jurnal administratif DI DALAM transaksi bisnis yang sama.
        // Bila B2 aktif tetapi tabel jurnal tidak tersedia, hentikan fail-closed.
        $journalId = null;
        if ($data->isMandatoryAudit && config('activity_b2.enabled', false)) {
            if (!Schema::hasTable('activity_admin_journals')) {
                throw new \RuntimeException('Jurnal administratif wajib (activity_admin_journals) tidak tersedia saat fitur B2 aktif.');
            }

            $meta = array_merge([
                'event_uuid' => $eventUuid,
                'source_table' => $data->sourceTable,
                'source_id' => $sourceId,
                'module_key' => $moduleKey,
                'action_key' => $data->actionKey,
                'opd_id' => $data->opdId,
                'sub_opd_id' => $data->subOpdId,
            ], $data->journalMetadata ?? []);

            $journal = $this->journalService->append([
                'correlation_id' => $correlationId,
                'event_type' => $data->journalEventType ?? "{$moduleKey}.{$data->actionKey}",
                'actor_id' => $actorSnapshot['actor_id'],
                'actor_name' => $actorSnapshot['actor_name'],
                'actor_role' => $actorSnapshot['actor_role'],
                'actor_opd_id' => $actorSnapshot['actor_opd_id'],
                'actor_opd_name' => $actorSnapshot['actor_opd_name'],
                'actor_type' => $actorSnapshot['actor_type'],
                'target_type' => $data->subjectType,
                'target_id' => $data->subjectId !== null ? (string) $data->subjectId : null,
                'summary' => $sanitizedDesc,
                'metadata' => $meta,
            ]);
            $journalId = (int) $journal->id;
        }

        // Pekerjaan turunan: tulis proyeksi B2 di afterCommit() bila B2 diaktifkan.
        if (
            config('activity_b2.enabled', false)
            && Schema::hasTable('activity_event_projections')
            && $sourceRecord !== null
        ) {
            $projectionRecord = (object) [
                'id' => $sourceId,
                'user_id' => $actorSnapshot['actor_id'],
                'module_id' => $moduleId,
                'module_key' => $moduleKey,
                'type' => $data->type,
                'action' => $data->actionKey,
                'description' => $sanitizedDesc,
                'old_data' => $sanitizedOld,
                'new_data' => $sanitizedNew,
                'created_at' => $sourceRecord->created_at ?? now(),
            ];

            $projectionService = $this->projectionService;
            $fallbackLogger = $this->fallbackLogger;
            $sourceTable = $data->sourceTable;

            DB::afterCommit(static function () use (
                $projectionService,
                $fallbackLogger,
                $sourceTable,
                $projectionRecord,
                $actorSnapshot,
                $correlationId,
                $eventUuid
            ): void {
                try {
                    $projectionService->projectRecord($sourceTable, $projectionRecord, $actorSnapshot, $correlationId, null, $eventUuid);
                } catch (Throwable $e) {
                    $fallbackLogger->recordFailure('projection.after_commit_failed', [
                        'correlation_id' => $correlationId,
                        'actor_id' => $actorSnapshot['actor_id'],
                        'actor_type' => $actorSnapshot['actor_type'],
                        'error_code' => 'PROJECTION_WRITE_FAILED',
                        'summary' => "Gagal memproyeksikan {$sourceTable}#{$projectionRecord->id} ({$eventUuid}): " . $e->getMessage(),
                    ]);
                }
            });
        }

        return [
            'recorded' => true,
            'suppressed' => false,
            'event_uuid' => $eventUuid,
            'correlation_id' => $correlationId,
            'source_table' => $data->sourceTable,
            'source_id' => $sourceId,
            'journal_id' => $journalId,
        ];
    }

    /**
     * Pembantu ringkas untuk pencatatan operasi massal (batch) dengan correlation_id
     * dan kunci idempotensi logis agar pengiriman ulang ringkasan tidak menggandakan log.
     *
     * @param  array<string, mixed>  $summaryPayload
     */
    public function recordBatch(
        string $moduleKey,
        string $actionKey,
        string $description,
        array $summaryPayload = [],
        string $type = 'info',
        ?string $correlationId = null,
        ?string $subjectType = null,
        bool $isMandatoryAudit = false,
        ?string $idempotencyKey = null
    ): array {
        $effectiveIdempotencyKey = $idempotencyKey;
        if ($effectiveIdempotencyKey === null && $correlationId !== null && trim($correlationId) !== '') {
            $effectiveIdempotencyKey = 'batch:' . strtolower(trim($moduleKey)) . ':' . strtolower(trim($actionKey)) . ':' . trim($correlationId);
        }

        return $this->record(new ActivityRecordData(
            moduleKey: $moduleKey,
            actionKey: $actionKey,
            description: $description,
            type: $type,
            subjectType: $subjectType,
            subjectId: null,
            oldData: null,
            newData: $summaryPayload,
            correlationId: $correlationId,
            isMandatoryAudit: $isMandatoryAudit,
            idempotencyKey: $effectiveIdempotencyKey,
        ));
    }

    /**
     * Mencari entri idempotent yang sudah pernah tercatat (baik via tabel khusus
     * maupun fallback kompatibel B1 pada kolom new_data tabel sumber).
     *
     * @return array{source_id: int, event_uuid: ?string}|null
     */
    private function findExistingIdempotentRecord(string $idempotencyKey, string $sourceTable, string $moduleKey): ?array
    {
        if (Schema::hasTable('activity_idempotency_keys')) {
            $row = DB::table('activity_idempotency_keys')->where('idempotency_key', $idempotencyKey)->first();
            if ($row !== null) {
                return [
                    'source_id' => (int) $row->source_id,
                    'event_uuid' => (string) $row->event_uuid,
                ];
            }
        }

        if ($sourceTable === 'activities' && $this->hasActivityColumn('new_data')) {
            $needle = json_encode(['idempotency_key' => $idempotencyKey], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $needleFragment = trim((string) $needle, '{}');
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $needleFragment);
            $existing = DB::table('activities')
                ->where('module_key', strtolower(trim($moduleKey)))
                ->whereRaw("new_data LIKE ? ESCAPE '!'", ['%' . $escaped . '%'])
                ->orderBy('id')
                ->first(['id']);

            if ($existing !== null) {
                return [
                    'source_id' => (int) $existing->id,
                    'event_uuid' => null,
                ];
            }
        }

        return null;
    }

    /**
     * Menangkap snapshot identitas pelaku secara jujur pada saat kejadian.
     * Tidak pernah melakukan fallback Auth::id() ?: 1.
     *
     * @param  array<string, mixed>|null  $override
     * @return array{
     *     actor_id: ?int,
     *     actor_name: ?string,
     *     actor_role: ?string,
     *     actor_opd_id: ?int,
     *     actor_opd_name: ?string,
     *     actor_opd_source: ?string,
     *     actor_type: string
     * }
     */
    public function resolveActorSnapshot(?array $override = null): array
    {
        if ($override !== null) {
            return [
                'actor_id' => isset($override['actor_id']) && $override['actor_id'] !== null ? (int) $override['actor_id'] : null,
                'actor_name' => isset($override['actor_name']) && $override['actor_name'] !== '' ? (string) $override['actor_name'] : null,
                'actor_role' => isset($override['actor_role']) && $override['actor_role'] !== '' ? (string) $override['actor_role'] : null,
                'actor_opd_id' => isset($override['actor_opd_id']) && $override['actor_opd_id'] !== null ? (int) $override['actor_opd_id'] : null,
                'actor_opd_name' => isset($override['actor_opd_name']) && $override['actor_opd_name'] !== '' ? (string) $override['actor_opd_name'] : null,
                'actor_opd_source' => isset($override['actor_opd_source']) && $override['actor_opd_source'] !== '' ? (string) $override['actor_opd_source'] : null,
                'actor_type' => (string) ($override['actor_type'] ?? (isset($override['actor_id']) && $override['actor_id'] !== null ? 'user' : 'unknown')),
            ];
        }

        $user = auth()->user();
        if ($user instanceof User) {
            return $this->snapshotFromUser($user);
        }

        $userId = auth()->id();
        if ($userId !== null) {
            return [
                'actor_id' => (int) $userId,
                'actor_name' => null,
                'actor_role' => null,
                'actor_opd_id' => null,
                'actor_opd_name' => null,
                'actor_opd_source' => null,
                'actor_type' => 'user',
            ];
        }

        return [
            'actor_id' => null,
            'actor_name' => null,
            'actor_role' => null,
            'actor_opd_id' => null,
            'actor_opd_name' => null,
            'actor_opd_source' => null,
            'actor_type' => app()->runningInConsole() ? 'cli' : 'system',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshotFromUser(User $user): array
    {
        $role = $user->role instanceof \UnitEnum ? $user->role->value : ($user->role !== null ? (string) $user->role : null);
        $opdId = $user->opd_id !== null ? (int) $user->opd_id : null;
        $opdName = null;
        $opdSource = null;

        if ($opdId !== null) {
            try {
                if ($user->relationLoaded('opd') && $user->opd) {
                    $opdName = (string) $user->opd->nama;
                    $opdSource = 'opds';
                } elseif (Schema::hasTable('opds')) {
                    $nama = DB::table('opds')->where('id', $opdId)->value('nama');
                    if ($nama !== null) {
                        $opdName = (string) $nama;
                        $opdSource = 'opds';
                    }
                }
            } catch (Throwable) {
                $opdName = null;
            }
        }

        return [
            'actor_id' => (int) $user->id,
            'actor_name' => (string) $user->name,
            'actor_role' => $role,
            'actor_opd_id' => $opdId,
            'actor_opd_name' => $opdName,
            'actor_opd_source' => $opdSource,
            'actor_type' => 'user',
        ];
    }

    private function resolveModuleId(string $moduleKey): int
    {
        return match ($moduleKey) {
            'erandis' => Activity::MODULE_ERANDIS,
            'sipat', 'pemanfaatan' => Activity::MODULE_SIPAT,
            'elabel' => Activity::MODULE_ELABEL,
            'bangunan' => 4,
            'system' => 5,
            default => 9,
        };
    }

    private function hasActivityColumn(string $column): bool
    {
        if (!array_key_exists($column, self::$columnCache)) {
            self::$columnCache[$column] = Schema::hasColumn('activities', $column);
        }

        return self::$columnCache[$column];
    }

    private function truncateDescription(string $text): string
    {
        if (mb_strlen($text, 'UTF-8') <= self::MAX_DESCRIPTION_LENGTH) {
            return $text;
        }

        return mb_substr($text, 0, self::MAX_DESCRIPTION_LENGTH - 3, 'UTF-8') . '...';
    }

    private function truncateUserAgent(?string $ua): ?string
    {
        if ($ua === null) {
            return null;
        }

        return mb_substr($ua, 0, 255, 'UTF-8');
    }

    private function safeRequestIp(): ?string
    {
        try {
            return request()?->ip();
        } catch (Throwable) {
            return null;
        }
    }

    private function safeUserAgent(): ?string
    {
        try {
            return request()?->userAgent();
        } catch (Throwable) {
            return null;
        }
    }
}
