<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('archive_dossiers')) {
            Schema::create('archive_dossiers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_id')->constrained('archive_units')->restrictOnDelete();
                $table->string('kode', 50);
                $table->string('nama', 255);
                $table->unsignedSmallInteger('tahun');
                $table->text('keterangan')->nullable();
                $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 50)->default('draf');
                $table->string('access_level', 50)->default('internal');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->unsignedInteger('lock_version')->default(1);
                $table->timestamps();

                $table->unique(['unit_id', 'kode'], 'archive_dossiers_unit_kode_unique');
                $table->index(['unit_id', 'tahun', 'status'], 'archive_dossiers_unit_tahun_status_idx');
                $table->index(['unit_id', 'status', 'id'], 'archive_dossiers_unit_status_id_idx');
                $table->index('responsible_user_id', 'archive_dossiers_responsible_idx');
            });
        }

        if (! Schema::hasTable('archive_dossier_entries')) {
            Schema::create('archive_dossier_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('dossier_id')->constrained('archive_dossiers')->restrictOnDelete();
                $table->foreignId('archive_item_id')->nullable()->constrained('archive_items')->restrictOnDelete();
                $table->string('expected_label', 255);
                $table->boolean('required')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['dossier_id', 'archive_item_id'], 'archive_dossier_entries_dossier_item_unique');
                $table->index(['dossier_id', 'sort_order', 'id'], 'archive_dossier_entries_dossier_sort_idx');
                $table->index('archive_item_id', 'archive_dossier_entries_item_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_dossier_entries');
        Schema::dropIfExists('archive_dossiers');
    }
};
