<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'kode_barang', 'nama_bangunan', 'nomor_register', 'opd_id', 'aset_tanah_id',
        'jenis_bangunan', 'kondisi', 'kecamatan_id', 'desa_id', 'tahun_pengadaan',
    ];

    private const RELATIONS = [
        'aset_tanah_id' => ['aset_tanah', 'id_aset'],
        'created_by' => ['users', 'id'],
        'updated_by' => ['users', 'id'],
        'kecamatan_id' => ['kecamatan', 'id'],
        'desa_id' => ['desa', 'id'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('aset_bangunan')) {
            $this->resumeCreation();

            return;
        }

        Schema::create('aset_bangunan', function (Blueprint $table) {
            $this->columns($table);
            $this->keys($table);
        });
    }

    private function columns(Blueprint $table): void
    {
        $table->id();
        $table->string('kode_bangunan', 50);
        $table->string('kode_barang', 50)->nullable();
        $table->string('nama_bangunan', 255);
        $table->string('nomor_register', 50)->nullable();

        // Migrasi unify_master_opd_tables memasang FK ke opds setelah pemetaan ID.
        $table->foreignId('opd_id')->nullable();

        // Pengamanan Hukum: Relasi ke Tanah KIB A (SIPAT)
        $table->unsignedInteger('aset_tanah_id')->nullable();
        $table->string('status_tanah_dasar', 100)->nullable();
        $table->decimal('luas_tanah_dasar', 12, 2)->nullable();

        // Standarisasi Klasifikasi (Permendagri No. 7/2024)
        $table->string('jenis_bangunan', 100)->default('Gedung Kantor');
        $table->string('tipe_rumah_dinas', 50)->nullable();
        $table->string('nama_penghuni', 255)->nullable();

        // Karakteristik Fisik & Konstruksi (Standar KIB C & Permendagri No. 19/2016)
        $table->string('kondisi', 50)->default('Baik');
        $table->boolean('konstruksi_tingkat')->default(false);
        $table->integer('jumlah_lantai')->default(1);
        $table->boolean('konstruksi_beton')->default(true);
        $table->string('tipe_konstruksi', 50)->default('Permanen');
        $table->decimal('luas_lantai', 12, 2)->default(0);
        $table->decimal('luas_dasar', 12, 2)->default(0);

        // Lokasi & Spasial
        $table->text('alamat')->nullable();
        $table->unsignedInteger('kecamatan_id')->nullable();
        $table->unsignedInteger('desa_id')->nullable();
        $table->decimal('lat', 10, 7)->nullable();
        $table->decimal('lng', 10, 7)->nullable();
        $table->json('geojson')->nullable();

        // Pengamanan Administrasi: Dokumen & Perizinan
        $table->string('nomor_dokumen_pbg', 100)->nullable();
        $table->date('tanggal_dokumen_pbg')->nullable();
        $table->string('status_psp', 50)->default('Belum PSP');
        $table->string('foto_utama', 255)->nullable();
        $table->string('dokumen_pdf', 255)->nullable();

        // Akuntansi & Keuangan
        $table->string('asal_usul', 100)->default('APBD Kab');
        $table->unsignedSmallInteger('tahun_pengadaan')->nullable();
        $table->decimal('harga_perolehan', 18, 2)->default(0);
        $table->decimal('nilai_buku', 18, 2)->nullable();
        $table->string('status_penggunaan', 100)->default('Digunakan Sendiri');

        $table->text('keterangan')->nullable();

        // Jejak Pengguna
        $table->foreignId('created_by')->nullable();
        $table->foreignId('updated_by')->nullable();

        $table->timestamps();
    }

    // MySQL dapat menyimpan CREATE TABLE walau ALTER TABLE berikutnya gagal.
    // Lanjutkan hanya jika tabel sesuai tahap sebelum unifikasi OPD.
    private function resumeCreation(): void
    {
        $definition = new Blueprint(Schema::getConnection(), 'aset_bangunan');
        $this->columns($definition);
        $expected = array_column($definition->getColumns(), 'name');
        $columns = Schema::getColumnListing('aset_bangunan');
        if (array_diff($expected, $columns) || array_diff($columns, $expected)
            || ! Schema::hasIndex('aset_bangunan', ['id'], 'primary')) {
            throw new RuntimeException('Struktur aset_bangunan berbeda dari migrasi awal. Periksa tabel sebelum melanjutkan.');
        }

        $existing = [];
        foreach (Schema::getForeignKeys('aset_bangunan') as $key) {
            $column = implode(',', $key['columns']);
            if ((self::RELATIONS[$column] ?? null) !== [$key['foreign_table'], implode(',', $key['foreign_columns'])]
                || $key['on_delete'] !== 'set null') {
                throw new RuntimeException("Relasi aset_bangunan.{$column} tidak sesuai dengan migrasi awal.");
            }
            $existing[] = $column;
        }

        $legacy = Schema::getColumnType('aset_bangunan', 'aset_tanah_id') === 'bigint';
        if ($legacy && DB::table('aset_bangunan')->whereNotNull('aset_tanah_id')
            ->whereNotIn('aset_tanah_id', DB::table('aset_tanah')->select('id_aset'))->exists()) {
            throw new RuntimeException('Ada aset_tanah_id yang tidak ditemukan di aset_tanah. Periksa data sebelum mengubah tipe kolom.');
        }

        Schema::table('aset_bangunan', function (Blueprint $table) use ($legacy, $existing) {
            if ($legacy) {
                $table->unsignedInteger('aset_tanah_id')->nullable()->change();
            }
            $this->keys($table, $existing);
        });
    }

    private function keys(Blueprint $table, ?array $existing = null): void
    {
        if ($existing === null || ! Schema::hasIndex('aset_bangunan', ['kode_bangunan'], 'unique')) {
            $table->unique('kode_bangunan');
        }
        foreach (self::INDEXES as $column) {
            if ($existing === null || ! Schema::hasIndex('aset_bangunan', [$column])) {
                $table->index($column);
            }
        }
        foreach (self::RELATIONS as $column => [$parent, $id]) {
            if (! in_array($column, $existing ?? [], true)) {
                $table->foreign($column)->references($id)->on($parent)->nullOnDelete();
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('aset_bangunan');
    }
};
