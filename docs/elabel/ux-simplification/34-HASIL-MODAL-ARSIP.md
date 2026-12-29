# 34 — Hasil implementasi lima modal Manajemen Arsip

29 Desember 2026 · Acuan Git `bab24ebfd58072ec89b8288180f0c0b55b7abdfb` · [Rencana 33](33-RENCANA-EKSEKUSI-MODAL-ARSIP.md)

**Lima alur selesai di salinan terisolasi dan siap ditinjau.** [Paket implementasi](../../README.md#arsip-pengembangan "34-MODAL-ARSIP.patch") memuat perubahan tujuh berkas. Direktori aplikasi aktif tetap pada versi semula. Tidak ada commit, push, deploy, migrasi produksi, perubahan data produksi atau perubahan aset global.

## Hasil per tindakan

| Tindakan | Hasil pengujian | Bukti lokal |
|---|---|---|
| Terima Kembali | Lulus. Satu dialog untuk kartu dan baris. Kondisi pinjaman sebelumnya dibersihkan. Daftar mengikuti filter setelah pengembalian. Draf layanan dan catatan persetujuan lama tetap ada. | [Desktop](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/return-1366.png") · [Ponsel](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/return-360.png") |
| Ajukan Layanan | Lulus. Dokumen terpilih membuka dialog. Draf bertahan selama halaman terbuka, dapat dibuang, dan tidak ditulis ke penyimpanan browser. Pencarian, pinjam fisik dan scan diuji. | [Formulir](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/service-1280.png") · [Pencarian](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/search-360.png") |
| Catat Pemindahan | Lulus. Riwayat memakai lebar penuh. Memilih box lain menghapus map lama. Lokasi yang sama ditolak, lalu koreksi berhasil tanpa mengulang isian. | [Desktop](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/movement-1280.png") · [Ponsel](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/movement-360.png") |
| Ubah Informasi | Lulus. Data lama dapat dikoreksi. Versi kedaluwarsa dan unit berbeda ditolak. Isian konflik dapat disalin. Pengguna yang hanya boleh melihat tidak mendapat tombol edit atau unggah. | [Desktop](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/edit-1366.png") · [Ponsel](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/edit-360.png") |
| Unggah Versi Baru | Lulus. Berkas teks ditolak. PDF, PNG dan JPEG tercatat sebagai versi 1, 2 dan 3. Simulasi respons 413 tetap memungkinkan koreksi. | [Desktop](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/upload-1366.png") · [Ponsel](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/upload-360.png") |

Tindakan memakai rute, otorisasi, validasi dan transaksi yang sudah ada. Dialog menahan pengiriman ganda dan melarang penutupan saat pengiriman berlangsung. Untuk status tidak pasti, pengguna diminta memeriksa data sebelum mencoba lagi. Halaman Pengembalian, formulir biasa, Scan Cepat, tindakan lama di Detail dan navigasi modul lain dipertahankan.

## Bukti tampilan

| Halaman | Sebelum | Sesudah |
|---|---|---|
| Layanan | [1366](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/before-services-1366.png") · [360](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/before-services-360.png") | [1366](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/after-services-1366.png") · [360](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/after-services-360.png") |
| Pemindahan | [1366](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/before-movements-1366.png") · [360](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/before-movements-360.png") | [1366](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/after-movements-1366.png") · [360](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/after-movements-360.png") |
| Detail | [1366](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/before-catalog-1366.png") · [360](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/before-catalog-360.png") | [1366](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/after-catalog-1366.png") · [360](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/after-catalog-360.png") |

Chrome mengukur selisih lebar dan tinggi gulir terhadap ruang tampilan. Dengan data uji, 15 tampilan modal tidak melebar secara horizontal. Sepuluh tampilan desktop muat tanpa gulir vertikal. Pada 360×800, Pemindahan memerlukan gulir internal 11 piksel setelah memilih box dan map. Tombol simpan tetap terlihat. Teks panjang, bantuan terbuka dan galat dapat menambah kebutuhan gulir. Ikon gambar global tertentu tidak termuat di salinan uji. Bukti gambar dan log disimpan lokal dalam direktori evidence yang dikecualikan dari Git.

## Matriks verifikasi

| Pemeriksaan | Hasil |
|---|---|
| Sebelum perubahan, SQLite | 293 tes lulus, 5.762 asersi |
| Regresi Archive dan Elabel, SQLite dengan foreign key | [293 tes lulus, 5.788 asersi](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/latest.log") |
| Regresi Archive dan Elabel, MySQL 8.0.46 | [293 tes lulus, 5.787 asersi](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/mysql-final.log") pada salinan basis data uji yang telah memiliki skema. Meliputi transaksi, konflik, izin dan versi berkas. |
| JavaScript | [14 tes lulus](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/js-final.log"). Termasuk modal Katalog dan Detail, formulir registrasi, pencarian, pemindahan, layanan dan pengaman draf. |
| Chrome dengan JS | Kelima tindakan disimpan pada [1366×768](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/save-final.log"), [1280×650 dan 360×800](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/extra.log"). Dua permintaan submit berurutan hanya menghasilkan satu perubahan untuk setiap tindakan. [Ukuran modal](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/layout-verified.log"). |
| Chrome tanpa JS | [Sepuluh penyimpanan berhasil](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/nojs.log"), lima per ukuran 1366×768 dan 360×800. Permohonan dan pemindahan dimulai dari dokumen terpilih. |
| Batas akses dan konflik | [Izin lihat saja dan pencabutan saat dialog terbuka](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/permissions.log") teruji. [Unit berbeda dan versi lama](../../README.md#arsip-pengembangan "evidence/modal-arsip-34/conflict.log") ditolak dengan pesan berbeda setelah koreksi. |
| Skema MySQL kosong | **Gagal** pada migrasi lama `2026_09_14_000001_create_aset_bangunan_table`. MySQL 3780 melaporkan ketidakcocokan tipe `aset_bangunan.opd_id` dan `opd.id`. Temuan di luar cakupan ini. Tidak ada migrasi dalam paket. |

Uji jaringan putus dan HTTP 413 memakai simulasi di browser. Konflik diuji dengan versi lama dan pengiriman berulang, tanpa uji beban paralel. Seluruh penyimpanan menggunakan akun dan data sintetis di server lokal. Tidak ada pengujian dengan sesi pengguna produksi. Setelah koreksi terakhir yang terbatas pada teks konflik HTTP 409, pengujian diulang pada Chrome untuk dua jenis konflik dan pada SQLite untuk seluruh regresi. MySQL dan rangkaian JavaScript dijalankan sebelum koreksi teks terakhir.

## Perbaikan selama pengujian

- Daftar hasil Tom Select dipindahkan ke area fokus dialog terkait agar hasil pencarian tetap dapat digunakan. Pencarian modul lain tidak diubah.
- Box dan map tujuan dipasangkan di desktop. Jarak ringkasan diperkecil setelah pengujian dengan tujuan terisi.
- Saat pengembalian berhasil, hanya bagian antrean yang diperbarui. Draf yang ditutup sementara bisa dilanjutkan. Jika antrean gagal diperbarui saat ada draf, tautan Pengembalian biasa tetap tersedia.
- Konflik unit semula ditampilkan sebagai konflik versi. Dialog kini menampilkan pesan konflik dari server sebagai teks biasa. Catatan persetujuan dipertahankan dengan tidak mengirim `catatan_admin` saat pengembalian.

## Isi paket dan pemeriksaan rilis

Lima berkas Blade di `resources/views/elabel/dynamic/` terdiri dari `partials/action-modal.blade.php`, `operations/services.blade.php`, `operations/partials/loan-decision-controls.blade.php`, `operations/movements.blade.php` dan `catalog/show.blade.php`. Dua berkas tes di `tests/Feature/` adalah `ArchiveUxSimplificationP4BCatalogDetailTest.php` dan `ArchiveUxSimplificationP5P6OperationsStorageHelpTest.php`.

Paket telah melewati pemeriksaan spasi dan `git apply --check --whitespace=error`. Penerapan ke salinan bersih dari acuan Git menghasilkan tujuh berkas yang identik dengan sumber uji. SHA-256 paket `98ae10947d7526d92534b5f09c02030e5ba4b7d97eb4edaa37f113b6b8223487`.

Saat rilis disetujui, periksa ulang terhadap HEAD tujuan. Pasang komponen baru sebelum halaman pemanggilnya atau gunakan pergantian direktori rilis secara atomik. Jika perlu dibatalkan, kembalikan berkas versi sebelumnya dan pertahankan transaksi pengguna. Tidak diperlukan migrasi atau build aset untuk paket ini.
