# Audit ulang Pemanfaatan BMD R3 — 28 Desember 2026

GitHub origin/main 657fbed56622283957d0d7a8bcb69ece92e3fa81 mencakup perbaikan 0e2e7e9 dan tanggapan R2. Kode sudah masuk main. Tunda penggunaan operasional sampai temuan berikut ditangani.

## Hasil

Ketiga kelas tes yang disebut tim Windows lulus 16/16 dengan 154 asersi. Keenam skenario awal R2 lulus pada tes permanen. Build Vite dan git diff --check 2fb86d7 657fbed berhasil. Lookup aset sudah dipanggil formulir, tetapi hanya meminta 30 hasil pertama dan memilih hasil pertama secara otomatis. Belum diuji lewat browser.

## Tindak lanjut untuk pengembang

Nomor baris merujuk ke app/Services/Pemanfaatan/PemanfaatanService.php pada 657fbed.

1. **R3-01 • P1-07 — Edit penerus.** test_successor_edit_overlap membuat penerus sah lalu mengubah tanggal mulainya menjadi 1 Desember 2027 meskipun induk berakhir 31 Desember 2027. Perubahan diterima. Validasi tanggal induk di baris 694 hanya berlaku saat membuat perpanjangan. Jalur edit di baris 324 mengecualikan induk. Terapkan aturan periode pada edit kedua sisi, termasuk aktivasi dan data manual. Uji tanggal sama, sehari sebelum dan sehari sesudah.
2. **R3-02 • P1-07 — Aktivasi.** activateDueSuccessors (803–831) hanya dipanggil tes dalam repositori. Jadwal Laravel tidak memuat pekerjaan tersebut. test_cancelled_parent membuktikan pemanggilan langsung mengaktifkan penerus dengan induk dibatalkan. Tetapkan kebijakan penerus, tahan untuk peninjauan bila induk tidak sah. Periksa pula tanggal selesai dan status hapus. Setelah pengamanan, hubungkan ke scheduler dan uji eksekusi berulang melalui perintah aplikasi.
3. **R3-03 • P1-07 — Kapasitas tidak valid.** test_unknown_capacity mencatat sewa aktif 600 m² pada tanah dengan luas master 0. Perbandingan kapasitas baris 614 hanya berjalan bila kapasitas positif. Tolak aktivasi sebagian bila luas master nol atau kosong sampai data diperbaiki. Uji tanah dan bangunan.
4. **R3-04 • P2-01 — Nomor transaksi.** Dua putaran independen 4 proses × 20 alokasi generateKode(KSP) menghasilkan masing-masing 55 nomor unik dan 25 kegagalan SQLSTATE 40001, MySQL 1213. Uji ini mengukur alokasi nomor langsung, bukan 160 kontrak. Tinjau insertOrIgnore yang diikuti lockForUpdate (baris 40–63), pertimbangkan upsert atomik dan retry terbatas pada transaksi terluar. Uji prefix baru dan existing, termasuk penyimpanan kontrak paralel. Target semua permintaan sukses tanpa duplikasi.

## Reproduksi

Hanya gunakan database pengujian terpisah. Salin AuditR3Test.php ke tests/Feature/ pada salinan uji lalu jalankan vendor/bin/phpunit tests/Feature/AuditR3Test.php. Tiga tes dengan sembilan asersi merekam masalah sehingga lulus berarti perilaku terkonfirmasi. Balik harapan saat membuat tes regresi permanen.

sequence-r3.php adalah skrip Linux untuk database sementara dengan pemeriksaan socket khusus. Ia mengubah counter uji. Pertahankan isolasi database bila mengadaptasi ke lingkungan lain. Dua putaran menggunakan perintah berikut dari root salinan uji.

    seq 4 | xargs -n1 -P4 php sequence-r3.php

Batas audit mencakup MySQL 8 database audit R2, tes terarah dan telaah kode. Belum mencakup instalasi bersih, seluruh regresi, browser, isi cetakan atau konfigurasi penjadwalan eksternal. P2-03, P2-04 dan P2-05 tetap mengikuti keputusan tim terkait.
