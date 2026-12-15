<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive-only migration untuk memperluas peminjaman fisik BPKB
     * dan retensi riwayat restore pada BPKB Keluar (zero-downtime production safe).
     */
    public function up(): void
    {
        if (Schema::hasTable('elabel_loans')) {
            Schema::table('elabel_loans', function (Blueprint $table) {
                if (!Schema::hasColumn('elabel_loans', 'loan_type')) {
                    $table->string('loan_type', 20)->default('scan_digital')->after('bpkb_id')->index();
                }
                if (!Schema::hasColumn('elabel_loans', 'tanggal_pinjam')) {
                    $table->date('tanggal_pinjam')->nullable()->after('requested_at');
                }
                if (!Schema::hasColumn('elabel_loans', 'tanggal_rencana_kembali')) {
                    $table->date('tanggal_rencana_kembali')->nullable()->after('tanggal_pinjam');
                }
                if (!Schema::hasColumn('elabel_loans', 'tanggal_kembali_aktual')) {
                    $table->dateTime('tanggal_kembali_aktual')->nullable()->after('tanggal_rencana_kembali');
                }
                if (!Schema::hasColumn('elabel_loans', 'returned_by')) {
                    $table->unsignedBigInteger('returned_by')->nullable()->after('approved_at')->index();
                }
                if (!Schema::hasColumn('elabel_loans', 'return_note')) {
                    $table->string('return_note', 255)->nullable()->after('note');
                }
                if (!Schema::hasColumn('elabel_loans', 'ba_pinjam_path')) {
                    $table->string('ba_pinjam_path', 255)->nullable()->after('return_note');
                }
                if (!Schema::hasColumn('elabel_loans', 'ba_kembali_path')) {
                    $table->string('ba_kembali_path', 255)->nullable()->after('ba_pinjam_path');
                }
            });
        }

        if (Schema::hasTable('elabel_bpkb_deletes')) {
            Schema::table('elabel_bpkb_deletes', function (Blueprint $table) {
                if (!Schema::hasColumn('elabel_bpkb_deletes', 'restored_at')) {
                    $table->dateTime('restored_at')->nullable()->after('support_doc_path')->index();
                }
                if (!Schema::hasColumn('elabel_bpkb_deletes', 'restored_by')) {
                    $table->unsignedBigInteger('restored_by')->nullable()->after('restored_at')->index();
                }
                if (!Schema::hasColumn('elabel_bpkb_deletes', 'restore_note')) {
                    $table->string('restore_note', 255)->nullable()->after('restored_by');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('elabel_loans')) {
            Schema::table('elabel_loans', function (Blueprint $table) {
                $columns = array_values(array_filter([
                    Schema::hasColumn('elabel_loans', 'loan_type') ? 'loan_type' : null,
                    Schema::hasColumn('elabel_loans', 'tanggal_pinjam') ? 'tanggal_pinjam' : null,
                    Schema::hasColumn('elabel_loans', 'tanggal_rencana_kembali') ? 'tanggal_rencana_kembali' : null,
                    Schema::hasColumn('elabel_loans', 'tanggal_kembali_aktual') ? 'tanggal_kembali_aktual' : null,
                    Schema::hasColumn('elabel_loans', 'returned_by') ? 'returned_by' : null,
                    Schema::hasColumn('elabel_loans', 'return_note') ? 'return_note' : null,
                    Schema::hasColumn('elabel_loans', 'ba_pinjam_path') ? 'ba_pinjam_path' : null,
                    Schema::hasColumn('elabel_loans', 'ba_kembali_path') ? 'ba_kembali_path' : null,
                ]));

                if (!empty($columns)) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('elabel_bpkb_deletes')) {
            Schema::table('elabel_bpkb_deletes', function (Blueprint $table) {
                $columns = array_values(array_filter([
                    Schema::hasColumn('elabel_bpkb_deletes', 'restored_at') ? 'restored_at' : null,
                    Schema::hasColumn('elabel_bpkb_deletes', 'restored_by') ? 'restored_by' : null,
                    Schema::hasColumn('elabel_bpkb_deletes', 'restore_note') ? 'restore_note' : null,
                ]));

                if (!empty($columns)) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
