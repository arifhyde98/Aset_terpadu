<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Migrasi penguatan hasil audit Modul Pemanfaatan BMD (P1-02, P1-05, P1-06, P2-01).
     * Murni aditif hanya pada tabel pemanfaatan_* tanpa menyentuh tabel modul lain.
     */
    public function up(): void
    {
        if (Schema::hasTable('pemanfaatan_bmd')) {
            Schema::table('pemanfaatan_bmd', function (Blueprint $table) {
                if (!Schema::hasColumn('pemanfaatan_bmd', 'tanggal_permohonan_perpanjangan')) {
                    $table->date('tanggal_permohonan_perpanjangan')->nullable()->after('parent_id');
                }
                if (!Schema::hasColumn('pemanfaatan_bmd', 'alasan_perpanjangan')) {
                    $table->text('alasan_perpanjangan')->nullable()->after('tanggal_permohonan_perpanjangan');
                }
                if (!Schema::hasColumn('pemanfaatan_bmd', 'alasan_koreksi')) {
                    $table->text('alasan_koreksi')->nullable()->after('catatan_pengakhiran');
                }
                if (!Schema::hasColumn('pemanfaatan_bmd', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('alasan_koreksi');
                }
                if (!Schema::hasColumn('pemanfaatan_bmd', 'cancelled_by')) {
                    $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancelled_at');
                }
                if (!Schema::hasColumn('pemanfaatan_bmd', 'cancel_reason')) {
                    $table->text('cancel_reason')->nullable()->after('cancelled_by');
                }
            });
        }

        if (Schema::hasTable('pemanfaatan_pembayaran')) {
            Schema::table('pemanfaatan_pembayaran', function (Blueprint $table) {
                if (!Schema::hasColumn('pemanfaatan_pembayaran', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('verified_at')->index();
                }
                if (!Schema::hasColumn('pemanfaatan_pembayaran', 'cancelled_by')) {
                    $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancelled_at');
                }
                if (!Schema::hasColumn('pemanfaatan_pembayaran', 'cancel_reason')) {
                    $table->text('cancel_reason')->nullable()->after('cancelled_by');
                }
            });
        }

        // P2-01: Tabel counter atomik untuk alokasi kode_pemanfaatan aman konkurensi
        if (!Schema::hasTable('pemanfaatan_sequences')) {
            Schema::create('pemanfaatan_sequences', function (Blueprint $table) {
                $table->string('prefix', 60)->primary();
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pemanfaatan_sequences');

        if (Schema::hasTable('pemanfaatan_pembayaran')) {
            Schema::table('pemanfaatan_pembayaran', function (Blueprint $table) {
                foreach (['cancel_reason', 'cancelled_by', 'cancelled_at'] as $col) {
                    if (Schema::hasColumn('pemanfaatan_pembayaran', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('pemanfaatan_bmd')) {
            Schema::table('pemanfaatan_bmd', function (Blueprint $table) {
                foreach (['cancel_reason', 'cancelled_by', 'cancelled_at', 'alasan_koreksi', 'alasan_perpanjangan', 'tanggal_permohonan_perpanjangan'] as $col) {
                    if (Schema::hasColumn('pemanfaatan_bmd', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
