# Review P3B.1 dan perintah kerja Hydrogen untuk P4

**Keputusan Codex** — Terima koreksi P3B.1 di lingkungan pengembangan. Mulai P4 dalam dua bagian yang dapat diuji dan dipulihkan secara terpisah. Belum ada persetujuan rilis, commit, push, penggabungan atau deployment. Jangan mengerjakan P5.

## Hasil pengujian

- [Hydrogen](23-P3B-1-HASIL.md) melaporkan SQLite 279/279 dan 5.238 asersi. Codex mengulang regresi di MySQL 8.0.46 privat tanpa TCP pada salinan sementara. Hasilnya 279/279 dan 5.237 asersi dalam 45,323 detik. Catatan instalasi kosong P0 tetap berlaku. Enam tes JS wizard, remote select, perlindungan draf dan build Vite terisolasi lulus.
- **R01 lulus.** Di Chrome dengan respons penyegaran ditunda, Lanjut dan indikator ketiga tetap menahan petugas di langkah kedua. Submit langsung dibatalkan. Setelah respons simulasi dengan ID box sama dan lokasi berubah, ringkasan memuat NEW LOCATION. Hanya satu pengiriman terjadi setelah tinjauan. Tes JS juga memeriksa Enter, respons terbalik, kegagalan, peralihan ke elektronik dan kehilangan map.
- **R02 lulus untuk pembukaan awal.** Pada 360×800, batas bawah Jenis Arsip turun dari y=757 menjadi y=700 dalam koordinat layar sehingga berada 43 px di atas bilah navigasi yang mulai di y=743. Ketiga tombol selebar 84 px tidak meluap. Identitas unit tampil sekali. Pada kunjungan berikutnya ketika ada pesan sukses, posisi kolom menjadi y=828 dengan JS dan y=740 tanpa JS. Pertahankan pesan sukses dan nomor register. Catat kebutuhan menggulir saat uji input berulang. Hasil bisa berubah untuk nama unit panjang atau akun multiunit.
- [Sebelum](../../README.md#arsip-pengembangan "evidence/p3b/case1-initial.png") · [Sesudah](../../README.md#arsip-pengembangan "evidence/p3b-1/case1-initial.png") · [Dengan pesan sukses](../../README.md#arsip-pengembangan "evidence/p3b-1/case3-initial.png") · [Tanpa JS](../../README.md#arsip-pengembangan "evidence/p3b-1/case4-initial.png") · [Desktop](../../README.md#arsip-pengembangan "evidence/p3b-1/case2-initial.png") · [Log Chrome](../../README.md#arsip-pengembangan "evidence/p3b-1/codex-chrome.log"). Bukti ini tersedia lokal.
- Lima skenario menghasilkan lima POST dan satu arsip per nomor. Fisik memakai box tanpa file, elektronik memakai PDF tanpa box, gabungan menggunakan keduanya. File bertahan setelah kembali dari ringkasan. Tanpa JS diuji penyimpanan fisik desktop dan ponsel. Server sementara meneruskan data multipart sintetis dari Chrome ke Laravel PHPUnit dengan actingAs, transaksi MySQL dan Storage::fake. Login, CSRF production, penyimpanan permanen, pengalihan akhir dan uji petugas belum dibuktikan oleh skenario ini.
- Saat audit, manifest workspace masih mengacu pada app-BCI56NGL.css sedangkan build P3B.1 menghasilkan app-eTJ_JncK.css. Gunakan build baru yang cocok dengan Blade pada lingkungan uji. Jangan menyalin nama hash secara manual. Aset aktif production tidak diperiksa atau diubah.

## P4A — Perbaiki dialog ganda sebelum perubahan tampilan

1. Catat baseline lokal, termasuk file belum terlacak. Reproduksi dengan tes DOM sebelum mengedit. Ikuti [keputusan P0](09-REVIEW-P0-PERINTAH-P1.md) untuk UX-P0-010 dan UX-P0-011.
2. Di [katalog](../../../resources/views/elabel/dynamic/catalog/index.blade.php), hapus hanya salinan modalCatalogQuickView dalam form filter GET sekitar baris 137. Pertahankan salinan setelah daftar sekitar baris 339. Pertahankan filter digital=missing, tombol filter, reset dan form unggah cepat.
3. Di [detail](../../../resources/views/elabel/dynamic/catalog/show.blade.php), hapus include show-operation-modals di dalam loop primaryVersions sekitar baris 172. Pertahankan include tingkat halaman sekitar baris 281 dan hak preview serta unduh tiap versi. Audit selektor, tombol pemicu, ID judul dan listener yang mungkin mengandalkan urutan elemen.
4. Uji nol, satu dan beberapa versi berkas dengan izin berbeda. Setiap ID modal, judul dan konten yang diizinkan muncul sekali, yang dilarang tidak muncul. Uji buka dokumen A lalu B, termasuk respons lambat, tutup, buka ulang, fokus keyboard, empat tab, pratinjau, unggah cepat dan satu pengiriman per aksi. Pastikan data A tidak muncul sebagai data B. Uji filter dan paginasi tetap utuh. Simpan hasil P4A terpisah. Tahan P4B bila P4A gagal.

## P4B — Permudah pencarian dan detail

- Pertahankan katalog sebagai pintu pencarian. Dahulukan perihal, nomor, lokasi, bentuk, ketersediaan fisik dan kondisi file. Jangan menyimpulkan dokumen tersedia hanya dari status aktif. Bila informasi belum tersedia, gunakan keterangan netral. Jangan menambah kueri per baris.
- Tampilkan tindakan sesuai izin, bentuk dan kondisi. Gunakan istilah “Informasi Dokumen”, “Ubah Informasi” dan “Riwayat File”. Pertahankan akses ke versi, schema, ekspor, layanan, pemindahan, izin dan seluruh fungsi lama. Jangan mengubah nilai awal jenis layanan atau aturan persetujuan di fase ini.
- Keluarkan tindakan pengeluaran dari deretan aksi utama. Sediakan satu pintu “Tindakan lain” yang dapat dijangkau tanpa JS, misalnya details. Gunakan teks “Keluarkan dari katalog aktif”. Sebelum konfirmasi tampilkan nomor register, alasan wajib, dampak pelepasan slot bila ada dan bahwa riwayat serta file tetap tersimpan. Pertahankan pembatalan, larangan ketika pinjaman fisik aktif, validasi, otorisasi, serta jalan pemulihan. Pastikan formulir error tetap dapat ditemukan tanpa JS.
- Pertahankan filter, halaman asal, status tab, fitur opsional dan pembatasan akses sensitif. Jangan memperluas data pada kartu, HTML tersembunyi, respons JSON atau ringkasan. Jalur tanpa JS harus tetap menuju fungsi yang diizinkan.

## Batas, verifikasi dan penyerahan

Batasi perubahan pada Blade katalog dan detail, partial yang diperlukan, skrip khusus halaman, gaya lokal dalam .arsip-bidang-scope dan tes terkait. Jangan menyentuh wizard, dashboard, layout global, arsip khusus, controller, policy, service, route, database, konfigurasi atau penyimpanan. Jika ada ketergantungan backend, dokumentasikan untuk keputusan Codex.

Uji Admin Arsip, Admin dan Superadmin di dua unit dengan izin internal, sensitif parsial, dicabut dan kedaluwarsa. Sertakan pinjaman aktif, elektronik, keluar, konflik dua tab dan tinjauan pencabutan izin tanpa JS. Jalankan regresi Archive dan Elabel SQLite FK aktif dan MySQL privat, tes JS terpisah, build terisolasi serta git diff --check. Periksa desktop 1366×768 dan mobile 360×800 dengan dan tanpa JS. Catat NOT TESTED bila alat tidak tersedia, beserta langkah reproduksi. Jangan melemahkan asersi lama.

Buat 25-P4-HASIL.md berisi baseline, bukti sebelum dan sesudah, daftar file, hasil per tahap, risiko tersisa dan pemulihan P4A/P4B. Simpan bukti data sintetis dalam evidence/p4/ tanpa kredensial atau token. Jangan menimpa pekerjaan pengguna atau bukti fase terdahulu. Berhenti untuk audit Codex.
