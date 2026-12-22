<?php

namespace Tests\Feature;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ArchiveSchemaUpgradeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a3_schema_tables_and_non_destructive_columns_exist(): void
    {
        foreach ([
            'archive_type_versions',
            'archive_rooms',
            'archive_racks',
            'archive_folders',
            'archive_storage_settings',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} wajib ada setelah migrasi A3.");
        }

        $this->assertTrue(Schema::hasColumn('archive_types', 'unit_id'));
        $this->assertTrue(Schema::hasColumn('archive_boxes', 'unit_id'));
        $this->assertTrue(Schema::hasColumn('archive_boxes', 'rack_id'));
        $this->assertTrue(Schema::hasColumn('archive_boxes', 'shelf_no'));
        $this->assertTrue(Schema::hasColumn('archive_boxes', 'active'));
        $this->assertTrue(Schema::hasColumn('archive_items', 'unit_id'));

        // Kolom lama pada archive_boxes tetap dipertahankan
        foreach (['nomor_box', 'barcode_code', 'lokasi_rak', 'kapasitas_maksimal'] as $legacyCol) {
            $this->assertTrue(Schema::hasColumn('archive_boxes', $legacyCol));
        }
    }

    public function test_a3_migration_is_idempotent_and_preserves_legacy_rows_with_null_unit(): void
    {
        $legacyType = ArchiveType::create([
            'kode' => 'LGC-A3',
            'nama' => 'Arsip Lama Sebelum Unit',
            'is_active' => true,
        ]);

        $legacyBox = ArchiveBox::create([
            'archive_type_id' => $legacyType->id,
            'nomor_box' => 'BOX-LGC-001',
            'lokasi_rak' => 'Rak Lama A1',
            'kapasitas_maksimal' => 50,
        ]);

        $legacyItem = ArchiveItem::create([
            'archive_type_id' => $legacyType->id,
            'archive_box_id' => $legacyBox->id,
            'nomor_dokumen' => 'LGC-001',
            'nama_dokumen' => 'Dokumen Lama',
            'status' => 'Tersedia',
        ]);

        // Jalankan ulang up() migrasi A3 secara langsung untuk memastikan idempoten
        $migration = require database_path('migrations/2026_12_22_000002_add_archive_versions_locations_and_settings.php');
        $migration->up();

        // Data lama tetap utuh tanpa kehilangan kolom/nilai
        $this->assertDatabaseHas('archive_types', ['id' => $legacyType->id, 'kode' => 'LGC-A3', 'unit_id' => null]);
        $this->assertDatabaseHas('archive_boxes', ['id' => $legacyBox->id, 'lokasi_rak' => 'Rak Lama A1', 'unit_id' => null]);
        $this->assertDatabaseHas('archive_items', ['id' => $legacyItem->id, 'nomor_dokumen' => 'LGC-001', 'unit_id' => null]);
    }
}
