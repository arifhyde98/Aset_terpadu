# Rencana final penerapan Manajemen Arsip Terpadu

**[Rilis production 26 Desember 2026](audit/2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. [UAT A9 selesai pada 27 Desember 2026](audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9) atas keputusan pemilik.

Riwayat pengerjaan dimulai dari [A0 · Inventaris dan pembuktian pemulihan](eksekusi-arsip-bidang.md).

| Dokumen pelaksanaan | Gunakan untuk |
|---|---|
| [Spesifikasi fitur](../../resources/features/arsip-bidang/requirements.md) | Cerita pengguna, alur, kriteria penerimaan dan pemetaan 32 submenu ke rute |
| [Desain teknis](desain-teknis-arsip-bidang.md) | ERD, kontrak migration, tanggung jawab kelas, transaksi, file dan cache |
| [Panduan eksekusi](eksekusi-arsip-bidang.md) | Urutan A0–A9, tes penerimaan, bukti, rilis dan pemulihan |
| [Laporan Audit A0–A5](audit-arsip-bidang-a0-a5.md) | Hasil audit independen A0–A5 (keputusan tahan aktivasi & A6) |
| [Rancangan Hardening A5.1](hardening-arsip-bidang-a5.1.md) | Rancangan perbaikan A5.1-A s/d A5.1-D sebelum pilot Bidang Aset & A6 |

**Keputusan arsitektur.** Restrukturisasi Arsip Dinamis menjadi fondasi arsip umum di dalam SIPAT. Tidak ada aplikasi kedua. Sasaran awal ialah uji coba di Bidang Aset setelah A0–A5 dan tahap perbaikan [A5.1](hardening-arsip-bidang-a5.1.md) lulus audit independen. Perluasan ke satu SKPD menunggu A9. Pemberkasan, stock opname, versi dokumen dan evaluasi retensi ditempatkan di halaman yang sudah direncanakan.

| Tahap di dokumen ini | Paket kerja |
|---|---|
| 0 · Kondisi awal | A0 |
| 1 · Batas perubahan | A1 dan pemeriksaan pada setiap migration |
| 2 · Hak akses | A2 dan pengujian izin setiap paket |
| 3 · Fungsi operasional | A3–A8 |
| 4 · Regresi | Setiap paket |
| 5 · Rilis dan pemulihan | Pilot setelah A5 dan perluasan setelah A9 |

## Keputusan lingkup

- Arsip Bidang melanjutkan modul Arsip Dinamis di SIPAT Terpadu sebagai **modul independen dan universal untuk seluruh bidang**. Pintu masuknya berada di menu Manajemen Arsip.
- **Keputusan arsitektur terbaru pemilik sistem (23 Des 2026):** Tidak ada integrasi, referensi lintas katalog, pencarian, statistik, maupun ketergantungan baru terhadap **BPKB, Sertifikat Tanah, dan Surat Penyerahan** (termasuk pada Berkas Kegiatan A6.1 yang bersumber eksklusif dari `archive_items`). Ketiga arsip lama tetap utuh dan terpisah untuk penataan modul masing-masing pada pekerjaan terpisah.
- Pilot Unit 1 sudah mencakup A6.1 Berkas Kegiatan Manual, A6.1.1, A6.2 Templat, BACKLOG-01/02 dan A6.3 Stock Opname V3.
- Pengguna awal berada di Bidang Aset. Struktur data harus bisa menampung bidang lain dalam satu SKPD.
- Admin Aset tetap dapat mengelola arsip. Tambahkan peran khusus Admin Arsip.
- Sistem mendukung arsip fisik, dokumen elektronik, serta dokumen yang memiliki kedua bentuk.
- Pengelola dapat menambah, melihat, mengubah, dan menghapus jenis surat melalui Master Jenis Arsip dan mengatur kolomnya melalui Form Builder.

## Titik awal

Arsip Dinamis belum digunakan secara operasional menurut pengelola. Gunakan kembali kode dan lima tabel dinamis yang relevan untuk Arsip Bidang. Tidak perlu membuat modul duplikat atau merencanakan migrasi massal dokumen. Bedakan kondisi belum digunakan dengan hasil inventaris data. Simpan temuan sampai pemiliknya dapat memastikan kegunaannya.

## Struktur menu yang disepakati

Dashboard Arsip tetap berada di grup Dashboard utama. Manajemen Arsip mengelompokkan fitur berdasarkan pekerjaan pengguna. Arsip Bidang menggunakan delapan kelompok yang sama dengan arsip khusus, tanpa submenu atau dashboard terpisah.

```text
DASHBOARD
└── Dashboard Arsip

MANAJEMEN ARSIP
│
├── REGISTRASI ARSIP
│   ├── Tambah Arsip
│   ├── Import Massal
│   └── Upload Massal
│
├── KATALOG DOKUMEN
│   ├── Seluruh Arsip
│   ├── Katalog BPKB
│   ├── Katalog Sertifikat
│   ├── Surat Penyerahan
│   └── Kategori Dinamis
│
├── PENYIMPANAN FISIK
│   ├── Manajemen Ruangan
│   ├── Manajemen Rak
│   ├── Manajemen Box
│   ├── Manajemen Map
│   ├── Cetak Label
│   └── Pemindahan Arsip
│
├── LAYANAN ARSIP
│   ├── Permintaan Dokumen
│   ├── Peminjaman Fisik
│   ├── Sedang Dipinjam
│   ├── Pengembalian
│   └── Riwayat Layanan
│
├── ARSIP KELUAR
│   ├── Dokumen Keluar
│   └── Pemulihan Arsip
│
├── DIGITALISASI
│   ├── Smart Folder Scanner
│   ├── Verifikasi OCR
│   └── Belum Digitalisasi
│
├── LAPORAN
│   ├── Rekapitulasi Arsip
│   ├── Laporan Penyimpanan
│   ├── Laporan Peminjaman
│   └── Riwayat Aktivitas
│
└── PENGATURAN
    ├── Unit Pengelola Arsip
    ├── Master Jenis Arsip
    ├── Form Builder
    └── Konfigurasi Penyimpanan
```

Struktur ini menjadi acuan sidebar, navigasi horizontal, dan menu seluler. Tampilkan tautan sesuai hak akses setelah halaman tujuan tersedia. Pertahankan pintasan lama sampai pengguna dapat menjangkau fungsi yang sama dari susunan baru.

## Akses ke fitur khusus dalam menu bersama

| Menu | Perilaku yang dipertahankan |
|---|---|
| Dashboard Arsip dan Seluruh Arsip | Batasi ringkasan dan hasil pencarian sesuai izin pengguna. Buka detail dari katalog asal. |
| Katalog Dokumen | Katalog BPKB, Katalog Sertifikat, dan Surat Penyerahan langsung membuka halaman masing-masing. Kategori Dinamis menampilkan jenis arsip aktif. |
| Penyimpanan Fisik | Manajemen Box menyediakan akses ke daftar box masing-masing jenis. Cetak Label mengikuti kemampuan dan aturan jenis arsip yang dipilih. |
| Layanan Arsip | Pertahankan akses ke permintaan scan, pinjaman fisik, pengembalian, dan riwayat BPKB serta layanan arsip dinamis. |
| Arsip Keluar | Akses BPKB Keluar dan pemulihannya tetap mengikuti prosedur dan izin yang berlaku. |
| Digitalisasi | Smart Folder Scanner dan Verifikasi OCR tetap membuka fitur BPKB yang sudah tersedia. |

Ketiga arsip lama tetap menggunakan formulir, tabel, berkas, aturan box, label, integrasi, dan hak akses masing-masing. Pertahankan pula OCR, peminjaman, pengembalian, pengeluaran dan pemulihan BPKB. Tidak ada migrasi atau penyalinan data ketiganya ke Arsip Bidang. Penambahan jenis surat pada Arsip Bidang tidak mengubah formulir Surat Penyerahan.

Seluruh rancangan berikut berlaku untuk Arsip Bidang. Admin Arsip tidak otomatis mendapat akses ke tiga arsip lama, termasuk melalui statistik, pencarian, tautan langsung, dan unduhan.

## Pembagian kewenangan untuk implementasi

| Kegiatan | Superadmin | Admin Aset | Admin Arsip |
|---|---|---|---|
| Menugaskan pengguna ke unit arsip | Ya | Tidak | Tidak |
| Mengelola jenis surat dan formulir | Semua unit | Unit penugasan | Unit penugasan |
| Registrasi, lokasi, pencarian, layanan, dan laporan arsip | Semua unit | Unit penugasan | Unit penugasan |
| Mengelola aset tanah dan kendaraan | Sesuai izin saat ini | Sesuai izin saat ini | Tidak |
| Menghapus permanen dokumen | Sesuai aturan modul | Tidak | Tidak |

OPD dan KPB tetap mengikuti izin yang ada. Izin menghapus jenis surat tidak memberikan hak menghapus dokumen.

## Unit pengelola

Gunakan master OPD yang ada sebagai induk SKPD. Buat unit pengelola arsip di bawah OPD dan relasi penugasan pengguna ke unit tersebut. Mulai dengan satu unit Bidang Aset. Setiap jenis surat, box, dan dokumen memiliki unit pengelola. Layanan mengikuti unit dokumen.

Bedakan unit pengelola dengan OPD asal atau pemilik dokumen. Misalnya, surat usulan dari Dinas Pendidikan dapat disimpan oleh Bidang Aset. Mengubah lokasi penyimpanan tidak mengubah OPD pemilik.

Jangan mengambil unit penugasan dari users.opd_id secara otomatis. UserController saat ini mengosongkan opd_id dan sub_opd_id untuk pengguna selain OPD dan KPB. Gunakan penugasan eksplisit dan batasi hasil pencarian, ringkasan, ekspor, unduhan, dan daftar kategori sesuai unit. Pisahkan cache kategori menurut cakupan akses.

## Jenis surat dan registrasi

Gunakan archive_types dan schema_fields yang sudah ada. Contoh jenis Surat Tugas memiliki kolom tujuan, petugas, tanggal mulai, dan tanggal selesai. Admin dapat menambah jenis baru tanpa perubahan program.

- Jenis yang belum dipakai dapat dihapus. Jika sudah terhubung dengan dokumen atau box, sediakan pilihan nonaktifkan dan pertahankan riwayat.
- Perubahan form harus menjaga nilai lama tetap terbaca. Gunakan identitas kolom yang stabil saat mengganti label.
- Pisahkan jenis surat dari arah surat. Masuk, keluar, dan internal dapat menjadi pilihan pada formulir jika diperlukan.
- Disposisi dan persetujuan surat belum masuk lingkup awal.

| Bentuk dokumen | Lokasi fisik saat selesai didaftarkan | Berkas digital |
|---|---|---|
| Fisik | Wajib | Opsional |
| Elektronik | Tidak diperlukan | Wajib |
| Fisik dan digital | Wajib | Wajib |

Alur contoh dimulai saat Admin Arsip membuat jenis Surat Tugas. Petugas memilih jenis tersebut, melengkapi metadata, lalu mengunggah dokumen atau mencatat lokasi sesuai bentuknya. Dokumen muncul dalam katalog unit. Hanya arsip dengan fisik yang bisa dipinjam secara fisik.

## Tahapan pengembangan dan syarat rilis

Setiap tahap menghasilkan perubahan kecil yang bisa diuji terpisah. Gunakan lingkungan uji dengan database, penyimpanan berkas, cache, dan antrean terpisah. Siapkan data contoh tanpa identitas asli. Catat versi aplikasi, hasil uji, dan selisih terhadap kondisi awal sebelum melanjutkan.

### 0. Catat kondisi awal dan buktikan pemulihan

- Periksa jumlah baris secara baca-saja di `archive_types`, `archive_boxes`, `archive_items`, `archive_attachments`, dan `archive_loans` pada lingkungan tujuan. Cocokkan referensi file utama dan lampiran dengan disk lokal dan publik. Jika kosong, lewati pemetaan data lama. Jika ada isinya, pisahkan daftar temuan untuk ditinjau tanpa menghapus atau memasukkannya otomatis ke unit tertentu.
- Saat rancangan disusun, workspace berisi satu berkas di `storage/app/public/dynamic`. Status dan keterkaitannya dengan database belum diketahui. Direktori ini termasuk dalam cakupan `app/public` pada konfigurasi backup. Periksa juga apakah akses langsung ke berkas lama dibatasi.
- [DynamicArchiveService](../../app/Services/Elabel/DynamicArchiveService.php) menulis ke `dynamic/` pada disk [local](../../config/filesystems.php), yaitu `storage/app/private/dynamic`. [Konfigurasi backup](../../config/backup.php) mencakup `app/public` dan `app/private/elabel`. Tambahkan cakupan direktori privat dinamis sebelum menerima dokumen pertama. Pastikan jadwal backup lama tetap berhasil pada instalasi tanpa direktori tersebut.
- Pulihkan backup penuh database dan berkas ke lingkungan terisolasi. Uji satu dokumen dinamis contoh beserta lampiran dan contoh dari setiap katalog lama. Cocokkan jumlah data, relasi, ukuran dan checksum berkas. Catat waktu pemulihan dan hasil buka dokumen. Backup database saja tidak mencakup file.
- Catat daftar rute, izin, isi katalog, status pinjaman, isi box, dan referensi berkas khusus sebelum perubahan. Jalankan matriks regresi di bawah sebagai pembanding.

### 1. Pisahkan perubahan dan lindungi menu lama

- Tambahkan sakelar fitur Arsip Bidang yang awalnya nonaktif. Terapkan pada rute baru, menu, statistik tambahan, tugas latar belakang, dan penugasan peran baru. Saat nonaktif pertahankan akses lama. Pisahkan kondisi fitur dari pemeriksaan izin pengguna.
- Gunakan [ArchiveNavigation](../../app/Services/Elabel/ArchiveNavigation.php) untuk tiga tampilan. Pisahkan penyusunan tautan per kelompok. Jika pemuatan kategori dinamis gagal, catat kegagalan dan tampilkan menu statis yang diizinkan. Jangan memberikan akses tambahan saat pemeriksaan izin gagal.
- Gunakan migration baru yang menambah struktur unit dan relasi pada tabel dinamis. Jangan menyunting migration yang sudah dijalankan, mereset database bersama, atau mengubah tabel arsip khusus. Uji instalasi baru dan peningkatan versi lama. Tambahkan batasan wajib setelah referensi valid.
- Pisahkan validasi masukan dalam Form Request, otorisasi per objek dalam Policy, dan operasi penyimpanan serta layanan dalam kelas sesuai tanggung jawabnya. Gunakan rute bernama dan pertahankan URL lama. Hindari perubahan umum pada model OPD atau pengguna yang dapat mengubah cakupan modul lain.

### 2. Batasi akses sebelum mengaktifkan akun

- Verifikasi tipe kolom role, enum UserRole, form akun, penugasan, dan tujuan login. Batasi `admin_arsip` pada fungsi yang diizinkan. Periksa juga rute yang saat ini hanya memerlukan login. Jangan memasukkan role baru ke seluruh grup rute eLABEL.
- Dashboard Arsip untuk Admin Arsip hanya mengambil statistik unit yang diizinkan. Terapkan batas unit sebelum mengambil data, termasuk pencarian global, lampiran, laporan, ekspor, cache, dan proses latar belakang. Akun tanpa penugasan tidak melihat data unit mana pun.
- Lulus jika dua akun dengan unit berbeda hanya dapat membuka objek unit masing-masing, izin dicabut segera setelah penugasan berakhir, dan hak Superadmin, Admin Aset, OPD serta KPB tetap sesuai kondisi awal.

### 3. Bangun alur arsip dinamis dari awal sampai selesai

1. Selesaikan satu alur Surat Tugas dari jenis dan form, registrasi, lokasi atau unggahan, katalog hingga unduhan. Uji tiga bentuk dokumen dan perubahan versi formulir.
2. Simpan unggahan di disk privat dengan nama unik buatan aplikasi. Validasi isi, format, batas ukuran dan kewenangan. Periksa hasil penyimpanan sebelum menyimpan referensi. Saat mengganti berkas, pertahankan versi lama sampai transaksi database berhasil. Bersihkan hanya file baru milik operasi yang gagal. Uji kegagalan tulis dan pembatalan transaksi.
3. Lindungi relasi kategori, box, dokumen, lampiran dan pinjaman dari penghapusan berantai pada [skema awal](../../database/migrations/2026_09_02_000001_create_dynamic_archives_tables.php). Nonaktifkan kategori yang dipakai. Pisahkan pengeluaran, pemulihan, dan penghapusan permanen. Uji bahwa riwayat tetap terbaca.
4. Validasi unit, kategori dan kapasitas box di server. Gunakan transaksi dan penguncian saat mengisi slot terakhir, menyetujui pinjaman dan mencatat pengembalian. Uji dua permintaan bersamaan pada mesin database setara produksi. Hanya satu boleh memperoleh slot atau pinjaman yang sama.
5. Lanjutkan ke impor, unggah massal, laporan, dan digitalisasi setelah alur tunggal lulus. Uji simulasi impor, pelaporan baris gagal, serta pengulangan proses tanpa duplikasi.

### 4. Matriks regresi sebelum setiap rilis

| Area | Bukti yang harus lulus di lingkungan uji |
|---|---|
| BPKB | Katalog, PDF, pemilihan box, OCR, pinjam dan kembali, keluar dan restore tetap berfungsi. Jalankan pengujian ElabelBpkb dan ElabelLoanIntegrity yang ada. |
| Sertifikat tanah | Pendaftaran dari aset SIPAT dengan NIBAR, validasi status, tautan PDF, box, label, merge dan split tetap sesuai. |
| Surat Penyerahan | Tambah, edit, PDF dan penempatan box berdasarkan lokasi tetap sesuai. Perubahan jenis surat dinamis tidak mengubah formulir ini. |
| Modul lain | Login dan halaman utama tiap role, SIPAT tanah, kendaraan eRANDIS, bangunan, master OPD, pencarian dan backup tetap berjalan. |
| Menu dan izin | Jalankan ElabelAccessControlTest dan tambah tes navigasi permanen untuk sidebar, topbar, mobile, kategori kosong, gangguan kategori dan menu aktif. Uji sakelar aktif dan nonaktif. |
| Keutuhan data | Setelah menjalankan hanya operasi Arsip Bidang, bandingkan kembali ID, relasi, status, lokasi dan checksum file ketiga katalog khusus. Selisih yang tidak dijelaskan menghentikan rilis. |

### 5. Rilis terbatas dan pemulihan

- Mulai di Bidang Aset setelah pemeriksaan A0–A5 dan regresi pilot lulus. Pantau kegagalan unggahan, unduhan, akses, antrean, dashboard dan backup penuh pertama. Jangan perluas ke bidang lain bila ada selisih data atau kegagalan izin.
- Bila terjadi gangguan, hentikan operasi tulis dan tugas baru Arsip Bidang, nonaktifkan fiturnya, dan tangguhkan akses akun baru. Pastikan akses lama tetap berjalan. Simpan log dan catat transaksi sejak rilis.
- Jika perlu kembali ke versi aplikasi lama, pastikan versi tersebut dapat membaca nilai role dan data yang tersimpan. Jangan mengembalikan aplikasi yang belum mengenal `admin_arsip` selama masih ada akun dengan nilai itu. Pertahankan tabel tambahan dan data yang sudah masuk.
- Jika data rusak, pulihkan salinan terisolasi dan bandingkan dengan transaksi setelah backup. Pulihkan hanya objek terdampak setelah peninjauan. Hindari menimpa database bersama yang memuat perubahan terbaru modul lain. Ulangi matriks regresi sebelum membuka kembali fitur.

Rujukan teknis untuk implementasi meliputi [panduan otorisasi OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) dan [panduan unggahan berkas OWASP](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html).
