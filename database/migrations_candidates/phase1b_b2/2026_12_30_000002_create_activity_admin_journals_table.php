<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KANDIDAT MIGRASI TAHAP 1B PAKET B2 (BUKAN MIGRASI OTOMATIS).
 *
 * Jurnal administratif append-only terpisah dari pembersihan riwayat biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('activity_admin_journals')) {
            Schema::create('activity_admin_journals', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->char('journal_uuid', 36)->unique('uq_aaj_journal_uuid');
                $table->unsignedBigInteger('sequence_no')->unique('uq_aaj_sequence_no');
                $table->char('correlation_id', 36)->nullable()->index('idx_aaj_correlation_id');

                $table->string('event_type', 64)->index('idx_aaj_event_type');
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name', 255)->nullable();
                $table->string('actor_role', 64)->nullable();
                $table->unsignedBigInteger('actor_opd_id')->nullable();
                $table->string('actor_opd_name', 255)->nullable();
                $table->string('actor_type', 32)->default('user');

                $table->string('target_type', 64)->nullable();
                $table->string('target_id', 64)->nullable();
                $table->string('summary', 500);
                $table->longText('metadata')->nullable();

                $table->char('prev_hash', 64);
                $table->char('entry_hash', 64)->unique('uq_aaj_entry_hash');

                $table->boolean('is_retention_exempt')->default(true);
                $table->dateTime('recorded_at')->index('idx_aaj_recorded_at');
            });
        }

        $this->installAppendOnlyTriggers();
    }

    public function installAppendOnlyTriggers(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_aaj_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_aaj_block_delete');
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_aaj_block_update
BEFORE UPDATE ON activity_admin_journals
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'activity_admin_journals bersifat append-only: operasi UPDATE dilarang';
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_aaj_block_delete
BEFORE DELETE ON activity_admin_journals
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'activity_admin_journals bersifat append-only: operasi DELETE dilarang';
END
SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_aaj_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_aaj_block_delete');
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_aaj_block_update
BEFORE UPDATE ON activity_admin_journals
BEGIN
    SELECT RAISE(ABORT, 'activity_admin_journals bersifat append-only: operasi UPDATE dilarang');
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_aaj_block_delete
BEFORE DELETE ON activity_admin_journals
BEGIN
    SELECT RAISE(ABORT, 'activity_admin_journals bersifat append-only: operasi DELETE dilarang');
END
SQL);
        }
    }

    public function down(): void
    {
        // Sengaja tidak menjatuhkan jurnal administratif atau trigger proteksi otomatis.
    }
};
