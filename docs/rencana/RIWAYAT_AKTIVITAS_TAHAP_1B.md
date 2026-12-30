# Tahap 1B · Integritas dan retensi Riwayat Aktivitas Terpadu

**Draf keputusan proyek · 30 Desember 2026 · Belum diizinkan untuk eksekusi**

[Prasyarat Tahap 1A](RIWAYAT_AKTIVITAS_TAHAP_1A.md) · [Spesifikasi dan uji penerimaan 1B](../../resources/features/riwayat-aktivitas-1b/requirements.md)

## Keputusan yang diusulkan

Pertahankan seluruh log sampai pemilik sistem menetapkan masa simpan dan kewenangan pemusnahan. Rilis pertama 1B dapat selesai dengan pratinjau retensi, identitas pelaku untuk log baru, dan jurnal administratif. Penghapusan fisik memerlukan keputusan terpisah. Tidak ada pembersihan otomatis.

Neon tetap bekerja sesuai mandat 1A. Dokumen ini tidak memberi izin untuk mengubah kode, skema, konfigurasi, remote, atau data. Seluruh rancangan teknis di bawah perlu dicocokkan dengan hasil audit independen 1A.

## 1B.0 · Tinjau hasil 1A

**Penanggung jawab:** Direktur Proyek bersama Neon.

- Periksa laporan 1A, perubahan kode aktual, matriks peran, kontrak sumber dan ID, hasil klasifikasi serta kasus yang belum teruji. Pastikan DELETE /activities/clear tetap ditolak dan UI lama tidak tersedia.
- Tetapkan pembanding jumlah dan identitas log per sumber dengan data sintetis. Simpan versi MySQL, zona waktu koneksi, tipe waktu, mesin tabel, indeks aktual, relasi, ukuran data dan hasil EXPLAIN di lingkungan terisolasi.
- Pisahkan temuan yang memengaruhi tampilan dari temuan yang menentukan kelayakan penghapusan. Bila data hanya dapat dikenali lewat kata dalam deskripsi, keluarkan dari kandidat.

**Syarat lanjut:** Tidak ada masalah terbuka yang memengaruhi otorisasi, identitas sumber, atau integritas data pada bagian yang akan dikerjakan. Rekam keterbatasan MySQL sebagai penghalang verifikasi operasi tulis.

## 1B.1 · Tetapkan kebijakan retensi

**Pemilik keputusan:** Pemilik sistem bersama pengelola arsip dan penanggung jawab modul.

| Keputusan | Usulan awal jika belum diputuskan |
|---|---|
| Masa simpan per jenis aktivitas dan dasar kebijakan | Simpan seluruh riwayat. Jangan menetapkan angka bawaan |
| Cakupan organisasi dan lintas OPD | Tahan jika kewenangan atau asal OPD belum dapat dibuktikan |
| Pemeriksaan, sengketa, atau penahanan arsip | Penahanan mengalahkan tanggal kedaluwarsa. Status tidak diketahui juga ditahan |
| Pihak yang meminta, menyetujui, dan menjalankan | Usulkan pemohon dan penyetuju berbeda. Tanpa penetapan, eksekusi ditutup |
| Arsip jangka panjang, cadangan, dan jurnal administratif | Tetapkan akses serta masa simpan masing-masing sebelum pemusnahan |
| Batas jumlah per operasi, masa berlaku pratinjau dan waktu layanan | Tentukan dari pengujian dan keputusan operasional. Tanpa batas yang disetujui, eksekusi ditutup |

Catat nomor dan versi kebijakan, tanggal efektif, modul, jenis aktivitas, aturan waktu serta pemilik keputusan. Perubahan kebijakan membatalkan persetujuan lama. Simulasi dengan masa simpan contoh hanya untuk data uji.

## 1B.2 · Lindungi identitas pelaku dan jurnal administratif

**Penanggung jawab teknis:** Neon setelah persetujuan ruang lingkup.

- Petakan penulis pada controller, service, impor, antrean dan operasi langsung ke database. Verifikasi cara setiap jalur merekam pelaku sebelum memilih strategi integrasi.
- Usulkan rekaman identitas minimal pada waktu kejadian untuk log baru. Simpan ID pelaku, nama tampilan, peran dan identitas OPD beserta sistem asal jika tersedia dan disetujui. Bedakan pengguna, proses sistem yang diketahui dan pelaku tidak teridentifikasi. Perubahan profil berikutnya tidak boleh mengubah identitas historis.
- Hindari pengisian ulang riwayat lama dari profil saat ini. Catat keterbatasan data lama. Untuk eLABEL, uji perilaku relasi pengguna yang membatasi penghapusan akun tanpa melonggarkan relasinya.
- Rancang jurnal terpisah yang hanya dapat ditambahi oleh layanan terkait. Catat permintaan, persetujuan, penolakan, pembatalan, kegagalan, hasil dan pemulihan. Pisahkan hak baca dan tulis. Larang perubahan atau penghapusan jurnal melalui fungsi retensi.
- Simpan ID operasi, pelaku, alasan, waktu, versi kebijakan, cakupan, referensi bukti dan jumlah per sumber. Jangan salin kredensial atau seluruh isi old_data dan new_data ke jurnal.

**Syarat lanjut:** Buktikan identitas log baru tetap konsisten saat profil berubah, pencatatan bisnis lama tetap berjalan, dan jurnal tidak dapat dibersihkan melalui alur retensi.

## 1B.3 · Pratinjau tanpa penghapusan

Gunakan layanan pembacaan hasil 1A. Tambahkan aturan kelayakan yang lebih ketat untuk retensi. Semua baris harus dapat direkonsiliasi sebagai kandidat atau pengecualian dengan alasan yang jelas.

| Sumber | Pemeriksaan tambahan |
|---|---|
| activities | Verifikasi module_key dan asal penulis. Nilai bawaan erandis pada data lama dapat menyesatkan. Pemanfaatan dapat berbagi module_id dengan SIPAT |
| audit_logs | Kenali aksi dan entitas SIPAT yang tercakup kebijakan. Tahan jenis yang belum dipetakan |
| elabel_activity_logs | Verifikasi module dan jenis aksi. Periksa penahanan atau keterkaitan pemeriksaan arsip |
| Sumber lain | Kecualikan integration_audit_logs, jurnal administratif, data bisnis, dokumen dan seluruh sumber di luar daftar izin |

1. Pilih satu modul dan kebijakan yang berlaku. Usulan awal membatasi satu modul per permintaan agar cakupan mudah direkonsiliasi.
2. Tampilkan batas waktu lengkap dengan zona waktu. Gunakan aturan lebih lama dari batas secara ketat. Tanggal tepat di batas, kosong atau tidak dapat dikonversi tetap disimpan.
3. Tampilkan jumlah per sumber, kandidat, pengecualian per alasan dan waktu pratinjau. Bila sumber wajib hilang, tandai hasil tidak lengkap dan blokir persetujuan.
4. Untuk permintaan persetujuan, bekukan daftar pasangan sumber dan ID beserta versi isi yang relevan di server. Ikat ke pemohon, modul, kebijakan, waktu batas dan masa berlaku. Jangan percaya daftar ID yang dikirim browser.
5. Bedakan tampilan simulasi murni dari pengajuan resmi yang mencatat manifest dan jurnal. Keduanya tidak mengubah log sumber.

**Titik berhenti yang direkomendasikan:** Serahkan hasil pratinjau kepada Direktur Proyek. Penghapusan tetap tertutup meskipun semua tes pratinjau lulus.

## 1B.4 · Evaluasi skema dan performa

Kerjakan evaluasi ini sebelum menerapkan bagian yang memerlukan skema baru. Gunakan skema sementara di database uji terisolasi setelah mandat implementasi diberikan.

- Bandingkan kolom tambahan dengan tabel pendamping identitas. Usulkan tabel terpisah untuk permintaan, daftar kandidat dan jurnal. Dokumentasikan tipe ID per sumber, umur data pendamping dan penanganan penghapusan. Hindari cascade yang dapat menghilangkan bukti.
- Periksa indeks aktual sebelum mengusulkan indeks tambahan. Migrasi awal activities sudah mendefinisikan indeks gabungan modul dan waktu. eLABEL memiliki indeks waktu. Periksa audit_logs berdasarkan rencana eksekusi aktual.
- Uji biaya baca dan tulis pada beban yang setara dengan pengujian 1A. Ukur durasi perubahan skema, waktu tunggu kunci, penggunaan ruang dan dampak pada pencatatan bersamaan.
- Pisahkan perubahan skema tambahan dari aktivasi fitur. Uji kompatibilitas kode lama dengan skema baru. Setiap migrasi dan penerapan memerlukan tinjauan tersendiri.

**Keluaran:** Usulan skema beserta alternatif, hasil pengukuran sebelum dan sesudah, serta keputusan per indeks. Tidak ada indeks wajib tanpa bukti.

## 1B.5 · Penghapusan selektif bersyarat

**Status awal terkunci.** Pembuatan jalur eksekusi fisik memerlukan mandat terpisah setelah tinjauan pratinjau. Jangan menghidupkan kembali operasi clear lama.

- Verifikasi kebijakan, otorisasi, penahanan, persetujuan, backup dan bukti pemulihan terisolasi. Konfirmasi akhir menampilkan modul, batas waktu dan jumlah per sumber. Ketikan HAPUS hanya menjadi pengaman antarmuka.
- Batasi operasi pada ukuran yang sudah diuji. Tolak operasi berlebih dan minta cakupan lebih kecil. Hindari pemecahan otomatis yang dapat menghasilkan penghapusan parsial.
- Gunakan satu transaksi untuk satu permintaan terbatas. Pastikan seluruh tabel sumber, status dan jurnal keberhasilan menggunakan koneksi serta mesin transaksional yang kompatibel. Jika tidak terpenuhi, blokir eksekusi.
- Kunci permintaan dan baris kandidat dengan urutan konsisten. Koordinasikan perubahan status penahanan melalui kunci yang sama. Periksa kembali otorisasi, isi kandidat, penahanan dan versi kebijakan sebelum menghapus. Bila berubah, batalkan dan minta pratinjau baru.
- Hapus hanya pasangan sumber dan ID yang disetujui dan masih memenuhi syarat. Log baru termasuk log bertanggal mundur di luar daftar harus tetap ada. Cocokkan jumlah per sumber. Ketidaksesuaian atau kegagalan jurnal keberhasilan membatalkan seluruh transaksi.
- Setelah pembatalan transaksi, catat kegagalan secara terpisah. Bila status commit tidak diketahui, periksa ID operasi dan jurnal sebelum mencoba lagi. Permintaan yang sudah selesai tidak boleh dieksekusi ulang.

## 1B.6 · Pemulihan dan serah terima

- Sebelum operasi nyata, uji pemulihan backup di lingkungan terisolasi. Pastikan setiap kandidat dapat dipulihkan beserta relasinya. Catat waktu pemulihan, hasil rekonsiliasi, akses dan penanggung jawab.
- Saat insiden, nonaktifkan eksekusi, pertahankan jurnal dan hentikan permintaan tertunda. Mengembalikan kode tidak mengembalikan log yang sudah terhapus.
- Pulihkan dahulu ke database terpisah. Bandingkan dengan daftar operasi dan perubahan setelah backup. Susun pemulihan selektif yang disetujui, tangani konflik ID dan relasi, lalu verifikasi data baru tetap utuh. Jangan menimpa seluruh database aktif.
- Neon menyerahkan matriks kebijakan, hasil pengujian, bukti pemulihan, laporan performa dan risiko tersisa. Direktur Proyek mengaudit hasil. Pemilik sistem memutuskan kelayakan penerapan dan izin pemusnahan secara terpisah.

## Urutan keputusan

| Paket | Syarat masuk | Hasil yang dapat diterima |
|---|---|---|
| A · Analisis | Hasil 1A tersedia untuk ditinjau | 1B.0, rancangan 1B.1 dan evaluasi awal 1B.4 |
| B · Perlindungan dan simulasi | Mandat implementasi lokal, rancangan skema ditinjau | 1B.2–1B.4 diuji lokal, jalur penghapusan tetap tertutup |
| C · Uji penghapusan | Mandat khusus, kebijakan dan pratinjau disetujui | 1B.5–1B.6 dibuktikan hanya pada data sintetis |
| D · Keputusan operasional | Audit independen dan bukti pemulihan lengkap | Pemilik sistem dapat tetap memilih mode pratinjau tanpa penghapusan |
