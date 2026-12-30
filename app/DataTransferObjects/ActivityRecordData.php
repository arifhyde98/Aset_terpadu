<?php

namespace App\DataTransferObjects;

use InvalidArgumentException;

/**
 * DTO terstandar untuk seluruh penulisan aktivitas melalui ActivityRecordingService (B3).
 *
 * Mewajibkan module_key eksplisit (menghapus default berbahaya 'erandis').
 */
final class ActivityRecordData
{
    /** @var array<int, string> */
    public const ALLOWED_MODULES = [
        'erandis',
        'sipat',
        'elabel',
        'pemanfaatan',
        'bangunan',
        'system',
        'other',
    ];

    /** @var array<int, string> */
    public const ALLOWED_SOURCES = [
        'activities',
        'elabel_activity_logs',
    ];

    /**
     * @param  array<string, mixed>|null  $oldData
     * @param  array<string, mixed>|null  $newData
     * @param  array<string, mixed>|null  $actorSnapshot
     * @param  array<string, mixed>|null  $journalMetadata
     */
    public function __construct(
        public readonly string $moduleKey,
        public readonly string $actionKey,
        public readonly string $description,
        public readonly string $type = 'info',
        public readonly ?string $subjectType = null,
        public readonly int|string|null $subjectId = null,
        public readonly ?array $oldData = null,
        public readonly ?array $newData = null,
        public readonly ?array $actorSnapshot = null,
        public readonly ?string $correlationId = null,
        public readonly string $sourceTable = 'activities',
        public readonly ?string $elabelModule = null,
        public readonly ?string $referenceType = null,
        public readonly ?int $referenceId = null,
        public readonly bool $isMandatoryAudit = false,
        public readonly ?string $journalEventType = null,
        public readonly ?array $journalMetadata = null,
        public readonly ?int $opdId = null,
        public readonly ?int $subOpdId = null,
        public readonly bool $skipWhenBatchSuppressed = false,
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
        public readonly ?string $idempotencyKey = null,
    ) {
        $normalizedModule = strtolower(trim($this->moduleKey));
        if (!in_array($normalizedModule, self::ALLOWED_MODULES, true)) {
            throw new InvalidArgumentException("module_key tidak valid atau belum eksplisit: '{$this->moduleKey}'.");
        }

        if (trim($this->actionKey) === '') {
            throw new InvalidArgumentException('action_key wajib diisi secara eksplisit.');
        }

        if (trim($this->description) === '') {
            throw new InvalidArgumentException('description aktivitas tidak boleh kosong.');
        }

        if (!in_array($this->sourceTable, self::ALLOWED_SOURCES, true)) {
            throw new InvalidArgumentException("source_table penulisan tidak valid: '{$this->sourceTable}'.");
        }
    }
}
