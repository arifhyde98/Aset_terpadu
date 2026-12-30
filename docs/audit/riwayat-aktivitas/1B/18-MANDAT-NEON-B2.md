# Mandat Neon B2 · Prototipe skema dan pembuktian performa

**Disetujui untuk prototipe terisolasi.** Acuan setelah integrasi B1 adalah `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0`. Direktur meninjau rancangan dan bukti. Neon mengorkestrasi implementasi dan pengujian. Pemilik sistem memutuskan penerapan ke production.

Baca [keputusan arsitektur](12-KEPUTUSAN-DIREKTUR-PAKET-A.md), [integrasi B1](17-INTEGRASI-B1.md), [spesifikasi 1B](../../../../resources/features/riwayat-aktivitas-1b/requirements.md), dokumen 04–10 di direktori ini dan aturan proyek. Berkas mandat ini mungkin belum masuk Git. Baca sebelum membuat salinan.

## 1. Lingkungan dan batas izin

- Cocokkan HEAD dengan acuan. Buat salinan baru memakai git archive di luar document root. Jangan gunakan kembali salinan B1. Jangan menyalin .env, storage, cadangan, log atau data pengguna. Pastikan vendor, autoload dan direktori tulis tidak menunjuk aplikasi aktif.
- Gunakan kunci sementara, APP_ENV testing, DB_URL kosong, cache dan sesi array, antrean sync. Jalankan IsolatedDatabaseGuard sebelum setiap persiapan skema dan operasi tulis. MySQL privat wajib memakai socket khusus tanpa jaringan. Gunakan fixture sintetis. Jangan memakai kredensial production.
- Perubahan skema hanya untuk database uji yang terverifikasi. Simpan calon migrasi terpisah dari jalur migrasi otomatis sampai ditinjau. Jangan menjalankan migrasi aplikasi pada server aktif. Jangan mengaktifkan penulis log baru pada aplikasi berjalan.
- Jangan mengubah kode aktif, konfigurasi server, cache production, Git HEAD, indeks Git atau remote. Jangan commit, push atau deploy. Keluaran di workspace utama hanya laporan dan patch di docs/audit/riwayat-aktivitas/1B/. Jangan membawa berkas data atau rahasia ke patch.
- Tidak ada akses langsung ke database production dalam mandat ini. Bila MySQL privat tidak tersedia, lanjutkan pekerjaan independen dan tandai bukti terkait belum teruji.

## 2. Pemeriksaan sebelum perubahan skema nyata

Susun daftar pemeriksaan metadata minimum untuk dimintakan persetujuan pemilik sebelum menilai penerapan nyata. Batasi pada versi mesin, mode SQL, zona waktu sesi dan server, mesin tabel, kolasi, tipe kolom dan ID, indeks, foreign key, trigger, perkiraan jumlah baris serta ukuran data dan indeks ketiga tabel log. Catat kebutuhan hak membuat trigger. Jangan menyalin nama pengguna, payload atau isi baris. Bedakan informasi dari migrasi Git, hasil uji sintetis dan metadata produksi yang belum diverifikasi.

## 3. Paket kerja

### B2.1 · Identitas dan pencarian

Buat prototipe activity_event_projections sesuai dokumen 04. Pastikan pasangan sumber dan ID unik. Bedakan ID rekaman dari ID korelasi lintas modul. Uji ID bertabrakan dan pengulangan input. Identitas saat kejadian tetap utuh ketika profil berubah, akun dihapus atau teks pencarian dibangun ulang. Untuk data historis yang tidak memiliki bukti identitas, gunakan status tidak tersedia. Hindari penyalinan email bila belum ada dasar kebutuhan.

Pakai aturan sanitasi 1A sebelum menyimpan teks pencarian. Uji bahwa nilai tersamarkan tidak muncul di proyeksi, hasil, hitungan atau log cadangan. Catat versi sanitasi dan cara memperbarui teks tanpa menimpa identitas. Ukur biaya bila proyeksi belum lengkap, tertinggal atau gagal ditulis. Dashboard B1 harus tetap dapat membaca sumber lama.

### B2.2 · Jurnal administratif dan kegagalan

Prototipe activity_admin_journals mengikuti dokumen 05. Uji penambahan, penolakan perubahan dan penghapusan melalui akun aplikasi terbatas, penulisan bersamaan serta rollback transaksi. Jika memakai rantai hash, uji urutan dan integritas setelah penulisan serentak. Jelaskan batas perlindungan terhadap administrator database. Jurnal wajib dikecualikan dari retensi.

Uji kanal audit_fallback lokal dengan data minimal tersanitasi, termasuk saat jalur penyimpanan gagal. Bukti audit wajib mengikuti transaksi bisnis atau memakai antrean persisten yang disimpan dalam transaksi tersebut. Callback setelah commit saja tidak cukup. Jangan mengaktifkan listener B3.

### B2.3 · Fondasi retensi

Buat rancangan dan uji batasan activity_retention_policies, activity_retention_holds, activity_retention_requests dan activity_retention_candidates sesuai dokumen 06. Tanpa keputusan pemilik, kebijakan tetap nonaktif dan seluruh riwayat disimpan. Uji versi kebijakan, pemisahan pemohon dan penyetuju, keunikan kandidat per permintaan, asal OPD, waktu batas dan status penahanan tidak diketahui. Tidak ada endpoint, penjadwalan, persetujuan operasional atau penghapusan log sumber.

### B2.4 · Eksperimen indeks dan pencarian

Bandingkan B1 tanpa perubahan, tiap indeks secara terpisah, serta proyeksi dengan dan tanpa FULLTEXT. Kandidat awal adalah activities(created_at,id), activities(module_key,module_id,created_at,id) dan audit_logs(created_at,id). Bandingkan pula indeks waktu tunggal bila mesin menyertakan primary key. Jangan mengusulkan indeks redundan.

Gunakan 100, 10.000 dan 100.000 aktivitas sintetis dengan distribusi yang sama untuk pembanding. Ukur halaman pertama, halaman lanjut, pencarian, filter, detail, biaya tulis, ukuran, durasi DDL dan dampak penguncian. Sertakan EXPLAIN, satu pemanasan dan minimal lima pengukuran berurutan, median dan maksimum. Pisahkan hasil sesudah pengisian dan kondisi stabil. Simpan skrip reproduksi.

Uji kesamaan pasangan sumber dan ID, urutan dan hitungan dengan B1, termasuk kata parsial, singkatan, NIBAR, nomor polisi, angka nol awal, tanda baca, karakter literal LIKE, kata pendek, nama pelaku, label kredensial serta kasus batas pencarian. FULLTEXT hanya layak bila tidak kehilangan hasil sah. Sasaran kajian pencarian adalah median di bawah 300 ms pada 10.000 dan 1.500 ms pada 100.000. Laporkan bila tidak tercapai. Jangan menurunkan akurasi untuk mencapai sasaran.

### B2.5 · Kompatibilitas dan pemulihan

Uji aplikasi B1 tanpa skema baru, dengan skema tambahan dan ketika prototipe dinonaktifkan. Jalankan ulang rangkaian 1A dan B1. Uji pemasangan ulang, skema parsial, kegagalan langkah tengah dan pemulihan tanpa kehilangan bukti. Periksa struktur aktual saat tabel sudah ada. Pemulihan operasional mengutamakan menonaktifkan fitur dengan tetap mempertahankan jurnal dan identitas. Jangan mengandalkan rollback otomatis DDL.

## 4. Serah terima

Di direktori audit 1B serahkan dokumen berikut beserta satu patch lengkap terhadap acuan dan skrip uji yang dapat direproduksi.

- 19-B2-SKEMA-DAN-METADATA.md memuat rancangan, dependensi, daftar pemeriksaan metadata dan alternatif.
- 20-B2-BENCHMARK.md memuat data pengukuran dan keputusan menerima atau menolak tiap indeks.
- 21-B2-TEST-DAN-PEMULIHAN.md memuat bukti B07, B08, regresi 1A/B1, uji kegagalan dan prosedur pemulihan.
- 22-HANDOVER-B2.md memuat SHA dasar, hash patch, daftar berkas, hasil pemeriksaan penerapan, risiko, pekerjaan tertunda dan keputusan yang diminta.
- b2-isolated.patch memuat prototipe dan pengujian saja. Verifikasi pada salinan bersih. Bersihkan proses dan data uji milik pekerjaan ini setelah bukti disimpan.

Gunakan status lulus, gagal, terhalang atau belum diuji per skenario. Akhiri dengan READY FOR DIRECTOR B2 REVIEW atau PARTIALLY COMPLETED beserta kendala. Berhenti sebelum integrasi, aktivasi B3/B4 atau penerapan ke production.
