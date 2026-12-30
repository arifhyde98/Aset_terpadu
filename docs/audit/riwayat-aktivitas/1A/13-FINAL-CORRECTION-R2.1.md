# Koreksi akhir R2.1 · Riwayat Aktivitas Terpadu

30 Desember 2026 · **Kriteria koreksi R2.1 terpenuhi dalam pengujian lokal.**

Menindaklanjuti [audit hasil R2](12-AUDIT-DIREKTUR-HASIL-R2.md), Codex menerapkan koreksi dan menjalankan pengujian berikut. Tidak ada perubahan antarmuka, skema aplikasi, atau penulis log.

## Akar masalah dan perubahan

Pemeriksaan atribut JSON, teks deskripsi dan pemilihan kandidat SQL sebelumnya memakai daftar ejaan terpisah. Bentuk tanpa pemisah seperti sessionId dan privateKey terlewat di dua jalur. [ActivityLogService.php](../../../../app/Services/ActivityLogService.php) kini menghasilkan variasi dengan garis bawah, tanda hubung dan tanpa pemisah dari nama kanonis yang sama. Pencocokan mengabaikan kapitalisasi. Pemeriksaan kata sensitif per segmen tetap digunakan untuk membatasi penyamaran pada konteks yang sesuai.

[ActivityLogTest.php](../../../../tests/Feature/ActivityLogTest.php) menambahkan sepuluh kasus HTTP untuk sessionId, session_id, session-id, SeSsIoNID, privateKey, private_key, private-key, PRIVATEKEY, apiKey dan setCookie. Lima kasus gagal sebelum koreksi. Sepuluh kasus lulus sesudahnya di kedua mesin database.

Untuk setiap variasi, tes memastikan deskripsi dan nilai bersarang sebelum serta sesudah tersamarkan, pencarian nilai yang hanya muncul di bagian tersamarkan menghasilkan nol baris, dan satu kecocokan publik tetap tampil tepat sekali pada tab yang sesuai. Hitungan seluruh modul, E-RANDIS dan Pemanfaatan diperiksa.

## Hasil verifikasi

| Lingkungan | Hasil |
|---|---|
| PHP 8.3.33, SQLite dalam memori, dua berkas unit dan satu fitur | 35 lulus, 629 asersi |
| MySQL 8.0.46 privat tanpa jaringan, skema sintetis minimal dari fixture tes fitur | 22 lulus, 489 asersi, 1 dilewati karena uji penghapusan tabel opsional khusus SQLite |
| Pemeriksaan sintaks kedua berkas PHP dan git diff --check untuk perubahan terlacak | Lulus |

Tes fitur mencakup batas 4.999, 5.000 dan 5.001 kandidat serta penolakan penghapusan. DB_URL dikosongkan dan guard memverifikasi koneksi tulis. MySQL uji telah berhenti dan direktori privat sementara sudah dibersihkan. Tidak ada akses database production, migrasi aplikasi, commit, push atau deployment.

Pengujian hanya mencakup variasi dan konteks yang disebutkan. Tidak ada jaminan redaksi untuk rahasia tanpa label. Benchmark skala besar dan browser tidak diulang pada koreksi ini. Kinerja pencarian umum tetap masuk backlog. Laporan ini merupakan verifikasi lokal oleh pelaksana koreksi.
