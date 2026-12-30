<?php

namespace App\Services\Phase1bB2;

use App\Models\ActivityEventProjection;
use App\Services\ActivityLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Prototipe Tahap 1B Paket B2.1 — Pembangunan proyeksi aktivitas & identitas historis.
 *
 * Prinsip:
 * 1. Menggunakan kembali sanitasi R2.1 dari ActivityLogService (bukan mesin sanitasi kedua).
 * 2. Memisahkan identitas historis terproteksi dari kolom pencarian yang dapat dibangun ulang.
 * 3. Tidak mengisi ulang identitas historis lama dari profil tabel `users` saat ini.
 * 4. Tidak menyalin `actor_email` ke tabel proyeksi.
 */
class ActivityProjectionService
{
    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {}

    /**
     * Memproyeksikan satu record sumber ke `activity_event_projections` secara idempotent.
     *
     * @param  array<string, mixed>|null  $actorSnapshot  Snapshot eksplisit saat kejadian terjadi. Null = data lama tanpa bukti (status 'unavailable').
     */
    public function projectRecord(
        string $sourceTable,
        object $record,
        ?array $actorSnapshot = null,
        ?string $correlationId = null,
        ?string $sanitizerVersion = null,
        ?string $eventUuid = null
    ): ActivityEventProjection {
        if (!in_array($sourceTable, ActivityLogService::ALLOWED_SOURCES, true)) {
            throw new InvalidArgumentException("Sumber aktivitas tidak diizinkan: {$sourceTable}");
        }

        $sourceId = (int) ($record->id ?? 0);
        if ($sourceId <= 0) {
            throw new InvalidArgumentException('source_id harus berupa bilangan bulat positif.');
        }

        $version = $sanitizerVersion ?? (string) config('activity_b2.sanitizer_version', 'r2.1-v1');
        $now = Carbon::now('UTC');

        $moduleKey = match ($sourceTable) {
            ActivityLogService::SOURCE_AUDIT_LOGS => 'sipat',
            ActivityLogService::SOURCE_ELABEL => 'elabel',
            ActivityLogService::SOURCE_ACTIVITIES => $this->activityLogService->resolveActivityModuleKey(
                isset($record->module_key) ? (string) $record->module_key : null,
                property_exists($record, 'module_id') && $record->module_id !== null ? (int) $record->module_id : null
            ),
        };

        $activityType = match ($sourceTable) {
            ActivityLogService::SOURCE_ACTIVITIES => (string) ($record->type ?? 'info'),
            default => (string) ($record->action ?? 'info'),
        };

        $rawDescription = match ($sourceTable) {
            ActivityLogService::SOURCE_AUDIT_LOGS => $this->activityLogService->formatAuditLogDescription($record),
            default => (string) ($record->description ?? ''),
        };

        $sanitizedDescription = $this->activityLogService->sanitizeInlineText($rawDescription);
        $hasBefore = !empty($record->old_data);
        $hasAfter = !empty($record->new_data);
        $sourceCreatedAt = !empty($record->created_at) ? Carbon::parse((string) $record->created_at) : null;

        /** @var ActivityEventProjection|null $existing */
        $existing = ActivityEventProjection::query()
            ->where('source_table', $sourceTable)
            ->where('source_id', $sourceId)
            ->first();

        if ($existing !== null) {
            // Upsert idempotent: JANGAN menimpa event_uuid maupun seluruh kolom identitas historis!
            $existing->module_key = $moduleKey;
            $existing->activity_type = $activityType;
            $existing->source_created_at = $sourceCreatedAt;
            $existing->has_before = $hasBefore;
            $existing->has_after = $hasAfter;
            if ($existing->correlation_id === null && $correlationId !== null && $correlationId !== '') {
                $existing->correlation_id = $correlationId;
            }
            $existing->sanitized_description = $sanitizedDescription;
            $existing->sanitized_search_text = $this->composeSearchText($sanitizedDescription, $existing->actor_name);
            $existing->sanitizer_version = $version;
            $existing->search_rebuilt_at = $now;
            $existing->save();

            return $existing;
        }

        // Insert baru: isi identitas historis HANYA jika ada snapshot eksplisit saat kejadian.
        // Tanpa snapshot, tandai 'unavailable' — JANGAN melakukan backfill dari tabel users.
        $identity = $this->resolveInitialIdentity($sourceTable, $record, $actorSnapshot, $now);

        return ActivityEventProjection::query()->create([
            'event_uuid' => ($eventUuid !== null && trim($eventUuid) !== '') ? trim($eventUuid) : (string) Str::uuid(),
            'correlation_id' => ($correlationId !== null && $correlationId !== '') ? $correlationId : null,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'module_key' => $moduleKey,
            'activity_type' => $activityType,
            'source_created_at' => $sourceCreatedAt,
            'has_before' => $hasBefore,
            'has_after' => $hasAfter,
            'actor_identity_status' => $identity['actor_identity_status'],
            'actor_id' => $identity['actor_id'],
            'actor_name' => $identity['actor_name'],
            'actor_role' => $identity['actor_role'],
            'actor_opd_id' => $identity['actor_opd_id'],
            'actor_opd_name' => $identity['actor_opd_name'],
            'actor_opd_source' => $identity['actor_opd_source'],
            'actor_type' => $identity['actor_type'],
            'identity_recorded_at' => $identity['identity_recorded_at'],
            'sanitized_description' => $sanitizedDescription,
            'sanitized_search_text' => $this->composeSearchText($sanitizedDescription, $identity['actor_name']),
            'sanitizer_version' => $version,
            'projected_at' => $now,
            'search_rebuilt_at' => null,
        ]);
    }

    /**
     * Membangun ulang teks pencarian tersanitasi tanpa menyentuh identitas historis maupun event_uuid.
     */
    public function rebuildSearchText(
        ActivityEventProjection|int $projection,
        object $sourceRecord,
        ?string $sanitizerVersion = null
    ): ActivityEventProjection {
        $model = $projection instanceof ActivityEventProjection
            ? $projection
            : ActivityEventProjection::query()->findOrFail($projection);

        $rawDescription = match ($model->source_table) {
            ActivityLogService::SOURCE_AUDIT_LOGS => $this->activityLogService->formatAuditLogDescription($sourceRecord),
            default => (string) ($sourceRecord->description ?? ''),
        };

        $sanitizedDescription = $this->activityLogService->sanitizeInlineText($rawDescription);
        $version = $sanitizerVersion ?? (string) config('activity_b2.sanitizer_version', 'r2.1-v1');

        // Hanya kolom pencarian yang diperbarui; actor_* dan event_uuid tetap utuh.
        $model->sanitized_description = $sanitizedDescription;
        $model->sanitized_search_text = $this->composeSearchText($sanitizedDescription, $model->actor_name);
        $model->sanitizer_version = $version;
        $model->search_rebuilt_at = Carbon::now('UTC');
        $model->save();

        return $model;
    }

    /**
     * Memverifikasi kelengkapan pasangan (source_table, source_id) antara tabel sumber
     * dan tabel proyeksi menggunakan anti-join agar baris hilang dan orphan tidak saling meniadakan.
     *
     * @return array{
     *     complete: bool,
     *     total_source: int,
     *     total_projected: int,
     *     total_missing: int,
     *     total_orphan: int,
     *     lag: int,
     *     check_duration_ms: float,
     *     by_source: array<string, array{source: int, projected: int, missing: int, orphan: int, lag: int}>
     * }
     */
    public function countLaggingSources(): array
    {
        $t0 = hrtime(true);
        $hasProjectionTable = Schema::hasTable('activity_event_projections');
        $bySource = [];
        $totalSource = 0;
        $totalProjected = 0;
        $totalMissing = 0;
        $totalOrphan = 0;
        $allComplete = $hasProjectionTable;

        foreach (ActivityLogService::ALLOWED_SOURCES as $source) {
            $hasSourceTable = Schema::hasTable($source);
            $srcCount = $hasSourceTable ? (int) DB::table($source)->count() : 0;
            $projCount = $hasProjectionTable
                ? (int) DB::table('activity_event_projections')->where('source_table', $source)->count()
                : 0;

            $missing = 0;
            $orphan = 0;

            if ($hasProjectionTable && $hasSourceTable) {
                $missing = (int) DB::table("{$source} AS s")
                    ->leftJoin('activity_event_projections AS p', static function ($join) use ($source): void {
                        $join->on('p.source_id', '=', 's.id')
                            ->where('p.source_table', '=', $source);
                    })
                    ->whereNull('p.id')
                    ->count();

                $orphan = (int) DB::table('activity_event_projections AS p')
                    ->where('p.source_table', $source)
                    ->leftJoin("{$source} AS s", 's.id', '=', 'p.source_id')
                    ->whereNull('s.id')
                    ->count();
            } elseif (!$hasProjectionTable) {
                $missing = $srcCount;
            } else {
                $orphan = $projCount;
            }

            $duplicateExcess = max(0, $projCount - $srcCount);
            $sourceLag = $missing + $orphan + $duplicateExcess;
            if ($missing !== 0 || $orphan !== 0 || $projCount !== $srcCount) {
                $allComplete = false;
            }

            $bySource[$source] = [
                'source' => $srcCount,
                'projected' => $projCount,
                'missing' => $missing,
                'orphan' => $orphan,
                'lag' => $sourceLag,
            ];
            $totalSource += $srcCount;
            $totalProjected += $projCount;
            $totalMissing += $missing;
            $totalOrphan += $orphan;
        }

        $elapsedMs = round((hrtime(true) - $t0) / 1_000_000, 3);

        return [
            'complete' => $allComplete,
            'total_source' => $totalSource,
            'total_projected' => $totalProjected,
            'total_missing' => $totalMissing,
            'total_orphan' => $totalOrphan,
            'lag' => $totalMissing + $totalOrphan + max(0, $totalProjected - $totalSource),
            'check_duration_ms' => $elapsedMs,
            'by_source' => $bySource,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $actorSnapshot
     * @return array{
     *     actor_identity_status: string,
     *     actor_id: ?int,
     *     actor_name: ?string,
     *     actor_role: ?string,
     *     actor_opd_id: ?int,
     *     actor_opd_name: ?string,
     *     actor_opd_source: ?string,
     *     actor_type: string,
     *     identity_recorded_at: ?Carbon
     * }
     */
    private function resolveInitialIdentity(
        string $sourceTable,
        object $record,
        ?array $actorSnapshot,
        Carbon $now
    ): array {
        if ($actorSnapshot === null) {
            // Data historis lama tanpa bukti snapshot: simpan actor_id bila ada di sumber,
            // tetapi JANGAN mengisi actor_name/role/opd dari profil users saat ini!
            $rawUserId = property_exists($record, 'user_id') && $record->user_id !== null
                ? (int) $record->user_id
                : null;

            return [
                'actor_identity_status' => 'unavailable',
                'actor_id' => $rawUserId,
                'actor_name' => null,
                'actor_role' => null,
                'actor_opd_id' => null,
                'actor_opd_name' => null,
                'actor_opd_source' => null,
                'actor_type' => 'unknown',
                'identity_recorded_at' => null,
            ];
        }

        $actorType = strtolower(trim((string) ($actorSnapshot['actor_type'] ?? 'user')));
        if (!in_array($actorType, ['user', 'system', 'cli', 'queue', 'unknown'], true)) {
            $actorType = 'unknown';
        }

        $status = in_array($actorType, ['system', 'cli', 'queue'], true) ? 'system' : 'captured';
        $actorName = isset($actorSnapshot['actor_name']) && trim((string) $actorSnapshot['actor_name']) !== ''
            ? $this->activityLogService->sanitizeInlineText(trim((string) $actorSnapshot['actor_name']))
            : null;

        return [
            'actor_identity_status' => $status,
            'actor_id' => isset($actorSnapshot['actor_id']) && $actorSnapshot['actor_id'] !== null ? (int) $actorSnapshot['actor_id'] : null,
            'actor_name' => $actorName,
            'actor_role' => isset($actorSnapshot['actor_role']) && $actorSnapshot['actor_role'] !== '' ? (string) $actorSnapshot['actor_role'] : null,
            'actor_opd_id' => isset($actorSnapshot['actor_opd_id']) && $actorSnapshot['actor_opd_id'] !== null ? (int) $actorSnapshot['actor_opd_id'] : null,
            'actor_opd_name' => isset($actorSnapshot['actor_opd_name']) && $actorSnapshot['actor_opd_name'] !== '' ? (string) $actorSnapshot['actor_opd_name'] : null,
            'actor_opd_source' => isset($actorSnapshot['actor_opd_source']) && $actorSnapshot['actor_opd_source'] !== '' ? (string) $actorSnapshot['actor_opd_source'] : null,
            'actor_type' => $actorType,
            'identity_recorded_at' => $now,
        ];
    }

    private function composeSearchText(string $sanitizedDescription, ?string $actorName): string
    {
        $parts = [$sanitizedDescription];
        if ($actorName !== null && trim($actorName) !== '') {
            $parts[] = $this->activityLogService->sanitizeInlineText(trim($actorName));
        }

        return trim(implode(' ', $parts));
    }
}
