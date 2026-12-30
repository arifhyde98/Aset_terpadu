<?php

namespace App\Support\Phase1bB2;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Manajer instalasi terkontrol dan inspeksi struktur kandidat migrasi B2.
 *
 * HANYA dipanggil dari pengujian/benchmark terisolasi — tidak pernah dipanggil
 * otomatis oleh bootstrap aplikasi maupun `php artisan migrate`.
 */
final class B2CandidateSchemaManager
{
    /** @var array<string, string> */
    private const MIGRATION_FILES = [
        'projections' => 'database/migrations_candidates/phase1b_b2/2026_12_30_000001_create_activity_event_projections_table.php',
        'journals' => 'database/migrations_candidates/phase1b_b2/2026_12_30_000002_create_activity_admin_journals_table.php',
        'retention' => 'database/migrations_candidates/phase1b_b2/2026_12_30_000003_create_activity_retention_foundation_tables.php',
        'source_indexes' => 'database/migrations_candidates/phase1b_b2/2026_12_30_000004_add_activity_source_timeline_indexes.php',
    ];

    /** @var array<string, array<int, string>> */
    private const EXPECTED_COLUMNS = [
        'activity_event_projections' => [
            'id', 'event_uuid', 'correlation_id', 'source_table', 'source_id',
            'module_key', 'activity_type', 'source_created_at', 'has_before', 'has_after',
            'actor_identity_status', 'actor_id', 'actor_name', 'actor_role',
            'actor_opd_id', 'actor_opd_name', 'actor_opd_source', 'actor_type',
            'identity_recorded_at', 'sanitized_description', 'sanitized_search_text',
            'sanitizer_version', 'projected_at', 'search_rebuilt_at',
        ],
        'activity_admin_journals' => [
            'id', 'journal_uuid', 'sequence_no', 'correlation_id', 'event_type',
            'actor_id', 'actor_name', 'actor_role', 'actor_opd_id', 'actor_opd_name',
            'actor_type', 'target_type', 'target_id', 'summary', 'metadata',
            'prev_hash', 'entry_hash', 'is_retention_exempt', 'recorded_at',
        ],
        'activity_retention_policies' => [
            'id', 'policy_code', 'version', 'name', 'module_key', 'retention_days',
            'timezone', 'is_active', 'legal_basis_reference', 'created_by', 'approved_by',
            'effective_at',
        ],
        'activity_retention_holds' => [
            'id', 'hold_code', 'scope_type', 'module_key', 'opd_id', 'source_table',
            'source_id', 'reason', 'status', 'placed_by', 'released_by', 'placed_at',
            'released_at', 'expires_at',
        ],
        'activity_retention_requests' => [
            'id', 'request_uuid', 'policy_id', 'policy_version', 'module_key', 'opd_id',
            'cutoff_at', 'cutoff_timezone', 'status', 'requested_by', 'approved_by',
            'rejected_by', 'request_notes', 'decision_notes', 'requested_at', 'decided_at',
        ],
        'activity_retention_candidates' => [
            'id', 'request_id', 'source_table', 'source_id', 'module_key', 'opd_id',
            'source_created_at', 'eligibility_status', 'exclusion_reason', 'evaluated_at',
        ],
    ];

    /** @var array<int, string> */
    private const EXPECTED_TRIGGERS = [
        'trg_aaj_block_update',
        'trg_aaj_block_delete',
        'trg_arr_maker_checker_insert',
        'trg_arr_maker_checker_update',
        'trg_arc_block_journal_insert',
        'trg_arc_block_journal_update',
    ];

    /** @var array<string, array<string, array{unique: bool, columns: array<int, string>}>> */
    private const EXPECTED_INDEXES = [
        'activity_event_projections' => [
            'uq_aep_event_uuid' => ['unique' => true, 'columns' => ['event_uuid']],
            'uq_aep_source' => ['unique' => true, 'columns' => ['source_table', 'source_id']],
            'idx_aep_correlation_id' => ['unique' => false, 'columns' => ['correlation_id']],
            'idx_aep_timeline' => ['unique' => false, 'columns' => ['source_created_at', 'source_table', 'source_id']],
            'idx_aep_module_timeline' => ['unique' => false, 'columns' => ['module_key', 'source_created_at', 'source_id']],
            'idx_aep_sanitizer_version' => ['unique' => false, 'columns' => ['sanitizer_version']],
            'idx_aep_actor_id' => ['unique' => false, 'columns' => ['actor_id']],
        ],
        'activity_admin_journals' => [
            'uq_aaj_journal_uuid' => ['unique' => true, 'columns' => ['journal_uuid']],
            'uq_aaj_sequence_no' => ['unique' => true, 'columns' => ['sequence_no']],
            'uq_aaj_entry_hash' => ['unique' => true, 'columns' => ['entry_hash']],
            'idx_aaj_correlation_id' => ['unique' => false, 'columns' => ['correlation_id']],
            'idx_aaj_event_type' => ['unique' => false, 'columns' => ['event_type']],
            'idx_aaj_recorded_at' => ['unique' => false, 'columns' => ['recorded_at']],
        ],
        'activity_retention_policies' => [
            'uq_arp_code_version' => ['unique' => true, 'columns' => ['policy_code', 'version']],
            'idx_arp_module_active' => ['unique' => false, 'columns' => ['module_key', 'is_active']],
        ],
        'activity_retention_holds' => [
            'uq_arh_hold_code' => ['unique' => true, 'columns' => ['hold_code']],
            'idx_arh_status_scope' => ['unique' => false, 'columns' => ['status', 'scope_type']],
            'idx_arh_source_ref' => ['unique' => false, 'columns' => ['source_table', 'source_id']],
            'idx_arh_module_opd' => ['unique' => false, 'columns' => ['module_key', 'opd_id']],
        ],
        'activity_retention_requests' => [
            'uq_arr_request_uuid' => ['unique' => true, 'columns' => ['request_uuid']],
            'idx_arr_status_cutoff' => ['unique' => false, 'columns' => ['status', 'cutoff_at']],
            'idx_arr_module_opd' => ['unique' => false, 'columns' => ['module_key', 'opd_id']],
        ],
        'activity_retention_candidates' => [
            'uq_arc_request_source' => ['unique' => true, 'columns' => ['request_id', 'source_table', 'source_id']],
            'idx_arc_status_reason' => ['unique' => false, 'columns' => ['eligibility_status', 'exclusion_reason']],
        ],
    ];

    /**
     * Memasang satu atau beberapa langkah migrasi kandidat secara idempotent.
     *
     * @param  array<int, string>  $steps  ['projections', 'journals', 'retention', 'source_indexes'] atau ['all']
     */
    public static function install(array $steps = ['projections', 'journals', 'retention'], ?callable $beforeStep = null): void
    {
        if (in_array('all', $steps, true)) {
            $steps = ['projections', 'journals', 'retention', 'source_indexes'];
        }

        foreach ($steps as $step) {
            if (!isset(self::MIGRATION_FILES[$step])) {
                throw new RuntimeException("Langkah migrasi kandidat B2 tidak dikenal: {$step}");
            }

            if ($beforeStep !== null) {
                $beforeStep($step);
            }

            $path = base_path(self::MIGRATION_FILES[$step]);
            if (!is_file($path)) {
                throw new RuntimeException("Berkas migrasi kandidat B2 tidak ditemukan: {$path}");
            }

            $migration = require $path;
            $migration->up();
        }
    }

    /**
     * Memeriksa struktur aktual database tanpa mengubah data.
     * Mendeteksi kondisi bersih, lengkap, atau parsial/rusak (termasuk indeks unik & susunan kolom).
     *
     * @return array{
     *     status: string,
     *     tables: array<string, array{
     *         exists: bool,
     *         missing_columns: array<int, string>,
     *         forbidden_columns_present: array<int, string>,
     *         missing_indexes: array<int, string>,
     *         mismatched_indexes: array<string, array{expected: array{unique: bool, columns: array<int, string>}, actual: array{unique: bool, columns: array<int, string>}}>
     *     }>,
     *     missing_triggers: array<int, string>,
     *     existing_triggers: array<int, string>
     * }
     */
    public static function inspectStructure(): array
    {
        $tables = [];
        $allComplete = true;
        $anyExists = false;

        foreach (self::EXPECTED_COLUMNS as $table => $expectedCols) {
            $exists = Schema::hasTable($table);
            $missingCols = [];
            $forbiddenPresent = [];
            $missingIndexes = [];
            $mismatchedIndexes = [];

            if ($exists) {
                $anyExists = true;
                $actualCols = Schema::getColumnListing($table);
                foreach ($expectedCols as $col) {
                    if (!in_array($col, $actualCols, true)) {
                        $missingCols[] = $col;
                    }
                }
                if ($table === 'activity_event_projections' && in_array('actor_email', $actualCols, true)) {
                    $forbiddenPresent[] = 'actor_email';
                }

                $actualIndexes = self::listTableIndexes($table);
                foreach (self::EXPECTED_INDEXES[$table] ?? [] as $indexName => $spec) {
                    if (!isset($actualIndexes[$indexName])) {
                        $missingIndexes[] = $indexName;
                        continue;
                    }
                    $actual = $actualIndexes[$indexName];
                    if ((bool) $actual['unique'] !== $spec['unique'] || $actual['columns'] !== $spec['columns']) {
                        $mismatchedIndexes[$indexName] = [
                            'expected' => $spec,
                            'actual' => $actual,
                        ];
                    }
                }

                if (
                    !empty($missingCols)
                    || !empty($forbiddenPresent)
                    || !empty($missingIndexes)
                    || !empty($mismatchedIndexes)
                ) {
                    $allComplete = false;
                }
            } else {
                $allComplete = false;
            }

            $tables[$table] = [
                'exists' => $exists,
                'missing_columns' => $missingCols,
                'forbidden_columns_present' => $forbiddenPresent,
                'missing_indexes' => $missingIndexes,
                'mismatched_indexes' => $mismatchedIndexes,
            ];
        }

        $existingTriggers = self::listTriggers();
        $missingTriggers = array_values(array_diff(self::EXPECTED_TRIGGERS, $existingTriggers));
        if (!empty($missingTriggers)) {
            $allComplete = false;
        }

        $status = 'absent';
        if ($allComplete) {
            $status = 'complete';
        } elseif ($anyExists || count($existingTriggers) > 0) {
            $status = 'partial';
        }

        return [
            'status' => $status,
            'tables' => $tables,
            'missing_triggers' => $missingTriggers,
            'existing_triggers' => $existingTriggers,
        ];
    }

    /**
     * Mengambil metadata indeks aktual (nama, keunikan, dan urutan kolom eksak) pada satu tabel.
     *
     * @return array<string, array{unique: bool, columns: array<int, string>}>
     */
    public static function listTableIndexes(string $table): array
    {
        $driver = DB::getDriverName();
        $indexes = [];

        if ($driver === 'mysql') {
            $rows = DB::select(
                'SELECT INDEX_NAME AS index_name, NON_UNIQUE AS non_unique, SEQ_IN_INDEX AS seq_in_index, COLUMN_NAME AS column_name
                 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                 ORDER BY INDEX_NAME, SEQ_IN_INDEX',
                [$table]
            );
            foreach ($rows as $r) {
                $name = (string) $r->index_name;
                if (!isset($indexes[$name])) {
                    $indexes[$name] = [
                        'unique' => ((int) $r->non_unique) === 0,
                        'columns' => [],
                    ];
                }
                $indexes[$name]['columns'][] = (string) $r->column_name;
            }

            return $indexes;
        }

        if ($driver === 'sqlite') {
            $safeTable = str_replace('"', '""', $table);
            $list = DB::select("PRAGMA index_list(\"{$safeTable}\")");
            foreach ($list as $idx) {
                $name = (string) $idx->name;
                $safeIdx = str_replace('"', '""', $name);
                $info = DB::select("PRAGMA index_info(\"{$safeIdx}\")");
                usort($info, static fn (object $a, object $b): int => ((int) $a->seqno) <=> ((int) $b->seqno));
                $indexes[$name] = [
                    'unique' => ((int) $idx->unique) === 1,
                    'columns' => array_values(array_map(static fn (object $c): string => (string) $c->name, $info)),
                ];
            }
        }

        return $indexes;
    }

    /**
     * Menghapus tabel dan trigger kandidat HANYA di lingkungan testing terisolasi.
     */
    public static function uninstallInIsolatedTestOnly(): void
    {
        if (config('app.env') !== 'testing') {
            throw new RuntimeException('uninstallInIsolatedTestOnly hanya diizinkan pada APP_ENV=testing.');
        }

        foreach (self::EXPECTED_TRIGGERS as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$trigger}`");
        }

        $dropOrder = [
            'activity_retention_candidates',
            'activity_retention_requests',
            'activity_retention_holds',
            'activity_retention_policies',
            'activity_admin_journals',
            'activity_event_projections',
        ];

        foreach ($dropOrder as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * @return array<int, string>
     */
    public static function listTriggers(): array
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $rows = DB::select(
                'SELECT TRIGGER_NAME AS name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()'
            );
            return array_values(array_map(static fn (object $r): string => (string) $r->name, $rows));
        }

        if ($driver === 'sqlite') {
            $rows = DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger'");
            return array_values(array_map(static fn (object $r): string => (string) $r->name, $rows));
        }

        return [];
    }
}
