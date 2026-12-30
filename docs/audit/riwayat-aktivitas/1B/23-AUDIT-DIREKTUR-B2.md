# 23 · Audit Direktur B2

30 Desember 2026 · **REVISI TERARAH R1** · [Mandat 18](18-MANDAT-NEON-B2.md)

Pertahankan B1. Lanjutkan hanya perbaikan prototipe terisolasi. Tunda integrasi dan B3. Tidak ada izin perubahan production, akses metadata production, commit, push atau deploy dalam mandat ini.

## Bukti independen

- Acuan Git `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0`. SHA-256 [patch Neon](b2-isolated.patch) `4f8ecbe4010ceb986e367e5e75dc3641dcc530164e930591973af9adcd87c180` cocok. Patch lolos pemeriksaan dan diterapkan ke salinan terpisah. Skrip benchmark identik dengan salinan dalam patch.
- SQLite dalam memori, suite asli gabungan 1A, B1, B2. Dari 73 tes, 72 lulus, 1 khusus MySQL dilewati, 2.632 asersi. Setiap tes menyiapkan skemanya sendiri.
- [Patch regresi Direktur](b2-director-regression.patch) diterapkan setelah patch Neon. SQLite menghasilkan 4 tes, 5 asersi, 3 gagal. Kontrol kesamaan jumlah hasil pencarian email pelaku lulus.
- MySQL 8.0.46 privat tanpa jaringan, database kosong, migrasi Git lalu empat langkah kandidat termasuk indeks sumber. Status awal `complete`. Suite 1A dan B1 menghasilkan 57 tes, 1.027 asersi, 55 lulus, 1 khusus SQLite dilewati dan 1 galat. Di `Phase1bB1ElabelProtectionTest.php:381`, fixture hanya mengirim ID dan kode kotak. Migrasi awal Elabel mewajibkan `elabel_boxes.created_by` sehingga MySQL 1364 menghentikan tes sebelum perintah impor. Ini kendala fixture lama. Sesuaikan data sintetis 11 tabel dengan migrasi lengkap dan FK di salinan uji, lalu ulangi tanpa melonggarkan skema atau mode SQL.
- Hasil suite B2 MySQL 16/16 dan uji jurnal 30 entri dari tiga pekerja mengacu pada laporan Neon. Benchmark tidak saya ulang.

## Tiga koreksi wajib

1. **Retensi di luar cakupan** · `ActivityRetentionFoundationService::classifyEligibility`. Dengan kebijakan SIPAT dan permintaan OPD 10, keempat rekaman sintetis mendapat status `candidate` meski masing-masing berisi OPD 11, OPD kosong, modul erandis atau sumber tak dikenal. Prototipe hanya mengklasifikasi, tanpa menghapus log. Batasi sumber ke daftar resmi, validasi ID, terapkan irisan cakupan kebijakan dan permintaan. Lindungi data yang asalnya tidak bisa dipastikan. Catat alasan pengecualian dan pertahankan uji positif untuk rekaman sah.
2. **Proyeksi keliru dianggap lengkap** · `ActivityProjectionService::countLaggingSources`. Mengganti satu ID dengan ID tanpa pasangan pada sumber yang sama tetap menghasilkan `complete=true`. Akibatnya pencarian bisa melewatkan jalur cadangan B1. Deteksi pasangan sumber dan ID yang hilang maupun berlebih, termasuk saat total sama. Uji bahwa hasil, urutan dan hitungan kembali ke B1 saat tidak lengkap. Ukur biaya pemeriksaan.
3. **Skema rusak lolos pemeriksaan** · `B2CandidateSchemaManager::inspectStructure`. Setelah indeks unik `uq_aep_source` dilepas pada salinan uji, status tetap `complete`. Verifikasi keunikan dan susunan kolom indeks wajib. Laporkan `partial` beserta kekurangannya. Uji pemulihan tanpa menghapus jurnal atau identitas, termasuk penghentian aman jika ada duplikat.

## Keputusan performa

Pertahankan V1D untuk daftar dan filter, serta V2 LIKE untuk pencarian sebagai kandidat uji. Sisihkan kedua varian FULLTEXT karena kehilangan hasil sah dalam [benchmark Neon](20-B2-BENCHMARK.md).

Pada 100.000 baris sintetis, median halaman pertama V1D turun dari 67,87 ke 22,22 ms. Skrip baris 456–464 melewati pemeriksaan kelengkapan V2. Pemeriksaan kesamaan di baris 469–498 dan 624–625 terbatas pada halaman pertama semua modul hingga 10.000 baris. Kesamaan pada 100.000 baris dan waktu pencarian dengan pemeriksaan aktif belum terbukti.

## Syarat penutupan R1

- Dari salinan baru sesuai mandat 18, terapkan patch Neon lalu patch regresi. Reproduksi dengan `vendor/bin/phpunit --do-not-cache-result --filter test_director tests/Feature/Phase1bB2` setelah verifikasi isolasi. Pertahankan semua asersi. Ulangi suite lama dan B2 di SQLite dan MySQL privat dengan skema uji bersih terpisah dari benchmark. Jelaskan setiap tes yang dilewati.
- Uji ulang V2 LIKE dengan pemeriksaan aktif pada 10.000 dan 100.000 baris. Bandingkan pasangan sumber dan ID, urutan dan hitungan terhadap B1 termasuk halaman lanjut dan filter modul. Laporkan median, maksimum, biaya saat tertinggal dan batas B1 bila tercapai. Pisahkan hasil yang memakai jalur cadangan.
- Serahkan `24-TANGGAPAN-B2-R1.md`, `b2-revised-r1.patch` lengkap terhadap acuan, SHA-256, hasil pemeriksaan penerapan patch dan skrip reproduksi mutakhir. Pertahankan artefak awal. Berhenti untuk audit ulang sebelum B3.
