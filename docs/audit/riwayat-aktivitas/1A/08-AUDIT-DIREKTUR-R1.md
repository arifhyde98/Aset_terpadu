# Audit independen Tahap 1A · Revisi R1

30 Desember 2026 · **REVISION REQUIRED** · Tahan rilis dan pertahankan blokir penghapusan.

## Bukti pemeriksaan

Saya memeriksa perubahan lokal termasuk berkas baru, rute, controller, FormRequest, service, Blade dan pengujian. Saya menjalankan ActivityLogServiceTest dan ActivityLogTest pada SQLite dalam memori dengan cache serta sesi array. Hasilnya 13 tes lulus dengan 214 asersi. Pengujian tambahan di luar rangkaian Neon menemukan dua masalah pada respons HTTP. git diff --check lulus untuk perubahan terlacak.

Controller menolak clear dengan 403 untuk Superadmin tanpa operasi tulis. Pertahankan ini pada revisi dan pemulihan. Saya tidak mengulang pengukuran MySQL, build, regresi MySQL maupun uji browser. Angka MySQL di bawah berasal dari [laporan Neon](04-PERFORMANCE-BENCHMARK.md). Audit ini tidak mengakses production dan tidak mengesahkan riwayat operasi pada server lain.

## Mandat perbaikan untuk Neon

### R1.1 · P1 · Penyaringan teks sensitif

[ActivityLogService.php](../../../../app/Services/ActivityLogService.php#L463) menyamarkan token pada objek terstruktur, tetapi pola teks bebas melewatkan kunci token. Pemeriksaan tambahan menemukan nilai sintetis berlabel di HTML daftar dan respons JSON detail. Label eksplisit ini termasuk cakupan wajib. Belum ada bukti kebocoran data nyata.

Samakan cakupan kunci teks dan objek, uji variasi huruf, pemisah, nilai berkutip dan teks bersarang. Pastikan pencarian tidak menampilkan hasil berdasarkan nilai rahasia yang telah disamarkan. Tambah tes negatif pada respons penuh dan tes positif agar deskripsi biasa tetap dapat dibaca. Koreksi status keamanan dan checklist sampai tes lulus.

### R1.2 · P1 · Label aksi salah

[Blade](../../../../resources/views/activities/index.blade.php#L164) menyimpulkan aksi dari ketersediaan data sebelum dan sesudah. [Verifikasi pembayaran](../../../../app/Http/Controllers/Pemanfaatan/PemanfaatanPembayaranController.php#L156) menulis update dengan data sesudah saja. Uji tambahan menghasilkan label Data Baru. Data sebelum saja juga tidak membuktikan penghapusan.

Gunakan aksi eksplisit dari sumber jika tersedia. Simpan makna aksi terpisah dari warna atau tingkat pesan. Bila aksi belum diketahui, gunakan label netral seperti Data sebelum, Data sesudah atau Perbandingan. Uji pada tiga sumber termasuk aksi update satu sisi dan JSON rusak.

**Kasus regresi gabungan:** Dalam fixture ActivityLogTest di SQLite :memory:, buat satu activities dengan module_id 2, module_key pemanfaatan, type update, deskripsi verifikasi dengan token sintetis berlabel, old_data kosong, new_data berisi status lunas dan token sintetis lain. Sebagai Superadmin buka daftar dan detail. Dua nilai contoh harus hilang dari kedua respons. Baris harus menunjukkan pembaruan atau label netral. Pada versi yang diperiksa, nilai teks muncul satu kali di setiap respons, token terstruktur tersamarkan dan label Data Baru muncul satu kali.

### R1.3 · P1 · Isolasi pengujian

[ActivityLogTest.php](../../../../tests/Feature/ActivityLogTest.php#L31) menjalankan persiapan skema SQLite sebelum pemeriksaan isolasi. Fungsi pemeriksa menerima path /tmp/ secara umum, menilai MySQL dari nama database saja dan tidak menolak driver lain secara eksplisit. Tes membersihkan tiga tabel dan tes sumber opsional menjalankan drop pada SQLite.

Wajib verifikasi koneksi efektif sebelum pembuatan skema atau mutasi. Batasi uji yang menghapus tabel pada SQLite :memory:. Untuk MySQL gunakan instance khusus yang dapat dibuktikan, dengan pemeriksaan koneksi tulis dan identitas instance uji. Tolak konfigurasi tidak dikenal secara bawaan. Uji penolakan konfigurasi secara sintetis tanpa menghubungi layanan aktif.

### R1.4 · Performa dan kelengkapan bukti

Median daftar 100.000 baris mencapai 11,15 detik, maksimum 18,74 detik menurut Neon. Jumlah kueri konstan belum membuktikan waktu respons memadai. [Kueri daftar](../../../../app/Services/ActivityLogService.php#L202) mengurutkan gabungan sebelum membatasi hasil.

Uji pengambilan kandidat ringan per sumber untuk tab semua tanpa pencarian. Untuk halaman p ambil paling banyak p × 20 kandidat per sumber dengan urutan yang konsisten sebelum penggabungan. Ambil detail tampilan hanya untuk halaman terpilih. Alternatif lain boleh digunakan jika hasil terukur lebih baik. Uji kesetaraan urutan termasuk waktu sama, kosong, halaman lanjut dan ID bertabrakan. Sertakan skrip reproduksi sintetis, EXPLAIN dan lima pengukuran setelah pemanasan pada 100, 10.000 dan 100.000 baris. Jangan membuat indeks atau migrasi pada 1A. Jika masih lambat, jelaskan batas volume yang dapat didukung berdasarkan pengukuran.

### R1.5 · Uji antarmuka

Lengkapi pemeriksaan browser desktop dan seluler, tema gelap, navigasi keyboard, pengembalian fokus, galat dan coba lagi, serta dua respons detail yang tiba terbalik. Catat hasil aktual. Bila terhalang, tulis kendala dan biarkan butir terkait terbuka.

## Penyerahan ulang

Perbarui laporan 03–07 dan checklist berdasarkan bukti baru. Pertahankan laporan ini sebagai catatan audit awal. Serahkan ringkasan perubahan per R1.1–R1.5 beserta hasil pengujian ulang. Tetap lokal, tanpa commit, push, deployment, migrasi, perubahan pekerjaan pengguna atau perluasan ke 1B.
