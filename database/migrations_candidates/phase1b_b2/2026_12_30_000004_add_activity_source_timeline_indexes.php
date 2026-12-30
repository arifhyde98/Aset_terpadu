<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KANDIDAT MIGRASI TAHAP 1B PAKET B2 (BUKAN MIGRASI OTOMATIS).
 *
 * Kandidat indeks timeline non-redundan pada tabel sumber.
 * Hanya dipasang pada eksperimen benchmark/uji terisolasi sesuai hasil kajian B2.4.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activities')) {
            $this->ensureIndex('activities', 'idx_act_created_at', ['created_at']);
            $this->ensureIndex('activities', 'idx_act_mod_key_id_created', ['module_key', 'module_id', 'created_at']);
        }

        if (Schema::hasTable('audit_logs')) {
            $this->ensureIndex('audit_logs', 'idx_audit_created_at', ['created_at']);
        }
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function ensureIndex(string $table, string $indexName, array $columns): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $exists = DB::selectOne(
                'SELECT COUNT(*) AS cnt FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
                [$table, $indexName]
            );
            if ((int) ($exists->cnt ?? 0) > 0) {
                return;
            }
            $colSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns));
            DB::statement("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$colSql}), ALGORITHM=INPLACE, LOCK=NONE");
            return;
        }

        if ($driver === 'sqlite') {
            $colSql = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $columns));
            DB::statement("CREATE INDEX IF NOT EXISTS \"{$indexName}\" ON \"{$table}\" ({$colSql})");
        }
    }

    public function down(): void
    {
        // Tidak menjatuhkan indeks otomatis; penghapusan hanya lewat prosedur pemulihan terukur.
    }
};
