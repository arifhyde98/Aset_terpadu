<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Perluasan non-destruktif pada archive_loans (tanpa menebak arti tanggal_kembali lama)
        if (Schema::hasTable('archive_loans')) {
            Schema::table('archive_loans', function (Blueprint $table) {
                if (! Schema::hasColumn('archive_loans', 'due_on')) {
                    $table->date('due_on')->nullable()->after('tanggal_kembali');
                }
                if (! Schema::hasColumn('archive_loans', 'returned_at')) {
                    $table->timestamp('returned_at')->nullable()->after('due_on');
                }
                if (! Schema::hasColumn('archive_loans', 'returned_by')) {
                    $table->foreignId('returned_by')->nullable()->after('returned_at')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('archive_loans', 'return_condition')) {
                    $table->string('return_condition', 50)->nullable()->after('returned_by');
                }
            });

            Schema::table('archive_loans', function (Blueprint $table) {
                $table->index(['archive_item_id', 'jenis_layanan', 'status_persetujuan'], 'archive_loans_item_type_status_idx');
                $table->index(['status_persetujuan', 'due_on'], 'archive_loans_status_due_idx');
            });
        }

        // 2. Tabel riwayat perpindahan lokasi fisik arsip
        if (! Schema::hasTable('archive_movements')) {
            Schema::create('archive_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('archive_item_id')->constrained('archive_items')->restrictOnDelete();
                $table->foreignId('from_box_id')->constrained('archive_boxes')->restrictOnDelete();
                $table->foreignId('to_box_id')->constrained('archive_boxes')->restrictOnDelete();
                $table->foreignId('from_folder_id')->nullable()->constrained('archive_folders')->restrictOnDelete();
                $table->foreignId('to_folder_id')->nullable()->constrained('archive_folders')->restrictOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('moved_at');
                $table->text('reason');
                $table->timestamps();

                $table->index(['archive_item_id', 'moved_at'], 'archive_movements_item_moved_idx');
            });
        }

        // 3. Tabel arsip keluar & pemulihan (menyimpan snapshot lokasi, tidak menghapus dokumen)
        if (! Schema::hasTable('archive_exits')) {
            Schema::create('archive_exits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('archive_item_id')->constrained('archive_items')->restrictOnDelete();
                $table->text('reason');
                $table->json('location_snapshot')->nullable();
                $table->timestamp('exited_at');
                $table->foreignId('exited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('restored_at')->nullable();
                $table->foreignId('restored_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['archive_item_id', 'restored_at'], 'archive_exits_item_restored_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_exits');
        Schema::dropIfExists('archive_movements');
    }
};
