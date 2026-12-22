<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Perluasan non-destruktif pada archive_items
        if (Schema::hasTable('archive_items')) {
            Schema::table('archive_items', function (Blueprint $table) {
                if (! Schema::hasColumn('archive_items', 'register_no')) {
                    $table->string('register_no', 100)->nullable()->after('unit_id');
                }
                if (! Schema::hasColumn('archive_items', 'type_version_id')) {
                    $table->foreignId('type_version_id')->nullable()->after('archive_type_id')->constrained('archive_type_versions')->restrictOnDelete();
                }
                if (! Schema::hasColumn('archive_items', 'folder_id')) {
                    $table->foreignId('folder_id')->nullable()->after('archive_box_id')->constrained('archive_folders')->restrictOnDelete();
                }
                if (! Schema::hasColumn('archive_items', 'medium')) {
                    $table->string('medium', 50)->default('fisik')->after('tahun_dokumen');
                }
                if (! Schema::hasColumn('archive_items', 'access_level')) {
                    $table->string('access_level', 50)->default('internal')->after('medium');
                }
                if (! Schema::hasColumn('archive_items', 'lifecycle')) {
                    $table->string('lifecycle', 50)->default('aktif')->after('access_level');
                }
                if (! Schema::hasColumn('archive_items', 'registered_at')) {
                    $table->timestamp('registered_at')->nullable()->after('lifecycle');
                }
                if (! Schema::hasColumn('archive_items', 'lock_version')) {
                    $table->unsignedInteger('lock_version')->default(1)->after('registered_at');
                }
            });

            Schema::table('archive_items', function (Blueprint $table) {
                $table->unique(['unit_id', 'register_no'], 'archive_items_unit_register_unique');
                $table->index(['unit_id', 'archive_type_id', 'tahun_dokumen', 'id'], 'archive_items_unit_type_year_idx');
                $table->index(['unit_id', 'lifecycle', 'id'], 'archive_items_unit_lifecycle_idx');
                $table->index(['unit_id', 'nomor_dokumen'], 'archive_items_unit_docno_idx');
            });
        }

        // 2. Perluasan non-destruktif pada archive_attachments untuk berkas utama & pendukung berversi
        if (Schema::hasTable('archive_attachments')) {
            Schema::table('archive_attachments', function (Blueprint $table) {
                if (! Schema::hasColumn('archive_attachments', 'kind')) {
                    $table->string('kind', 50)->default('attachment')->after('archive_item_id');
                }
                if (! Schema::hasColumn('archive_attachments', 'logical_key')) {
                    $table->string('logical_key', 100)->default('main')->after('kind');
                }
                if (! Schema::hasColumn('archive_attachments', 'version')) {
                    $table->unsignedInteger('version')->default(1)->after('logical_key');
                }
                if (! Schema::hasColumn('archive_attachments', 'disk')) {
                    $table->string('disk', 50)->default('local')->after('file_path');
                }
                if (! Schema::hasColumn('archive_attachments', 'mime')) {
                    $table->string('mime', 100)->nullable()->after('file_type');
                }
                if (! Schema::hasColumn('archive_attachments', 'checksum')) {
                    $table->char('checksum', 64)->nullable()->after('file_size');
                }
                if (! Schema::hasColumn('archive_attachments', 'uploaded_by')) {
                    $table->foreignId('uploaded_by')->nullable()->after('checksum')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('archive_attachments', 'verified_at')) {
                    $table->timestamp('verified_at')->nullable()->after('uploaded_by');
                }
            });

            Schema::table('archive_attachments', function (Blueprint $table) {
                $table->unique(['archive_item_id', 'logical_key', 'version'], 'archive_attachments_item_key_ver_unique');
            });
        }

        // 3. Tabel hak akses per objek (dokumen terbatas / rahasia / sangat rahasia)
        if (! Schema::hasTable('archive_item_grants')) {
            Schema::create('archive_item_grants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('archive_item_id')->constrained('archive_items')->restrictOnDelete();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->string('ability', 50);
                $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->unique(['archive_item_id', 'user_id', 'ability'], 'archive_item_grants_unique');
                $table->index(['user_id', 'revoked_at', 'expires_at'], 'archive_item_grants_user_active_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_item_grants');
    }
};
