<?php

namespace App\Services\Phase1bB2;

use App\Services\ActivityLogService;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prototipe Tahap 1B Paket B2.4 — Pencarian melalui tabel proyeksi tersanitasi.
 *
 * Fitur pengaman utama:
 * - Default NON-AKTIF; bila `activity_b2.enabled` = false atau proyeksi belum lengkap,
 *   otomatis kembali membaca melalui ActivityLogService (B1).
 * - Mendukung 3 mode untuk benchmark dan pengujian paritas:
 *   - 'like'            : LIKE tersanitasi (paritas penuh)
 *   - 'ft_standard'     : FULLTEXT standar murni (untuk membuktikan kegagalan paritas)
 *   - 'ft_ngram_hybrid' : prefilter FULLTEXT ngram + verifikasi eksak LIKE + fallback aman
 */
class ActivityProjectionSearchService
{
    /** Stopword bawaan InnoDB yang sering diabaikan pada indeks FULLTEXT. */
    private const INNODB_STOPWORDS = [
        'about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was',
        'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www',
        'dan', 'yang', 'untuk', 'pada', 'dari', 'ini', 'itu',
    ];

    public function __construct(
        private readonly ActivityLogService $fallbackService,
        private readonly ActivityProjectionService $projectionService
    ) {}

    /**
     * @param  array<string, mixed>  $queryParams
     * @return array<string, mixed>
     */
    public function search(
        string $selectedModule = 'all',
        string $search = '',
        int $page = 1,
        string $path = '',
        array $queryParams = [],
        int $perPage = ActivityLogService::PER_PAGE,
        ?string $modeOverride = null,
        bool $bypassCompletenessCheck = false
    ): array {
        if (!config('activity_b2.enabled', false) && $modeOverride === null) {
            return $this->fallbackService->getPaginatedActivities($selectedModule, $search, $page, $path, $queryParams, $perPage);
        }

        if (!Schema::hasTable('activity_event_projections')) {
            return $this->fallbackService->getPaginatedActivities($selectedModule, $search, $page, $path, $queryParams, $perPage);
        }

        if (!$bypassCompletenessCheck) {
            $lagInfo = $this->projectionService->countLaggingSources();
            if (!$lagInfo['complete']) {
                return $this->fallbackService->getPaginatedActivities($selectedModule, $search, $page, $path, $queryParams, $perPage);
            }
        }

        $selectedModule = array_key_exists($selectedModule, ActivityLogService::MODULES) ? $selectedModule : 'all';
        $search = trim($search);
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $mode = $modeOverride ?? (string) config('activity_b2.projection_search_mode', 'like');

        $counts = [
            'all' => 0,
            'erandis' => 0,
            'sipat' => 0,
            'elabel' => 0,
            'pemanfaatan' => 0,
            'other' => 0,
        ];

        $base = DB::table('activity_event_projections AS p');
        $joinUsers = Schema::hasTable('users');

        if ($search !== '') {
            if ($joinUsers) {
                $base->leftJoin('users AS u', function ($join): void {
                    $join->on('u.id', '=', 'p.actor_id')
                        ->where('p.actor_identity_status', '=', 'unavailable');
                });
            }

            $this->applySearchPredicate($base, $search, $mode, $joinUsers);
        }

        // Hitung jumlah kategori lintas modul dari hasil proyeksi yang sudah tersanitasi.
        $countRows = (clone $base)
            ->select('p.module_key')
            ->selectRaw('COUNT(*) AS aggregate_count')
            ->groupBy('p.module_key')
            ->get();

        foreach ($countRows as $row) {
            $mk = (string) $row->module_key;
            if (!array_key_exists($mk, $counts) || $mk === 'all') {
                $mk = 'other';
            }
            $counts[$mk] += (int) $row->aggregate_count;
        }
        $counts['all'] = $counts['erandis'] + $counts['sipat'] + $counts['elabel'] + $counts['pemanfaatan'] + $counts['other'];

        $total = $counts[$selectedModule] ?? 0;
        if ($total === 0) {
            return [
                'activities' => new LengthAwarePaginator([], 0, $perPage, $page, [
                    'path' => $path,
                    'query' => $queryParams,
                ]),
                'counts' => $counts,
                'modules' => ActivityLogService::MODULES,
                'unavailable_sources' => [],
                'search_warning' => null,
                'engine' => "projection:{$mode}",
            ];
        }

        $listQuery = (clone $base)->select([
            'p.source_table AS source',
            'p.source_id AS id',
            'p.module_key',
            'p.activity_type',
            'p.source_created_at AS created_at',
            'p.has_before',
            'p.has_after',
            'p.actor_identity_status',
            'p.actor_id',
            'p.actor_name',
            'p.actor_type',
            'p.sanitized_description AS description',
        ]);

        if ($selectedModule !== 'all') {
            $listQuery->where('p.module_key', '=', $selectedModule);
        }

        $rows = $listQuery
            ->orderByRaw('CASE WHEN p.source_created_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderByDesc('p.source_created_at')
            ->orderBy('p.source_table')
            ->orderByDesc('p.source_id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return [
            'activities' => new LengthAwarePaginator($rows, $total, $perPage, $page, [
                'path' => $path,
                'query' => $queryParams,
            ]),
            'counts' => $counts,
            'modules' => ActivityLogService::MODULES,
            'unavailable_sources' => [],
            'search_warning' => null,
            'engine' => "projection:{$mode}",
        ];
    }

    /**
     * Mengekstrak token prefilter aman untuk FULLTEXT ngram (panjang >= 2 karakter alfanumerik, bukan stopword).
     */
    public function extractSafeNgramPrefilterTerm(string $search): ?string
    {
        if (str_contains($search, '%') || str_contains($search, '_') || str_contains($search, '!')) {
            return null;
        }

        // Ambil segmen alfanumerik terpanjang sebagai prefilter ngram; LIKE tetap memverifikasi string utuh.
        if (!preg_match_all('/[A-Za-z0-9]{2,}/u', $search, $matches)) {
            return null;
        }

        $candidates = array_values(array_filter(
            $matches[0],
            static fn (string $token): bool => !in_array(strtolower($token), self::INNODB_STOPWORDS, true)
        ));

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $candidates[0];
    }

    private function applySearchPredicate(Builder $query, string $search, string $mode, bool $joinUsers): void
    {
        $lower = mb_strtolower($search, 'UTF-8');
        $likePattern = '%' . $this->fallbackService->escapeLike($lower) . '%';
        $driver = DB::getDriverName();

        if ($mode === 'ft_standard' && $driver === 'mysql') {
            $ftQuery = $this->toStandardBooleanQuery($search);
            $query->where(function (Builder $q) use ($ftQuery, $likePattern, $joinUsers): void {
                $q->whereRaw('MATCH(p.sanitized_search_text) AGAINST(? IN BOOLEAN MODE)', [$ftQuery]);
                if ($joinUsers) {
                    $q->orWhereRaw("LOWER(COALESCE(u.name, '')) LIKE ? ESCAPE '!'", [$likePattern])
                        ->orWhereRaw("LOWER(COALESCE(u.email, '')) LIKE ? ESCAPE '!'", [$likePattern]);
                }
            });
            return;
        }

        if ($mode === 'ft_ngram_hybrid' && $driver === 'mysql') {
            $prefilter = $this->extractSafeNgramPrefilterTerm($search);
            if ($prefilter !== null) {
                $ngramToken = '"' . $prefilter . '"';
                $query->where(function (Builder $q) use ($ngramToken, $likePattern, $joinUsers): void {
                    $q->where(function (Builder $ft) use ($ngramToken, $likePattern): void {
                        $ft->whereRaw('MATCH(p.sanitized_search_text) AGAINST(? IN BOOLEAN MODE)', [$ngramToken])
                            ->whereRaw("LOWER(COALESCE(p.sanitized_search_text, '')) LIKE ? ESCAPE '!'", [$likePattern]);
                    });
                    if ($joinUsers) {
                        $q->orWhereRaw("LOWER(COALESCE(u.name, '')) LIKE ? ESCAPE '!'", [$likePattern])
                            ->orWhereRaw("LOWER(COALESCE(u.email, '')) LIKE ? ESCAPE '!'", [$likePattern]);
                    }
                });
                return;
            }
        }

        // Default & fallback aman: LIKE eksak pada teks proyeksi yang sudah disanitasi.
        $query->where(function (Builder $q) use ($likePattern, $joinUsers): void {
            $q->whereRaw("LOWER(COALESCE(p.sanitized_search_text, '')) LIKE ? ESCAPE '!'", [$likePattern]);
            if ($joinUsers) {
                $q->orWhereRaw("LOWER(COALESCE(u.name, '')) LIKE ? ESCAPE '!'", [$likePattern])
                    ->orWhereRaw("LOWER(COALESCE(u.email, '')) LIKE ? ESCAPE '!'", [$likePattern]);
            }
        });
    }

    private function toStandardBooleanQuery(string $search): string
    {
        $tokens = preg_split('/\s+/u', trim($search)) ?: [];
        $terms = [];
        foreach ($tokens as $tok) {
            $clean = preg_replace('/[+\-><\(\)~*\"@]+/', '', $tok) ?? '';
            if ($clean !== '') {
                $terms[] = '+' . $clean;
            }
        }

        return empty($terms) ? $search : implode(' ', $terms);
    }
}
