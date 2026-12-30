# Keputusan arsitektur 1B Paket A dan mandat Neon B1

**Paket A diterima sebagai kajian statis. B1 disetujui untuk implementasi dan uji terisolasi. Rilis production dan B2–D belum disetujui.**

Acuan kode lokal `6729afc` dan [serah terima Neon](11-HANDOVER-TO-DIRECTOR.md). Sebelas dokumen tersedia. Hitung ulang [matriks](02-MATRIKS-KELENGKAPAN-AKTIVITAS.md) menghasilkan 14 lengkap, 73 parsial, 24 belum tercatat, 9 terindikasi ganda, 1 belum terverifikasi dan 11 tidak berlaku. Total yang dinilai 121 kelompok. Angka ini menggambarkan kelompok proses dengan bobot berbeda. Jangan menyimpulkan persentase transaksi yang benar-benar terekam dari angka tersebut. Sebelum menghapus pencatatan ganda, bedakan ringkasan proses massal dari bukti per objek.

Saya memeriksa empat jalur prioritas dan urutan penghapusan pengguna pada kode. Saya tidak menjalankan operasi bisnis, mengakses database production atau menguji ulang seluruh matriks. Bukti ini belum menunjukkan insiden kehilangan data atau akses tanpa hak yang benar-benar terjadi.

## Mandat eksekusi B1 untuk Neon

Gunakan salinan terpisah dari Git HEAD di luar document root aktif. Catat SHA awal. Jangan menyalin .env, storage atau data production. Gunakan kunci sementara, DB_URL kosong, sesi serta cache array, antrean sync dan database sintetis yang lolos IsolatedDatabaseGuard. Jangan menjalankan perintah impor asli terhadap layanan aktif. Serahkan patch dan laporan untuk ditinjau sebelum integrasi. Tanpa migrasi aplikasi, perubahan dependency, akses metadata production, commit, push, deployment maupun pembersihan cache global.

### 1. Lindungi log dan data eLABEL

- [Dashboard eLABEL](../../../../app/Http/Controllers/Elabel/ElabelDashboardController.php#L161) dan [rute](../../../../routes/elabel.php#L194) masih mengizinkan Admin dan Superadmin membersihkan log lebih dari 180 hari. Pertahankan rute bernama untuk kompatibilitas, tolak dengan 403 sebelum mutasi, hapus kontrol UI serta perhitungan yang hanya melayani fitur tersebut. Pertahankan blokir clear Tahap 1A.
- [ImportElabelDataCommand](../../../../app/Console/Commands/ImportElabelDataCommand.php#L27) membaca sumber lama, menonaktifkan pemeriksaan relasi lalu mengosongkan 11 tabel sejak baris 60. Tempatkan penolakan di awal handle sebelum koneksi pertama. Tolak lingkungan aktif atau tidak dikenal. Untuk penggunaan uji, verifikasi identitas koneksi sumber dan tujuan secara terisolasi. Jika tidak dapat dibuktikan, hentikan. Jangan hanya melindungi baris 309.
- Bukti wajib mencakup setiap peran, data lebih tua dan lebih muda dari 180 hari, serta isi log sebelum dan sesudah yang identik. Uji penolakan CLI dengan konfigurasi sintetis dan pastikan tidak ada kueri atau mutasi yang dijalankan oleh perintah.

### 2. Batasi ringkasan dashboard SIPAT

- [SipatDashboardController](../../../../app/Http/Controllers/Sipat/SipatDashboardController.php#L27) mengirim hasil layanan secara langsung ke AJAX. [SipatService](../../../../app/Services/Sipat/SipatService.php#L467) mengambil seluruh kolom audit. Pilih hanya atribut ringkasan yang dibutuhkan. Jangan kirim payload mentah, IP, user agent atau perubahan akun. Terapkan aturan sama untuk HTML, JSON dan sumber cadangan.
- Terapkan batas peran dan unit **sebelum membaca cache**. Untuk OPD/KPB tanpa unit sah, jangan gunakan hasil global. [Kunci cache lama](../../../../app/Services/Sipat/SipatService.php#L111) dapat berakhir di global meskipun kueri aset di baris 92–102 menolak unit kosong. Cache bertahan 600 detik. Versikan kunci, perbarui invalidasi termasuk KPB, uji cache yang sudah berisi data lama dan urutan akses antarperan. Bila hasil bergantung pada pengguna, pisahkan menurut pengguna atau keluarkan komponen itu dari cache bersama.
- Dasarkan akses pada kepemilikan objek yang dapat dibuktikan. OPD pelaku saat ini belum membuktikan OPD objek pada waktu kejadian. Keluarkan catatan yang tidak dapat dipetakan dari ringkasan pengguna terbatas. Pertahankan fungsi agregat portal dan halaman utama. Periksa pemanggil di [UnifiedAssetSearchService](../../../../app/Services/UnifiedAssetSearchService.php#L42) dan [HomeController](../../../../app/Http/Controllers/HomeController.php#L44).
- Uji dua OPD dan dua subunit, identitas kosong, perpindahan pelaku, sumber utama dan cadangan, cache dingin dan hangat. Pastikan tidak ada data unit lain maupun kolom sensitif pada respons.

### 3. Satukan akses penampil lama

[AuditLogsController](../../../../app/Http/Controllers/Admin/AuditLogsController.php#L11) memuat data audit mentah dan mencari pada payload. Batasi kedua rute ke Superadmin. Alihkan daftar ke activities.index dengan modul sipat. Untuk detail JSON, gunakan kembali layanan detail 1A dengan sumber audit_logs tetap, ID tervalidasi, 404 dan header privat. Periksa pemanggil lama, dokumentasikan perubahan filter dan kontrak respons. Uji peran, sanitasi bertingkat, dan hilangnya jalur pencarian payload mentah.

### 4. Jaga konsistensi penghapusan pengguna

[UserObserver](../../../../app/Observers/UserObserver.php#L73) menghapus avatar dan mencatat keberhasilan sebelum penghapusan pengguna dipastikan. Simpan konteks pelaku dan objek yang dibutuhkan, bersihkan avatar hanya setelah transaksi berhasil. Uji penolakan relasi, rollback setelah deleted, sukses sekali, serta kegagalan storage. Jangan mencatat penghapusan sukses jika transaksi batal. Tetapkan pemulihan bila pembersihan avatar gagal.

## Keputusan arsitektur berikutnya

| Usulan | Keputusan |
|---|---|
| Tabel pendamping gabungan | Terima untuk prototipe B2. Pisahkan identitas historis yang dipertahankan dari teks pencarian yang dapat dibangun ulang. Jangan mengisi identitas lama dengan profil sekarang. |
| Pencatatan setelah commit | Boleh untuk pekerjaan turunan. Untuk bukti audit wajib, simpan peristiwa atau antrean persisten dalam transaksi bisnis yang sama. Callback dan log berkas saja tidak menjamin pemulihan jika proses berhenti setelah commit. |
| Indeks dan FULLTEXT | Tunda DDL. Bandingkan hasil dengan pencarian substring saat ini termasuk potongan kata, kode, tanda baca dan istilah pendek. Uji akurasi, sanitasi, biaya tulis dan latensi sebelum mengadopsi. Angka di bawah 150 ms masih estimasi. |
| Bangunan KIB C, Sistem dan archive_events | Tunda perubahan UI sampai sumber, cakupan unit dan aturan duplikasi tervalidasi. Jangan menampilkan peristiwa Arsip Bidang lintas unit secara otomatis. |
| Metadata production | Tidak diperlukan untuk B1. Siapkan daftar pemeriksaan minimum untuk persetujuan pemilik sebelum B2. |
| Retensi dan kewenangan | Seluruh log dipertahankan. Masa simpan, kewenangan persetujuan, lokasi arsip serta perubahan akun dan backup memerlukan keputusan pemilik. Tidak ada penghapusan fisik dalam B1. |

## Syarat serah terima B1

Serahkan patch terbatas beserta 13-HANDOVER-B1.md dari lingkungan terisolasi. Cantumkan SHA acuan, berkas berubah, matriks peran, bukti regresi sebelum dan sesudah, hasil tes Tahap 1A, keterbatasan dan pemulihan yang tetap memblokir penghapusan. Sampaikan status READY FOR DIRECTOR B1 REVIEW hanya bila seluruh jalur di atas teruji. Berhenti sebelum integrasi ke workspace aktif.
