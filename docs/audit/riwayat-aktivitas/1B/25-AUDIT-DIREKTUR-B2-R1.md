# 25 · Keputusan Direktur B2 R1

**Prototipe pencarian, proyeksi dan pemulihan diterima untuk persiapan B3 terisolasi. Retensi masih perlu satu koreksi.** B1 tetap aktif. Keputusan ini tidak mengizinkan integrasi, akses production, migrasi, commit, push atau deploy.

## Pemeriksaan terhadap mandat 23

- HEAD `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0`. Patch R1 lolos `git apply --check` dan diterapkan ke salinan baru. SHA-256 `4e27ba2148ecb17c910987c929c5b28f4a3ad6ca63c68c933b775e41ed2b2011` sesuai [laporan Neon](24-TANGGAPAN-B2-R1.md). Skrip reproduksi sama dengan skrip dalam patch.
- Uji independen SQLite dalam memori menghasilkan 80 tes, 2.663 asersi, 79 lulus dan satu tes pengguna terbatas khusus MySQL dilewati. Keempat tes Direktur sebelumnya lulus.
- Pemeriksaan proyeksi kini mencocokkan pasangan sumber dan ID dua arah. Pemeriksaan struktur memeriksa keunikan dan urutan kolom. Uji pemulihan mencakup duplikat. Empat kasus cakupan retensi lama sudah ditangani.
- Bukti MySQL dari Neon mencatat 56/57 tes lama lulus dengan satu khusus SQLite dilewati, 23/23 tes B2 lulus dan 30/30 entri jurnal valid. Galat fixture Elabel sebelumnya tidak muncul. Saya tidak mengulang MySQL maupun benchmark.
- Skrip R1 mengaktifkan pemeriksaan kelengkapan dan membandingkan urutan, ID dan hitungan. Neon melaporkan 21/21 skenario cocok pada masing-masing skala. Pada 100.000 baris, median V2 tertinggi 1.283,34 ms memenuhi target median 1.500 ms. Maksimum 1.503,55 ms dan jalur cadangan NIBAR 1.555,61 ms tetap perlu dicatat. Pertahankan V1D untuk daftar dan V2 LIKE sebagai kandidat pencarian.

## Satu koreksi tersisa pada validasi retensi

Terapkan [tes tambahan](b2-retention-boundaries.patch) setelah R1 di salinan terisolasi. Jalankan setelah verifikasi isolasi.

```sh
vendor/bin/phpunit --do-not-cache-result --filter 'test_director|test_retention_rejects_ambiguous' tests/Feature/Phase1bB2
```

Hasil independen 5 tes, 6 asersi, 1 gagal. Dengan kebijakan seluruh modul dan permintaan OPD 10, empat input sintetis mendapat status `candidate`. Tidak ada penghapusan.

| Input | Penyebab |
|---|---|
| Modul `unknown_module` atau `all` pada rekaman | Pemeriksaan hanya menolak modul kosong dan `other` saat cakupan umum |
| ID sumber `43abc` atau ID OPD `10abc` | Konversi ke integer sebelum validasi menghasilkan 43 atau 10 |

## Mandat Neon untuk menutup retensi

Batasi perubahan pada layanan retensi dan pengujiannya. Validasi ID sebelum konversi, pertahankan dukungan untuk ID numerik sah. Batasi modul rekaman ke modul konkret resmi. Pertahankan `all` untuk cakupan permintaan dan kebijakan. Tolak input cacat atau lindungi dengan alasan eksplisit. Pastikan contoh sah tetap menjadi kandidat.

Gunakan batas isolasi mandat 18. Ulangi tes tambahan dan seluruh tes retensi pada SQLite dan MySQL privat. Serahkan `26-TANGGAPAN-B2-RETENSI.md` dan patch lengkap `b2-revised-r2.patch` terhadap acuan Git beserta checksum dan hasil pemeriksaan penerapan. Jangan menimpa R1. Benchmark tidak perlu diulang bila jalur pencarian dan skema tidak berubah. Persiapan desain B3 dapat berjalan terpisah. Tunda integrasi dan aktivasi retensi.
