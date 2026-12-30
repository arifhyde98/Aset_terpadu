# Rencana pengembangan Riwayat Aktivitas Terpadu

30 Desember 2026 · Draf untuk workspace lokal · Implementasi belum dimulai

**Keputusan utama** — Dahulukan perlindungan riwayat. Selama Tahap 1A, Superadmin tetap dapat mencari dan membaca log. Fungsi bersihkan dinonaktifkan sampai penghapusan selektif lolos pengujian terpisah.

[Spesifikasi dan kriteria penerimaan](../../resources/features/riwayat-aktivitas/requirements.md) · [Controller saat ini](../../app/Http/Controllers/Admin/ActivityController.php) · [Tampilan saat ini](../../resources/views/activities/index.blade.php)

## Batas pekerjaan

Kerjakan di workspace ini tanpa commit, push, sinkronisasi remote atau deployment. Pertahankan perubahan lokal pada config/archives.php dan app/Services/Elabel/Dynamic/ArchiveFileService.php. Jangan mengakses database production, mengubah skema aplikasi, mengklasifikasi ulang data tersimpan, atau mengubah cara modul menulis log.

## Urutan pelaksanaan

### 1. Siapkan pembanding dan lingkungan uji

- Catat status Git, daftar rute, middleware dan titik pemanggilan log per modul. Periksa konfigurasi efektif termasuk cache konfigurasi sebelum tes yang menyentuh database. Nama database di phpunit.xml saja belum membuktikan isolasi.
- Gunakan data sintetis di SQLite dalam memori untuk tes cepat dan MySQL lokal terisolasi untuk verifikasi SQL. Pastikan koneksi tulis, sesi, cache dan antrean tidak mengarah ke layanan aktif. Hentikan tes database jika isolasi belum terbukti.
- Siapkan tiga sumber dengan ID bertabrakan, dua OPD, waktu sama, nama pengguna hilang, nilai kosong, JSON rusak, log lama, dan log pembayaran Pemanfaatan. Catat daftar pasangan sumber dan ID yang diharapkan serta jumlah per modul.
- Ukur kueri, waktu respons dan memori awal untuk daftar, pencarian dan detail. Simpan hasil tanpa isi log sensitif.

### 2. Tutup jalur penghapusan lintas modul

ActivityController::clear saat ini mengosongkan tabel activities untuk pilihan E-RANDIS. Tabel ini juga memuat SIPAT dan Pemanfaatan. Pilihan SIPAT hanya membersihkan audit_logs.

- Ganti jalur eksekusi clear dengan penolakan 403 bagi Superadmin. Hapus tombol, formulir dan skrip konfirmasi di Blade. Periksa pemanggil lain sebelum mengubah nama rute.
- Uji permintaan langsung dengan satu modul, kombinasi, nilai kosong dan input tidak sah. Bandingkan ID serta isi data uji sebelum dan sesudah. Lanjutkan bila tidak ada perubahan.

### 3. Satukan aturan pembacaan dan perhitungan

Gunakan satu layanan baca untuk daftar dan hitungan. Pisahkan validasi parameter dalam FormRequest dengan pesan berbahasa Indonesia.

| Sumber | Kategori yang direncanakan |
|---|---|
| activities | Gunakan module_key yang dikenali, termasuk pemanfaatan |
| audit_logs | SIPAT |
| elabel_activity_logs | eLABEL |
| Kunci asing atau data ambigu | Lainnya, dengan sumber tetap terlihat |

Migrasi lama memberi nilai bawaan erandis. Periksa kasus ini sebelum menghapus aturan lama berbasis deskripsi. Prioritaskan bukti modul yang konsisten. Uji deskripsi E-RANDIS yang kebetulan mengandung kata sertifikat. Catat selisih klasifikasi dan tinjau kasus ambigu tanpa menulis balik. Jika tabel opsional tidak tersedia, tampilkan sumber yang tersedia dan beri tahu pengguna tentang keterbatasan cakupan.

### 4. Pindahkan pagination dan pencarian ke database

- Susun UNION ALL dengan kolom ringkas. Urutkan berdasarkan waktu terbaru, lalu sumber dan ID sebagai pembeda. Letakkan waktu kosong paling akhir. Gunakan pasangan sumber dan ID untuk mengambil detail.
- Pertahankan pencarian deskripsi SIPAT yang dibentuk dari aksi, entitas dan konteks aset. Ambil hanya nilai konteks yang diperlukan dari JSON valid. Uji kesetaraan hasil pada MySQL termasuk perbedaan kolasi dan karakter pencarian literal.
- Hitung kategori setelah pencarian dan sebelum pembatasan tab. Gunakan total tab terpilih untuk pagination. Pertahankan pencarian saat berganti tab dan buang parameter page lama.
- Hindari pemeriksaan skema per baris. Periksa EXPLAIN untuk daftar, hitungan dan pencarian. UNION ALL tetap dapat memicu pemindaian besar. Catat kebutuhan indeks untuk evaluasi terpisah.

### 5. Amankan detail dan pertahankan desain

- Tambahkan rute detail dengan middleware yang sama. Tolak sumber di luar pemetaan internal. Kembalikan 404 bila catatan hilang. Jangan menerima nama tabel langsung dari permintaan.
- Hilangkan JSON mentah dari atribut HTML. Samarkan kata sandi, token dan rahasia lain secara rekursif sebelum respons, termasuk tampilan JSON. Periksa pula deskripsi ringkas agar tidak memuat rahasia.
- Gunakan textContent untuk label dan nilai dinamis. Tampilkan objek bertingkat, nilai nol, false dan null secara berbeda. Bedakan data tidak tersedia dari data terhapus.
- Kosongkan modal saat berpindah baris dan abaikan respons lama yang datang terlambat. Pertahankan tata letak, warna modul yang ada dan fokus keyboard. Tambahkan tab Pemanfaatan BMD dan Lainnya.

### 6. Audit hasil sebelum commit

| Pengujian | Bukti kelulusan |
|---|---|
| Hak akses dan penghapusan | Matriks peran untuk daftar, detail dan DELETE. Tidak ada perubahan isi log |
| Rekonsiliasi | Bandingkan seluruh halaman terhadap pasangan sumber dan ID yang diharapkan. Jelaskan setiap perbedaan dari kategori lama |
| Performa | Bandingkan 100 dan 10.000 log sintetis dengan skema sama. Catat jumlah kueri, memori puncak dan median lima pengukuran setelah pemanasan. Selidiki regresi sebelum menyatakan siap |
| Detail | Periksa respons jaringan, HTML dan modal. Tidak ada rahasia uji, salah sumber atau nilai lama tertinggal |
| Regresi | Pastikan aktivitas baru dari keempat modul tetap tercatat dan terbaca. Periksa desktop, seluler dan build aset |
| Batas perubahan | Tinjau git diff, git diff --check dan berkas baru yang belum dilacak. Pisahkan perubahan pengguna dari hasil pekerjaan |

Catat hasil per skenario sebagai lulus, gagal atau belum diuji. Lampirkan versi database, ringkasan pengukuran dan risiko tersisa. Jika MySQL terisolasi belum tersedia, tandai validasi MySQL tertunda. Hasil SQLite saja belum cukup untuk menyatakan siap production. Perbarui dokumentasi fitur aktif setelah implementasi terverifikasi.

## Pemulihan dan tahap lanjutan

Bila daftar baru bermasalah, kembalikan hanya perubahan pembacaan dan tampilan sambil mempertahankan pemblokiran penghapusan. Jangan memulihkan seluruh workspace atau menimpa perubahan pengguna. Rencana ini tidak memerlukan pemulihan skema.

Tahap 1B memerlukan keputusan tersendiri tentang retensi, hak penghapusan dan perlindungan catatan administratif. Sebelum mengaktifkan kembali penghapusan, verifikasi backup melalui uji pemulihan terisolasi, pratinjau jumlah dan cakupan, pengecualian data ambigu, transaksi pada tabel yang mendukungnya, serta pengujian kegagalan parsial dan aktivitas masuk bersamaan. Evaluasi indeks berdasarkan pengukuran Tahap 1A.
