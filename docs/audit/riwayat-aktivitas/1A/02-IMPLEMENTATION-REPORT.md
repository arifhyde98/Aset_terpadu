# 02 — IMPLEMENTATION REPORT

**Tahap:** 1A.2 – 1A.5  
**Tanggal:** 30 Desember 2026  
**Pelaksana:** Neon (Technical Lead & Execution Engineer)

---

## 1. Ringkasan Arsitektur Baru

Alur pembacaan, pencarian, perhitungan kategori, pagination, dan detail Riwayat Aktivitas Terpadu dipindahkan dari `ActivityController` ke arsitektur berlapis yang terfokus dan *read-only*:

```text
Request
  ↓
Middleware (auth + role:superadmin + RestrictAdminArsip)
  ↓
FormRequest (ActivityIndexRequest / ActivityDetailRequest)
  ↓
ActivityController (thin controller)
  ↓
ActivityLogService (read-only)
  ├─ Daftar: UNION ALL ringkas (tanpa LONGTEXT) + lightweight COUNT + ORDER BY deterministik + LIMIT 20
  ├─ Detail: Allowlist sumber + query per tabel eksplisit + decode JSON aman + sanitasi rekursif
  └─ Bersihkan: Ditolak HTTP 403 tanpa operasi tulis/hapus/truncate
  ↓
Blade View (zero innerHTML, DOM API/textContent, AbortController + activeRequestId guard)
```

---

## 2. Daftar File Terlibat

### File Baru
- `app/Services/ActivityLogService.php` — Layanan baca terpusat, klasifikasi modul konsisten (SQL & PHP identik), query `UNION ALL` lintas 3 sumber dengan normalisasi collation MySQL, deskripsi kontekstual `audit_logs` di SQL yang aman untuk JSON rusak, pencarian parameter-bound dengan escape wildcard `!`, agregasi hitung kategori ringan saat tanpa pencarian, sanitasi rekursif kredensial, dan penanganan pelaku/timestamp historis jujur.
- `app/Http/Requests/Admin/ActivityIndexRequest.php` — Validasi parameter `module` (allowlist 6 opsi), `search` (max 200 karakter), `page` (integer >= 1) dengan pesan Bahasa Indonesia.
- `app/Http/Requests/Admin/ActivityDetailRequest.php` — Validasi parameter rute `source` (allowlist 3 tabel) dan `id` (regex bilangan bulat positif `/^[1-9][0-9]*$/`), mengembalikan JSON HTTP 422 aman dengan header `Cache-Control: private, no-store, max-age=0`.
- `tests/Unit/ActivityLogServiceTest.php` — Pengujian unit klasifikasi, sanitasi rekursif, decode JSON rusak, deskripsi `audit_logs`, dan escaping LIKE.
- `tests/Feature/ActivityLogTest.php` — Pengujian fitur otorisasi, proteksi hapus P0, integritas tabrakan ID, klasifikasi, pencarian, pagination, keamanan detail, stabilitas jumlah query, regresi pencatatan 4 modul, dan degradasi aman saat tabel opsional hilang.

### File Diubah
- `routes/web.php` — Menambahkan rute `GET activities/{source}/{id}` (`activities.show`). Mempertahankan `GET activities` (`activities.index`) dan `DELETE activities/clear` (`activities.clear`).
- `app/Http/Controllers/Admin/ActivityController.php` — Refactor ke *thin controller* (`HasMiddleware`: `auth`, `role:superadmin`). Menambahkan `show()` dengan header `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`. Menonaktifkan `clear()` agar selalu menolak HTTP 403 (JSON atau `abort(403)`) tanpa operasi tulis.
- `resources/views/activities/index.blade.php` — Menghapus tombol, form, dan skrip hapus log; menambahkan tab `Pemanfaatan BMD` (hijau) dan `Lainnya` (netral); reset `page` saat ganti tab sambil menjaga `search`; menghapus atribut HTML mentah `data-before`/`data-after`; menulis ulang viewer modal dengan DOM API/textContent murni (*zero `innerHTML`*), `AbortController` + `activeRequestId` race guard, loading/error/retry state, pembeda tipe nilai (`null`, `false`, `true`, `0`, `""`, nested object/array), peringatan JSON rusak, dukungan keyboard/ARIA/focus restore, dan kelas warna tema gelap Bootstrap 5.3.

### File Tidak Diubah (Sesuai Batas Mutlak)
- `app/Models/Activity.php` dan `app/Models/Elabel/ElabelActivityLog.php` tidak diubah.
- `app/Services/Elabel/Dynamic/ArchiveFileService.php` dan `config/archives.php` tetap 100% identik dengan baseline pengguna.
- `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1A.md` dan `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md` tidak diubah.
- Tidak ada migrasi baru, tidak ada perubahan skema database, tidak ada dependency baru, dan tidak ada perubahan `.env`.

---

## 3. Aturan Klasifikasi Modul (Lama vs Baru)

| Sumber | Kondisi | Klasifikasi Lama | Klasifikasi Baru (Tahap 1A) |
|---|---|---|---|
| `audit_logs` | semua baris | `sipat` | `sipat` |
| `elabel_activity_logs` | semua baris | `elabel` | `elabel` |
| `activities` | `module_key = 'pemanfaatan'` (meski `module_id = 2`) | `pemanfaatan` (tanpa tab, hilang dari filter!) | `pemanfaatan` (`Pemanfaatan BMD`) |
| `activities` | `module_key = 'sipat'` | `sipat` | `sipat` (`SIPAT`) |
| `activities` | `module_key = 'elabel'` | `elabel` | `elabel` (`eLABEL`) |
| `activities` | `module_key = 'erandis'` & (`module_id` NULL atau `1`) | Direklasifikasi ke `sipat` jika deskripsi mengandung `sertifikat`/`sipat`/`aset tanah` | `erandis` (`E-RANDIS`) — **tanpa pencocokan kata deskripsi** |
| `activities` | `module_key = 'erandis'` & `module_id != 1` | `erandis` (atau `sipat` berdasar kata) | `other` (`Lainnya` — konflik/ambigu) |
| `activities` | `module_key` kosong/NULL | fallback `erandis` | `module_id=1` → `erandis`, `2` → `sipat`, `3` → `elabel`, lain/NULL → `other` |
| `activities` | `module_key` lain (mis. `'bangunan'`, nilai asing) | tampil badge default `E-RANDIS` & tidak terhitung | `other` (`Lainnya`, key asli tetap ditampilkan pada detail) |

Aturan identik diimplementasikan baik pada ekspresi SQL `CASE` (`buildActivitiesModuleKeySql()`) maupun method PHP (`resolveActivityModuleKey()`). Identitas unik setiap baris menggunakan pasangan `(source, id)`.

---

## 4. Kontrak Endpoint Detail (`GET /activities/{source}/{id}`)

- **Middleware:** `auth`, `role:superadmin`, `RestrictAdminArsip`
- **Parameter:**
  - `source`: allowlist `activities`, `audit_logs`, `elabel_activity_logs` (selain itu → HTTP 422 JSON)
  - `id`: regex `/^[1-9][0-9]*$/` (selain itu → HTTP 422 JSON)
- **Respons:**
  - `200 OK`: `{ "data": { source, source_label, id, module_key, module_label, raw_module_key, type, description, actor, created_at, created_at_formatted, created_at_human, before_status, before_data, after_status, after_data } }`
  - `404 Not Found`: `{ "message": "Data aktivitas tidak ditemukan." }`
  - `422 Unprocessable Entity`: `{ "message": "Permintaan detail aktivitas tidak valid.", "errors": ... }`
  - Tanpa `ip_address`, `user_agent`, maupun data mentah JSON rusak.
  - Header keamanan pada semua respons: `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`.

---

## 5. Optimasi Kueri Tambahan

- **Saat tanpa pencarian (`$search === ''`):** Query #1 (hitung kategori) menggunakan agregasi `UNION ALL` ringan tanpa `LEFT JOIN users`, tanpa `JSON_VALID`/`JSON_EXTRACT`, dan tanpa evaluasi `has_before`/`has_after`. Di MySQL 8.0.46 (10.000 baris), waktu hitung turun dari ~110 ms menjadi **~7 ms** dengan *covering index scan* (`Using index`) pada `audit_logs` dan `elabel_activity_logs`.
- **Saat berpindah tab modul:** Query #2 hanya menyertakan cabang tabel yang mungkin memiliki kategori terpilih (`erandis`/`pemanfaatan`/`other` → `activities`; `sipat` → `activities` + `audit_logs`; `elabel` → `activities` + `elabel_activity_logs`; `all` → semua sumber tersedia).
- **Urutan deterministik:** `ORDER BY CASE WHEN created_at IS NULL THEN 1 ELSE 0 END ASC, created_at DESC, source ASC, id DESC` (timestamp kosong selalu paling akhir).
- **Introspeksi skema:** dilakukan sekali per instance `ActivityLogService` (tidak lagi memanggil `Schema::hasColumn()` per baris).
