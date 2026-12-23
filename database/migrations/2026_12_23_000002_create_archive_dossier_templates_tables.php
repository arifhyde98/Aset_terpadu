<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Paket A6.2 — Templat Berkas Kegiatan (Idempoten & Independen).
     *
     * Menyimpan daftar templat persyaratan dokumen per unit pengelola arsip.
     * Pembuatan Berkas Kegiatan dari templat menyalin snapshot persyaratan ke
     * archive_dossier_entries sehingga perubahan/penonaktifan templat tidak
     * pernah memengaruhi berkas kegiatan yang sudah dibuat.
     *
     * Tidak ada kolom atau relasi terhadap katalog khusus (BPKB, Sertifikat Tanah,
     * Surat Penyerahan) maupun dokumen aktual (archive_items).
     */
    public function up(): void
    {
        if (! Schema::hasTable('archive_dossier_templates')) {
            Schema::create('archive_dossier_templates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_id')
                    ->constrained('archive_units')
                    ->restrictOnDelete();
                $table->string('kode', 64);
                $table->string('nama', 255);
                $table->text('deskripsi')->nullable();
                $table->boolean('active')->default(true);
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->foreignId('updated_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->foreignId('deactivated_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('deactivated_at')->nullable();
                $table->unsignedInteger('lock_version')->default(1);
                $table->timestamps();

                $table->unique(['unit_id', 'kode'], 'archive_dossier_templates_unit_kode_unique');
                $table->index(['unit_id', 'active', 'nama'], 'archive_dossier_templates_unit_active_nama_idx');
            });
        }

        if (! Schema::hasTable('archive_dossier_template_items')) {
            Schema::create('archive_dossier_template_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('template_id')
                    ->constrained('archive_dossier_templates')
                    ->cascadeOnDelete();
                $table->string('expected_label', 255);
                $table->boolean('required')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['template_id', 'sort_order', 'id'], 'archive_dossier_template_items_order_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_dossier_template_items');
        Schema::dropIfExists('archive_dossier_templates');
    }
};
