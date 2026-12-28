<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AsetBangunanSchemaTest extends TestCase
{
    public function test_relasi_dan_indeks_bangunan_setelah_unifikasi_opd(): void
    {
        $keys = collect(Schema::getForeignKeys('aset_bangunan'))
            ->keyBy(fn (array $key) => implode(',', $key['columns']));

        $expected = [
            'opd_id' => ['opds', 'id', 'restrict'],
            'sub_opd_id' => ['sub_opds', 'id', 'set null'],
            'aset_tanah_id' => ['aset_tanah', 'id_aset', 'set null'],
            'created_by' => ['users', 'id', 'set null'],
            'updated_by' => ['users', 'id', 'set null'],
            'kecamatan_id' => ['kecamatan', 'id', 'set null'],
            'desa_id' => ['desa', 'id', 'set null'],
        ];

        foreach ($expected as $column => [$table, $id, $onDelete]) {
            $key = $keys->get($column);
            $this->assertNotNull($key, $column);
            $this->assertSame($table, $key['foreign_table'], $column);
            $this->assertSame([$id], $key['foreign_columns'], $column);
            $this->assertSame($onDelete, $key['on_delete'], $column);
        }

        $this->assertCount(7, Schema::getForeignKeys('aset_bangunan'));
        $this->assertTrue(Schema::hasIndex('aset_bangunan', ['kode_bangunan'], 'unique'));
        foreach (['kode_barang', 'nama_bangunan', 'nomor_register', 'opd_id', 'aset_tanah_id',
            'jenis_bangunan', 'kondisi', 'kecamatan_id', 'desa_id', 'tahun_pengadaan'] as $column) {
            $this->assertTrue(Schema::hasIndex('aset_bangunan', [$column]), $column);
        }
    }

    public function test_migrasi_yang_terputus_melengkapi_indeks_dan_relasi_tanpa_menghapus_data(): void
    {
        config()->set('database.connections.bangunan_retry', [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]);

        DB::usingConnection('bangunan_retry', function () {
            foreach (['users', 'kecamatan', 'desa', 'aset_tanah'] as $parent) {
                Schema::create($parent, function (Blueprint $table) use ($parent) {
                    $table->id($parent === 'aset_tanah' ? 'id_aset' : 'id');
                });
            }
            $migration = require database_path('migrations/2026_09_14_000001_create_aset_bangunan_table.php');
            $migration->up();
            DB::table('aset_tanah')->insert(['id_aset' => 17]);
            DB::table('aset_bangunan')->insert([
                'kode_bangunan' => 'B-17', 'nama_bangunan' => 'Gedung Uji', 'aset_tanah_id' => 17,
            ]);

            Schema::table('aset_bangunan', function (Blueprint $table) {
                $table->dropUnique(['kode_bangunan']);
                $table->dropIndex(['nomor_register']);
                $table->dropForeign(['aset_tanah_id']);
            });
            $this->assertCount(4, Schema::getForeignKeys('aset_bangunan'));
            $migration->up();
            $migration->up();

            $this->assertCount(5, Schema::getForeignKeys('aset_bangunan'));
            $this->assertTrue(Schema::hasIndex('aset_bangunan', ['kode_bangunan'], 'unique'));
            $this->assertTrue(Schema::hasIndex('aset_bangunan', ['nomor_register']));
            $this->assertSame(17, DB::table('aset_bangunan')->where('kode_bangunan', 'B-17')->value('aset_tanah_id'));
        });
    }
}
