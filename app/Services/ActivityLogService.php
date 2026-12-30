<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Layanan terpusat untuk pembacaan, klasifikasi, pencarian, pagination,
 * pengambilan detail, dan sanitasi Riwayat Aktivitas Terpadu (Tahap 1A — Revisi R2).
 *
 * Read-only: tidak pernah menulis, mengubah, atau menghapus data historis.
 */
class ActivityLogService
{
    public const SOURCE_ACTIVITIES = 'activities';
    public const SOURCE_AUDIT_LOGS = 'audit_logs';
    public const SOURCE_ELABEL = 'elabel_activity_logs';

    /** @var array<int, string> */
    public const ALLOWED_SOURCES = [
        self::SOURCE_ACTIVITIES,
        self::SOURCE_AUDIT_LOGS,
        self::SOURCE_ELABEL,
    ];

    /** @var array<string, string> */
    public const SOURCE_LABELS = [
        self::SOURCE_ACTIVITIES => 'Tabel Aktivitas Sistem (activities)',
        self::SOURCE_AUDIT_LOGS => 'Tabel Audit SIPAT Lama (audit_logs)',
        self::SOURCE_ELABEL => 'Tabel Log eLABEL (elabel_activity_logs)',
    ];

    /** @var array<string, string> */
    public const MODULES = [
        'all' => 'Semua Modul',
        'erandis' => 'E-RANDIS',
        'sipat' => 'SIPAT',
        'elabel' => 'eLABEL',
        'pemanfaatan' => 'Pemanfaatan BMD',
        'other' => 'Lainnya',
    ];

    public const PER_PAGE = 20;

    /** Batas kandidat per sumber untuk jalur Two-Phase Top-K sebelum fallback ke UNION ALL. */
    private const TOP_K_MAX_DEPTH = 5000;

    /** Ukuran chunk keyset-streaming Set B saat pencarian (memori konstan per chunk). */
    private const SEARCH_STREAM_CHUNK_SIZE = 500;

    /**
     * Batas fail-closed verifikasi Set B agar permintaan ekstrem tidak membebani memori/CPU.
     * Bila terlampaui, pencarian dihentikan bersih tanpa hasil parsial (R2.2).
     */
    private const MAX_VERIFIABLE_SET_B = 50000;

    private const MAX_SANITIZE_DEPTH = 20;

    private const REDACTED_VALUE = '[DISAMARKAN]';

    /** @var array<int, string> */
    private const SENSITIVE_SUBSTRINGS = [
        'password',
        'passwd',
        'secret',
        'token',
        'api_key',
        'private_key',
        'authorization',
        'credential',
        'passphrase',
        'session_id',
        'phpsessid',
        'set_cookie',
    ];

    /** @var array<int, string> */
    private const SENSITIVE_SEGMENTS = [
        'pwd',
        'pin',
        'otp',
        'cookie',
        'jwt',
        'bearer',
    ];

    /**
     * Expand each canonical name once for JSON keys, inline text and SQL preselection.
     * Lowercasing turns camelCase into the spelling without separators.
     *
     * @return list<string>
     */
    private static function sensitiveSpellings(): array
    {
        static $spellings = null;

        return $spellings ??= array_values(array_unique(array_merge(
            self::SENSITIVE_SUBSTRINGS,
            str_replace('_', '-', self::SENSITIVE_SUBSTRINGS),
            str_replace('_', '', self::SENSITIVE_SUBSTRINGS),
        )));
    }

    /** @var array<string, mixed>|null */
    private ?array $schemaCache = null;

    /**
     * Mengatur ulang cache introspeksi skema pada instance ini.
     */
    public function resetSchemaCache(): void
    {
        $this->schemaCache = null;
    }

    /**
     * Mengambil daftar aktivitas terpaginasi dari database beserta hitungan kategori.
     *
     * @param  array<string, mixed>  $queryParams
     * @return array{
     *     activities: LengthAwarePaginator,
     *     counts: array<string, int>,
     *     modules: array<string, string>,
     *     unavailable_sources: array<int, string>,
     *     search_warning: ?string
     * }
     */
    public function getPaginatedActivities(
        string $selectedModule = 'all',
        string $search = '',
        int $page = 1,
        string $path = '',
        array $queryParams = [],
        int $perPage = self::PER_PAGE
    ): array {
        $selectedModule = array_key_exists($selectedModule, self::MODULES) ? $selectedModule : 'all';
        $search = trim($search);
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $schema = $this->getSchemaInfo();
        $unavailableSources = $this->unavailableSources($schema);

        $emptyCounts = [
            'all' => 0,
            'erandis' => 0,
            'sipat' => 0,
            'elabel' => 0,
            'pemanfaatan' => 0,
            'other' => 0,
        ];

        $hasAnySource = false;
        foreach (self::ALLOWED_SOURCES as $source) {
            if ($schema['tables'][$source]['exists'] ?? false) {
                $hasAnySource = true;
                break;
            }
        }

        if (!$hasAnySource) {
            return [
                'activities' => new LengthAwarePaginator([], 0, $perPage, $page, [
                    'path' => $path,
                    'query' => $queryParams,
                ]),
                'counts' => $emptyCounts,
                'modules' => self::MODULES,
                'unavailable_sources' => $unavailableSources,
                'search_warning' => null,
            ];
        }

        // Jalur cepat tanpa pencarian (R1.4): hitung kategori ringan + Two-Phase Top-K per sumber.
        if ($search === '') {
            $counts = $this->countCategoriesWithoutSearch($schema, $emptyCounts);
            $total = $counts[$selectedModule] ?? 0;

            if ($total === 0) {
                return [
                    'activities' => new LengthAwarePaginator([], 0, $perPage, $page, [
                        'path' => $path,
                        'query' => $queryParams,
                    ]),
                    'counts' => $counts,
                    'modules' => self::MODULES,
                    'unavailable_sources' => $unavailableSources,
                    'search_warning' => null,
                ];
            }

            $limitPerSource = $page * $perPage;
            if ($limitPerSource <= self::TOP_K_MAX_DEPTH) {
                $items = $this->fetchPageViaTopK($selectedModule, $page, $perPage, $schema);
            } else {
                $items = $this->fetchPageViaUnionAll($selectedModule, $page, $perPage, $schema);
            }

            return [
                'activities' => new LengthAwarePaginator($items, $total, $perPage, $page, [
                    'path' => $path,
                    'query' => $queryParams,
                ]),
                'counts' => $counts,
                'modules' => self::MODULES,
                'unavailable_sources' => $unavailableSources,
                'search_warning' => null,
            ];
        }

        // Jalur pencarian konsisten (R2.2): pemisahan Set A (aman murni SQL) vs Set B (keyset streaming PHP).
        return $this->searchWithConsistentSanitization(
            $selectedModule,
            $search,
            $page,
            $perPage,
            $path,
            $queryParams,
            $schema,
            $emptyCounts,
            $unavailableSources
        );
    }

    /**
     * Mengambil detail satu record aktivitas dari sumber yang diizinkan dan menyamarkan data sensitif.
     *
     * @return array<string, mixed>|null
     */
    public function findDetail(string $source, int $id): ?array
    {
        if (!in_array($source, self::ALLOWED_SOURCES, true) || $id <= 0) {
            return null;
        }

        $schema = $this->getSchemaInfo();
        if (!($schema['tables'][$source]['exists'] ?? false)) {
            return null;
        }

        $hasUsers = $schema['tables']['users']['exists'] ?? false;
        $userCols = $schema['tables']['users']['columns'] ?? [];
        $hasUserName = $hasUsers && in_array('name', $userCols, true);
        $hasUserEmail = $hasUsers && in_array('email', $userCols, true);
        $srcCols = $schema['tables'][$source]['columns'] ?? [];

        $record = match ($source) {
            self::SOURCE_ACTIVITIES => $this->fetchActivityRecord($id, $srcCols, $hasUsers, $hasUserName, $hasUserEmail),
            self::SOURCE_AUDIT_LOGS => $this->fetchAuditLogRecord($id, $srcCols, $hasUsers, $hasUserName, $hasUserEmail),
            self::SOURCE_ELABEL => $this->fetchElabelLogRecord($id, $srcCols, $hasUsers, $hasUserName, $hasUserEmail),
        };

        if ($record === null) {
            return null;
        }

        $moduleKey = match ($source) {
            self::SOURCE_AUDIT_LOGS => 'sipat',
            self::SOURCE_ELABEL => 'elabel',
            self::SOURCE_ACTIVITIES => $this->resolveActivityModuleKey(
                isset($record->module_key) ? (string) $record->module_key : null,
                property_exists($record, 'module_id') && $record->module_id !== null ? (int) $record->module_id : null
            ),
        };

        $rawDescription = match ($source) {
            self::SOURCE_AUDIT_LOGS => $this->formatAuditLogDescription($record),
            default => (string) ($record->description ?? ''),
        };

        $rawType = match ($source) {
            self::SOURCE_ACTIVITIES => (string) ($record->type ?? 'info'),
            default => (string) ($record->action ?? 'info'),
        };

        $createdAt = !empty($record->created_at) ? Carbon::parse((string) $record->created_at) : null;
        $beforeDecoded = $this->decodePayload($record->old_data ?? null);
        $afterDecoded = $this->decodePayload($record->new_data ?? null);

        $hasBefore = $beforeDecoded['status'] !== 'empty';
        $hasAfter = $afterDecoded['status'] !== 'empty';
        $explicitAction = $this->resolveExplicitAction($rawType);
        $payloadLabel = $this->resolvePayloadLabel($hasBefore, $hasAfter);

        $actor = $this->resolveActor(
            property_exists($record, 'user_id') && $record->user_id !== null ? (int) $record->user_id : null,
            $record->user_name ?? null,
            $record->user_email ?? null
        );

        return [
            'source' => $source,
            'source_label' => self::SOURCE_LABELS[$source] ?? $source,
            'id' => (int) $record->id,
            'module_key' => $moduleKey,
            'module_label' => $this->moduleLabel($moduleKey),
            'raw_module_key' => $source === self::SOURCE_ACTIVITIES && property_exists($record, 'module_key')
                ? ($record->module_key !== null ? (string) $record->module_key : null)
                : null,
            'type' => $this->normalizeType($rawType),
            'action_key' => $explicitAction['key'],
            'action_label' => $explicitAction['label'],
            'action_badge' => $explicitAction['badge'],
            'payload_label' => $payloadLabel,
            'description' => $this->sanitizeInlineText($rawDescription),
            'actor' => $actor,
            'created_at' => $createdAt?->toIso8601String(),
            'created_at_formatted' => $createdAt ? $createdAt->translatedFormat('d F Y H:i:s') : null,
            'created_at_human' => $createdAt?->diffForHumans(),
            'before_status' => $beforeDecoded['status'],
            'before_data' => $beforeDecoded['data'],
            'after_status' => $afterDecoded['status'],
            'after_data' => $afterDecoded['data'],
        ];
    }

    /**
     * Label human-readable untuk module_key.
     */
    public function moduleLabel(string $moduleKey): string
    {
        return self::MODULES[$moduleKey] ?? 'Lainnya';
    }

    /**
     * Klasifikasi modul untuk record dari tabel activities.
     * Konsisten 100% dengan ekspresi SQL buildActivitiesModuleKeySql().
     */
    public function resolveActivityModuleKey(?string $moduleKey, ?int $moduleId): string
    {
        $normalizedKey = strtolower(trim((string) ($moduleKey ?? '')));

        if ($normalizedKey === 'pemanfaatan') {
            return 'pemanfaatan';
        }

        if ($normalizedKey === 'sipat') {
            return 'sipat';
        }

        if ($normalizedKey === 'elabel') {
            return 'elabel';
        }

        if ($normalizedKey === 'erandis') {
            if ($moduleId === null || $moduleId === 1) {
                return 'erandis';
            }

            return 'other';
        }

        if ($normalizedKey === '') {
            return match ($moduleId) {
                1 => 'erandis',
                2 => 'sipat',
                3 => 'elabel',
                default => 'other',
            };
        }

        return 'other';
    }

    /**
     * Memetakan aksi eksplisit dari sumber log (terpisah dari severity/warna dan keberadaan payload) (R1.2).
     *
     * @return array{key: ?string, label: ?string, badge: string}
     */
    public function resolveExplicitAction(string $rawTypeOrAction): array
    {
        return match (strtolower(trim($rawTypeOrAction))) {
            'create', 'insert' => ['key' => 'create', 'label' => 'Penambahan Data', 'badge' => 'success'],
            'update', 'edit' => ['key' => 'update', 'label' => 'Pembaruan Data', 'badge' => 'warning'],
            'delete', 'destroy' => ['key' => 'delete', 'label' => 'Penghapusan Data', 'badge' => 'danger'],
            'approve' => ['key' => 'approve', 'label' => 'Persetujuan', 'badge' => 'success'],
            'reject' => ['key' => 'reject', 'label' => 'Penolakan', 'badge' => 'danger'],
            'restore' => ['key' => 'restore', 'label' => 'Pemulihan Data', 'badge' => 'success'],
            'import' => ['key' => 'import', 'label' => 'Impor Data', 'badge' => 'success'],
            'merge' => ['key' => 'merge', 'label' => 'Penggabungan Data', 'badge' => 'warning'],
            'split' => ['key' => 'split', 'label' => 'Pemisahan Data', 'badge' => 'warning'],
            'migrate' => ['key' => 'migrate', 'label' => 'Migrasi Data', 'badge' => 'info'],
            default => ['key' => null, 'label' => null, 'badge' => 'secondary'],
        };
    }

    /**
     * Label netral untuk ketersediaan payload sebelum/sesudah tanpa menebak jenis aksi (R1.2).
     */
    public function resolvePayloadLabel(bool $hasBefore, bool $hasAfter): string
    {
        if ($hasBefore && $hasAfter) {
            return 'Perbandingan';
        }

        if ($hasAfter) {
            return 'Data sesudah';
        }

        if ($hasBefore) {
            return 'Data sebelum';
        }

        return 'Pesan Log';
    }

    /**
     * Menyamarkan data sensitif secara rekursif tanpa mengubah tipe nilai non-sensitif
     * (null, false, true, 0, string kosong, array, nested object).
     */
    public function sanitizePayload(mixed $value, int $depth = 0): mixed
    {
        if ($depth >= self::MAX_SANITIZE_DEPTH) {
            return '[TERPOTONG: KEDALAMAN MAKSIMUM]';
        }

        if (is_array($value)) {
            $sanitized = [];
            foreach ($value as $k => $v) {
                if (is_string($k) && $this->isSensitiveKey($k)) {
                    $sanitized[$k] = self::REDACTED_VALUE;
                } else {
                    $sanitized[$k] = $this->sanitizePayload($v, $depth + 1);
                }
            }

            return $sanitized;
        }

        if (is_object($value)) {
            return $this->sanitizePayload((array) $value, $depth + 1);
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if (
                strlen($trimmed) >= 2
                && (($trimmed[0] === '{' && str_ends_with($trimmed, '}')) || ($trimmed[0] === '[' && str_ends_with($trimmed, ']')))
            ) {
                $nested = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($nested)) {
                    $sanitizedNested = $this->sanitizePayload($nested, $depth + 1);
                    return json_encode($sanitizedNested, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            return $this->sanitizeInlineText($value);
        }

        return $value;
    }

    /**
     * Decode payload JSON dengan status eksplisit agar JSON rusak tidak bocor mentah.
     *
     * @return array{status: string, data: mixed}
     */
    public function decodePayload(mixed $raw): array
    {
        if ($raw === null) {
            return ['status' => 'empty', 'data' => null];
        }

        if (is_array($raw)) {
            return ['status' => 'valid', 'data' => $this->sanitizePayload($raw)];
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return ['status' => 'empty', 'data' => null];
        }

        $decoded = json_decode($str, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['status' => 'invalid_json', 'data' => null];
        }

        if ($decoded === null && strtolower($str) === 'null') {
            return ['status' => 'valid', 'data' => null];
        }

        return ['status' => 'valid', 'data' => $this->sanitizePayload($decoded)];
    }

    /**
     * Menyamarkan kredensial sensitif pada teks bebas (R1.1 + perbaikan R2.1).
     *
     * Pola hanya mencocokkan kunci sensitif secara langsung (bukan pasangan kunci-nilai
     * non-sensitif di luarnya), sehingga awalan seperti "Verifikasi: token=CONTOHUJI",
     * "Payload: {\"nested\": {\"token\": \"...\"}}", kutip bersarang, maupun parameter URL
     * tidak pernah melewatkan nilai sensitif di belakangnya.
     */
    public function sanitizeInlineText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // Tahap 1: Samarkan skema Authorization Bearer / Basic (termasuk nilai berkutip).
        $text = preg_replace_callback(
            '/\b(Bearer|Basic)\s+(?:"([^"]+)"|\'([^\']+)\'|([A-Za-z0-9\-._~+\/=]{6,}))/i',
            static function (array $m): string {
                if (isset($m[2]) && $m[2] !== '') {
                    return $m[1] . ' "' . self::REDACTED_VALUE . '"';
                }
                if (isset($m[3]) && $m[3] !== '') {
                    return $m[1] . " '" . self::REDACTED_VALUE . "'";
                }
                return $m[1] . ' ' . self::REDACTED_VALUE;
            },
            $text
        ) ?? $text;

        // Tahap 2: Cocokkan HANYA kunci sensitif yang diikuti pemisah (=>, :=, =, :) agar awalan
        // nonsensitif seperti "Verifikasi:" atau "Payload:" tidak mengonsumsi teks di depannya.
        $subParts = implode('|', self::sensitiveSpellings());
        $segParts = implode('|', self::SENSITIVE_SEGMENTS);
        $keyExpr = "(?:[A-Za-z0-9_\\-]{0,32}(?:{$subParts})[A-Za-z0-9_\\-]{0,32}|(?:[A-Za-z0-9_\\-]{0,32}[_\\-])?(?:{$segParts})(?:[_\\-][A-Za-z0-9_\\-]{0,32})?)";

        $pattern = '/(?<![A-Za-z0-9_\-])(["\']?)(' . $keyExpr . ')\1(\s*(?:=>|:=|=|:)\s*)(?:"((?:\\\\.|[^"\\\\])*)"|\'((?:\\\\.|[^\'\\\\])*)\'|([^\s,;\]\)\}"\'&]+))/i';

        return preg_replace_callback(
            $pattern,
            static function (array $m): string {
                $keyQuote = $m[1];
                $key = $m[2];
                $sep = $m[3];
                $afterSep = substr($m[0], strlen($keyQuote . $key . $keyQuote . $sep));

                if (str_starts_with($afterSep, '"')) {
                    return $keyQuote . $key . $keyQuote . $sep . '"' . self::REDACTED_VALUE . '"';
                }
                if (str_starts_with($afterSep, "'")) {
                    return $keyQuote . $key . $keyQuote . $sep . "'" . self::REDACTED_VALUE . "'";
                }

                return $keyQuote . $key . $keyQuote . $sep . self::REDACTED_VALUE;
            },
            $text
        ) ?? $text;
    }

    /**
     * Mengecek apakah nama atribut termasuk kategori sensitif (tanpa membedakan kapitalisasi dan variasi pemisah).
     */
    public function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(trim($key));
        if ($normalized === '') {
            return false;
        }

        foreach (self::sensitiveSpellings() as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        $segments = preg_split('/[^a-z0-9]+/i', $normalized) ?: [];
        foreach ($segments as $segment) {
            if (in_array($segment, self::SENSITIVE_SEGMENTS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Escape karakter wildcard LIKE SQL dengan karakter escape '!'.
     */
    public function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Membentuk deskripsi kontekstual audit_logs (setara dengan ekspresi SQL).
     */
    public function formatAuditLogDescription(object $log): string
    {
        $action = strtolower((string) ($log->action ?? ''));
        $entity = strtolower((string) ($log->entity ?? ''));
        $entityId = $log->entity_id !== null ? (string) $log->entity_id : '';

        $rawData = in_array($action, ['delete', 'destroy'], true)
            ? ($log->old_data ?? null)
            : ($log->new_data ?? null);

        $data = [];
        if (is_string($rawData) && trim($rawData) !== '') {
            $decoded = json_decode($rawData, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $data = $decoded;
            }
        } elseif (is_array($rawData)) {
            $data = $rawData;
        }

        $context = '';
        if ($entity === 'aset_tanah' && array_key_exists('nama_aset', $data) && $data['nama_aset'] !== null && is_scalar($data['nama_aset'])) {
            $context = ': ' . $this->scalarToContextString($data['nama_aset']);
        } elseif ($entity === 'proses_aset' && array_key_exists('id_aset', $data) && $data['id_aset'] !== null && is_scalar($data['id_aset'])) {
            $context = ' untuk Aset ID ' . $this->scalarToContextString($data['id_aset']);
        } elseif ($entity === 'dokumen_aset' && array_key_exists('jenis_dokumen', $data) && $data['jenis_dokumen'] !== null && is_scalar($data['jenis_dokumen'])) {
            $context = ' berupa ' . $this->scalarToContextString($data['jenis_dokumen']);
        } elseif ($entity === 'opd' && array_key_exists('nama', $data) && $data['nama'] !== null && is_scalar($data['nama'])) {
            $context = ': ' . $this->scalarToContextString($data['nama']);
        }

        $actionText = match ($action) {
            'create', 'insert' => 'Menambahkan data',
            'update', 'edit' => 'Memperbarui data',
            'delete', 'destroy' => 'Menghapus data',
            default => 'Memodifikasi',
        };

        $entityText = match ($entity) {
            'aset_tanah' => 'aset tanah',
            'proses_aset' => 'riwayat proses BPN',
            'dokumen_aset' => 'dokumen lampiran aset',
            'pengamanan_fisik' => 'laporan pengamanan lapangan',
            'status_proses' => 'master data status BPN',
            'opd' => 'master data OPD',
            'users' => 'akun pengguna',
            default => str_replace('_', ' ', $entity),
        };

        return "{$actionText} {$entityText}{$context} [Data Lama ID: {$entityId}]";
    }

    /**
     * Normalisasi tipe/status aksi menjadi warna titik standar (success/danger/warning/info).
     */
    public function normalizeType(string $typeOrAction): string
    {
        return match (strtolower(trim($typeOrAction))) {
            'create', 'insert', 'approve', 'restore', 'import', 'success' => 'success',
            'delete', 'destroy', 'reject', 'danger' => 'danger',
            'update', 'edit', 'merge', 'split', 'warning' => 'warning',
            default => 'info',
        };
    }

    /**
     * Pencarian konsisten tanpa batas 5.000 kandidat (R2.2).
     *
     * Membagi kecocokan per tabel menjadi 2 himpunan saling lepas:
     * - Set A (aman murni SQL): cocok nama/email pengguna ATAU cocok deskripsi tanpa indikator sensitif.
     * - Set B (berpotensi tersamarkan): hanya cocok deskripsi + memuat indikator sensitif & pemisah;
     *   dipindai secara streaming keyset (memori O(500) konstan). Bila melebihi batas fail-closed,
     *   pencarian dihentikan bersih tanpa hasil parsial.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, int>  $counts
     * @param  array<int, string>  $unavailableSources
     * @param  array<string, mixed>  $queryParams
     * @return array{activities: LengthAwarePaginator, counts: array<string, int>, modules: array<string, string>, unavailable_sources: array<int, string>, search_warning: ?string}
     */
    private function searchWithConsistentSanitization(
        string $selectedModule,
        string $search,
        int $page,
        int $perPage,
        string $path,
        array $queryParams,
        array $schema,
        array $counts,
        array $unavailableSources
    ): array {
        $lowerSearch = mb_strtolower($search, 'UTF-8');
        $pattern = '%' . $this->escapeLike($lowerSearch) . '%';
        $limitPerSource = $page * $perPage;
        $hasUsers = $schema['tables']['users']['exists'] ?? false;
        $userCols = $schema['tables']['users']['columns'] ?? [];

        $relevantSources = $this->sourcesForModule($selectedModule);
        $topKCandidates = [];
        $scannedSetB = 0;

        foreach (self::ALLOWED_SOURCES as $source) {
            if (!($schema['tables'][$source]['exists'] ?? false)) {
                continue;
            }

            $srcCols = $schema['tables'][$source]['columns'];
            $hasUserId = in_array('user_id', $srcCols, true);
            $hasUserName = $hasUsers && $hasUserId && in_array('name', $userCols, true);
            $hasUserEmail = $hasUsers && $hasUserId && in_array('email', $userCols, true);
            $hasCreatedAt = in_array('created_at', $srcCols, true);

            $descExpr = $this->sourceDescriptionSql($source, $srcCols);
            // Ekstraksi JSON dan kolom audit lama dapat memiliki kolasi berbeda saat LIKE.
            if ($source === self::SOURCE_AUDIT_LOGS) {
                $descExpr = $this->normalizeStringSql($descExpr);
            }
            $userMatchSql = $this->buildUserMatchSql($hasUserName, $hasUserEmail);
            $sensitiveSql = $this->buildSensitiveIndicatorSql($descExpr);
            $needsForList = in_array($source, $relevantSources, true);

            // --- SET A: Aman murni di SQL (0 baris dimuat ke PHP) ---
            $setACond = function (Builder $q) use ($descExpr, $userMatchSql, $sensitiveSql, $pattern, $hasUserName, $hasUserEmail): void {
                $userBindings = $this->userMatchBindings($pattern, $hasUserName, $hasUserEmail);
                $q->where(function (Builder $inner) use ($descExpr, $userMatchSql, $sensitiveSql, $pattern, $userBindings): void {
                    if ($userMatchSql !== null) {
                        $inner->whereRaw("({$userMatchSql})", $userBindings)
                            ->orWhere(function (Builder $d) use ($descExpr, $sensitiveSql, $pattern): void {
                                $d->whereRaw("LOWER({$descExpr}) LIKE ? ESCAPE '!'", [$pattern])
                                    ->whereRaw("NOT ({$sensitiveSql})");
                            });
                    } else {
                        $inner->whereRaw("LOWER({$descExpr}) LIKE ? ESCAPE '!'", [$pattern])
                            ->whereRaw("NOT ({$sensitiveSql})");
                    }
                });
            };

            $setACountQuery = $this->baseSourceSearchQuery($source, $hasUsers, $hasUserId);
            $setACond($setACountQuery);
            $this->accumulateSourceCounts($source, $setACountQuery, $srcCols, $counts);

            if ($needsForList) {
                $setAListQuery = $this->baseSourceSearchQuery($source, $hasUsers, $hasUserId)
                    ->select($hasCreatedAt ? ["{$source}.id AS id", "{$source}.created_at AS created_at"] : ["{$source}.id AS id"]);
                $setACond($setAListQuery);

                if ($source === self::SOURCE_ACTIVITIES && $selectedModule !== 'all') {
                    $moduleKeySql = $this->buildActivitiesModuleKeySql(
                        in_array('module_key', $srcCols, true),
                        in_array('module_id', $srcCols, true)
                    );
                    $setAListQuery->whereRaw("({$moduleKeySql}) = ?", [$selectedModule]);
                }

                if ($hasCreatedAt) {
                    $setAListQuery->orderByDesc("{$source}.created_at")->orderByDesc("{$source}.id");
                } else {
                    $setAListQuery->orderByDesc("{$source}.id");
                }

                foreach ($setAListQuery->limit($limitPerSource)->get() as $row) {
                    $this->pushTopKCandidate($topKCandidates, [
                        'source' => $source,
                        'id' => (int) $row->id,
                        'created_at' => $hasCreatedAt && $row->created_at !== null ? (string) $row->created_at : null,
                    ], $limitPerSource);
                }
            }

            // --- SET B: Berpotensi tersamarkan (disjoint dari Set A, keyset-streaming O(500)) ---
            $lastId = 0;
            $hasModuleKey = $source === self::SOURCE_ACTIVITIES && in_array('module_key', $srcCols, true);
            $hasModuleId = $source === self::SOURCE_ACTIVITIES && in_array('module_id', $srcCols, true);

            while (true) {
                $chunkQuery = $this->baseSourceSearchQuery($source, $hasUsers, $hasUserId)
                    ->where("{$source}.id", '>', $lastId)
                    ->whereRaw("LOWER({$descExpr}) LIKE ? ESCAPE '!'", [$pattern])
                    ->whereRaw("({$sensitiveSql})");

                if ($userMatchSql !== null) {
                    $chunkQuery->whereRaw("NOT ({$userMatchSql})", $this->userMatchBindings($pattern, $hasUserName, $hasUserEmail));
                }

                $selects = ["{$source}.id AS id"];
                if ($hasCreatedAt) {
                    $selects[] = "{$source}.created_at AS created_at";
                }
                if ($source === self::SOURCE_AUDIT_LOGS) {
                    foreach (['action', 'entity', 'entity_id', 'old_data', 'new_data'] as $col) {
                        if (in_array($col, $srcCols, true)) {
                            $selects[] = "audit_logs.{$col} AS {$col}";
                        }
                    }
                } else {
                    $hasDesc = in_array('description', $srcCols, true);
                    $selects[] = ($hasDesc ? "COALESCE({$source}.description, '')" : "''") . ' AS description';
                    if ($hasModuleKey) {
                        $selects[] = 'activities.module_key AS module_key';
                    }
                    if ($hasModuleId) {
                        $selects[] = 'activities.module_id AS module_id';
                    }
                }

                $chunk = $chunkQuery
                    ->selectRaw(implode(', ', $selects))
                    ->orderBy("{$source}.id")
                    ->limit(self::SEARCH_STREAM_CHUNK_SIZE)
                    ->get();

                if ($chunk->isEmpty()) {
                    break;
                }

                foreach ($chunk as $row) {
                    $lastId = (int) $row->id;
                    $scannedSetB++;

                    if ($scannedSetB > self::MAX_VERIFIABLE_SET_B) {
                        return [
                            'activities' => new LengthAwarePaginator([], 0, $perPage, $page, [
                                'path' => $path,
                                'query' => $queryParams,
                            ]),
                            'counts' => [
                                'all' => 0,
                                'erandis' => 0,
                                'sipat' => 0,
                                'elabel' => 0,
                                'pemanfaatan' => 0,
                                'other' => 0,
                            ],
                            'modules' => self::MODULES,
                            'unavailable_sources' => $unavailableSources,
                            'search_warning' => 'Kata kunci terlalu umum dan memuat lebih dari ' . number_format(self::MAX_VERIFIABLE_SET_B) . ' kandidat berpotensi sensitif sehingga tidak dapat diverifikasi secara menyeluruh. Silakan persempit pencarian.',
                        ];
                    }

                    $rawDesc = $source === self::SOURCE_AUDIT_LOGS
                        ? $this->formatAuditLogDescription($row)
                        : (string) ($row->description ?? '');

                    $sanitizedDesc = $this->sanitizeInlineText($rawDesc);
                    if (!str_contains(mb_strtolower($sanitizedDesc, 'UTF-8'), $lowerSearch)) {
                        continue;
                    }

                    $rowModuleKey = match ($source) {
                        self::SOURCE_AUDIT_LOGS => 'sipat',
                        self::SOURCE_ELABEL => 'elabel',
                        self::SOURCE_ACTIVITIES => $this->resolveActivityModuleKey(
                            $hasModuleKey && $row->module_key !== null ? (string) $row->module_key : null,
                            $hasModuleId && $row->module_id !== null ? (int) $row->module_id : null
                        ),
                    };

                    $counts[$rowModuleKey]++;

                    if ($needsForList && ($selectedModule === 'all' || $rowModuleKey === $selectedModule)) {
                        $this->pushTopKCandidate($topKCandidates, [
                            'source' => $source,
                            'id' => (int) $row->id,
                            'created_at' => $hasCreatedAt && $row->created_at !== null ? (string) $row->created_at : null,
                        ], $limitPerSource);
                    }
                }

                if ($chunk->count() < self::SEARCH_STREAM_CHUNK_SIZE) {
                    break;
                }
            }
        }

        $counts['all'] = $counts['erandis']
            + $counts['sipat']
            + $counts['elabel']
            + $counts['pemanfaatan']
            + $counts['other'];

        $total = $counts[$selectedModule] ?? 0;
        if ($total === 0 || empty($topKCandidates)) {
            return [
                'activities' => new LengthAwarePaginator([], $total, $perPage, $page, [
                    'path' => $path,
                    'query' => $queryParams,
                ]),
                'counts' => $counts,
                'modules' => self::MODULES,
                'unavailable_sources' => $unavailableSources,
                'search_warning' => null,
            ];
        }

        $this->sortCandidates($topKCandidates);
        $pageCandidates = array_slice($topKCandidates, ($page - 1) * $perPage, $perPage);
        $items = $this->hydratePageCandidates($pageCandidates, $schema);

        return [
            'activities' => new LengthAwarePaginator($items, $total, $perPage, $page, [
                'path' => $path,
                'query' => $queryParams,
            ]),
            'counts' => $counts,
            'modules' => self::MODULES,
            'unavailable_sources' => $unavailableSources,
            'search_warning' => null,
        ];
    }

    private function baseSourceSearchQuery(string $source, bool $hasUsers, bool $hasUserId): Builder
    {
        $query = DB::table($source);
        if ($hasUsers && $hasUserId) {
            $query->leftJoin('users', 'users.id', '=', "{$source}.user_id");
        }

        return $query;
    }

    /**
     * @param  array<int, string>  $srcCols
     */
    private function sourceDescriptionSql(string $source, array $srcCols): string
    {
        if ($source === self::SOURCE_AUDIT_LOGS) {
            return $this->buildAuditLogDescriptionSql(
                in_array('action', $srcCols, true),
                in_array('entity', $srcCols, true),
                in_array('entity_id', $srcCols, true),
                in_array('old_data', $srcCols, true),
                in_array('new_data', $srcCols, true)
            );
        }

        return in_array('description', $srcCols, true)
            ? "COALESCE({$source}.description, '')"
            : "''";
    }

    private function buildUserMatchSql(bool $hasUserName, bool $hasUserEmail): ?string
    {
        $parts = [];
        if ($hasUserName) {
            $parts[] = "LOWER(COALESCE(users.name, '')) LIKE ? ESCAPE '!'";
        }
        if ($hasUserEmail) {
            $parts[] = "LOWER(COALESCE(users.email, '')) LIKE ? ESCAPE '!'";
        }

        return empty($parts) ? null : implode(' OR ', $parts);
    }

    /**
     * @return array<int, string>
     */
    private function userMatchBindings(string $pattern, bool $hasUserName, bool $hasUserEmail): array
    {
        $bindings = [];
        if ($hasUserName) {
            $bindings[] = $pattern;
        }
        if ($hasUserEmail) {
            $bindings[] = $pattern;
        }

        return $bindings;
    }

    /**
     * Ekspresi SQL penanda baris yang BERPOTENSI mengandung kredensial berlabel pada deskripsi.
     * Harus superset dari seluruh pola yang dapat disamarkan oleh sanitizeInlineText().
     */
    private function buildSensitiveIndicatorSql(string $descExpr): string
    {
        $lowerDesc = "LOWER({$descExpr})";
        $indicatorChecks = array_map(
            static fn (string $term): string => "{$lowerDesc} LIKE '%{$term}%'",
            [...self::sensitiveSpellings(), ...self::SENSITIVE_SEGMENTS, 'basic']
        );

        return "(({$descExpr} LIKE '%=%' OR {$descExpr} LIKE '%:%' OR {$lowerDesc} LIKE '%bearer%' OR {$lowerDesc} LIKE '%basic%') AND (" . implode(' OR ', $indicatorChecks) . '))';
    }

    /**
     * @param  array<int, string>  $srcCols
     * @param  array<string, int>  $counts
     */
    private function accumulateSourceCounts(string $source, Builder $query, array $srcCols, array &$counts): void
    {
        if ($source === self::SOURCE_AUDIT_LOGS) {
            $counts['sipat'] += (int) $query->count();
            return;
        }

        if ($source === self::SOURCE_ELABEL) {
            $counts['elabel'] += (int) $query->count();
            return;
        }

        $hasModuleKey = in_array('module_key', $srcCols, true);
        $hasModuleId = in_array('module_id', $srcCols, true);

        if ($hasModuleKey && $hasModuleId) {
            $rows = $query->select('activities.module_key', 'activities.module_id')
                ->selectRaw('COUNT(*) AS aggregate_count')
                ->groupBy('activities.module_key', 'activities.module_id')
                ->get();
            foreach ($rows as $row) {
                $key = $this->resolveActivityModuleKey(
                    $row->module_key !== null ? (string) $row->module_key : null,
                    $row->module_id !== null ? (int) $row->module_id : null
                );
                $counts[$key] += (int) $row->aggregate_count;
            }
        } elseif ($hasModuleKey) {
            $rows = $query->select('activities.module_key')
                ->selectRaw('COUNT(*) AS aggregate_count')
                ->groupBy('activities.module_key')
                ->get();
            foreach ($rows as $row) {
                $key = $this->resolveActivityModuleKey($row->module_key !== null ? (string) $row->module_key : null, null);
                $counts[$key] += (int) $row->aggregate_count;
            }
        } elseif ($hasModuleId) {
            $rows = $query->select('activities.module_id')
                ->selectRaw('COUNT(*) AS aggregate_count')
                ->groupBy('activities.module_id')
                ->get();
            foreach ($rows as $row) {
                $key = $this->resolveActivityModuleKey(null, $row->module_id !== null ? (int) $row->module_id : null);
                $counts[$key] += (int) $row->aggregate_count;
            }
        } else {
            $counts['other'] += (int) $query->count();
        }
    }

    /**
     * @param  array<int, array{source: string, id: int, created_at: ?string}>  $buffer
     * @param  array{source: string, id: int, created_at: ?string}  $candidate
     */
    private function pushTopKCandidate(array &$buffer, array $candidate, int $maxSize): void
    {
        $buffer[] = $candidate;
        if (count($buffer) > $maxSize * 2) {
            $this->sortCandidates($buffer);
            $buffer = array_slice($buffer, 0, $maxSize);
        }
    }

    /**
     * @param  array<int, array{source: string, id: int, created_at: ?string}>  $candidates
     */
    private function sortCandidates(array &$candidates): void
    {
        usort($candidates, static function (array $a, array $b): int {
            $aNull = $a['created_at'] === null ? 1 : 0;
            $bNull = $b['created_at'] === null ? 1 : 0;
            if ($aNull !== $bNull) {
                return $aNull <=> $bNull;
            }
            if ($a['created_at'] !== $b['created_at']) {
                return strcmp((string) $b['created_at'], (string) $a['created_at']);
            }
            if ($a['source'] !== $b['source']) {
                return strcmp($a['source'], $b['source']);
            }
            return $b['id'] <=> $a['id'];
        });
    }

    /**
     * @param  array<int, array{source: string, id: int, created_at: ?string}>  $pageCandidates
     * @param  array<string, mixed>  $schema
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function hydratePageCandidates(array $pageCandidates, array $schema)
    {
        if (empty($pageCandidates)) {
            return collect();
        }

        $idsBySource = [];
        foreach ($pageCandidates as $cand) {
            $idsBySource[$cand['source']][] = $cand['id'];
        }

        $hydrated = [];
        foreach ($idsBySource as $source => $ids) {
            $rows = match ($source) {
                self::SOURCE_ACTIVITIES => $this->hydrateActivitiesByIds($ids, $schema),
                self::SOURCE_AUDIT_LOGS => $this->hydrateAuditLogsByIds($ids, $schema),
                self::SOURCE_ELABEL => $this->hydrateElabelLogsByIds($ids, $schema),
                default => [],
            };

            foreach ($rows as $item) {
                $hydrated[$source . ':' . $item->id] = $item;
            }
        }

        $ordered = [];
        foreach ($pageCandidates as $cand) {
            $key = $cand['source'] . ':' . $cand['id'];
            if (isset($hydrated[$key])) {
                $ordered[] = $hydrated[$key];
            }
        }

        return collect($ordered);
    }

    /**
     * Hitung kategori ringan tanpa pencarian (menghindari JOIN users, JSON_VALID, & LOWER/TRIM per baris).
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    private function countCategoriesWithoutSearch(array $schema, array $counts): array
    {
        if ($schema['tables'][self::SOURCE_ACTIVITIES]['exists'] ?? false) {
            $cols = $schema['tables'][self::SOURCE_ACTIVITIES]['columns'];
            $this->accumulateSourceCounts(self::SOURCE_ACTIVITIES, DB::table('activities'), $cols, $counts);
        }

        if ($schema['tables'][self::SOURCE_AUDIT_LOGS]['exists'] ?? false) {
            $counts['sipat'] += (int) DB::table('audit_logs')->count();
        }

        if ($schema['tables'][self::SOURCE_ELABEL]['exists'] ?? false) {
            $counts['elabel'] += (int) DB::table('elabel_activity_logs')->count();
        }

        $counts['all'] = $counts['erandis']
            + $counts['sipat']
            + $counts['elabel']
            + $counts['pemanfaatan']
            + $counts['other'];

        return $counts;
    }

    /**
     * Two-Phase Top-K Per-Source Candidate Merge (R1.4).
     *
     * Fase 1: ambil maksimal (page * perPage) pasangan (id, created_at) per sumber relevan.
     * Fase 2: hidrasi kolom tampilan hanya untuk tepat <= perPage baris terpilih via Primary Key.
     *
     * @param  array<string, mixed>  $schema
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function fetchPageViaTopK(string $selectedModule, int $page, int $perPage, array $schema)
    {
        $limitPerSource = $page * $perPage;
        $sources = $this->sourcesForModule($selectedModule);
        $candidates = [];

        foreach ($sources as $source) {
            if (!($schema['tables'][$source]['exists'] ?? false)) {
                continue;
            }

            $srcCols = $schema['tables'][$source]['columns'];
            $hasCreatedAt = in_array('created_at', $srcCols, true);

            $query = DB::table($source)->select($hasCreatedAt ? ['id', 'created_at'] : ['id']);

            if ($source === self::SOURCE_ACTIVITIES && $selectedModule !== 'all') {
                $moduleKeySql = $this->buildActivitiesModuleKeySql(
                    in_array('module_key', $srcCols, true),
                    in_array('module_id', $srcCols, true)
                );
                $query->whereRaw("({$moduleKeySql}) = ?", [$selectedModule]);
            }

            if ($hasCreatedAt) {
                $query->orderByDesc('created_at')->orderByDesc('id');
            } else {
                $query->orderByDesc('id');
            }

            $rows = $query->limit($limitPerSource)->get();
            foreach ($rows as $row) {
                $candidates[] = [
                    'source' => $source,
                    'id' => (int) $row->id,
                    'created_at' => $hasCreatedAt && $row->created_at !== null ? (string) $row->created_at : null,
                ];
            }
        }

        if (empty($candidates)) {
            return collect();
        }

        $this->sortCandidates($candidates);
        $pageCandidates = array_slice($candidates, ($page - 1) * $perPage, $perPage);

        return $this->hydratePageCandidates($pageCandidates, $schema);
    }

    /**
     * Fallback UNION ALL untuk halaman sangat dalam tanpa pencarian.
     *
     * @param  array<string, mixed>  $schema
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function fetchPageViaUnionAll(
        string $selectedModule,
        int $page,
        int $perPage,
        array $schema
    ) {
        $relevantSources = $this->sourcesForModule($selectedModule);
        $listUnion = $this->buildUnifiedQuery($relevantSources, $schema);

        if ($listUnion === null) {
            return collect();
        }

        $listQuery = DB::query()->fromSub($listUnion, 'unified');

        if ($selectedModule !== 'all') {
            $listQuery->where('unified.module_key', '=', $selectedModule);
        }

        $rows = $listQuery
            ->orderByRaw('CASE WHEN unified.created_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderByDesc('unified.created_at')
            ->orderBy('unified.source')
            ->orderByDesc('unified.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return $rows->map(fn (object $row) => $this->mapListItem($row))->values();
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<string, mixed>  $schema
     * @return array<int, object>
     */
    private function hydrateActivitiesByIds(array $ids, array $schema): array
    {
        $cols = $schema['tables'][self::SOURCE_ACTIVITIES]['columns'];
        $hasUsers = $schema['tables']['users']['exists'];
        $userCols = $schema['tables']['users']['columns'];
        $hasUserId = in_array('user_id', $cols, true);
        $hasUserName = $hasUsers && $hasUserId && in_array('name', $userCols, true);
        $hasUserEmail = $hasUsers && $hasUserId && in_array('email', $userCols, true);
        $hasModuleKey = in_array('module_key', $cols, true);
        $hasModuleId = in_array('module_id', $cols, true);
        $hasType = in_array('type', $cols, true);
        $hasDesc = in_array('description', $cols, true);
        $hasCreatedAt = in_array('created_at', $cols, true);
        $hasOld = in_array('old_data', $cols, true);
        $hasNew = in_array('new_data', $cols, true);

        $query = DB::table('activities')->whereIn('activities.id', $ids);
        if ($hasUsers && $hasUserId) {
            $query->leftJoin('users', 'users.id', '=', 'activities.user_id');
        }

        $selects = [
            'activities.id AS id',
            ($hasModuleKey ? 'activities.module_key' : 'NULL') . ' AS module_key',
            ($hasModuleId ? 'activities.module_id' : 'NULL') . ' AS module_id',
            ($hasType ? "COALESCE(activities.type, 'info')" : "'info'") . ' AS activity_type',
            ($hasDesc ? "COALESCE(activities.description, '')" : "''") . ' AS description',
            ($hasUserId ? 'activities.user_id' : 'NULL') . ' AS user_id',
            ($hasUserName ? 'users.name' : 'NULL') . ' AS user_name',
            ($hasUserEmail ? 'users.email' : 'NULL') . ' AS user_email',
            ($hasCreatedAt ? 'activities.created_at' : 'NULL') . ' AS created_at',
            $this->hasPayloadSql($hasOld ? 'activities.old_data' : null) . ' AS has_before',
            $this->hasPayloadSql($hasNew ? 'activities.new_data' : null) . ' AS has_after',
        ];

        $rows = $query->selectRaw(implode(', ', $selects))->get();
        $result = [];
        foreach ($rows as $row) {
            $row->source = self::SOURCE_ACTIVITIES;
            $row->module_key = $this->resolveActivityModuleKey(
                $row->module_key !== null ? (string) $row->module_key : null,
                $row->module_id !== null ? (int) $row->module_id : null
            );
            $result[] = $this->mapListItem($row);
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<string, mixed>  $schema
     * @return array<int, object>
     */
    private function hydrateAuditLogsByIds(array $ids, array $schema): array
    {
        $cols = $schema['tables'][self::SOURCE_AUDIT_LOGS]['columns'];
        $hasUsers = $schema['tables']['users']['exists'];
        $userCols = $schema['tables']['users']['columns'];
        $hasUserId = in_array('user_id', $cols, true);
        $hasUserName = $hasUsers && $hasUserId && in_array('name', $userCols, true);
        $hasUserEmail = $hasUsers && $hasUserId && in_array('email', $userCols, true);
        $hasAction = in_array('action', $cols, true);
        $hasEntity = in_array('entity', $cols, true);
        $hasEntityId = in_array('entity_id', $cols, true);
        $hasCreatedAt = in_array('created_at', $cols, true);
        $hasOld = in_array('old_data', $cols, true);
        $hasNew = in_array('new_data', $cols, true);

        $query = DB::table('audit_logs')->whereIn('audit_logs.id', $ids);
        if ($hasUsers && $hasUserId) {
            $query->leftJoin('users', 'users.id', '=', 'audit_logs.user_id');
        }

        $selects = [
            'audit_logs.id AS id',
            ($hasAction ? "COALESCE(audit_logs.action, 'info')" : "'info'") . ' AS action',
            ($hasEntity ? "COALESCE(audit_logs.entity, '')" : "''") . ' AS entity',
            ($hasEntityId ? 'audit_logs.entity_id' : 'NULL') . ' AS entity_id',
            ($hasOld ? 'audit_logs.old_data' : 'NULL') . ' AS old_data',
            ($hasNew ? 'audit_logs.new_data' : 'NULL') . ' AS new_data',
            ($hasUserId ? 'audit_logs.user_id' : 'NULL') . ' AS user_id',
            ($hasUserName ? 'users.name' : 'NULL') . ' AS user_name',
            ($hasUserEmail ? 'users.email' : 'NULL') . ' AS user_email',
            ($hasCreatedAt ? 'audit_logs.created_at' : 'NULL') . ' AS created_at',
            $this->hasPayloadSql($hasOld ? 'audit_logs.old_data' : null) . ' AS has_before',
            $this->hasPayloadSql($hasNew ? 'audit_logs.new_data' : null) . ' AS has_after',
        ];

        $rows = $query->selectRaw(implode(', ', $selects))->get();
        $result = [];
        foreach ($rows as $row) {
            $row->source = self::SOURCE_AUDIT_LOGS;
            $row->module_key = 'sipat';
            $row->activity_type = (string) $row->action;
            $row->description = $this->formatAuditLogDescription($row);
            $result[] = $this->mapListItem($row);
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<string, mixed>  $schema
     * @return array<int, object>
     */
    private function hydrateElabelLogsByIds(array $ids, array $schema): array
    {
        $cols = $schema['tables'][self::SOURCE_ELABEL]['columns'];
        $hasUsers = $schema['tables']['users']['exists'];
        $userCols = $schema['tables']['users']['columns'];
        $hasUserId = in_array('user_id', $cols, true);
        $hasUserName = $hasUsers && $hasUserId && in_array('name', $userCols, true);
        $hasUserEmail = $hasUsers && $hasUserId && in_array('email', $userCols, true);
        $hasAction = in_array('action', $cols, true);
        $hasDesc = in_array('description', $cols, true);
        $hasCreatedAt = in_array('created_at', $cols, true);
        $hasOld = in_array('old_data', $cols, true);
        $hasNew = in_array('new_data', $cols, true);

        $query = DB::table('elabel_activity_logs')->whereIn('elabel_activity_logs.id', $ids);
        if ($hasUsers && $hasUserId) {
            $query->leftJoin('users', 'users.id', '=', 'elabel_activity_logs.user_id');
        }

        $selects = [
            'elabel_activity_logs.id AS id',
            ($hasAction ? "COALESCE(elabel_activity_logs.action, 'info')" : "'info'") . ' AS activity_type',
            ($hasDesc ? "COALESCE(elabel_activity_logs.description, '')" : "''") . ' AS description',
            ($hasUserId ? 'elabel_activity_logs.user_id' : 'NULL') . ' AS user_id',
            ($hasUserName ? 'users.name' : 'NULL') . ' AS user_name',
            ($hasUserEmail ? 'users.email' : 'NULL') . ' AS user_email',
            ($hasCreatedAt ? 'elabel_activity_logs.created_at' : 'NULL') . ' AS created_at',
            $this->hasPayloadSql($hasOld ? 'elabel_activity_logs.old_data' : null) . ' AS has_before',
            $this->hasPayloadSql($hasNew ? 'elabel_activity_logs.new_data' : null) . ' AS has_after',
        ];

        $rows = $query->selectRaw(implode(', ', $selects))->get();
        $result = [];
        foreach ($rows as $row) {
            $row->source = self::SOURCE_ELABEL;
            $row->module_key = 'elabel';
            $result[] = $this->mapListItem($row);
        }

        return $result;
    }

    /**
     * Memetakan baris hasil kueri ke objek tampilan daftar yang ringkas (tanpa payload mentah).
     */
    private function mapListItem(object $row): object
    {
        $source = (string) $row->source;
        $moduleKey = (string) $row->module_key;
        if (!array_key_exists($moduleKey, self::MODULES) || $moduleKey === 'all') {
            $moduleKey = 'other';
        }

        $createdAt = !empty($row->created_at) ? Carbon::parse((string) $row->created_at) : null;
        $userId = $row->user_id !== null ? (int) $row->user_id : null;
        $actor = $this->resolveActor($userId, $row->user_name ?? null, $row->user_email ?? null);
        $rawType = (string) ($row->activity_type ?? 'info');
        $hasBefore = (int) ($row->has_before ?? 0) === 1;
        $hasAfter = (int) ($row->has_after ?? 0) === 1;
        $explicitAction = $this->resolveExplicitAction($rawType);

        return (object) [
            'source' => $source,
            'id' => (int) $row->id,
            'module_key' => $moduleKey,
            'module_label' => $this->moduleLabel($moduleKey),
            'type' => $this->normalizeType($rawType),
            'action_key' => $explicitAction['key'],
            'action_label' => $explicitAction['label'],
            'action_badge' => $explicitAction['badge'],
            'payload_label' => $this->resolvePayloadLabel($hasBefore, $hasAfter),
            'description' => $this->sanitizeInlineText((string) ($row->description ?? '')),
            'actor' => $actor,
            'user' => (object) [
                'id' => $userId,
                'name' => $actor['name'],
                'email' => $actor['email'],
                'status' => $actor['status'],
            ],
            'created_at' => $createdAt,
            'has_before' => $hasBefore,
            'has_after' => $hasAfter,
        ];
    }

    /**
     * Menentukan representasi pelaku yang jujur tanpa mengarang "Sistem".
     *
     * @return array{status: string, name: string, email: ?string}
     */
    private function resolveActor(?int $userId, ?string $userName, ?string $userEmail): array
    {
        if ($userId !== null && $userName !== null && $userName !== '') {
            return [
                'status' => 'found',
                'name' => $userName,
                'email' => ($userEmail !== null && $userEmail !== '') ? $userEmail : null,
            ];
        }

        if ($userId !== null) {
            return [
                'status' => 'deleted',
                'name' => "Pengguna tidak tersedia (ID #{$userId})",
                'email' => null,
            ];
        }

        return [
            'status' => 'unknown',
            'name' => 'Pelaku tidak diketahui',
            'email' => null,
        ];
    }

    private function scalarToContextString(bool|int|float|string $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    /**
     * Menentukan subset tabel sumber yang mungkin memiliki record untuk filter modul tertentu.
     *
     * @return array<int, string>
     */
    private function sourcesForModule(string $module): array
    {
        return match ($module) {
            'erandis', 'pemanfaatan', 'other' => [self::SOURCE_ACTIVITIES],
            'sipat' => [self::SOURCE_ACTIVITIES, self::SOURCE_AUDIT_LOGS],
            'elabel' => [self::SOURCE_ACTIVITIES, self::SOURCE_ELABEL],
            default => self::ALLOWED_SOURCES,
        };
    }

    /**
     * Membangun kueri gabungan UNION ALL dari sumber yang tersedia.
     *
     * @param  array<int, string>  $requestedSources
     * @param  array<string, mixed>  $schema
     */
    private function buildUnifiedQuery(array $requestedSources, array $schema): ?Builder
    {
        $queries = [];

        foreach ($requestedSources as $source) {
            if (!($schema['tables'][$source]['exists'] ?? false)) {
                continue;
            }

            $q = match ($source) {
                self::SOURCE_ACTIVITIES => $this->buildActivitiesBranch($schema),
                self::SOURCE_AUDIT_LOGS => $this->buildAuditLogsBranch($schema),
                self::SOURCE_ELABEL => $this->buildElabelLogsBranch($schema),
                default => null,
            };

            if ($q !== null) {
                $queries[] = $q;
            }
        }

        if (empty($queries)) {
            return null;
        }

        $union = array_shift($queries);
        foreach ($queries as $branch) {
            $union->unionAll($branch);
        }

        return $union;
    }

    /**
     * Cabang SELECT ringkas untuk tabel activities (tanpa old_data / new_data).
     *
     * @param  array<string, mixed>  $schema
     */
    private function buildActivitiesBranch(array $schema): Builder
    {
        $cols = $schema['tables'][self::SOURCE_ACTIVITIES]['columns'];
        $hasUsers = $schema['tables']['users']['exists'];
        $userCols = $schema['tables']['users']['columns'];

        $hasModuleKey = in_array('module_key', $cols, true);
        $hasModuleId = in_array('module_id', $cols, true);
        $hasType = in_array('type', $cols, true);
        $hasDesc = in_array('description', $cols, true);
        $hasUserId = in_array('user_id', $cols, true);
        $hasCreatedAt = in_array('created_at', $cols, true);
        $hasOld = in_array('old_data', $cols, true);
        $hasNew = in_array('new_data', $cols, true);

        $moduleKeyExpr = $this->buildActivitiesModuleKeySql($hasModuleKey, $hasModuleId);
        $typeExpr = $hasType ? "COALESCE(activities.type, 'info')" : "'info'";
        $descExpr = $hasDesc ? "COALESCE(activities.description, '')" : "''";
        $userIdExpr = $hasUserId ? 'activities.user_id' : 'NULL';
        $hasUserName = $hasUsers && $hasUserId && in_array('name', $userCols, true);
        $hasUserEmail = $hasUsers && $hasUserId && in_array('email', $userCols, true);

        $query = DB::table('activities');
        if ($hasUsers && $hasUserId) {
            $query->leftJoin('users', 'users.id', '=', 'activities.user_id');
        }

        return $query->selectRaw(implode(', ', [
            $this->normalizeStringSql("'" . self::SOURCE_ACTIVITIES . "'") . ' AS source',
            'activities.id AS id',
            $this->normalizeStringSql($moduleKeyExpr) . ' AS module_key',
            $this->normalizeStringSql($typeExpr) . ' AS activity_type',
            $this->normalizeStringSql($descExpr) . ' AS description',
            $userIdExpr . ' AS user_id',
            $this->normalizeStringSql($hasUserName ? 'users.name' : 'NULL') . ' AS user_name',
            $this->normalizeStringSql($hasUserEmail ? 'users.email' : 'NULL') . ' AS user_email',
            ($hasCreatedAt ? 'activities.created_at' : 'NULL') . ' AS created_at',
            $this->hasPayloadSql($hasOld ? 'activities.old_data' : null) . ' AS has_before',
            $this->hasPayloadSql($hasNew ? 'activities.new_data' : null) . ' AS has_after',
        ]));
    }

    /**
     * Cabang SELECT ringkas untuk tabel audit_logs (deskripsi kontekstual dihitung di SQL).
     *
     * @param  array<string, mixed>  $schema
     */
    private function buildAuditLogsBranch(array $schema): Builder
    {
        $cols = $schema['tables'][self::SOURCE_AUDIT_LOGS]['columns'];
        $hasUsers = $schema['tables']['users']['exists'];
        $userCols = $schema['tables']['users']['columns'];

        $hasAction = in_array('action', $cols, true);
        $hasEntity = in_array('entity', $cols, true);
        $hasEntityId = in_array('entity_id', $cols, true);
        $hasUserId = in_array('user_id', $cols, true);
        $hasCreatedAt = in_array('created_at', $cols, true);
        $hasOld = in_array('old_data', $cols, true);
        $hasNew = in_array('new_data', $cols, true);

        $descExpr = $this->buildAuditLogDescriptionSql($hasAction, $hasEntity, $hasEntityId, $hasOld, $hasNew);
        $typeExpr = $hasAction ? "COALESCE(audit_logs.action, 'info')" : "'info'";
        $userIdExpr = $hasUserId ? 'audit_logs.user_id' : 'NULL';
        $hasUserName = $hasUsers && $hasUserId && in_array('name', $userCols, true);
        $hasUserEmail = $hasUsers && $hasUserId && in_array('email', $userCols, true);

        $query = DB::table('audit_logs');
        if ($hasUsers && $hasUserId) {
            $query->leftJoin('users', 'users.id', '=', 'audit_logs.user_id');
        }

        return $query->selectRaw(implode(', ', [
            $this->normalizeStringSql("'" . self::SOURCE_AUDIT_LOGS . "'") . ' AS source',
            'audit_logs.id AS id',
            $this->normalizeStringSql("'sipat'") . ' AS module_key',
            $this->normalizeStringSql($typeExpr) . ' AS activity_type',
            $this->normalizeStringSql($descExpr) . ' AS description',
            $userIdExpr . ' AS user_id',
            $this->normalizeStringSql($hasUserName ? 'users.name' : 'NULL') . ' AS user_name',
            $this->normalizeStringSql($hasUserEmail ? 'users.email' : 'NULL') . ' AS user_email',
            ($hasCreatedAt ? 'audit_logs.created_at' : 'NULL') . ' AS created_at',
            $this->hasPayloadSql($hasOld ? 'audit_logs.old_data' : null) . ' AS has_before',
            $this->hasPayloadSql($hasNew ? 'audit_logs.new_data' : null) . ' AS has_after',
        ]));
    }

    /**
     * Cabang SELECT ringkas untuk tabel elabel_activity_logs.
     *
     * @param  array<string, mixed>  $schema
     */
    private function buildElabelLogsBranch(array $schema): Builder
    {
        $cols = $schema['tables'][self::SOURCE_ELABEL]['columns'];
        $hasUsers = $schema['tables']['users']['exists'];
        $userCols = $schema['tables']['users']['columns'];

        $hasAction = in_array('action', $cols, true);
        $hasDesc = in_array('description', $cols, true);
        $hasUserId = in_array('user_id', $cols, true);
        $hasCreatedAt = in_array('created_at', $cols, true);
        $hasOld = in_array('old_data', $cols, true);
        $hasNew = in_array('new_data', $cols, true);

        $typeExpr = $hasAction ? "COALESCE(elabel_activity_logs.action, 'info')" : "'info'";
        $descExpr = $hasDesc ? "COALESCE(elabel_activity_logs.description, '')" : "''";
        $userIdExpr = $hasUserId ? 'elabel_activity_logs.user_id' : 'NULL';
        $hasUserName = $hasUsers && $hasUserId && in_array('name', $userCols, true);
        $hasUserEmail = $hasUsers && $hasUserId && in_array('email', $userCols, true);

        $query = DB::table('elabel_activity_logs');
        if ($hasUsers && $hasUserId) {
            $query->leftJoin('users', 'users.id', '=', 'elabel_activity_logs.user_id');
        }

        return $query->selectRaw(implode(', ', [
            $this->normalizeStringSql("'" . self::SOURCE_ELABEL . "'") . ' AS source',
            'elabel_activity_logs.id AS id',
            $this->normalizeStringSql("'elabel'") . ' AS module_key',
            $this->normalizeStringSql($typeExpr) . ' AS activity_type',
            $this->normalizeStringSql($descExpr) . ' AS description',
            $userIdExpr . ' AS user_id',
            $this->normalizeStringSql($hasUserName ? 'users.name' : 'NULL') . ' AS user_name',
            $this->normalizeStringSql($hasUserEmail ? 'users.email' : 'NULL') . ' AS user_email',
            ($hasCreatedAt ? 'elabel_activity_logs.created_at' : 'NULL') . ' AS created_at',
            $this->hasPayloadSql($hasOld ? 'elabel_activity_logs.old_data' : null) . ' AS has_before',
            $this->hasPayloadSql($hasNew ? 'elabel_activity_logs.new_data' : null) . ' AS has_after',
        ]));
    }

    /**
     * Ekspresi SQL CASE untuk klasifikasi modul activities (identik dengan resolveActivityModuleKey()).
     */
    private function buildActivitiesModuleKeySql(bool $hasModuleKey, bool $hasModuleId): string
    {
        if (!$hasModuleKey && !$hasModuleId) {
            return "'other'";
        }

        if (!$hasModuleKey && $hasModuleId) {
            return "CASE activities.module_id
                WHEN 1 THEN 'erandis'
                WHEN 2 THEN 'sipat'
                WHEN 3 THEN 'elabel'
                ELSE 'other'
            END";
        }

        $keySql = "LOWER(TRIM(COALESCE(activities.module_key, '')))";

        if (!$hasModuleId) {
            return "CASE {$keySql}
                WHEN 'pemanfaatan' THEN 'pemanfaatan'
                WHEN 'sipat' THEN 'sipat'
                WHEN 'elabel' THEN 'elabel'
                WHEN 'erandis' THEN 'erandis'
                ELSE 'other'
            END";
        }

        return "CASE
            WHEN {$keySql} = 'pemanfaatan' THEN 'pemanfaatan'
            WHEN {$keySql} = 'sipat' THEN 'sipat'
            WHEN {$keySql} = 'elabel' THEN 'elabel'
            WHEN {$keySql} = 'erandis' AND (activities.module_id IS NULL OR activities.module_id = 1) THEN 'erandis'
            WHEN {$keySql} = 'erandis' THEN 'other'
            WHEN {$keySql} = '' AND activities.module_id = 1 THEN 'erandis'
            WHEN {$keySql} = '' AND activities.module_id = 2 THEN 'sipat'
            WHEN {$keySql} = '' AND activities.module_id = 3 THEN 'elabel'
            ELSE 'other'
        END";
    }

    /**
     * Ekspresi SQL indikator payload non-kosong tanpa memuat isi LONGTEXT ke PHP.
     */
    private function hasPayloadSql(?string $column): string
    {
        if ($column === null) {
            return '0';
        }

        return "CASE WHEN {$column} IS NOT NULL AND LENGTH({$column}) > 0 AND (LENGTH({$column}) > 10 OR TRIM({$column}) NOT IN ('', 'null', '[]', '{}')) THEN 1 ELSE 0 END";
    }

    /**
     * Ekspresi SQL deskripsi kontekstual audit_logs yang aman untuk JSON rusak.
     */
    private function buildAuditLogDescriptionSql(
        bool $hasAction,
        bool $hasEntity,
        bool $hasEntityId,
        bool $hasOld,
        bool $hasNew
    ): string {
        $actionLower = $hasAction ? "LOWER(COALESCE(audit_logs.action, ''))" : "''";
        $entityLower = $hasEntity ? "LOWER(COALESCE(audit_logs.entity, ''))" : "''";
        $entityIdStr = $hasEntityId
            ? ($this->isMysqlFamily()
                ? "COALESCE(CAST(audit_logs.entity_id AS CHAR), '')"
                : "COALESCE(CAST(audit_logs.entity_id AS TEXT), '')")
            : "''";

        $actionText = "CASE
            WHEN {$actionLower} IN ('create', 'insert') THEN 'Menambahkan data'
            WHEN {$actionLower} IN ('update', 'edit') THEN 'Memperbarui data'
            WHEN {$actionLower} IN ('delete', 'destroy') THEN 'Menghapus data'
            ELSE 'Memodifikasi'
        END";

        $entityText = "CASE
            WHEN {$entityLower} = 'aset_tanah' THEN 'aset tanah'
            WHEN {$entityLower} = 'proses_aset' THEN 'riwayat proses BPN'
            WHEN {$entityLower} = 'dokumen_aset' THEN 'dokumen lampiran aset'
            WHEN {$entityLower} = 'pengamanan_fisik' THEN 'laporan pengamanan lapangan'
            WHEN {$entityLower} = 'status_proses' THEN 'master data status BPN'
            WHEN {$entityLower} = 'opd' THEN 'master data OPD'
            WHEN {$entityLower} = 'users' THEN 'akun pengguna'
            ELSE REPLACE({$entityLower}, '_', ' ')
        END";

        $oldCol = $hasOld ? 'audit_logs.old_data' : null;
        $newCol = $hasNew ? 'audit_logs.new_data' : null;

        $namaAsetExpr = $this->jsonExtractScalarForAuditSql($actionLower, $oldCol, $newCol, 'nama_aset');
        $idAsetExpr = $this->jsonExtractScalarForAuditSql($actionLower, $oldCol, $newCol, 'id_aset');
        $jenisDokExpr = $this->jsonExtractScalarForAuditSql($actionLower, $oldCol, $newCol, 'jenis_dokumen');
        $opdNamaExpr = $this->jsonExtractScalarForAuditSql($actionLower, $oldCol, $newCol, 'nama');

        $contextExpr = "CASE
            WHEN {$entityLower} = 'aset_tanah' AND ({$namaAsetExpr}) IS NOT NULL THEN " . $this->sqlConcat(["': '", "({$namaAsetExpr})"]) . "
            WHEN {$entityLower} = 'proses_aset' AND ({$idAsetExpr}) IS NOT NULL THEN " . $this->sqlConcat(["' untuk Aset ID '", "({$idAsetExpr})"]) . "
            WHEN {$entityLower} = 'dokumen_aset' AND ({$jenisDokExpr}) IS NOT NULL THEN " . $this->sqlConcat(["' berupa '", "({$jenisDokExpr})"]) . "
            WHEN {$entityLower} = 'opd' AND ({$opdNamaExpr}) IS NOT NULL THEN " . $this->sqlConcat(["': '", "({$opdNamaExpr})"]) . "
            ELSE ''
        END";

        return $this->sqlConcat([
            "({$actionText})",
            "' '",
            "({$entityText})",
            "({$contextExpr})",
            "' [Data Lama ID: '",
            "({$entityIdStr})",
            "']'",
        ]);
    }

    /**
     * Memilih ekstraksi JSON skalar dari old_data (untuk delete/destroy) atau new_data (selainnya).
     */
    private function jsonExtractScalarForAuditSql(string $actionLower, ?string $oldCol, ?string $newCol, string $key): string
    {
        $oldExtract = $this->safeJsonExtractScalarSql($oldCol, $key);
        $newExtract = $this->safeJsonExtractScalarSql($newCol, $key);

        if ($oldExtract === 'NULL' && $newExtract === 'NULL') {
            return 'NULL';
        }

        return "CASE WHEN {$actionLower} IN ('delete', 'destroy') THEN {$oldExtract} ELSE {$newExtract} END";
    }

    /**
     * Ekstraksi nilai skalar JSON yang aman jika teks bukan JSON valid atau bernilai null/object/array.
     */
    private function safeJsonExtractScalarSql(?string $col, string $key): string
    {
        if ($col === null) {
            return 'NULL';
        }

        $safeKey = preg_replace('/[^a-zA-Z0-9_]/', '', $key) ?? '';
        if ($safeKey === '') {
            return 'NULL';
        }

        $path = '$.' . $safeKey;

        if ($this->isMysqlFamily()) {
            return "CASE WHEN {$col} IS NOT NULL AND JSON_VALID({$col}) = 1 AND JSON_TYPE(JSON_EXTRACT({$col}, '{$path}')) IS NOT NULL AND JSON_TYPE(JSON_EXTRACT({$col}, '{$path}')) NOT IN ('NULL', 'OBJECT', 'ARRAY') THEN JSON_UNQUOTE(JSON_EXTRACT({$col}, '{$path}')) ELSE NULL END";
        }

        return "CASE WHEN {$col} IS NOT NULL AND json_valid({$col}) = 1 AND json_type({$col}, '{$path}') IS NOT NULL AND json_type({$col}, '{$path}') NOT IN ('null', 'object', 'array') THEN CAST(json_extract({$col}, '{$path}') AS TEXT) ELSE NULL END";
    }

    /**
     * Penggabungan string lintas driver (CONCAT di MySQL/MariaDB, || di SQLite).
     *
     * @param  array<int, string>  $parts
     */
    private function sqlConcat(array $parts): string
    {
        if ($this->isMysqlFamily()) {
            return 'CONCAT(' . implode(', ', $parts) . ')';
        }

        return '(' . implode(' || ', $parts) . ')';
    }

    /**
     * Normalisasi charset/collation ekspresi string untuk UNION ALL di MySQL/MariaDB.
     */
    private function normalizeStringSql(string $expr): string
    {
        if (!$this->isMysqlFamily()) {
            return $expr;
        }

        $collation = $this->effectiveMysqlCollation();
        return "CONVERT({$expr} USING utf8mb4) COLLATE {$collation}";
    }

    private function effectiveMysqlCollation(): string
    {
        $connName = (string) DB::getDefaultConnection();
        $collation = (string) config("database.connections.{$connName}.collation", 'utf8mb4_unicode_ci');

        if (!preg_match('/^[a-zA-Z0-9_]+$/', $collation)) {
            return 'utf8mb4_unicode_ci';
        }

        return $collation;
    }

    private function isMysqlFamily(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * Query detail eksplisit per tabel (tidak pernah menerima nama tabel dinamis).
     *
     * @param  array<int, string>  $srcCols
     */
    private function fetchActivityRecord(
        int $id,
        array $srcCols,
        bool $hasUsers,
        bool $hasUserName,
        bool $hasUserEmail
    ): ?object {
        $selects = ['activities.id'];
        foreach (['user_id', 'module_id', 'module_key', 'type', 'description', 'old_data', 'new_data', 'created_at'] as $col) {
            if (in_array($col, $srcCols, true)) {
                $selects[] = "activities.{$col}";
            }
        }

        $query = DB::table('activities')->where('activities.id', '=', $id);
        if ($hasUsers && in_array('user_id', $srcCols, true)) {
            $query->leftJoin('users', 'users.id', '=', 'activities.user_id');
            if ($hasUserName) {
                $selects[] = 'users.name AS user_name';
            }
            if ($hasUserEmail) {
                $selects[] = 'users.email AS user_email';
            }
        }

        return $query->select($selects)->first();
    }

    /**
     * @param  array<int, string>  $srcCols
     */
    private function fetchAuditLogRecord(
        int $id,
        array $srcCols,
        bool $hasUsers,
        bool $hasUserName,
        bool $hasUserEmail
    ): ?object {
        $selects = ['audit_logs.id'];
        foreach (['user_id', 'action', 'entity', 'entity_id', 'old_data', 'new_data', 'created_at'] as $col) {
            if (in_array($col, $srcCols, true)) {
                $selects[] = "audit_logs.{$col}";
            }
        }

        $query = DB::table('audit_logs')->where('audit_logs.id', '=', $id);
        if ($hasUsers && in_array('user_id', $srcCols, true)) {
            $query->leftJoin('users', 'users.id', '=', 'audit_logs.user_id');
            if ($hasUserName) {
                $selects[] = 'users.name AS user_name';
            }
            if ($hasUserEmail) {
                $selects[] = 'users.email AS user_email';
            }
        }

        return $query->select($selects)->first();
    }

    /**
     * @param  array<int, string>  $srcCols
     */
    private function fetchElabelLogRecord(
        int $id,
        array $srcCols,
        bool $hasUsers,
        bool $hasUserName,
        bool $hasUserEmail
    ): ?object {
        $selects = ['elabel_activity_logs.id'];
        foreach (['user_id', 'action', 'module', 'description', 'old_data', 'new_data', 'created_at'] as $col) {
            if (in_array($col, $srcCols, true)) {
                $selects[] = "elabel_activity_logs.{$col}";
            }
        }

        $query = DB::table('elabel_activity_logs')->where('elabel_activity_logs.id', '=', $id);
        if ($hasUsers && in_array('user_id', $srcCols, true)) {
            $query->leftJoin('users', 'users.id', '=', 'elabel_activity_logs.user_id');
            if ($hasUserName) {
                $selects[] = 'users.name AS user_name';
            }
            if ($hasUserEmail) {
                $selects[] = 'users.email AS user_email';
            }
        }

        return $query->select($selects)->first();
    }

    /**
     * Introspeksi tabel dan kolom dilakukan sekali per instance service (bukan per baris).
     *
     * @return array<string, mixed>
     */
    private function getSchemaInfo(): array
    {
        if ($this->schemaCache !== null) {
            return $this->schemaCache;
        }

        $tables = [];
        foreach ([self::SOURCE_ACTIVITIES, self::SOURCE_AUDIT_LOGS, self::SOURCE_ELABEL, 'users'] as $table) {
            $exists = Schema::hasTable($table);
            $tables[$table] = [
                'exists' => $exists,
                'columns' => $exists ? Schema::getColumnListing($table) : [],
            ];
        }

        $this->schemaCache = [
            'tables' => $tables,
        ];

        return $this->schemaCache;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<int, string>
     */
    private function unavailableSources(array $schema): array
    {
        $missing = [];
        foreach (self::ALLOWED_SOURCES as $source) {
            if (!($schema['tables'][$source]['exists'] ?? false)) {
                $missing[] = $source;
            }
        }

        return $missing;
    }
}
