<?php

namespace App\Services\Phase1bB2;

use App\Models\ActivityAdminJournal;
use App\Services\ActivityLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Prototipe Tahap 1B Paket B2.2 — Layanan penulisan & verifikasi jurnal administratif append-only.
 *
 * - Mendukung penulisan di dalam transaksi bisnis yang sama (atomic).
 * - Menggunakan serialisasi advisory lock MySQL (GET_LOCK) agar rantai SHA-256
 *   tidak bercabang di bawah penulisan konkuren.
 * - Menggunakan sanitasi terpusat R2.1 dari ActivityLogService.
 */
class ActivityAdminJournalService
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';
    private const MYSQL_CHAIN_LOCK = 'sipat_activity_admin_journal_chain';

    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {}

    /**
     * Menambahkan satu entri jurnal dalam transaksi aktif (atau membuka transaksi baru).
     *
     * @param  array<string, mixed>  $entry
     */
    public function append(array $entry): ActivityAdminJournal
    {
        $driver = DB::getDriverName();
        $lockAcquired = false;
        $lockTimeout = max(1, (int) config('activity_b2.journal_lock_timeout_seconds', 5));

        if ($driver === 'mysql') {
            $lockRow = DB::selectOne('SELECT GET_LOCK(?, ?) AS acquired', [self::MYSQL_CHAIN_LOCK, $lockTimeout]);
            $lockAcquired = ((int) ($lockRow->acquired ?? 0)) === 1;
            if (!$lockAcquired) {
                throw new RuntimeException('Gagal memperoleh kunci serialisasi rantai jurnal administratif.');
            }
        }

        try {
            $execute = function () use ($entry, $driver): ActivityAdminJournal {
                $lastQuery = DB::table('activity_admin_journals')->orderByDesc('sequence_no');
                if ($driver === 'mysql') {
                    $lastQuery->lockForUpdate();
                }
                $last = $lastQuery->first(['sequence_no', 'entry_hash']);

                $sequenceNo = $last !== null ? ((int) $last->sequence_no + 1) : 1;
                $prevHash = $last !== null ? (string) $last->entry_hash : self::GENESIS_HASH;

                $journalUuid = (string) ($entry['journal_uuid'] ?? Str::uuid());
                $recordedAt = Carbon::parse($entry['recorded_at'] ?? Carbon::now('UTC'))->utc();
                $recordedAtStr = $recordedAt->format('Y-m-d H:i:s');

                $eventType = trim((string) ($entry['event_type'] ?? 'unspecified'));
                $summary = $this->activityLogService->sanitizeInlineText(
                    mb_substr(trim((string) ($entry['summary'] ?? '')), 0, 500)
                );

                $rawMetadata = $entry['metadata'] ?? null;
                $metadataJson = null;
                if ($rawMetadata !== null) {
                    $sanitizedMeta = $this->activityLogService->sanitizePayload($rawMetadata);
                    $metadataJson = json_encode($sanitizedMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }

                $payload = [
                    'journal_uuid' => $journalUuid,
                    'sequence_no' => $sequenceNo,
                    'correlation_id' => isset($entry['correlation_id']) && $entry['correlation_id'] !== '' ? (string) $entry['correlation_id'] : null,
                    'event_type' => $eventType,
                    'actor_id' => isset($entry['actor_id']) && $entry['actor_id'] !== null ? (int) $entry['actor_id'] : null,
                    'actor_name' => isset($entry['actor_name']) && $entry['actor_name'] !== null
                        ? $this->activityLogService->sanitizeInlineText((string) $entry['actor_name'])
                        : null,
                    'actor_role' => isset($entry['actor_role']) && $entry['actor_role'] !== '' ? (string) $entry['actor_role'] : null,
                    'actor_opd_id' => isset($entry['actor_opd_id']) && $entry['actor_opd_id'] !== null ? (int) $entry['actor_opd_id'] : null,
                    'actor_opd_name' => isset($entry['actor_opd_name']) && $entry['actor_opd_name'] !== '' ? (string) $entry['actor_opd_name'] : null,
                    'actor_type' => (string) ($entry['actor_type'] ?? 'user'),
                    'target_type' => isset($entry['target_type']) && $entry['target_type'] !== '' ? (string) $entry['target_type'] : null,
                    'target_id' => isset($entry['target_id']) && $entry['target_id'] !== null ? (string) $entry['target_id'] : null,
                    'summary' => $summary,
                    'metadata' => $metadataJson,
                    'prev_hash' => $prevHash,
                    'is_retention_exempt' => true,
                    'recorded_at' => $recordedAtStr,
                ];

                $payload['entry_hash'] = self::computeEntryHash($payload);

                return ActivityAdminJournal::query()->create($payload);
            };

            return DB::transactionLevel() > 0 ? $execute() : DB::transaction($execute);
        } finally {
            if ($driver === 'mysql' && $lockAcquired) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [self::MYSQL_CHAIN_LOCK]);
            }
        }
    }

    /**
     * Memverifikasi integritas urutan sequence_no, prev_hash, dan SHA-256 seluruh entri jurnal.
     *
     * @return array{valid: bool, checked_count: int, errors: array<int, string>}
     */
    public function verifyChainIntegrity(): array
    {
        $rows = DB::table('activity_admin_journals')
            ->orderBy('sequence_no')
            ->get();

        $errors = [];
        $expectedSeq = 1;
        $expectedPrev = self::GENESIS_HASH;

        foreach ($rows as $row) {
            $seq = (int) $row->sequence_no;
            if ($seq !== $expectedSeq) {
                $errors[] = "Urutan sequence_no terputus: diharapkan {$expectedSeq}, ditemukan {$seq}.";
            }

            if ((string) $row->prev_hash !== $expectedPrev) {
                $errors[] = "Rantai prev_hash tidak cocok pada sequence_no {$seq}.";
            }

            $recomputed = self::computeEntryHash((array) $row);
            if ((string) $row->entry_hash !== $recomputed) {
                $errors[] = "Hash entry_hash tidak valid pada sequence_no {$seq}.";
            }

            $expectedSeq = $seq + 1;
            $expectedPrev = (string) $row->entry_hash;
        }

        return [
            'valid' => empty($errors),
            'checked_count' => $rows->count(),
            'errors' => $errors,
        ];
    }

    /**
     * Menghitung SHA-256 kanonis untuk satu baris jurnal administratif.
     *
     * @param  array<string, mixed>  $row
     */
    public static function computeEntryHash(array $row): string
    {
        $canonical = json_encode([
            'sequence_no' => (int) ($row['sequence_no'] ?? 0),
            'journal_uuid' => (string) ($row['journal_uuid'] ?? ''),
            'correlation_id' => $row['correlation_id'] ?? null,
            'event_type' => (string) ($row['event_type'] ?? ''),
            'actor_id' => isset($row['actor_id']) && $row['actor_id'] !== null ? (int) $row['actor_id'] : null,
            'actor_name' => $row['actor_name'] ?? null,
            'actor_role' => $row['actor_role'] ?? null,
            'actor_opd_id' => isset($row['actor_opd_id']) && $row['actor_opd_id'] !== null ? (int) $row['actor_opd_id'] : null,
            'actor_opd_name' => $row['actor_opd_name'] ?? null,
            'actor_type' => (string) ($row['actor_type'] ?? 'user'),
            'target_type' => $row['target_type'] ?? null,
            'target_id' => $row['target_id'] ?? null,
            'summary' => (string) ($row['summary'] ?? ''),
            'metadata' => $row['metadata'] ?? null,
            'prev_hash' => (string) ($row['prev_hash'] ?? ''),
            'recorded_at' => (string) ($row['recorded_at'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', (string) $canonical);
    }
}
