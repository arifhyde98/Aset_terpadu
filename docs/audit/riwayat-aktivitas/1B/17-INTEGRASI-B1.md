# Integrasi B1 R1 · 30 Desember 2026

Berdasarkan [persetujuan teknis](16-PERSETUJUAN-TEKNIS-B1.md), patch lengkap diterapkan pada basis 6729afc. Seluruh 17 berkas hasil integrasi identik dengan salinan uji. Berkas patch di direktori ini merupakan bukti historis dan tidak perlu diterapkan ulang.

- Salinan bersih SQLite dalam memori lulus 57 tes dengan 1.043 asersi. Cache rute dan kompilasi Blade berhasil di salinan tersebut.
- Cadangan privat sebelum integrasi memuat 89 tabel termasuk tiga sumber log. Pemeriksaan gzip, penanda akhir dump dan SHA-256 lulus. Pemulihan cadangan tidak diuji pada langkah ini.
- Dua tampilan dashboard dikompilasi ulang. Kunci ringkasan portal disegarkan secara selektif. Pemeriksaan agregat portal dan daftar SIPAT memakai transaksi baca-saja. Kedua rute log lama memiliki middleware Superadmin.
- Nginx lokal dengan nama domain aplikasi mengembalikan 200 untuk /up, halaman awal dan login. Akses tamu ke kedua dashboard, daftar aktivitas dan log lama dialihkan ke login. Skenario dengan akun terautentikasi dan operasi tulis diuji hanya di lingkungan terisolasi.
- Tidak ada migrasi, impor, penghapusan riwayat, perubahan konfigurasi produksi atau implementasi B2. Jika pemulihan diperlukan, pertahankan larangan penghapusan dan impor serta pembatasan akses log lama. Jangan mengembalikan seluruh pengaman ke versi terdahulu.
