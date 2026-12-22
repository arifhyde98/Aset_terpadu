<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Pencatat peristiwa audit terstruktur untuk Modul Manajemen Arsip Bidang.
 *
 * Seluruh payload disanitasi agar tidak pernah menyimpan kredensial atau isi berkas mentah.
 */
class ArchiveEventLogger
{
    /**
     * Daftar kunci sensitif yang wajib dibersihkan sebelum masuk ke tabel archive_events.
     *
     * @var array<int, string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'plain_password',
        'password_confirmation',
        'remember_token',
        'token',
        'secret',
        'api_key',
        'file_contents',
        'raw_content',
        'content_base64',
    ];

    /**
     * Catat peristiwa audit arsip.
     *
     * @param  array<string, mixed>|null  $oldData
     * @param  array<string, mixed>|null  $newData
     */
    public function log(
        string $action,
        string $subjectType,
        ?int $subjectId = null,
        ?int $unitId = null,
        ?array $oldData = null,
        ?array $newData = null,
        ?User $actor = null
    ): ArchiveEvent {
        $resolvedActor = $actor ?? Auth::user();
        $request = request();
        $requestId = $request?->headers->get('X-Request-Id')
            ?: ($request?->attributes->get('archive_request_id') ?: (string) Str::uuid());

        if ($request && ! $request->attributes->has('archive_request_id')) {
            $request->attributes->set('archive_request_id', $requestId);
        }

        return ArchiveEvent::create([
            'unit_id' => $unitId,
            'actor_id' => $resolvedActor?->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'request_id' => $requestId,
            'old_data' => $this->sanitizePayload($oldData),
            'new_data' => $this->sanitizePayload($newData),
            'occurred_at' => now()->utc(),
        ]);
    }

    /**
     * Bersihkan kunci sensitif secara rekursif dari payload audit.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private function sanitizePayload(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $clean = [];
        foreach ($payload as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if (in_array($normalizedKey, self::SENSITIVE_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizePayload($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
