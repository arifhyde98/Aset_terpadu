<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat 6 tabel inti Modul Pemanfaatan BMD secara idempoten
     * tanpa mengubah tabel eksisting pada modul lain.
     */
    public function up(): void
    {
        // 1. Master Mitra Pemanfaatan BMD
        if (!Schema::hasTable('pemanfaatan_mitra')) {
            Schema::create('pemanfaatan_mitra', function (Blueprint $table) {
                $table->id();
                $table->string('jenis_mitra', 50)->default('swasta_badan_usaha')->index();
                $table->string('nama_mitra', 255)->index();
                $table->string('npwp_nik', 50)->nullable()->index();
                $table->string('nomor_akta_izin', 150)->nullable();
                $table->text('alamat')->nullable();
                $table->string('nama_penanggung_jawab', 150)->nullable();
                $table->string('jabatan_pj', 150)->nullable();
                $table->string('telepon', 50)->nullable();
                $table->string('email', 150)->nullable();
                $table->boolean('aktif')->default(true)->index();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 2. Header Usulan & Perjanjian Pemanfaatan BMD
        if (!Schema::hasTable('pemanfaatan_bmd')) {
            Schema::create('pemanfaatan_bmd', function (Blueprint $table) {
                $table->id();
                $table->string('kode_pemanfaatan', 60)->unique();

                // Multi-Tenancy (Master OPD & Sub-OPD Terpadu)
                $table->unsignedBigInteger('opd_id')->nullable()->index();
                $table->unsignedBigInteger('sub_opd_id')->nullable()->index();

                // Klasifikasi Permendagri 19/2016 jo. 7/2024
                $table->string('status_penguasaan', 40)->default('pengguna_barang')->index();
                $table->string('bentuk_pemanfaatan', 40)->index();
                $table->foreignId('mitra_id')->nullable()->constrained('pemanfaatan_mitra')->nullOnDelete();
                $table->string('judul_peruntukan', 255);
                $table->text('uraian_kegiatan')->nullable();

                // Penilaian BMD (KJPP / Tim Penilai)
                $table->string('nomor_laporan_penilaian', 150)->nullable();
                $table->date('tanggal_penilaian')->nullable();
                $table->string('penilai_instansi', 200)->nullable();
                $table->decimal('nilai_wajar_penilaian', 18, 2)->default(0);

                // Persetujuan Kepala Daerah / Pengelola Barang
                $table->string('nomor_sk_persetujuan', 150)->nullable();
                $table->date('tanggal_sk_persetujuan')->nullable();
                $table->string('pejabat_pemberi_persetujuan', 150)->nullable();

                // Perjanjian & BAST Penyerahan
                $table->string('nomor_perjanjian', 150)->nullable()->index();
                $table->date('tanggal_perjanjian')->nullable();
                $table->string('nomor_bast_serah', 150)->nullable();
                $table->date('tanggal_bast_serah')->nullable();

                // Jangka Waktu & Perpanjangan
                $table->date('tanggal_mulai')->nullable()->index();
                $table->date('tanggal_selesai')->nullable()->index();
                $table->unsignedInteger('jangka_waktu_bulan')->default(12);
                $table->unsignedTinyInteger('perpanjangan_ke')->default(0);
                $table->unsignedBigInteger('parent_id')->nullable()->index();

                // Komponen Keuangan (PAD / RKUD)
                $table->decimal('nilai_sewa_atau_kontribusi', 18, 2)->default(0);
                $table->string('pola_pembayaran', 40)->default('sekaligus');
                $table->decimal('persentase_bagi_hasil', 5, 2)->nullable();
                $table->string('porsi_hasil_bangunan', 150)->nullable();

                // Status & Pengakhiran
                $table->string('status', 30)->default('diusulkan')->index();
                $table->string('nomor_bast_kembali', 150)->nullable();
                $table->date('tanggal_bast_kembali')->nullable();
                $table->text('catatan_pengakhiran')->nullable();
                $table->text('keterangan')->nullable();

                // Audit User
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->unsignedBigInteger('updated_by')->nullable()->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 3. Objek Aset yang Dimanfaatkan (KIB A / KIB C / KIB B / Lainnya)
        if (!Schema::hasTable('pemanfaatan_objek')) {
            Schema::create('pemanfaatan_objek', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pemanfaatan_id')->constrained('pemanfaatan_bmd')->cascadeOnDelete();
                $table->string('jenis_aset', 30)->index(); // tanah, bangunan, kendaraan, lainnya
                $table->unsignedInteger('aset_tanah_id')->nullable()->index();
                $table->unsignedBigInteger('aset_bangunan_id')->nullable()->index();
                $table->unsignedBigInteger('vehicle_id')->nullable()->index();
                $table->string('kode_aset_snapshot', 100)->nullable();
                $table->string('nama_objek_snapshot', 255);
                $table->string('lokasi_snapshot', 255)->nullable();
                $table->string('lingkup_pemanfaatan', 30)->default('seluruhnya'); // seluruhnya, sebagian
                $table->decimal('luas_dimanfaatkan_m2', 12, 2)->nullable();
                $table->text('keterangan_objek')->nullable();
                $table->timestamps();
            });
        }

        // 4. Histori Tahapan Proses Pemanfaatan (Analog proses_aset SIPAT)
        if (!Schema::hasTable('pemanfaatan_tahapan')) {
            Schema::create('pemanfaatan_tahapan', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pemanfaatan_id')->constrained('pemanfaatan_bmd')->cascadeOnDelete();
                $table->string('tahap', 40)->index(); // usulan, penelitian, penilaian, persetujuan, perjanjian, monitoring, pengakhiran
                $table->date('tanggal_tahap')->index();
                $table->string('nomor_surat', 150)->nullable();
                $table->text('keterangan')->nullable();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->timestamps();
            });
        }

        // 5. Jadwal Tagihan & Realisasi Setoran ke RKUD (PAD)
        if (!Schema::hasTable('pemanfaatan_pembayaran')) {
            Schema::create('pemanfaatan_pembayaran', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pemanfaatan_id')->constrained('pemanfaatan_bmd')->cascadeOnDelete();
                $table->string('jenis_setoran', 50)->default('sewa')->index();
                $table->unsignedSmallInteger('periode_tahun')->index();
                $table->string('keterangan_periode', 100)->nullable();
                $table->date('tanggal_jatuh_tempo')->nullable()->index();
                $table->decimal('nominal_tagihan', 18, 2)->default(0);
                $table->date('tanggal_bayar')->nullable();
                $table->decimal('nominal_terbayar', 18, 2)->default(0);
                $table->string('nomor_sts_ntpd', 150)->nullable()->index();
                $table->string('status_bayar', 30)->default('belum_bayar')->index();
                $table->string('file_bukti_path', 255)->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->text('keterangan')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // 6. Dokumen Pendukung Pemanfaatan (Disimpan di Disk Privat)
        if (!Schema::hasTable('pemanfaatan_dokumen')) {
            Schema::create('pemanfaatan_dokumen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pemanfaatan_id')->constrained('pemanfaatan_bmd')->cascadeOnDelete();
                $table->string('jenis_dokumen', 50)->index();
                $table->string('nama_dokumen', 255);
                $table->string('file_path', 255);
                $table->string('mime_type', 100)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pemanfaatan_dokumen');
        Schema::dropIfExists('pemanfaatan_pembayaran');
        Schema::dropIfExists('pemanfaatan_tahapan');
        Schema::dropIfExists('pemanfaatan_objek');
        Schema::dropIfExists('pemanfaatan_bmd');
        Schema::dropIfExists('pemanfaatan_mitra');
    }
};
