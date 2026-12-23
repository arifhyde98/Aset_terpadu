# SIPAT • Audit ulang A5.1 B–D V2 • 23 Desember 2026

## Cakupan dan bukti

Salinan bersih bd7e8c6, git archive dan git apply --check di direktori privat. Penerapan patch dengan pemeriksaan spasi berhasil dan isi 43 berkas identik dengan hasil AGY. Sebanyak 36 berkas diubah, tujuh ditambah, nol dihapus. Daftar ada di files. Hanya tujuh berkas berubah dari V1, tercantum di changed. Dua tes diperluas. Tidak ada perubahan pada katalog khusus atau migrasi dari V1 ke V2.

SHA-256 v2.patch adalah a4ec54444401754468f4b1810106ece73c760e409efb0070a9f857a7c075e119. Salinan ini untuk verifikasi dan integrasi terpisah. Tidak ada penerapan ke produksi, commit, sync, aktivasi atau A6.

## P1 • Pencabutan izin

Chrome headless pada lebar 390 dan 1366 piksel membuka halaman detail dan pengelolaan izin sensitif, memilih petugas lalu mengklik Cabut Semua Izin. Di empat kombinasi, SweetAlert menampilkan nama dan nomor register yang sesuai. Batal tidak mengirim POST. Konfirmasi mengirim satu POST dengan _method=PUT dan revoke_all=1. Keempat payload identik setelah token uji dikeluarkan. Lihat ui.log, confirmgrants390.png dan confirmdetail1366.png.

Permintaan browser ditangkap secara lokal. Data formulir diuji ulang melalui kernel Laravel dengan ID akun dan unit sintetis. Simpan biasa tanpa centang ditolak validasi dan izin tetap ada. Pencabutan eksplisit mencatat satu event item_grants_updated tambahan dan detail menjadi 403. Tes permanen juga memeriksa unduhan, petugas lain, pemberi tanpa hak, dan pencabutan JSON. Lihat ClickTest.php dan captureClick.log.

## P2 • Opsi nol

Input dengan spasi, duplikasi dan entri kosong menghasilkan pratinjau 0 dan 1 pada kedua ukuran layar. Data Chrome menghasilkan dua opsi yang sama pada v1 dan v2. Tes permanen mencakup registrasi dokumen dengan metadata "0". Lihat ZeroTest.php, captureZero.log dan ui.log.

## Regresi dan batas verifikasi

- SQLite arsip terfokus 85/85 dengan 1.266 assertion. Config dan route cache 24/24 dengan 351 assertion. Lihat lite.log dan lite-cache.log.
- Seluruh proyek pada SQLite 195 tes, 35 error dan satu kegagalan. Ke-36 nama tes bermasalah identik dengan putaran V1. Ini bukan kelulusan seluruh aplikasi. Lihat full.log dan regression.diff.
- Vite lulus, php -l pada 40 berkas PHP termasuk Blade lulus. Lihat build.log dan lint.log.
- Chrome memuat respons HTML hasil Laravel dan aset build lokal. Permintaan keluar diblokir. Tampilan avatar eksternal tidak diuji. Klik dan payload diuji secara terpisah dari sesi HTTP Laravel. SSO riil belum diuji. Pengujian SSO otomatis memakai identitas sintetis.
- Perhatian terpisah untuk pemilik SSO. Di basis kode sebelum V2, app/Http/Middleware/SsoAuthenticate.php baris 70 memuat kunci verifikasi langsung di kode. Jangan menyalin nilainya ke laporan. Koordinasikan pemindahan ke pengelolaan rahasia, rotasi bersama penerbit token, dan uji integrasi sebelum aktivasi. Audit tidak mengubah SSO.
- Uji dua koneksi dan restore SQL aktual sebelumnya terdokumentasi di /tmp/bcdcheck.2mbuEf0c/checks.log. V2 tidak mengubah implementasi tersebut. Kedua skenario itu tidak dijalankan ulang di putaran ini.
- MySQL 8.0.46 lokal dengan soket privat, tanpa TCP. Proses pertama berhenti saat migrasi eLABEL. Keempat foreign key tabel terakhir elabel_loans diperiksa sebelum melanjutkan. Migrasi berikutnya mengalami galat lama 3780 pada aset_bangunan.opd_id. Pengulangan melewati tabel yang sudah terbentuk. Tes di bawah berlaku untuk skema hasil pengulangan. Instalasi dari database kosong belum lulus. Lihat migrate.log, laststage, resume.log dan retry.log.
- MySQL arsip dan eLABEL 117/117 dengan 1.478 assertion. Cache aktif 24/24 dengan 351 assertion. Permintaan browser yang diteruskan ke Laravel lulus di MySQL untuk pencabutan dan opsi nol. Tujuan setelah registrasi internal dan rahasia 200. Admin Arsip tetap ditolak di SIPAT, eRANDIS, Bangunan dan ketiga katalog khusus. Lihat my.log, my-cache.log, Click.log, Zero.log, Detail.log dan Role.log.

## Keputusan

Kedua temuan V2 ditutup. Patch lulus untuk integrasi di staging terpisah. Tahan aktivasi pilot hingga verifikasi SSO riil dan keputusan pemilik sistem. MySQL sementara dimatikan dan data pengujian dibersihkan. Patch, log dan tangkapan layar berada di direktori sementara ini.
