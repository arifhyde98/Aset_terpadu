# Persiapan rilis lokal Riwayat Aktivitas 1A R2.1

30 Desember 2026 · Kandidat lokal diuji. Belum ada commit, push atau deployment.

Acuan dasar Git `9198ea571f0344832276966a6666e05d2e945774`. ZIP merupakan pembaruan enam berkas untuk aplikasi yang sudah terpasang. Lokasi lokal `storage/app/private/releases/riwayat-1A-R2.1/` diabaikan Git. Simpan paket pemulihan terpisah dari paket utama. Jangan mengekstrak keduanya bersamaan.

| Artefak | SHA-256 |
|---|---|
| activity-1A-R2.1.zip | `c2e18718fb2c90733ccb4e136ebc79f8c846c1a09a7eb29f886a1e596aac2494` |
| emergency-activity-disabled.zip | `52650a6a88545bc116d41cdb40448a71d23136945b0c44015fffd872b21b9967` |

## Bukti lokal

- ZIP utama berisi ActivityController, dua FormRequest, ActivityLogService, Blade aktivitas dan routes/web.php. Tidak ada .env, dependensi, data, tes, perubahan Arsip Bidang atau 1B.
- ZIP diekstrak ke salinan git archive dari acuan dasar. Dependensi vendor, aset build lokal dan empat berkas tes/pendukung disediakan secara terpisah untuk pengujian. Kunci aplikasi sementara dan SQLite dalam memori dipakai tanpa .env pengguna.
- 35 tes lulus dengan 629 asersi. Cache rute berhasil dibuat. Ketiga rute mempertahankan auth dan role:superadmin. Bukti MySQL dari [koreksi terakhir](13-FINAL-CORRECTION-R2.1.md) dilakukan sebelum pengemasan.
- Controller pemulihan diuji dengan rute lama dan baru pada salinan sementara. Dua tes dengan enam asersi lulus. Controller ini hanya berada pada ZIP darurat.

## Sebelum aktivasi yang disetujui

1. Jalankan `sha256sum -c SHA256SUMS` dari folder paket. Cocokkan kedua hash ZIP dengan dokumen ini.
2. Bandingkan keenam jalur pada calon rilis dengan BASELINE.txt. ABSENT berarti jalur harus belum ada. Bila ada selisih, khususnya pada routes/web.php, hentikan penyalinan dan tinjau penggabungan agar perubahan lain tidak tertimpa.
3. Verifikasi backup dan versi aplikasi sebelumnya dapat dipulihkan. Siapkan direktori rilis terpisah. Ekstrak hanya ZIP utama ke akar salinan aplikasi, lalu jalankan `sha256sum -c /lokasi/paket/FILES.sha256` dari akar tersebut dengan jalur manifest sebenarnya.
4. Gunakan prosedur normal proyek untuk memperbarui autoload, rute, cache Blade dan proses aplikasi. Jangan menghapus cache global. Tahap ini tidak memerlukan migrasi, perubahan dependensi atau build frontend baru.
5. Pada lingkungan uji terisolasi, periksa daftar, filter, pencarian, detail untuk dua sumber dan penolakan peran. Pastikan penghapusan ditolak. Jangan mengirim permintaan penghapusan percobaan ke production.
6. Setelah otorisasi penerapan, aktifkan versi secara atomik dan pantau galat, latensi daftar serta pencarian. Verifikasi production hanya melalui alur baca. Median pencarian 100.000 log sebelum koreksi terakhir mencapai 4,49 detik di lingkungan sintetis. Tidak ada jaminan waktu respons server tujuan.

## Pemulihan darurat

Jangan mengaktifkan controller asli pada commit dasar karena jalur clear lama dapat mengosongkan tabel log. Bila terjadi insiden, siapkan versi aplikasi sebelumnya di lokasi terpisah dan terapkan ZIP darurat ke salinan tersebut sebelum aktivasi. Paket ini mengganti satu controller dan menutup sementara akses Riwayat Aktivitas. Superadmin menerima HTTP 503 pada daftar serta detail jika rute tersedia, 404 bila rute detail belum ada, dan 403 untuk penghapusan. Perbarui cache rute dan proses sesuai prosedur rilis. Pertahankan pemblokiran sampai versi perbaikan diverifikasi. Tidak ada pemulihan database untuk perubahan kode ini.
