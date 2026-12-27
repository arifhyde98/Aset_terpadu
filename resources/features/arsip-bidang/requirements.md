# Spesifikasi final Manajemen Arsip Terpadu

**[Rilis production 26 Desember 2026](../../../docs/elabel/audit/2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. [UAT A9 selesai pada 27 Desember 2026](../../../docs/elabel/audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9) atas keputusan pemilik.

**Riwayat hingga A6.3** Implementasi A0–A5, tahap [A5.1 — Hardening A0–A5](../../../docs/elabel/hardening-arsip-bidang-a5.1.md), perbaikan Form Builder pasca-UAT, serta **Paket A6.1 V4 (Berkas Kegiatan Manual)** telah lulus audit independen Codex, terintegrasi (commit `3b5280b`), dimigrasikan ke production (`56` migrasi `Ran`, `74` tabel), dan **aktif pada pilot terbatas Unit ID `1` (Bidang Aset)** dengan `ARSIP_BIDANG_DOSSIER_ENABLED=true` ([laporan audit V4](../../../docs/elabel/audit/2026-12-23-audit-final-a6.1-v4.md)). **Paket A6.1.1 V2 (Penyempurnaan UX Berkas Kegiatan)** tanpa perubahan skema telah **lulus audit independen Codex, audit pascaintegrasi (`12/12` identik), dan UAT teknis terisolasi (`10/10` PASS + `7/7` JS race + `32` kombinasi Chrome Codex)** serta source code-nya telah terintegrasi ([laporan audit V2](../../../docs/elabel/audit/2026-12-23-audit-final-a6.1.1-v2.md)); penerimaan operasional petugas lapangan di production belum dikonfirmasi. Backlog minor UX (`UX-P3-01`, `UX-P3-02`, `UX-P3-03`) dicatat tanpa mengubah roadmap. **Paket A6.2 V2 (Templat Berkas Kegiatan)** telah lulus audit independen Codex, terintegrasi (`30/30` identik), dimigrasikan ke production (`57` migrasi `Ran`, `76` tabel, Batch `30`), dan **aktif terbatas pada pilot Unit ID `1`** (`ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED=true`; [laporan audit V2](../../../docs/elabel/audit/2026-12-23-audit-final-a6.2-v2.md)); penerimaan operasional petugas lapangan di production belum dikonfirmasi. **BACKLOG-01** (Cetak QR Label Box mandiri) & **BACKLOG-02** (Privasi hitungan dokumen box) **V2** tanpa migrasi baru dan tanpa perubahan `.env` telah **selesai, lulus audit independen & pascaintegrasi Codex (`19/19` identik, Chrome PDF + `jsQR` `63/63` & `10/10`, `45` asersi privasi, regresi MySQL `159` tes / `2.756` asersi), dan terintegrasi** ([laporan audit V2](../../../docs/elabel/audit/2026-12-24-audit-final-backlog-01-02-v2.md)); pengujian cetak pada printer fisik belum dilakukan. **A6.3 (Stock Opname)** *(V3 aktif di pilot Unit 1, batch 31, rilis awal 24 Desember 2026)* → **A7–A9**. Kotak kosong menandakan pekerjaan atau UAT yang belum dibuktikan. Urutan utama tetap merujuk pada [panduan eksekusi](../../../docs/elabel/eksekusi-arsip-bidang.md) dan [keputusan lingkup dan struktur menu](../../../docs/elabel/rancangan-arsip-bidang.md).

## 1. Hasil yang dituju

Prioritas P0 ialah menjaga data lama dan membatasi akses. Prioritas P1 ialah mengoperasikan satu unit Bidang Aset dari registrasi sampai pengembalian. Prioritas P2 ialah memperluas kapasitas dan layanan kantor. Semua pekerjaan berada di SIPAT Terpadu, modul eLABEL. Kode paket di bawah menunjukkan urutan pekerjaan, bukan versi yang sudah dirilis.

Arsip Bidang meneruskan Arsip Dinamis sebagai modul independen dan universal. Pertahankan identitas data, lima tabel inti, URL dan satu dashboard. BPKB, sertifikat tanah, dan surat penyerahan mempertahankan jalur tulis masing-masing; pintasan menuju ketiga katalog lama yang masih tampil merupakan **kondisi transisi existing** yang akan dipisahkan ke modul masing-masing melalui proyek tersendiri. **Tidak ada integrasi, referensi, pencarian, maupun ketergantungan baru** antara Arsip Bidang dengan ketiga katalog lama tersebut, tidak ada penyalinan ke `archive_items`, perubahan lokasi berkas khusus, atau pemberian akses otomatis bagi Admin Arsip.

### Cerita pengguna dan kriteria penerimaan

- [ ] Sebagai Superadmin, saya menugaskan dua petugas pada dua unit di satu OPD. Setiap petugas hanya dapat menemukan, membuka, mencetak atau mengunduh data yang diizinkan. Pencabutan penugasan berlaku pada permintaan berikutnya, termasuk hasil ekspor yang sudah jadi.
- [ ] Sebagai Admin Aset, saya tetap membuka tiga katalog khusus dan melakukan pekerjaan sebelumnya. Penugasan Arsip Bidang hanya membatasi pekerjaan di arsip umum.
- [ ] Sebagai Admin Arsip, saya membuat jenis Surat Tugas, menerbitkan formulir, mendaftarkan tiga bentuk dokumen, menemukan map atau file dan melihat riwayat. Perubahan form berikutnya tidak mengubah data lama.
- [ ] Sebagai petugas, saya dapat mengelompokkan dokumen satu kegiatan dan mengecek kelengkapan, meminjamkan, menerima kembali serta mencocokkan isi box. Dua petugas tidak dapat mengambil slot atau dokumen terakhir secara bersamaan.
- [ ] Sebagai pengelola, saya memperoleh laporan dengan filter, total, waktu cetak, unit, kop dan pejabat sesuai konfigurasi SIPAT. Baris Excel dan PDF sesuai dengan layar untuk izin dan waktu data yang sama.
- [ ] Sebagai pemeriksa berwenang, saya dapat menelusuri perubahan, versi, alasan keluar, dan keputusan retensi tanpa membuka isi dokumen di luar izin saya.

### Alur pengguna

```mermaid
flowchart TD
    A[Login] --> B[Dashboard Arsip sesuai izin]
    B --> C{Pilih pekerjaan}
    C --> D[Katalog khusus sesuai izin]
    D --> E[Halaman asli dan aturan lama]
    C --> F[Pilih unit dan jenis aktif]
    F --> G[Isi form sesuai versi]
    G --> H{Bentuk}
    H -->|Fisik| I[Box wajib dan map opsional]
    H -->|Elektronik| J[Unggah file utama]
    H -->|Keduanya| K[Box dan file utama]
    I --> L[Validasi dan registrasi]
    J --> L
    K --> L
    L --> M[Katalog dan berkas kegiatan]
    M --> N[Layanan dan pengembalian]
    M --> O[Inventaris dan evaluasi retensi]
```

### Alur sistem dan data

```mermaid
flowchart TD
    A[Request] --> B[Autentikasi dan akses rute]
    B --> C[Unit aktif dan Policy]
    C --> D[Form Request dan controller]
    D --> E[Service memeriksa referensi dan file privat]
    E --> F[Transaksi dan kunci data terkait]
    F --> G[Model dan audit perubahan]
    G --> H{Commit berhasil}
    H -->|Ya| I[Observer setelah commit]
    I --> J[Invalidasi cache unit dan antrean]
    H -->|Tidak| K[Rollback dan bersihkan hanya file baru]
    C -->|Ditolak| L[Hentikan tanpa data]
```

## 2. Peta pekerjaan untuk 32 submenu

Kode paket mengacu pada panduan eksekusi. URI relatif di kolom tujuan memakai awalan `/elabel/dynamic/`. GET menjadi metode bawaan. Tanda “lama” menunjukkan tujuan yang dipertahankan. Rute baru harus memiliki nama `elabel.dynamic.*`, didaftarkan sebelum parameter bebas dan menggunakan batas angka untuk ID. Gunakan [rute aktual](../../../routes/elabel.php) sebagai kontrak bagi tautan lama. Setiap baris harus dapat diuji dari sidebar, topbar dan mobile. Menu yang belum siap tetap tersembunyi.

| ID | Kelompok dan submenu | Paket | Tujuan dan syarat lulus |
|---|---|---|---|
| 01 | Registrasi Arsip · Tambah Arsip | A4 | items/create dan POST items lama. Pilih jenis aktif dan bentuk, validasi lokasi dan file. Jika belum ada jenis, tampilkan tindakan sesuai izin. |
| 02 | Registrasi Arsip · Import Massal | A7 | imports, POST imports/preview dan POST imports/{id}/commit. Templat per versi, kesalahan per baris dan simulasi tanpa menulis dokumen. |
| 03 | Registrasi Arsip · Upload Massal | A7 | uploads dan POST uploads. Cocokkan nomor register dalam unit, tampilkan konflik, jangan timpa file. |
| 04 | Katalog Dokumen · Seluruh Arsip | A4 / A6.1 | items/catalog lama dengan filter unit, nomor, nama, tahun, jenis, bentuk dan akses. Tab **Berkas Kegiatan Manual** masuk A6.1 (sakelar `ARSIP_BIDANG_DOSSIER_ENABLED=false`, bersumber eksklusif dari `archive_items` tanpa rujukan katalog khusus). |
| 05 | Katalog Dokumen · Katalog BPKB | A0 | elabel.bpkb.index lama, detail dan tombol asli tetap bekerja. |
| 06 | Katalog Dokumen · Katalog Sertifikat | A0 | elabel.sertifikat.index lama, tautan NIBAR tetap bekerja. |
| 07 | Katalog Dokumen · Surat Penyerahan | A0 | elabel.surat-penyerahan.index lama, tanpa perubahan form. |
| 08 | Katalog Dokumen · Kategori Dinamis | A3 | categories menampilkan jenis aktif yang diizinkan. Klik menuju items?type_id={id} dan pertahankan filter saat berpindah halaman. |
| 09 | Penyimpanan Fisik · Manajemen Ruangan | A3 | rooms, POST rooms, PATCH rooms/{id}. Kode unik per unit, nonaktifkan hanya jika kosong. |
| 10 | Penyimpanan Fisik · Manajemen Rak | A3 | racks, POST racks, PATCH racks/{id}. Ruangan satu unit, nomor tingkat tervalidasi. |
| 11 | Penyimpanan Fisik · Manajemen Box | A3 | boxes lama. Pilih jenis, rak, tingkat, kapasitas. Pertahankan pintasan box khusus. Tab Stock Opname masuk A6. |
| 12 | Penyimpanan Fisik · Manajemen Map | A3 | folders, POST folders, PATCH folders/{id}. Wajib satu box, kode unik dalam box. |
| 13 | Penyimpanan Fisik · Cetak Label | A3 | labels dan boxes/{id}/label lama. Cetak kode lokasi dan QR ke halaman login terlindungi, tanpa isi dokumen. |
| 14 | Penyimpanan Fisik · Pemindahan Arsip | A5 | movements dan POST movements. Catat asal, tujuan, petugas, waktu dan alasan. Tolak lintas unit atau box penuh. |
| 15 | Layanan Arsip · Permintaan Dokumen | A5 | loans dan POST loans lama. Permintaan scan atau pinjam dari detail, pilih sumber BPKB bila berizin. |
| 16 | Layanan Arsip · Peminjaman Fisik | A5 | loans?jenis_layanan=pinjam_fisik. Tambah filter server. POST loans/{id}/approve atau reject hanya saat pending. |
| 17 | Layanan Arsip · Sedang Dipinjam | A5 | loans?jenis_layanan=pinjam_fisik&status=approved. Tampilkan tenggat dan pinjaman aktif saja. |
| 18 | Layanan Arsip · Pengembalian | A5 | returns menampilkan yang masih dipinjam, POST loans/{id}/returned lama mencatat petugas, waktu dan kondisi. |
| 19 | Layanan Arsip · Riwayat Layanan | A5 | loans dengan filter waktu, jenis dan status termasuk returned. Pertahankan pintasan riwayat BPKB. |
| 20 | Arsip Keluar · Dokumen Keluar | A5 | exits dan POST items/{id}/exit. Alasan wajib, berkas dan riwayat tersimpan. BPKB Keluar tetap ke elabel.bpkb-deleted.index. |
| 21 | Arsip Keluar · Pemulihan Arsip | A5 | exits?state=open dan POST exits/{id}/restore. Periksa lokasi dan duplikasi, cegah pemulihan berulang. |
| 22 | Digitalisasi · Smart Folder Scanner | A0 | elabel.bpkb.smart-extractor.index lama. Hanya BPKB sesuai hak akses. |
| 23 | Digitalisasi · Verifikasi OCR | A0 | elabel.bpkb.index?ocr_status=pending lama. Persetujuan OCR tetap di jalur BPKB. |
| 24 | Digitalisasi · Belum Digitalisasi | A4 | items?digital=missing. Tampilkan fisik tanpa file utama, bedakan file rusak dari belum dipindai. |
| 25 | Laporan · Rekapitulasi Arsip | A7 | reports/items. Rekap jenis, tahun, unit, status, bentuk. Tab evaluasi retensi masuk A8. |
| 26 | Laporan · Laporan Penyimpanan | A7 | reports/storage. Kapasitas, slot terpakai, sisa dan selisih stock opname. |
| 27 | Laporan · Laporan Peminjaman | A7 | reports/loans. Aktif, jatuh tempo, terlambat, kembali dan ditolak. |
| 28 | Laporan · Riwayat Aktivitas | A5 | reports/activity. Cari objek, petugas, aksi dan tanggal, batasi isi sesuai izin. |
| 29 | Pengaturan · Unit Pengelola Arsip | A2 | units, POST units, PATCH units/{id}, PUT units/{id}/members. Superadmin mengelola unit dan penugasan. |
| 30 | Pengaturan · Master Jenis Arsip | A3 | types lama. CRUD dengan Policy per unit, cegah penghapusan jenis terpakai. |
| 31 | Pengaturan · Form Builder | A3 | forms dan POST types/{id}/versions. Pratinjau, validasi dan terbitkan versi baru. |
| 32 | Pengaturan · Konfigurasi Penyimpanan | A3 | storage-settings dan PUT storage-settings. Nilai bawaan kapasitas, format label dan batas unggahan per unit di bawah batas sistem. |

Dashboard Arsip tetap di `elabel.dashboard`. Untuk Admin Arsip gunakan cabang khusus sebelum query lama. Tampilkan hanya jumlah dokumen unit, kelengkapan digital, pinjaman aktif dan kapasitas. Pertahankan izin tindakan diagnosis, pembersihan log dan resolusi duplikat khusus. Pertahankan akses lama ke `elabel.peminjaman.index` dengan filter `loan_type` dan `status` BPKB, terpisah dari nilai status pinjaman dinamis.

## 3. Hak akses dan perilaku operasional

- Superadmin dapat memilih unit aktif. Admin Aset dan Admin Arsip bekerja dalam unit penugasan aktif. Saat hanya ada satu unit, pilih otomatis. Jika beberapa, pengguna memilih satu dan server memvalidasi ulang setiap permintaan. Tanpa unit, tampilkan keadaan kosong dan tolak tindakan. Izin arsip khusus Admin Aset tetap independen.
- Untuk Admin Arsip, izinkan hanya rute akun yang diperlukan, logout, dashboard terbatas, dan fungsi arsip umum yang diizinkan. Uji landing, login biasa, beranda, pencarian terpadu, asisten AI, API, halaman print, file, pekerjaan antrean dan ekspor. Jangan menambahkan Admin Arsip ke middleware induk eLABEL secara menyeluruh. Pisahkan grup dashboard dan grup dinamis, pertahankan middleware rute khusus. Samakan pemeriksaan pada controller, kebijakan dan menu.
- Tingkat akses internal unit menjadi bawaan. Untuk terbatas, rahasia dan sangat rahasia, perlu pemberian izin per objek serta unit aktif. Bedakan izin metadata, baca file, unduh, edit dan pinjam. Untuk dua tingkat terakhir batasi pemberian izin kepada Superadmin. Jangan tampilkan isi, hasil pencarian, hitungan atau relasi yang ditolak. Superadmin tetap tunduk pada aturan dokumen sensitif, uji pengecualian CheckRole yang ada. Tingkat ini rancangan teknis internal yang perlu dipadankan dengan kebijakan instansi.
- Form menyimpan kunci stabil, label, tipe, wajib, opsi dan urutan. Validasi ulang metadata di server dengan versi tersimpan, tolak kunci asing, batasi tipe, panjang, jumlah dan ukuran. Gunakan daftar ikon aman. Dokumen baru mengambil versi terbit terbaru, dokumen lama memakai versi asal. Terapkan pembatasan saat cetak, ekspor dan pencarian juga.
- Alur pinjam fisik memakai pending → approved → returned atau pending → rejected. Scan berakhir pada approved atau rejected, tanpa mengubah lokasi atau status fisik. Persetujuan tidak otomatis memberi akses unduh. Jaga slot box untuk dokumen yang dipinjam. Penyerahan keluar, pemindahan dan pinjaman diblokir bila saling bertentangan. Keluar tidak menghapus arsip.
- Pisahkan kondisi digital, ketersediaan fisik dan fase aktif atau inaktif. Status layanan dihitung dari transaksi, jangan menerima status bebas pada input. Simpan waktu transaksi dalam UTC dan tampilkan dalam Asia/Makassar. Tanggal target berbentuk tanggal lokal. Terlambat jika lewat tanggal target dan belum kembali.
- Gunakan Blade dan komponen SIPAT, Vite, tema instansi dan dialog konfirmasi tunggal. Pesan gagal mempertahankan input aman. Sediakan keadaan kosong, indikator proses, navigasi keyboard dan tampilan mobile. Gunakan paginasi server, filter yang bertahan, dan ekspor terotorisasi dengan penanganan teks yang berpotensi menjadi formula.
- **Standar Panduan Penggunaan Fitur Baru Manajemen Arsip Bidang (ditetapkan sejak A6.1.1):** Setiap fitur baru wajib mempertimbangkan dan menyediakan:
  1. **Panduan penggunaan** yang jelas (ringkasan singkat di halaman + modal panduan lengkap non-bertumpuk, memakai Bahasa Indonesia sederhana dan profesional untuk pegawai nonteknis).
  2. **Penjelasan setiap proses** agar petugas memahami fungsi, perbedaan istilah, dan dampak tindakan sebelum menyimpan atau mengunci data.
  3. **Petunjuk langkah berikutnya** yang kontekstual sesuai keadaan data aktual (tanpa memakai kelas `.alert` yang menutup otomatis, dan tanpa membocorkan data sensitif tersembunyi).
  4. **Contoh pengisian** berbasis pekerjaan pemerintahan (misalnya *Perjalanan Dinas Pengukuran*).
  5. **Keadaan kosong yang informatif** yang membedakan kondisi belum ada data sama sekali dari kondisi hasil pencarian/filter kosong.
  6. **Aksesibilitas dan responsivitas** yang memastikan keterbacaan kontras pada Light Mode & Dark Mode serta jangkauan tindakan utama pada desktop, tablet, dan mobile (`390px`) tanpa menggeser tabel secara horizontal.

## 4. Batas penerapan kantor

Penerapan pertama mengelola dokumen yang telah diterima atau selesai. Disposisi, tanda tangan elektronik, OCR umum dan pemusnahan otomatis tidak masuk rilis ini. Keputusan retensi, tingkat keamanan, pejabat berwenang dan format laporan disahkan instansi sebelum fitur terkait digunakan. Cakupan satu SKPD dibuktikan melalui uji dua unit, pemulihan dan beban. Jangan menjanjikan kapasitas berdasarkan hitungan dokumen saja.

Lanjut ke [desain teknis dan ERD](../../../docs/elabel/desain-teknis-arsip-bidang.md) serta [urutan pelaksanaan](../../../docs/elabel/eksekusi-arsip-bidang.md).


### A6.3 V3 — Pemeriksaan fisik per box

1. Pilih box atau masukkan kode secara manual bila kamera tidak tersedia. Bila dua input menunjuk box berbeda, tolak sebelum membuat sesi. Abaikan hasil pemindaian dan verifikasi lama setelah dialog ditutup.
2. Tampilkan dokumen sesuai izin saat ini. Nol baris terlihat tidak membuktikan box kosong. Batasi catatan awal dan akhir pada petugas dengan cakupan penuh, termasuk setelah izin dicabut. Kecualikan catatan dari pencarian.
3. Simpan daftar awal. Jika lokasi, siklus atau pinjaman berubah setelah pemeriksaan terakhir, wajibkan pemeriksaan ulang. Tampilkan dokumen masuk secara terpisah dan minta konfirmasi untuk daftar yang sama.
4. Validasi versi sesi dan kondisi terkini dalam transaksi saat penutupan. Izinkan selisih yang sudah diperiksa. Kunci hasil tanpa memindahkan dokumen induk.
5. Kirim `review_token` dari detail baris saat menyimpan hasil. Periksa kondisi dokumen setelah memperoleh kunci transaksi. Tolak formulir lama tanpa mengubah versi, hasil atau riwayat. Tampilkan alasan perubahan pada baris dan formulir. Petugas memilih ulang hasil setelah memeriksa kondisi terbaru.

### Ketentuan stabilisasi A6.3.1–A9

1. Hitungan kategori, Form Builder, laporan dan ekspor mengikuti izin metadata terkini. Pengguna perlu membuat ekspor baru bila akses terhadap salah satu dokumen dalam berkas lama hilang.
2. Setelah mutasi fisik, periksa ulang meski kondisi akhir sama. Temuan dari luar box hanya dapat dinyatakan lengkap setelah lokasi sistem sesuai dan ditinjau kembali. Label tanpa selisih mengacu pada cakupan pengguna.
3. Penahanan berlaku pada dokumen di seluruh versi JRA. Perubahan versi aturan tidak mencabut penahanan. Tidak ada pemusnahan atau pemindahan otomatis.
4. Sidebar, topbar dan menu seluler menyediakan pintasan Berkas Kegiatan, Templat Berkas Kegiatan dan Stock Opname sesuai unit, sakelar dan kesiapan skema. Jalur lama melalui tab tetap tersedia.

### Data awal BMD untuk Bidang Aset

Tujuannya mengurangi input awal petugas melalui jenis dokumen, kolom dinamis dan templat kegiatan yang sudah tersedia. Pemasangan dipicu terpisah dari seeder umum.

- [x] Pratinjau memperlihatkan apa yang akan ditambah dan dilewati tanpa menulis data.
- [x] Hanya Unit 1 dengan kode `BPKAD-BIDANG-ASET` dan aktor berizin dapat memasang data saat fitur aktif.
- [x] Jenis dokumen mempunyai versi awal. Templat membedakan bukti wajib dan opsional, termasuk dua varian pengadaan APBD.
- [x] Pengulangan menjaga suntingan dan status nonaktif. Kegagalan membatalkan semua penambahan beserta catatan audit.
- [x] Tidak membuat dokumen, lokasi, retensi, izin, atau relasi ke tiga arsip lama.
