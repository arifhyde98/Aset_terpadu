# Rilis production Arsip Bidang • 26 Desember 2026

**Pilot aktif hanya untuk Unit 1 (Bidang Aset).** Verifikasi selesai pukul 14.17 WITA. Stabilisasi A6.3.1, impor dan laporan A7 serta retensi A8 sudah terpasang. Uji teknis A9 lulus. Penerimaan operasional A9 masih terbuka dan perluasan pilot memerlukan persetujuan pemilik.

## Jejak integrasi

Pada saat verifikasi, `main` lokal, `origin/main` dan cabang GitHub `main` serta `dev/codex-stabilisasi-arsip-a6.3-a9` menunjuk ke `016c496bbe237e714fd5eada87c9b9e594965f32`. Direktori kerja bersih. Integrasi menggunakan fast-forward dari `4d5e943dc113c15c49467db5000d21b1538b709c`.

- Pengembangan Neon dan Hydrogen mencakup 26 commit hingga `5fee36e`. Perbaikan hasil [peninjauan pra-integrasi](2026-12-26-stabilisasi-a6.3-a9.md) masuk melalui `9c0e5d7`.
- Pemilik menyetujui integrasi tanpa audit silang tambahan, pemisahan menu dan penghapusan SSO. Merge `55dd593` menyertakan `c229d57` yang menghapus middleware SSO dan alias `sso`.
- Commit `016c496` menambahkan pemrosesan antrean ekspor melalui [penjadwal SIPAT](../../../routes/console.php).

## Perubahan untuk petugas

| Area | Perilaku setelah rilis |
|---|---|
| A6.3.1 · Stock Opname | Pemeriksaan versi mendeteksi perubahan sejak pengambilan data, termasuk saat dokumen kembali ke posisi semula. Petugas dapat merekonsiliasi temuan tak terduga. Angka dan keterangan “Tanpa selisih dalam cakupan akses Anda” mengikuti izin melihat metadata. |
| A7.1–A7.2 | Impor CSV/XLSX, unggah massal dan ekspor privat. Sistem memeriksa ulang hak akses saat unduh. |
| A7.3 | Laporan pada menu 25–27 dan indikator pada Dashboard Arsip Bidang. |
| A8 | Tinjauan retensi berdasarkan jadwal retensi arsip (JRA). Status Hold tetap berlaku lintas versi aturan. Sistem tidak otomatis memindahkan atau menghapus arsip. |

Pintasan Berkas Kegiatan dan Templat Berkas Kegiatan tersedia di Katalog Dokumen. Stock Opname tersedia di Penyimpanan Fisik. Tab lama tetap tersedia. Menu BPKB berada di eRANDIS, sedangkan Sertifikat Tanah dan Surat Penyerahan berada di SIPAT. Pemisahan menu mempertahankan data masing-masing katalog. Panduan privat superadmin tersedia melalui rute `elabel.dynamic.manual.superadmin`.

## Pemeriksaan sebelum rilis

| Pemeriksaan | Hasil |
|---|---|
| Regresi akhir MySQL 8.0.46 terisolasi dengan cache konfigurasi, rute dan tampilan | 212 tes lulus, 3.586 asersi |
| Regresi akhir SQLite sintetis tanpa cache | 212 tes lulus, 3.587 asersi |
| Antrean ekspor | Satu pekerjaan diproses dengan data sintetis di lingkungan terpisah |
| Cadangan penyimpanan privat | 2.947 berkas dalam ZIP. Daftar, waktu modifikasi dan CRC diperiksa terhadap sumber |
| Dump MySQL sebelum integrasi | 78 definisi tabel. Pemeriksaan gzip dan SHA-256 lulus |

Simulasi pemulihan menggunakan data sintetis. **Pemulihan cadangan production belum diuji.** Simpan cadangan dan log mentah di lokasi privat di luar Git. Bukti lokal mencakup `RILIS-PRODUCTION-2026-12-26.md`, `mysql-rilis.log` dan `sqlite-rilis.log`. Verifikasi daftar checksum `SHA256SUMS-PRODUCTION` dan `SHA256SUMS-RILIS` lulus.

## Kondisi setelah rilis

Dua migrasi selesai pada batch 32. [Migrasi impor](../../../database/migrations/2026_12_25_000001_create_archive_batches_tables.php) membuat `archive_batches` dan `archive_batch_rows`. [Migrasi retensi](../../../database/migrations/2026_12_25_000002_create_archive_retentions_tables.php) membuat `archive_retention_rules` dan `archive_retention_reviews`. Total berubah dari 58 menjadi 60 migrasi selesai dan dari 78 menjadi 82 tabel. Tidak ada migrasi tertunda. Keenam pemeriksaan kesiapan skema lulus.

| Konfigurasi pilot | Nilai saat verifikasi |
|---|---|
| `ARSIP_BIDANG_PILOT_UNITS` | `1` |
| `ARSIP_BIDANG_ENABLED`, `ARSIP_BIDANG_DOSSIER_ENABLED`, `ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED`, `ARSIP_BIDANG_INVENTORY_ENABLED` | Tetap `true` |
| `ARSIP_BIDANG_BATCH_ENABLED`, `ARSIP_BIDANG_REPORTS_ENABLED`, `ARSIP_BIDANG_RETENTION_ENABLED` | Diaktifkan berurutan ke `true` |

- Pemeriksaan aplikasi menunjukkan enam fitur aktif untuk Unit 1 dan ID 2 di luar cakupan.
- Nginx lokal mengembalikan HTTP 200 pada `/up`. Terdaftar 131 rute `elabel/dynamic`. Log harian Laravel yang diperiksa tidak menunjukkan galat baru.
- Penjadwal menjalankan pekerja antrean database `arsip-exports` setiap menit dengan pencegahan proses tumpang tindih. Pekerja berhenti saat antrean kosong. Antrean dan `failed_jobs` kosong saat diperiksa.
- Jumlah data tetap 1 berkas kegiatan, 2 box, 0 dokumen dan 0 sesi inventaris. Tidak ada transaksi uji di production.

## Tindak lanjut A9

- [ ] Lakukan uji penerimaan bersama petugas Unit 1, termasuk peran `admin_arsip`. Catat skenario, hasil dan persetujuan petugas.
- [ ] Uji pemindaian QR dengan kamera dan pencetakan label pada perangkat kantor.
- [ ] Verifikasi ekspor aktual dari pengajuan sampai unduh. Uji penolakan unduh setelah izin dicabut dalam lingkungan terisolasi.
- [ ] Uji beban dengan data representatif dan periksa tampilan waktu data lama dari UTC ke WITA.
- [ ] Tinjau hak akses berkas konfigurasi dan latih pemulihan cadangan production di lingkungan terisolasi yang berizin.
- [ ] Catat keputusan pemilik sebelum memperluas cakupan pilot.

Jika fitur bermasalah, nonaktifkan sakelar terkait, periksa kembali status fitur untuk Unit 1 dan pantau antrean serta log. Pertahankan tabel dan riwayat selama penanganan insiden.
