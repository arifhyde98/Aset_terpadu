# Review P2 dan perintah kerja Hydrogen untuk P2.1

28 Desember 2026 · Codex · Basis Git 1b0e673 dengan perubahan lokal P1–P2

**Keputusan** — P1.1 diterima. Hitungan pinjaman menunggu dan empat kondisi beranda P2 diterima untuk pengembangan. Selesaikan P2.1 dan persiapan uji petugas sebelum menetapkan desain registrasi P3. Belum ada persetujuan untuk penggabungan, commit, push, deployment atau perubahan production.

## Bukti review

- Codex memeriksa perubahan aplikasi dan tes. Kueri antrean memakai pembatas visibilitas item yang sama dengan daftar layanan, termasuk batas keterlambatan sebelum hari ini di Asia/Makassar. Tes mencakup 28 permintaan, 29 sesudah pemberian izin dan kembali ke 28 setelah pencabutan. Verifikasi kesamaan total daftar sesudah pencabutan perlu ditambahkan.
- MySQL 8.0.46 pada salinan sementara tanpa TCP lulus 274/274 dengan 5.109 asersi dalam 46,535 detik. Tes perlindungan draf Chrome lulus sendiri. Pemeriksaan git diff --check bersih. Keterbatasan migrasi kosong dari [P0](09-REVIEW-P0-PERINTAH-P1.md) tetap berlaku. SQLite 274/274 dengan 5.110 asersi, remote select dan build merupakan hasil [Hydrogen](12-P2-HASIL.md).
- Chrome merender 12 tampilan dari respons HTML sintetis tiga peran pada Classic, Horizontal, ponsel dan ponsel tanpa JS. Lebar dokumen tidak melampaui jendela. Bandingkan [subjudul lama](../../README.md#arsip-pengembangan "evidence/p1/p1-admin-mobile-dashboard.png") dan [subjudul baru](../../README.md#arsip-pengembangan "evidence/p2/p2-admin-mobile-dashboard.png"). Kedua label cek fisik sudah sesuai.
- Pengujian tambahan memakai Chrome dan server lokal sementara yang meneruskan GET ke Laravel PHPUnit sebagai Admin Arsip satu unit, dengan transaksi uji MySQL. Klik pengajuan menunggu membuka filter pinjam_fisik dan pending. Kembali ke beranda, mencari REG-P2-INT-A, memeriksa kecocokan hasil, kembali lagi dan membuka registrasi berhasil dalam tiga putaran. [Log](../../README.md#arsip-pengembangan "evidence/p2/codex-chrome.log") memuat urutan ponsel, ponsel tanpa JS, lalu desktop setelah 12 pengukuran awal. [Desktop](../../README.md#arsip-pengembangan "evidence/p2/p2-live-desktop.png") · [Ponsel](../../README.md#arsip-pengembangan "evidence/p2/p2-live-mobile.png") · [Tanpa JS](../../README.md#arsip-pengembangan "evidence/p2/p2-live-nojs.png").
- Batas bukti mencakup autentikasi simulasi, data sintetis dan pengujian baca. Login nyata, POST ganti unit, keyboard, meninggalkan formulir berisi draf, fitur mati di browser dan pemahaman petugas belum teruji oleh Codex. Pengujian skrip draf tidak membuktikan perilaku klik tautan beranda pada semua formulir.

## P2.1 — Pekerjaan Hydrogen

Kerjakan pada [beranda unit](../../../resources/views/elabel/dashboard-unit.blade.php) dan tes terkait. Pertahankan semua perubahan pengguna dan pekerjaan fase sebelumnya. Utamakan utilitas Bootstrap. Jika diperlukan, batasi gaya pada kelas khusus beranda di dalam .arsip-bidang-scope. Jangan mengubah aturan transaksi, kueri bisnis, konfigurasi, route, policy, basis data, layout global atau modul lain.

### R01 · Pastikan angka dan tujuan klik selaras

- Baris 272–284 menonjolkan jumlah dokumen yang memiliki file tetapi membuka digital=missing. Jadikan jumlah belum digital sebagai angka utama yang berlabel jelas dan cocok dengan daftar tujuan. Tetap tampilkan jumlah yang memiliki file sebagai informasi terpisah. Hindari klaim “arsip fisik tetap sah tanpa scan”. Gunakan keterangan operasional “Untuk arsip fisik, unggah file bersifat opsional saat registrasi”.
- Baris 287–300 menonjolkan jumlah box tetapi membuka daftar arsip keluar. Pisahkan informasi box dan kapasitas dengan tautan Lokasi & Box dari jumlah arsip keluar dengan tautan state=open. Jangan membuat tautan bersarang. Periksa apakah daftar box memakai filter bawaan berbeda. Jika berbeda, tampilkan angka sebagai statistik dan beri nama tindakan secara eksplisit.
- Uji dengan jumlah berbeda untuk tiap metrik. Cocokkan teks, angka dan href pada elemen yang sama, serta total hasil yang berizin pada tujuan. Jangan mengubah cakupan data untuk memaksakan kecocokan.

### R02 · Dahulukan pekerjaan yang ada

- Pada 360×800, [contoh 28 permintaan](../../README.md#arsip-pengembangan "evidence/p2/p2-live-mobile.png") hanya memperlihatkan awal kartu keterlambatan nol. Tampilkan tugas bernilai positif lebih dahulu dalam urutan DOM. Prioritas antartugas positif tetap terlambat, pinjam menunggu, scan menunggu, lalu cek fisik. Pertahankan akses ke daftar kosong melalui tautan ringkas. Ketika semua kosong, hindari pengulangan empat kartu besar nol dan beberapa tombol dengan tujuan identik.
- Ringkas ruang vertikal pada ponsel. Target untuk contoh satu unit dan 28 permintaan adalah label serta jumlah pekerjaan pertama terlihat di atas bilah navigasi bawah tanpa menggulir. Jangan mengecilkan sasaran sentuh. Gunakan placeholder pendek “Nomor atau perihal” dengan label pencarian yang tetap terlihat.
- Bedakan antrean kosong dari sumber yang tidak tersedia. Saat ini pemeriksaan kelengkapan hanya menguji has_unit dan keberadaan hitungan pinjam. Pastikan setiap hitungan relevan tersedia dan bukan null sebelum menyatakan kosong. Abaikan cek fisik bila fitur tidak aktif. Gunakan “Tidak ada tugas tertunda yang terlihat untuk Anda” agar pengguna tidak menyimpulkan seluruh unit sudah selesai. Jangan tampilkan nol untuk sumber tak tersedia.
- Tambah uji urutan untuk satu tugas positif, beberapa tugas positif, seluruhnya nol, sumber hilang, izin dicabut dan fitur opsional mati. Pertahankan tautan berfilter, pemeriksaan izin dan fallback tanpa JavaScript.

### R03 · Lengkapi bukti

- Bedakan jumlah kueri tetap dari waktu eksekusi. Angka 15 menjadi 13 dilaporkan Hydrogen. Tes saat ini hanya memastikan jumlah setara antardua unit dan maksimal 15. Ukur jumlah aktual serta median waktu render beranda P1 dan P2.1 pada mesin dan data sintetis setara, setelah pemanasan dan minimal lima pengulangan. Jika pembanding tidak tersedia, laporkan keterbatasan. Jangan menyimpulkan waktu konstan dari jumlah kueri.
- Jalankan regresi Archive dan Elabel pada SQLite FK aktif dan MySQL privat bila tersedia, kedua tes JS secara terpisah, build, git diff --check dan pemeriksaan browser. Uji pilihan ulang unit, ganti unit, navigasi keyboard, fitur mati dan batal meninggalkan draf. Jika terhalang, tandai NOT TESTED dan sebutkan kendalanya. Jangan mengklaim lulus berdasarkan tangkapan layar saja.
- Simpan bukti baru di evidence/p2-1/ tanpa token, data nyata atau kredensial. Buat **14-P2-1-HASIL.md** dengan perubahan per temuan, hasil aktual, kendala, perbandingan dan cara membatalkan perubahan P2.1 saja. Jangan menimpa bukti P1 dan P2.

## Uji pemahaman sebelum P3

Siapkan lembar observasi dengan data latihan di lingkungan terisolasi untuk lima petugas baru dan dua admin berpengalaman. Berikan tugas berikut tanpa menyebut menu.

1. “Temukan lokasi surat REG-P2-INT-A.”
2. “Anda menerima surat kertas baru. Tunjukkan dari mana Anda mulai mencatatnya.”
3. “Cari berapa permohonan peminjaman fisik yang perlu diperiksa, lalu buka daftarnya.”

Catat perangkat, waktu per tugas, salah pilih, permintaan bantuan, dan keberhasilan mandiri tanpa nama petugas. Sasaran awal empat dari lima pemula mandiri per tugas dan median pencarian maksimal 30 detik. Jangan mengisi hasil simulasi sebagai hasil manusia. Jika peserta belum tersedia, serahkan lembar kosong dan tandai uji belum dilakukan. Jangan menghubungi peserta sendiri.

Berhenti setelah P2.1 dan lembar observasi. Codex akan menilai bukti serta menentukan apakah P3 perlu prototipe tiga tahap atau cukup penyederhanaan formulir satu halaman.
