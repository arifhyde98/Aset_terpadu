<?php

namespace App\Services\Elabel\Dynamic;

use Illuminate\Support\Facades\Schema;

/**
 * Pemeriksa kesiapan struktur database terpusat untuk Modul Manajemen Arsip Bidang.
 *
 * Memisahkan prasyarat persiapan unit (A2) dari prasyarat aktivasi & operasional penuh (A2-A5)
 * agar tidak terjadi HTTP 500 atau aktivasi prematur pada skema parsial.
 */
class ArchiveSchemaReadiness
{
    /**
     * Tabel minimum untuk persiapan unit (buat unit, ubah unit, tugaskan anggota).
     *
     * @var array<int, string>
     */
    public const PREPARATION_TABLES = [
        'archive_units',
        'archive_unit_users',
        'archive_events',
    ];

    /**
     * Seluruh tabel yang wajib ada sebelum unit diaktivasi atau dioperasikan.
     *
     * @var array<int, string>
     */
    public const OPERATIONAL_TABLES = [
        'archive_units',
        'archive_unit_users',
        'archive_events',
        'archive_type_versions',
        'archive_rooms',
        'archive_racks',
        'archive_folders',
        'archive_storage_settings',
        'archive_item_grants',
        'archive_movements',
        'archive_exits',
    ];

    /**
     * Kolom tambahan A3-A5 yang wajib tersedia pada tabel inti sebelum aktivasi & operasional.
     *
     * @var array<string, array<int, string>>
     */
    public const OPERATIONAL_COLUMNS = [
        'archive_types' => ['unit_id'],
        'archive_boxes' => ['unit_id', 'rack_id', 'shelf_no', 'active'],
        'archive_items' => [
            'unit_id',
            'register_no',
            'type_version_id',
            'folder_id',
            'medium',
            'access_level',
            'lifecycle',
            'registered_at',
            'lock_version',
        ],
        'archive_attachments' => [
            'kind',
            'logical_key',
            'version',
            'disk',
            'checksum',
            'verified_at',
        ],
        'archive_loans' => [
            'due_on',
            'returned_at',
            'returned_by',
            'return_condition',
        ],
    ];

    /**
     * Tabel dan kolom khusus sub-fitur Berkas Kegiatan (A6.1).
     * Dipisahkan dari prasyarat A0-A5 agar ketiadaan skema A6.1 tidak mengganggu A0-A5.
     *
     * @var array<int, string>
     */
    public const DOSSIER_TABLES = [
        'archive_dossiers',
        'archive_dossier_entries',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    public const DOSSIER_COLUMNS = [
        'archive_dossiers' => [
            'unit_id',
            'kode',
            'nama',
            'tahun',
            'keterangan',
            'responsible_user_id',
            'status',
            'access_level',
            'created_by',
            'closed_by',
            'closed_at',
            'lock_version',
        ],
        'archive_dossier_entries' => [
            'dossier_id',
            'archive_item_id',
            'expected_label',
            'required',
            'sort_order',
            'created_by',
        ],
    ];

    /**
     * Tabel dan kolom khusus sub-fitur Templat Berkas Kegiatan (A6.2).
     * Dipisahkan dari prasyarat A0-A6.1 agar ketiadaan skema A6.2 tidak mengganggu A0-A6.1.
     *
     * @var array<int, string>
     */
    public const DOSSIER_TEMPLATE_TABLES = [
        'archive_dossier_templates',
        'archive_dossier_template_items',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    public const DOSSIER_TEMPLATE_COLUMNS = [
        'archive_dossier_templates' => [
            'unit_id',
            'kode',
            'nama',
            'deskripsi',
            'active',
            'created_by',
            'updated_by',
            'deactivated_by',
            'deactivated_at',
            'lock_version',
        ],
        'archive_dossier_template_items' => [
            'template_id',
            'expected_label',
            'required',
            'sort_order',
        ],
    ];

    /**
     * Tabel dan kolom khusus sub-fitur Stock Opname (A6.3).
     * Dipisahkan dari prasyarat A0-A6.2 agar ketiadaan skema A6.3 tidak mengganggu modul sebelumnya.
     *
     * @var array<int, string>
     */
    public const INVENTORY_TABLES = [
        'archive_inventories',
        'archive_inventory_lines',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    public const INVENTORY_COLUMNS = [
        'archive_inventories' => [
            'unit_id',
            'archive_box_id',
            'kode',
            'state',
            'active_box_id',
            'expected_box_snapshot',
            'notes',
            'closing_notes',
            'box_drift_acknowledged_at',
            'box_drift_acknowledged_by',
            'box_drift_reviewed_item_ids',
            'scope_reviews',
            'started_by',
            'started_at',
            'closed_by',
            'closed_at',
            'lock_version',
        ],
        'archive_inventory_lines' => [
            'inventory_id',
            'archive_item_id',
            'line_type',
            'expected_location',
            'result',
            'notes',
            'actual_box_id',
            'actual_location_note',
            'active_loan_id',
            'observed_at',
            'actor_id',
            'review_acknowledged_at',
            'reviewed_state',
            'result_history',
        ],
    ];

    /**
     * Tabel dan kolom khusus sub-fitur Batch & Impor Massal (A7.1).
     * Dipisahkan dari prasyarat A0-A6.3 agar ketiadaan skema A7.1 tidak mengganggu modul sebelumnya.
     *
     * @var array<int, string>
     */
    public const BATCH_TABLES = [
        'archive_batches',
        'archive_batch_rows',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    public const BATCH_COLUMNS = [
        'archive_batches' => [
            'unit_id',
            'actor_id',
            'archive_type_id',
            'archive_type_version_id',
            'kind',
            'kode',
            'source_filename',
            'source_path',
            'source_checksum',
            'idempotency_key',
            'payload_meta',
            'result_path',
            'result_checksum',
            'state',
            'total_rows',
            'valid_rows',
            'invalid_rows',
            'processed_rows',
            'committed_at',
            'expires_at',
            'lock_version',
        ],
        'archive_batch_rows' => [
            'batch_id',
            'row_no',
            'raw_payload',
            'normalized_payload',
            'errors',
            'archive_item_id',
            'state',
        ],
    ];

    /**
     * Tabel dan kolom khusus sub-fitur Retensi & Penyusutan JRA (A8).
     *
     * @var array<int, string>
     */
    public const RETENTION_TABLES = [
        'archive_retention_rules',
        'archive_retention_reviews',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    public const RETENTION_COLUMNS = [
        'archive_retention_rules' => [
            'unit_id',
            'archive_type_id',
            'version',
            'basis',
            'trigger_event',
            'active_months',
            'inactive_months',
            'final_disposition',
            'notes',
            'approved_by',
            'approved_at',
            'created_by',
        ],
        'archive_retention_reviews' => [
            'unit_id',
            'archive_item_id',
            'rule_id',
            'trigger_date',
            'inactive_on',
            'due_on',
            'status',
            'hold_reason',
            'held_by',
            'held_at',
            'decision',
            'decision_notes',
            'decided_by',
            'decided_at',
            'evidence_path',
            'evidence_name',
            'lock_version',
        ],
    ];

    /**
     * Memoisasi request-scoped untuk menghindari pengulangan kueri skema
     * dalam satu permintaan HTTP (tidak pernah di-cache secara permanen).
     *
     * @var array<string, mixed>
     */
    private array $memoized = [];

    private ?int $memoizedRequestId = null;

    /**
     * Daftar tabel persiapan yang belum tersedia.
     *
     * @return array<int, string>
     */
    public function missingForPreparation(): array
    {
        $this->ensureFreshForCurrentRequest();

        if (array_key_exists('missing_preparation', $this->memoized)) {
            return $this->memoized['missing_preparation'];
        }

        $tables = $this->currentTables();
        $missing = [];
        foreach (self::PREPARATION_TABLES as $table) {
            if (! isset($tables[$table])) {
                $missing[] = $table;
            }
        }

        return $this->memoized['missing_preparation'] = $missing;
    }

    public function isPreparationReady(): bool
    {
        return empty($this->missingForPreparation());
    }

    /**
     * Daftar tabel atau kolom operasional (A2-A5) yang belum tersedia.
     *
     * @return array<int, string>
     */
    public function missingForOperation(): array
    {
        $this->ensureFreshForCurrentRequest();

        if (array_key_exists('missing_operation', $this->memoized)) {
            return $this->memoized['missing_operation'];
        }

        $tables = $this->currentTables();
        $missing = [];

        foreach (self::OPERATIONAL_TABLES as $table) {
            if (! isset($tables[$table])) {
                $missing[] = $table;
            }
        }

        foreach (self::OPERATIONAL_COLUMNS as $table => $columns) {
            if (! isset($tables[$table])) {
                $missing[] = $table;

                continue;
            }

            $existingColumns = array_flip(Schema::getColumnListing($table));
            foreach ($columns as $column) {
                if (! isset($existingColumns[$column])) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        return $this->memoized['missing_operation'] = array_values(array_unique($missing));
    }

    public function isOperationalReady(): bool
    {
        return empty($this->missingForOperation());
    }

    /**
     * Daftar tabel atau kolom Berkas Kegiatan (A6.1) yang belum tersedia.
     *
     * @return array<int, string>
     */
    public function missingForDossier(): array
    {
        $this->ensureFreshForCurrentRequest();

        if (array_key_exists('missing_dossier', $this->memoized)) {
            return $this->memoized['missing_dossier'];
        }

        $tables = $this->currentTables();
        $missing = [];

        foreach (self::DOSSIER_TABLES as $table) {
            if (! isset($tables[$table])) {
                $missing[] = $table;
            }
        }

        foreach (self::DOSSIER_COLUMNS as $table => $columns) {
            if (! isset($tables[$table])) {
                $missing[] = $table;

                continue;
            }

            $existingColumns = array_flip(Schema::getColumnListing($table));
            foreach ($columns as $column) {
                if (! isset($existingColumns[$column])) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        return $this->memoized['missing_dossier'] = array_values(array_unique($missing));
    }

    public function isDossierReady(): bool
    {
        return $this->isOperationalReady() && empty($this->missingForDossier());
    }

    /**
     * Daftar tabel atau kolom Templat Berkas Kegiatan (A6.2) yang belum tersedia.
     *
     * @return array<int, string>
     */
    public function missingForDossierTemplate(): array
    {
        $this->ensureFreshForCurrentRequest();

        if (array_key_exists('missing_dossier_template', $this->memoized)) {
            return $this->memoized['missing_dossier_template'];
        }

        $tables = $this->currentTables();
        $missing = [];

        foreach (self::DOSSIER_TEMPLATE_TABLES as $table) {
            if (! isset($tables[$table])) {
                $missing[] = $table;
            }
        }

        foreach (self::DOSSIER_TEMPLATE_COLUMNS as $table => $columns) {
            if (! isset($tables[$table])) {
                $missing[] = $table;

                continue;
            }

            $existingColumns = array_flip(Schema::getColumnListing($table));
            foreach ($columns as $column) {
                if (! isset($existingColumns[$column])) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        return $this->memoized['missing_dossier_template'] = array_values(array_unique($missing));
    }

    public function isDossierTemplateReady(): bool
    {
        return $this->isDossierReady() && empty($this->missingForDossierTemplate());
    }

    /**
     * Daftar tabel atau kolom Stock Opname (A6.3) yang belum tersedia.
     *
     * @return array<int, string>
     */
    public function missingForInventory(): array
    {
        $this->ensureFreshForCurrentRequest();

        if (array_key_exists('missing_inventory', $this->memoized)) {
            return $this->memoized['missing_inventory'];
        }

        $tables = $this->currentTables();
        $missing = [];

        foreach (self::INVENTORY_TABLES as $table) {
            if (! isset($tables[$table])) {
                $missing[] = $table;
            }
        }

        foreach (self::INVENTORY_COLUMNS as $table => $columns) {
            if (! isset($tables[$table])) {
                $missing[] = $table;

                continue;
            }

            $existingColumns = array_flip(Schema::getColumnListing($table));
            foreach ($columns as $column) {
                if (! isset($existingColumns[$column])) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        return $this->memoized['missing_inventory'] = array_values(array_unique($missing));
    }

    public function isInventoryReady(): bool
    {
        return $this->isOperationalReady() && empty($this->missingForInventory());
    }

    /**
     * Daftar tabel atau kolom Batch & Impor Massal (A7.1) yang belum tersedia.
     *
     * @return array<int, string>
     */
    public function missingForBatch(): array
    {
        $this->ensureFreshForCurrentRequest();

        if (array_key_exists('missing_batch', $this->memoized)) {
            return $this->memoized['missing_batch'];
        }

        $tables = $this->currentTables();
        $missing = [];

        foreach (self::BATCH_TABLES as $table) {
            if (! isset($tables[$table])) {
                $missing[] = $table;
            }
        }

        foreach (self::BATCH_COLUMNS as $table => $columns) {
            if (! isset($tables[$table])) {
                $missing[] = $table;

                continue;
            }

            $existingColumns = array_flip(Schema::getColumnListing($table));
            foreach ($columns as $column) {
                if (! isset($existingColumns[$column])) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        return $this->memoized['missing_batch'] = array_values(array_unique($missing));
    }

    public function isBatchReady(): bool
    {
        return $this->isOperationalReady() && empty($this->missingForBatch());
    }

    /**
     * Daftar tabel atau kolom Retensi & Penyusutan JRA (A8) yang belum tersedia.
     *
     * @return array<int, string>
     */
    public function missingForRetention(): array
    {
        $this->ensureFreshForCurrentRequest();

        if (array_key_exists('missing_retention', $this->memoized)) {
            return $this->memoized['missing_retention'];
        }

        $tables = $this->currentTables();
        $missing = [];

        foreach (self::RETENTION_TABLES as $table) {
            if (! isset($tables[$table])) {
                $missing[] = $table;
            }
        }

        foreach (self::RETENTION_COLUMNS as $table => $columns) {
            if (! isset($tables[$table])) {
                $missing[] = $table;

                continue;
            }

            $existingColumns = array_flip(Schema::getColumnListing($table));
            foreach ($columns as $column) {
                if (! isset($existingColumns[$column])) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        return $this->memoized['missing_retention'] = array_values(array_unique($missing));
    }

    public function isRetentionReady(): bool
    {
        return $this->isOperationalReady() && empty($this->missingForRetention());
    }

    public function flushMemoized(): void
    {
        $this->memoized = [];
        $this->memoizedRequestId = null;
    }

    /**
     * @return array<string, int>
     */
    private function currentTables(): array
    {
        if (array_key_exists('tables', $this->memoized)) {
            return $this->memoized['tables'];
        }

        $tableNames = Schema::getTableListing(null, false);

        return $this->memoized['tables'] = array_flip($tableNames);
    }

    private function ensureFreshForCurrentRequest(): void
    {
        $currentRequestId = app()->bound('request') ? spl_object_id(app('request')) : 0;

        if ($this->memoizedRequestId !== $currentRequestId) {
            $this->memoized = [];
            $this->memoizedRequestId = $currentRequestId;
        }
    }
}
