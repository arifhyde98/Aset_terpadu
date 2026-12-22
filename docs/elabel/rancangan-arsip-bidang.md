# Rancangan Manajemen Arsip Bidang Aset

Status dokumen ini adalah rancangan pengembangan. Hak akses aplikasi yang berjalan belum berubah.

## Keputusan lingkup

- Arsip Bidang adalah modul tambahan di SIPAT Terpadu. Pintu masuknya berada di menu Manajemen Arsip.
- Pengguna awal berada di Bidang Aset. Struktur data harus bisa menampung bidang lain dalam satu SKPD.
- Admin Aset tetap dapat mengelola arsip. Tambahkan peran khusus Admin Arsip.
- Sistem mendukung arsip fisik, dokumen elektronik, serta dokumen yang memiliki kedua bentuk.
- Pengelola dapat menambah, melihat, mengubah, dan menghapus jenis surat melalui Master Jenis Arsip dan mengatur kolomnya melalui Form Builder.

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

## Usulan pembagian kewenangan

| Kegiatan | Superadmin | Admin Aset | Admin Arsip |
|---|---|---|---|
| Menugaskan pengguna ke unit arsip | Ya | Tidak | Tidak |
| Mengelola jenis surat dan formulir | Semua unit | Unit penugasan | Unit penugasan |
| Registrasi, lokasi, pencarian, layanan, dan laporan arsip | Semua unit | Unit penugasan | Unit penugasan |
| Mengelola aset tanah dan kendaraan | Sesuai izin saat ini | Sesuai izin saat ini | Tidak |
| Menghapus permanen dokumen | Sesuai aturan modul | Tidak | Tidak |

OPD dan KPB tetap mengikuti izin yang ada. Izin menghapus jenis surat tidak memberikan hak menghapus dokumen.

## Unit pengelola

Gunakan master OPD yang ada sebagai induk SKPD. Usulkan unit pengelola arsip di bawah OPD dan relasi penugasan pengguna ke unit tersebut. Mulai dengan satu unit Bidang Aset. Setiap jenis surat, box, dan dokumen memiliki unit pengelola. Layanan mengikuti unit dokumen.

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

## Urutan implementasi dan pengujian

1. Petakan unit dan data arsip dinamis yang akan digunakan oleh Arsip Bidang tanpa mengubah OPD pemilik. Tinjau data yang belum dapat dipetakan sebelum mengaktifkan batas akses.
2. Tambahkan admin_arsip pada UserRole, periksa skema kolom role, form akun, otorisasi rute dan tujuan setelah login. Arahkan Admin Arsip ke Dashboard Arsip dengan ringkasan terbatas pada unit penugasannya. Uji akses langsung ke modul lain, termasuk halaman yang hanya memeriksa login.
3. Terapkan cakupan unit pada kategori, dokumen, box, layanan, file, dan statistik. Uji dua unit dengan akun berbeda serta akun tanpa penugasan. Verifikasi akses admin lama tetap sesuai.
4. Aktifkan CRUD jenis surat dan registrasi tiga bentuk dokumen. Uji penggantian label form, penonaktifan kategori, peminjaman fisik, dan unduhan.
5. Uji regresi tautan, hak akses, dan alur ketiga arsip lama. Pastikan perubahan jenis surat, box, dan data Arsip Bidang tidak memengaruhi ketiganya.
