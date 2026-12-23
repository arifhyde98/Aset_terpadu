# Audit independen A6.1 V4 • 23 Desember 2026

**Lulus untuk integrasi di staging terisolasi.** Temuan V3 ditutup. Keputusan integrasi, migrasi dan aktivasi production tetap pada pemilik sistem.

Acuan Git f0861a1652143173f6c078d45370ddf1ab260805. Patch kumulatif a6.1-berkas-kegiatan-v4.patch, SHA-256 b5690e9fa73b0cd195062c684b697ffffb76eab30a9af9f4a6e0afa0e3684f0d. Patch lolos git apply --check dan diterapkan ke salinan baru. Selisih kode aplikasi, tampilan dan tes terhadap V3 sesuai laporan AGY.

## Bukti

- MySQL 8.0.46 privat, skema uji sebelumnya disalin tanpa data. Regresi Archive dan Elabel 138/138, 2.158 asersi (reg.log). Cache konfigurasi dan rute aktif 14/14, 604 asersi (cache-my.log).
- SQLite tanpa dan dengan cache 14/14, 604 asersi per putaran (lite.log dan cache-lite.log). Uji tanpa dua tabel A6.1 lulus (schema.log). Pengujian tambahan nilai versi termasuk null, boolean, pecahan, nol, negatif dan notasi eksponen lulus (extended-lite.log).
- Ulang kasus V3 melalui kernel Laravel. A membuka versi 6 dan B menyimpan versi 7. Tanpa nomor versi, formulir hasil redirect memuat data B versi 7. Setelah dikirim ulang, nama B tetap utuh. Dengan versi lama yang sah, nomor 6 dipertahankan dan pengiriman ulang ditolak 409. Permintaan lepas tanpa versi dan penutupan berformat salah ditolak 422. Lihat Missing, Web, dan Additional dengan akhiran -my.log dan -lite.log.
- Dua proses MySQL memakai versi awal sama. Tautan dan penutupan masing-masing menghasilkan 200 dan 409 dengan satu event per aksi (link0.log, link1.log, close0.log, close1.log, events.log, race.log).
- Chrome headless pada HTML Laravel lokal memakai aset build AGY. Lebar 390 dan 1366 piksel menunjukkan data terbaru beserta peringatan saat versi hilang, konflik saat versi usang, reset persyaratan tanpa versi, pemulihan pilihan opsional dan urutan 7 untuk versi sah, serta reset modal saat ganti persyaratan (browser.log). Pemeriksaan sintaks 28 berkas lulus (lint.log).

## Batas dan tindak lanjut

Audit tidak menguji instalasi database baru dari nol, SSO riil, atau sesi browser langsung ke production. UAT operasional tetap terpisah. MySQL sementara dimatikan. Repositori utama bersih di f0861a1. Tidak ada perubahan production. Pertahankan ARSIP_BIDANG_DOSSIER_ENABLED=false hingga keputusan aktivasi. Dua backlog label QR dan hitungan sensitif box tetap dijadwalkan sebelum Stock Opname. Tiga katalog lama tetap di luar lingkup.
