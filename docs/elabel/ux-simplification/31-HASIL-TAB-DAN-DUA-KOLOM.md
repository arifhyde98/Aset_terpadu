# 31 — Hasil penyederhanaan tab dan dua kolom Manajemen Arsip

28 Desember 2026 · Implementasi dan audit lokal Codex setelah pekerjaan Hydrogen terhenti

**Paket selesai dan difinalisasi secara lokal.** Di ponsel, kolom Cari Dokumen dan awal kartu Layanan terlihat sebelum bilah bawah. Di desktop 1366×768, dua permintaan terlihat penuh tanpa geser mendatar. Persetujuan rilis tetap terpisah.

## Baseline dan lingkup

Acuan [audit 29](29-AUDIT-TAB-DAN-DUA-KOLOM.md) dan [perintah 30](30-PERINTAH-HYDROGEN-TAB-DAN-DUA-KOLOM.md) pada `34d9748bbf40df87b9dbac683a39e0364ec42e1a`. Saat diambil alih ada 47 berkas terlacak berubah, dokumen 29 dan 30 serta tes baru `ArchiveTabAndTwoColumnSimplificationTest.php` belum terlacak. Log awal Hydrogen mencatat 292 tes SQLite lulus. Perubahan terakhir Layanan dan penerimaan visual masih perlu diverifikasi.

Hasil gabungan meliputi dua pembentuk navigasi, 31 Blade, satu SCSS, 15 tes fitur termasuk berkas baru dan dua tes JS. Daftar lengkap 51 berkas kode dan tes ada di [files.txt](../../README.md#arsip-pengembangan "evidence/tab-kolom-implementasi/codex/files.txt") lokal. Tidak ada perubahan controller, rute, kebijakan akses, migrasi, konfigurasi, layout global, database produksi atau aset aktif. Tanpa commit, push maupun deployment.

## Hasil per kelompok

| Kelompok | Implementasi dan temuan audit |
|---|---|
| Layanan dan Pengembalian | Dua tab halaman dan empat filter cepat. Antrean memakai lebar konten. Ajukan Layanan dapat dibuka dengan keyboard, mempertahankan draf saat ditutup, serta terbuka untuk pilihan dokumen atau galat pengajuan. Galat keputusan diarahkan ke pinjaman dan aksi terkait. Jenis, tanggal dan ringkasan filter dipertahankan. Kondisi terlambat bisa dilepas saat mengubah filter. Lebar kontrol pengembalian diperbaiki agar tidak terpotong. |
| Katalog, Arsip Keluar dan Berkas | Pencarian, Tambah Arsip, filter digital dan dua pilihan riwayat tersedia. Uji bolak-balik digital menjaga kata kunci, jenis, bentuk, tahun dan tingkat akses serta melepas nomor halaman. Kartu Katalog dipakai pada 1024 px. Tombol Terapkan mendapat ruang sendiri di ponsel. Jenis, Berkas dan Templat tetap mengikuti ketersediaan. |
| Registrasi | Proses massal memuat Impor data dan Unggah lampiran. Tiga langkah tetap terlihat, halaman massal mempertahankan akses langsung dan konteks batch. Form ekspor terpisah dari isian berkas wajib. |
| Penyimpanan dan Pemindahan | Cek Fisik tersedia dari Box dan sidebar. Satu tujuan cetak umum serta aksi per box tetap tersedia. Kartu Ruangan dan Rak diuji dengan nama panjang tanpa spasi. Catat Pemindahan dan Riwayat terhubung dua arah, ditumpuk pada 1366 px. Riwayat terisi diuji dengan alasan panjang. |
| Laporan, Retensi dan Pengaturan | Aktivitas menggunakan kartu di ponsel. Tujuan laporan, tautan Retensi dan JRA mengikuti fitur. Kelola Jenis dan Aturan Retensi membuka formulir tambah sesuai kebutuhan. Navigasi panjang dapat dibuka tanpa JS, termasuk dua tujuan yang meluber di ponsel. Superadmin memiliki tautan Unit Pengelola dan Izin Dokumen Sensitif secara terpisah. |
| Detail dan Lihat Ringkas | Dua kolom di layar lebar. Urutan ponsel mendahulukan informasi dan file. Empat panel ringkasan membedakan Riwayat File dan Riwayat Aktivitas. Uji respons A terlambat setelah B, izin metadata saja, pencabutan, kedaluwarsa dan batas unit tercakup dalam regresi. |

## Pengukuran Chrome

Admin Arsip sintetis, fitur opsional aktif, dua permintaan, tampilan awal setelah animasi, JS aktif. Satuan piksel CSS. Angka sebelum berasal dari render awal audit 29 yang ditampilkan ulang. Angka sesudah berasal dari Blade dan aset hasil implementasi. Jumlah menghitung baris atau kartu yang terlihat **penuh**.

| Layar | Lebar panel Layanan sebelum → sesudah | Awal panel sebelum → sesudah | Awal kartu/baris pertama sesudah | Terlihat penuh sesudah | Awal Cari Dokumen sebelum → sesudah |
|---|---:|---:|---:|---:|---:|
| 360×800 | 304 → 304 | 1.961 → 653 | 686 | 0 kartu | 817 → 455 |
| 1024×768 | 469 → 712 | 640 → 502 | 519 | 1 kartu | 581 → 329 |
| 1366×768 | 685 → 1.036 | 537 → 502 | 556 | 2 baris | 407 → 329 |
| 1920×1080 | 1.021 → 1.547 | 483 → 522 | 576 | 2 baris | 379 → 349 |

Pada 360×800, bilah bawah mulai di 743 px. Kolom pencarian berakhir di 499 px dan 57 px pertama kartu terlihat. Pada 1920 px panel mulai 39 px lebih rendah dari sebelumnya, dengan dua baris tetap terlihat. Ambang tabel tetap 880 px berdasarkan lebar panel. Tanpa JS, kartu pertama juga mulai di 686 px dan dua baris tampil penuh pada 1366 px.

Bukti lokal di [evidence/tab-kolom-implementasi/codex/](../../README.md#arsip-pengembangan "evidence/tab-kolom-implementasi/codex/") dikecualikan dari Git. Gambar memakai pola `{lebar}-{catalog|services}-{before|after|nojs}.png`. Lihat [Katalog ponsel](../../README.md#arsip-pengembangan "evidence/tab-kolom-implementasi/codex/360-catalog-after.png"), [Layanan ponsel](../../README.md#arsip-pengembangan "evidence/tab-kolom-implementasi/codex/360-services-after.png") dan [Layanan desktop](../../README.md#arsip-pengembangan "evidence/tab-kolom-implementasi/codex/1366-services-after.png"). Bukti simulasi dan log Hydrogen dipertahankan.

## Verifikasi akhir

| Pemeriksaan | Hasil |
|---|---|
| `DB_CONNECTION=sqlite DB_FOREIGN_KEYS=true vendor/bin/phpunit --filter 'Archive|Elabel'` | 292 tes, 5.675 asersi lulus. Laravel mengembalikan `PRAGMA foreign_keys = 1`. |
| `vendor/bin/phpunit --filter 'Archive|Elabel'` melalui soket MySQL privat tanpa jaringan | 292 tes, 5.674 asersi lulus. Menggunakan salinan skema uji yang sudah tersedia. |
| `node --test --test-reporter=spec tests/js/*.test.mjs` | 13 dari 13 lulus termasuk pelindung draf lintas unit, keputusan dan pengiriman ganda. |
| `npm run build` di salinan terisolasi | Lulus. CSS `app-N4m39c6r.css`, JS `app-DvcJEp4x.js`. Peringatan deprekasi Sass masih ada. |
| `php -l` dan `git diff --check` | 48 berkas PHP termasuk Blade lolos lint. Diff bersih dari galat spasi. Laravel merender 26 tujuan dengan HTTP 200. |
| Chrome headless | 56 tampilan JS aktif dan 52 tanpa JS. Seluruh 26 tujuan diperiksa pada 360×800 dan 1366×768, ditambah Katalog dan Layanan pada dua ukuran lain dengan JS aktif. Tidak ditemukan pelebaran halaman atau geser horizontal pada tabel yang terlihat. |

Kegagalan berkas pada pengujian awal terjadi saat dua proses memakai penyimpanan uji yang sama. Pengulangan dengan direktori terpisah lulus. Tes draf sempat gagal saat membersihkan profil sementara Chrome. Tes kini meminta browser menutup profil sebelum pembersihan. Tidak ada asersi yang diabaikan untuk melewati kegagalan tersebut.

Pada 360 dan 1366 px dengan JS aktif dan mati, tombol spasi membuka pengajuan dan isi draf bertahan setelah panel ditutup lalu dibuka. Navigasi Ruangan dapat dibuka dengan keyboard di ponsel. Untuk pinjam fisik dan scan, 16 pembatalan tidak mengirim POST. Masing-masing dari 16 konfirmasi dan empat pengembalian mengirim satu POST ke URL yang diharapkan. Bukti ada di `actions2.log`. Chrome memuat HTML sintetis dari Laravel dengan aset lokal dan penampung POST yang mengembalikan 204. Pengujian transaksi, otorisasi, validasi gagal, dua unit dan tiga peran dilakukan melalui PHPUnit.

## Batas verifikasi dan pemulihan

- **Alasan penolakan wajib di antarmuka** dengan dan tanpa JS. Controller masih menerima catatan kosong sesuai kontrak server sebelumnya. Penegakan aturan ini untuk semua klien memerlukan perubahan validasi server di luar lingkup dokumen 30.
- Pengujian browser memakai Admin Arsip sintetis. Belum dilakukan uji petugas, pengujian konkurensi nyata, login dan CSRF produksi, atau migrasi dari database kosong. Bukti visual memakai avatar lokal pengganti. Pengukuran tidak mewakili waktu kerja petugas.
- Sebelum rilis, sertakan tes baru yang belum terlacak dan buat ulang aset bersama kode di direktori rilis terpisah. Jangan memakai CSS lama dengan Blade baru. Jika terjadi regresi setelah aktivasi, pulihkan pasangan kode dan aset sebelumnya melalui prosedur rilis SIPAT. Tidak perlu mengembalikan data transaksi atau menjalankan rollback migrasi.

## Penutupan paket · 28 Desember 2026

Pemilik memilih finalisasi langsung tanpa sesi uji coba tambahan. Codex menyelesaikan implementasi dan audit setelah Hydrogen terhenti. Seluruh 51 berkas kode dan tes identik dengan kedua salinan yang lulus regresi. Build ulang terisolasi menghasilkan nama aset CSS dan JS yang sama. Seluruh 44 berkas rujukan manifest tersedia.

Paket lokal mencakup 51 berkas kode dan tes, dokumen 29–31, manifest dan aset hasil build. Gunakan bersama baseline `34d9748`. Server uji tambahan tidak dijalankan. Finalisasi ini tidak mengubah aset aktif dan tidak mencakup commit, push atau persetujuan deployment.

## Aktivasi produksi · 28 Desember 2026

Setelah penutupan lokal, pemilik menginstruksikan deployment langsung, commit dan push. Nginx melayani aplikasi dari workspace produksi. Versi awal Git dan origin/main sama pada `34d9748`. Salinan pemulihan sementara di server memuat kode dasar dan build sebelumnya.

Build ulang dari workspace ke direktori terpisah menghasilkan 44 aset yang identik dengan paket teruji. Perubahan manifest produksi hanya mengganti CSS `app-CgSvucAu.css` dengan `app-N4m39c6r.css`. Manifest diganti secara atomik setelah verifikasi aset. CSS lama tetap tersedia. Tidak ada migrasi atau perubahan konfigurasi.

Nginx lokal dan domain publik memuat CSS baru dan JS `app-DvcJEp4x.js` di halaman login. Isi CSS yang disajikan cocok dengan build. Permintaan tanpa sesi ke Layanan, Katalog, Registrasi dan Pengembalian menghasilkan HTTP 302 ke login. Alur produksi setelah login dan transaksi nyata tidak diuji.
