<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambahkan unit_id transisi (nullable) pada tabel dinamis eksisting
        if (Schema::hasTable('archive_types') && ! Schema::hasColumn('archive_types', 'unit_id')) {
            Schema::table('archive_types', function (Blueprint $table) {
                $table->foreignId('unit_id')->nullable()->after('id')->constrained('archive_units')->nullOnDelete();
                $table->index(['unit_id', 'is_active'], 'archive_types_unit_active_idx');
            });
        }

        if (Schema::hasTable('archive_boxes') && ! Schema::hasColumn('archive_boxes', 'unit_id')) {
            Schema::table('archive_boxes', function (Blueprint $table) {
                $table->foreignId('unit_id')->nullable()->after('id')->constrained('archive_units')->nullOnDelete();
                $table->index(['unit_id', 'archive_type_id'], 'archive_boxes_unit_type_idx');
            });
        }

        if (Schema::hasTable('archive_items') && ! Schema::hasColumn('archive_items', 'unit_id')) {
            Schema::table('archive_items', function (Blueprint $table) {
                $table->foreignId('unit_id')->nullable()->after('id')->constrained('archive_units')->nullOnDelete();
                $table->index(['unit_id', 'archive_type_id'], 'archive_items_unit_type_idx');
            });
        }

        // 2. Tabel versi skema formulir jenis arsip (immutable per versi terbit)
        if (! Schema::hasTable('archive_type_versions')) {
            Schema::create('archive_type_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('archive_type_id')->constrained('archive_types')->restrictOnDelete();
                $table->unsignedInteger('version');
                $table->json('schema_fields');
                $table->timestamp('published_at');
                $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['archive_type_id', 'version'], 'archive_type_versions_type_ver_unique');
            });
        }

        // 3. Struktur lokasi fisik: Ruangan -> Rak -> (Box) -> Map
        if (! Schema::hasTable('archive_rooms')) {
            Schema::create('archive_rooms', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_id')->constrained('archive_units')->restrictOnDelete();
                $table->string('kode', 50);
                $table->string('nama', 255);
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->unique(['unit_id', 'kode'], 'archive_rooms_unit_kode_unique');
            });
        }

        if (! Schema::hasTable('archive_racks')) {
            Schema::create('archive_racks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('room_id')->constrained('archive_rooms')->restrictOnDelete();
                $table->string('kode', 50);
                $table->unsignedSmallInteger('levels')->default(4);
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->unique(['room_id', 'kode'], 'archive_racks_room_kode_unique');
            });
        }

        // 4. Kolom tambahan non-destruktif pada archive_boxes
        if (Schema::hasTable('archive_boxes')) {
            Schema::table('archive_boxes', function (Blueprint $table) {
                if (! Schema::hasColumn('archive_boxes', 'rack_id')) {
                    $table->foreignId('rack_id')->nullable()->after('archive_type_id')->constrained('archive_racks')->restrictOnDelete();
                }
                if (! Schema::hasColumn('archive_boxes', 'shelf_no')) {
                    $table->unsignedSmallInteger('shelf_no')->nullable()->after('rack_id');
                }
                if (! Schema::hasColumn('archive_boxes', 'active')) {
                    $table->boolean('active')->default(true)->after('kapasitas_maksimal');
                }
            });
        }

        if (! Schema::hasTable('archive_folders')) {
            Schema::create('archive_folders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('archive_box_id')->constrained('archive_boxes')->restrictOnDelete();
                $table->string('kode', 50);
                $table->string('nama', 255);
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->unique(['archive_box_id', 'kode'], 'archive_folders_box_kode_unique');
            });
        }

        // 5. Konfigurasi penyimpanan per unit pengelola
        if (! Schema::hasTable('archive_storage_settings')) {
            Schema::create('archive_storage_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_id')->unique()->constrained('archive_units')->restrictOnDelete();
                $table->unsignedInteger('capacity_default')->default(100);
                $table->string('label_format', 50)->default('standard');
                $table->unsignedBigInteger('max_upload_bytes')->default(20 * 1024 * 1024);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_storage_settings');
        Schema::dropIfExists('archive_folders');
        Schema::dropIfExists('archive_type_versions');

        if (Schema::hasTable('archive_boxes')) {
            Schema::table('archive_boxes', function (Blueprint $table) {
                if (Schema::hasColumn('archive_boxes', 'rack_id')) {
                    $table->dropConstrainedForeignId('rack_id');
                }
                if (Schema::hasColumn('archive_boxes', 'shelf_no')) {
                    $table->dropColumn('shelf_no');
                }
                if (Schema::hasColumn('archive_boxes', 'active')) {
                    $table->dropColumn('active');
                }
            });
        }

        Schema::dropIfExists('archive_racks');
        Schema::dropIfExists('archive_rooms');

        foreach (['archive_items', 'archive_boxes', 'archive_types'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'unit_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('unit_id');
                });
            }
        }
    }
};
