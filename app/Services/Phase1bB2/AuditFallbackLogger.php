<?php

namespace App\Services\Phase1bB2;

use App\Services\ActivityLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Prototipe Tahap 1B Paket B2.2 — Pencatat darurat lokal `audit_fallback`.
 *
 * Hanya mencatat metadata minimal tersanitasi (tanpa kredensial/payload mentah).
 * Tidak menggantikan bukti audit wajib di dalam transaksi bisnis.
 */
class AuditFallbackLogger
{
    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array{written: bool, channel: string, sanitized_record: array<string, mixed>, error: ?string}
     */
    public function recordFailure(string $eventType, array $context = [], ?string $channelOverride = null): array
    {
        $channel = $channelOverride ?? (string) config('activity_b2.fallback_channel', 'audit_fallback');

        // Ambil hanya atribut minimal agar tidak menyalin payload mentah/kredensial ke disk.
        $minimal = [
            'event_type' => $this->activityLogService->sanitizeInlineText(trim($eventType)),
            'correlation_id' => isset($context['correlation_id']) ? (string) $context['correlation_id'] : null,
            'actor_id' => isset($context['actor_id']) && $context['actor_id'] !== null ? (int) $context['actor_id'] : null,
            'actor_type' => (string) ($context['actor_type'] ?? 'unknown'),
            'error_code' => isset($context['error_code']) ? (string) $context['error_code'] : null,
            'summary' => isset($context['summary'])
                ? $this->activityLogService->sanitizeInlineText(mb_substr((string) $context['summary'], 0, 250))
                : null,
            'recorded_at' => Carbon::now('UTC')->toIso8601String(),
        ];

        try {
            Log::channel($channel)->warning('audit_fallback_event', $minimal);

            return [
                'written' => true,
                'channel' => $channel,
                'sanitized_record' => $minimal,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'written' => false,
                'channel' => $channel,
                'sanitized_record' => $minimal,
                'error' => $this->activityLogService->sanitizeInlineText($e->getMessage()),
            ];
        }
    }
}
