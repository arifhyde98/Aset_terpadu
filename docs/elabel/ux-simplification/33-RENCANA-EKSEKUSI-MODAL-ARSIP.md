# 33 — Rencana eksekusi lima modal Manajemen Arsip

**Status usulan untuk satu paket implementasi dan satu audit akhir.** Acuan Git `bab24eb`, [hasil 31](31-HASIL-TAB-DAN-DUA-KOLOM.md) dan [audit 32](32-AUDIT-DUPLIKASI-NAVIGASI.md). Dokumen ini belum mencatat hasil implementasi.

## Hasil yang dituju

Petugas dapat menyelesaikan satu tindakan tanpa mencari ulang dokumen atau kehilangan posisi di daftar. Antrean Layanan, Riwayat Pemindahan dan informasi dokumen tetap menjadi isi utama halaman. Setiap tindakan dibuka dengan satu klik atau melalui keyboard.

| Urutan | Halaman dan pemicu | Hasil setelah berhasil | Risiko yang harus diuji |
|---|---|---|---|
| 1 | Layanan → Terima Kembali pada baris atau kartu | Status dan hitungan diperbarui. Jika pinjaman keluar dari filter, tampilkan konfirmasi bernomor register | Salah pinjaman, pengembalian ganda, catatan lama hilang |
| 2 | Layanan → Ajukan Layanan | Kembali ke antrean dengan filter semula dan konfirmasi pengajuan | Draf hilang, salah jenis layanan, keputusan membuka formulir yang keliru |
| 3 | Pemindahan → Catat Pemindahan | Riwayat selebar halaman diperbarui dan lokasi tujuan terkonfirmasi | Map lama terbawa saat box berubah |
| 4 | Detail → Ubah Informasi di kartu Informasi Dokumen | Informasi terbaru ditampilkan. Jalur kembali ke Katalog tetap utuh | Data petugas lain tertimpa, skema metadata keliru |
| 5 | Detail → Unggah Versi Baru di Riwayat File | Versi baru terlihat, versi terdahulu tetap tersedia sesuai izin | Unggah ganda, gangguan pada Scan Cepat |

**Batas pekerjaan.** Pertahankan halaman dan submenu Pengembalian untuk antrean lintas pinjaman. Pertahankan halaman Detail, izin sensitif, keputusan layanan, Scan Cepat serta modal Ajukan Layanan dan Pindahkan yang sudah ada di Detail. Kelola Jenis, JRA, impor, unggah massal, navigasi global dan modul lain di luar paket. Tidak direncanakan migrasi, perubahan kebijakan akses, aturan bisnis atau rute baru.

## Langkah awal dan pola bersama

1. Kerjakan di salinan terisolasi dengan akun, dua unit, database dan penyimpanan berkas uji terpisah. Catat SHA awal dan jalankan tes terkait sebelum mengubah kode. Rekam tampilan awal untuk membandingkan kebutuhan gulir dan jumlah tindakan. Jangan memakai data atau kredensial produksi.
2. Gunakan [modal registrasi](../../../resources/views/elabel/dynamic/catalog/partials/register-modal.blade.php) sebagai acuan perilaku. Gunakan Bootstrap yang sudah tersedia. Untuk formulir yang sudah dirender, pindahkan elemen formulir asli setelah modal siap agar ID, nilai dan pengendali tidak rangkap. Jika inisialisasi gagal, formulir atau tautan lama tetap berfungsi. Hindari modal bertumpuk.
3. Batasi gaya dan skrip pada halaman terkait. Gunakan modal kecil untuk pengembalian dan unggah, lebih lebar untuk formulir dinamis, layar penuh di ponsel. Usahakan tombol utama terlihat pada desktop 1280×650 dan 1366×768. Biarkan isi panjang bergulir di dalam modal. Pertahankan label, fokus terlihat, urutan Tab, Escape, tombol tutup dan fokus kembali ke pemicu.
4. Pakai rute serta validasi server yang sama. Kirim FormData dengan CSRF, `_archive_unit_id`, header unit yang berlaku dan `Accept: application/json`. Kelima aksi sudah mendukung JSON. Periksa status dan hasil yang diperlukan, jangan menyisipkan respons mentah ke HTML. Pertahankan redirect HTML tanpa JS. Jangan mengubah kontrak JSON untuk pemanggil lain.
5. Setelah sukses, perbarui data dari server, pertahankan filter, halaman yang masih valid dan posisi daftar. Hindari membuka ulang modal akibat `item_id` atau fragmen pemicu yang sudah diproses. Jika perlu memuat ulang, jangan membuang draf lain. Konfirmasi tetap terlihat walau hasil tidak cocok dengan filter. Jangan menyimpan isi dokumen atau berkas di penyimpanan browser.

## Pelaksanaan berurutan

### 1. Terima Kembali

Mulai dari [kontrol per pinjaman](../../../resources/views/elabel/dynamic/operations/partials/loan-decision-controls.blade.php), [Layanan](../../../resources/views/elabel/dynamic/operations/services.blade.php) dan [Pengembalian](../../../resources/views/elabel/dynamic/operations/returns.blade.php).

- Gunakan satu modal untuk seluruh kartu dan baris. Pilih pinjaman berdasarkan ID pinjaman, tampilkan register, judul dan peminjam yang boleh dilihat. Bersihkan data saat pindah dari pinjaman A ke B.
- Hanya tampilkan untuk pinjaman fisik disetujui dengan izin `loan`. Pertahankan pemeriksaan unit, izin dan status oleh server. Gunakan POST `elabel.dynamic.services.returned` dengan kondisi baik, rusak ringan atau rusak berat.
- **Pertahankan catatan admin lama.** Jangan kirim `catatan_admin` pada pengembalian. [ArchiveLoanService](../../../app/Services/Elabel/Dynamic/ArchiveLoanService.php) mengganti catatan jika nilai baru dikirim. Catatan pengembalian terpisah memerlukan keputusan produk tersendiri.
- Tanpa JS, pertahankan tautan Pengembalian dan formulir per pinjaman. Uji dua tab mengembalikan pinjaman sama. Hanya satu transisi dan satu peristiwa pengembalian boleh tercatat.

### 2. Ajukan Layanan

- Pertahankan `serviceRequestPanel` sebagai jalur tanpa JS. Saat JS aktif, tampilkan tombol di atas antrean. Gunakan POST `elabel.dynamic.services.store`. Pertahankan pencarian dokumen, pemohon, keperluan, jenis layanan, konteks scan serta jatuh tempo khusus pinjaman fisik.
- Buka otomatis jika dokumen sah dipilih dari tautan lama atau ada galat pengajuan. Bedakan `_form_context` pengajuan dari persetujuan dan penolakan. Dokumen elektronik hanya dapat diajukan untuk scan.
- Pertahankan draf saat ditutup dan dibuka lagi dalam unit yang sama. Berikan aksi eksplisit untuk membuangnya. Uji menutup draf lalu melakukan tindakan lain pada antrean.

### 3. Catat Pemindahan

- Di [Pemindahan](../../../resources/views/elabel/dynamic/operations/movements.blade.php), tampilkan riwayat dahulu dengan satu tombol utama. Pertahankan tautan `#catat-pemindahan`, `#riwayat-pemindahan` dan dokumen terpilih dari `item_id`. Tanpa JS, formulir tetap dapat dijangkau.
- Gunakan POST `elabel.dynamic.movements.store`. Pertahankan pencarian dokumen, ringkasan asal dan tujuan, box tujuan, map opsional serta alasan wajib. Hapus pilihan map yang tidak lagi cocok. Uji lokasi asal sama, box tidak sah, dokumen elektronik, pinjaman aktif dan unit berbeda sesuai aturan server.

### 4. Ubah Informasi

- Di [Detail Arsip](../../../resources/views/elabel/dynamic/catalog/show.blade.php), gunakan formulir edit yang sudah ada beserta `@can('edit')`. Kirim POST dengan `_method=PATCH` ke `elabel.dynamic.catalog.update`. Pertahankan `lock_version`, nomor, tahun, nama dan metadata sesuai versi skema asal.
- Uji dua petugas membuka versi sama. Jika simpan kedua mendapat 409, pertahankan isian untuk ditinjau, jelaskan konflik dan tawarkan muat ulang. Jangan menaikkan versi di klien atau mengirim ulang otomatis.

### 5. Unggah Versi Baru

- Gunakan POST multipart `elabel.dynamic.items.versions.store`, `kind=primary` dan `logical_key=main`. Pertahankan izin edit, validasi tipe dan ukuran di server, penyimpanan privat serta histori. Pisahkan dari jalur Scan Cepat.
- Tampilkan nama berkas pilihan dan status proses. Saat validasi gagal, pertahankan pilihan selama elemen file masih tersedia. Jika pilihan hilang, minta pengguna memilih ulang secara jelas. Uji PDF, JPG, PNG, berkas tidak valid, batas ukuran dan pengiriman ganda.

## Perilaku saat terjadi masalah

| Kondisi | Hasil wajib |
|---|---|
| Tutup, Escape, klik latar atau pindah unit | Klik latar tidak membuang draf. Konfirmasi sebelum membuang perubahan. Pastikan pengaman unit tetap mendeteksi formulir saat modal berada di luar area utama. Jangan bawa draf antarunit atau antardokumen. |
| Simpan sedang berlangsung | Kunci klik ganda, Enter berulang dan penutupan. Gunakan batas waktu agar pengguna tidak terjebak. |
| Validasi 422 atau ukuran unggahan 413 | Tetap pada tindakan terkait, tampilkan pesan yang dapat ditindaklanjuti, fokus ke kesalahan, izinkan koreksi. Tangani respons non-JSON. |
| Sesi berakhir, izin dicabut atau unit berubah | Hentikan tindakan, jangan tampilkan data tambahan, arahkan untuk memuat ulang atau masuk kembali. |
| Konflik 409 | Jelaskan konflik sesuai konteks pinjaman, lokasi, unit atau versi. Verifikasi status terkini sebelum mencoba lagi. |
| Koneksi putus atau hasil simpan tidak pasti | Jangan klaim berhasil atau mengirim ulang otomatis. Arahkan untuk memeriksa antrean, riwayat atau versi terlebih dahulu. |

## Pengujian dan serah terima

- Setelah tiap bagian, jalankan tes terkait dan perbaiki temuan sebelum lanjut. Tambahkan pengujian khusus untuk setiap risiko di tabel pertama. Pertahankan cakupan tes lama saat struktur HTML berubah.
- Di lingkungan uji terisolasi, jalankan `vendor/bin/phpunit --filter 'Archive|Elabel'` dan `node --test tests/js/*.test.mjs`. Periksa khusus P4A, P4B, P5, penguncian pinjaman, pemindahan, versi file, akses sensitif, pencarian jarak jauh dan pengaman draf. Verifikasi konflik transaksi pada mesin database setara produksi di lingkungan uji atau catat keterbatasannya.
- Uji browser pada 360×800, 1280×650 dan 1366×768 dengan JS, serta 360×800 dan 1366×768 tanpa JS. Untuk kelima tindakan, verifikasi buka, batal, koreksi, simpan dan hasil terbaru. Sertakan peran berizin, tanpa izin, izin dicabut dan lintas unit. Ukur gulir dengan data biasa dan teks panjang. Tidak boleh ada kontrol terpotong atau gulir horizontal halaman.
- Periksa regresi Tambah Arsip, modal Detail yang lama, keputusan layanan, Pengembalian, Scan Cepat, pratinjau dan kembali ke Katalog. Jalankan `git diff --check` dan tinjau daftar berkas.
- Pelaksana menyerahkan satu laporan `34-HASIL-MODAL-ARSIP.md` berisi SHA awal, berkas berubah, matriks lulus/gagal/belum diuji, bukti sebelum dan sesudah tanpa data nyata, hasil tes, temuan, perbaikan dan risiko tersisa. Codex mengaudit paket secara keseluruhan.
- **Siap diaudit** jika lima alur dapat digunakan, jalur tanpa JS terjaga dan tidak ada masalah terbuka yang menyebabkan kehilangan data, akses tanpa izin, duplikasi transaksi atau kegagalan fitur lama. Tandai bagian yang belum terverifikasi. Rencana ini tidak mencakup commit, push atau deploy. Jika rilis kemudian perlu dibatalkan, pulihkan berkas dan aset versi sebelum paket tanpa menghapus transaksi pengguna.
