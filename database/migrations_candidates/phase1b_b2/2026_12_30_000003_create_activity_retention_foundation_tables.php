<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KANDIDAT MIGRASI TAHAP 1B PAKET B2 (BUKAN MIGRASI OTOMATIS).
 *
 * Fondasi tabel retensi dan penahanan riwayat (tanpa endpoint, tanpa jadwal, tanpa penghapusan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('activity_retention_policies')) {
            Schema::create('activity_retention_policies', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('policy_code', 64);
                $table->unsignedInteger('version')->default(1);
                $table->string('name', 255);
                $table->string('module_key', 32)->default('all');
                $table->unsignedInteger('retention_days')->nullable();
                $table->string('timezone', 64)->default('Asia/Makassar');
                $table->boolean('is_active')->default(false);
                $table->text('legal_basis_reference')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->dateTime('effective_at')->nullable();
                $table->timestamps();

                $table->unique(['policy_code', 'version'], 'uq_arp_code_version');
                $table->index(['module_key', 'is_active'], 'idx_arp_module_active');
            });
        }

        if (!Schema::hasTable('activity_retention_holds')) {
            Schema::create('activity_retention_holds', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('hold_code', 64)->unique('uq_arh_hold_code');
                $table->string('scope_type', 32); // global | module | opd | record
                $table->string('module_key', 32)->nullable();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->string('source_table', 32)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('reason', 500);
                $table->string('status', 32)->default('active'); // active | released | unknown
                $table->unsignedBigInteger('placed_by')->nullable();
                $table->unsignedBigInteger('released_by')->nullable();
                $table->dateTime('placed_at');
                $table->dateTime('released_at')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'scope_type'], 'idx_arh_status_scope');
                $table->index(['source_table', 'source_id'], 'idx_arh_source_ref');
                $table->index(['module_key', 'opd_id'], 'idx_arh_module_opd');
            });
        }

        if (!Schema::hasTable('activity_retention_requests')) {
            Schema::create('activity_retention_requests', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->char('request_uuid', 36)->unique('uq_arr_request_uuid');
                $table->unsignedBigInteger('policy_id');
                $table->unsignedInteger('policy_version');
                $table->string('module_key', 32)->default('all');
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->dateTime('cutoff_at')->nullable();
                $table->string('cutoff_timezone', 64)->default('Asia/Makassar');
                $table->string('status', 32)->default('draft'); // draft | pending_approval | approved | rejected | cancelled
                $table->unsignedBigInteger('requested_by');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->unsignedBigInteger('rejected_by')->nullable();
                $table->text('request_notes')->nullable();
                $table->text('decision_notes')->nullable();
                $table->dateTime('requested_at');
                $table->dateTime('decided_at')->nullable();
                $table->timestamps();

                $table->foreign('policy_id', 'fk_arr_policy_id')
                    ->references('id')
                    ->on('activity_retention_policies')
                    ->onDelete('restrict');
                $table->index(['status', 'cutoff_at'], 'idx_arr_status_cutoff');
                $table->index(['module_key', 'opd_id'], 'idx_arr_module_opd');
            });
        }

        if (!Schema::hasTable('activity_retention_candidates')) {
            Schema::create('activity_retention_candidates', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('request_id');
                $table->string('source_table', 64);
                $table->unsignedBigInteger('source_id');
                $table->string('module_key', 32)->nullable();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->dateTime('source_created_at')->nullable();
                $table->string('eligibility_status', 32); // candidate | protected | ineligible
                $table->string('exclusion_reason', 64)->nullable();
                $table->dateTime('evaluated_at');

                $table->foreign('request_id', 'fk_arc_request_id')
                    ->references('id')
                    ->on('activity_retention_requests')
                    ->onDelete('restrict');
                $table->unique(['request_id', 'source_table', 'source_id'], 'uq_arc_request_source');
                $table->index(['eligibility_status', 'exclusion_reason'], 'idx_arc_status_reason');
            });
        }

        $this->installRetentionGuardTriggers();
    }

    public function installRetentionGuardTriggers(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arr_maker_checker_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arr_maker_checker_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arc_block_journal_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arc_block_journal_update');

            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arr_maker_checker_insert
BEFORE INSERT ON activity_retention_requests
FOR EACH ROW
BEGIN
    IF NEW.approved_by IS NOT NULL AND NEW.approved_by = NEW.requested_by THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Maker-checker violation: approved_by tidak boleh sama dengan requested_by';
    END IF;
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arr_maker_checker_update
BEFORE UPDATE ON activity_retention_requests
FOR EACH ROW
BEGIN
    IF NEW.approved_by IS NOT NULL AND NEW.approved_by = NEW.requested_by THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Maker-checker violation: approved_by tidak boleh sama dengan requested_by';
    END IF;
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arc_block_journal_insert
BEFORE INSERT ON activity_retention_candidates
FOR EACH ROW
BEGIN
    IF LOWER(TRIM(NEW.source_table)) = 'activity_admin_journals' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'activity_admin_journals dikecualikan permanen dari kandidat retensi';
    END IF;
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arc_block_journal_update
BEFORE UPDATE ON activity_retention_candidates
FOR EACH ROW
BEGIN
    IF LOWER(TRIM(NEW.source_table)) = 'activity_admin_journals' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'activity_admin_journals dikecualikan permanen dari kandidat retensi';
    END IF;
END
SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arr_maker_checker_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arr_maker_checker_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arc_block_journal_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_arc_block_journal_update');

            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arr_maker_checker_insert
BEFORE INSERT ON activity_retention_requests
WHEN NEW.approved_by IS NOT NULL AND NEW.approved_by = NEW.requested_by
BEGIN
    SELECT RAISE(ABORT, 'Maker-checker violation: approved_by tidak boleh sama dengan requested_by');
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arr_maker_checker_update
BEFORE UPDATE ON activity_retention_requests
WHEN NEW.approved_by IS NOT NULL AND NEW.approved_by = NEW.requested_by
BEGIN
    SELECT RAISE(ABORT, 'Maker-checker violation: approved_by tidak boleh sama dengan requested_by');
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arc_block_journal_insert
BEFORE INSERT ON activity_retention_candidates
WHEN LOWER(TRIM(NEW.source_table)) = 'activity_admin_journals'
BEGIN
    SELECT RAISE(ABORT, 'activity_admin_journals dikecualikan permanen dari kandidat retensi');
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_arc_block_journal_update
BEFORE UPDATE ON activity_retention_candidates
WHEN LOWER(TRIM(NEW.source_table)) = 'activity_admin_journals'
BEGIN
    SELECT RAISE(ABORT, 'activity_admin_journals dikecualikan permanen dari kandidat retensi');
END
SQL);
        }
    }

    public function down(): void
    {
        // Sengaja tidak menjatuhkan tabel fondasi retensi otomatis.
    }
};
