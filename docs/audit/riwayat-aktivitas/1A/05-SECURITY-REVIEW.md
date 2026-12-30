# 05 — SECURITY REVIEW (REVISI R2)

**Tahap:** 1A.2, 1A.5 + Revisi R1.1–R1.3 + Revisi R2.1–R2.3 & R2.5  
**Tanggal:** 30 Desember 2026  
**Status:** Seluruh temuan P0 & P1 pada Tahap 1A, R1, dan R2 **CLOSED** (tersisa `SEC-10` di luar cakupan)

---

## 1. Daftar Temuan & Mitigasi

| ID | Temuan | Severity | Status | Bukti & Mitigasi |
|---|---|:---:|:---:|---|
| SEC-01 | `ActivityController::clear()` menjalankan `truncate()` lintas modul | **P0 Critical** | **CLOSED** | HTTP `403` JSON/`abort(403)`, nol operasi tulis; UI hapus dihilangkan. |
| SEC-02 | Raw `data-before`/`data-after` disematkan ke atribut HTML | **P1 High** | **CLOSED** | Atribut dihapus; detail diambil dari `GET /activities/{source}/{id}` setelah sanitasi server-side. |
| SEC-03 | `innerHTML` dinamis di modal diff | **P1 High** | **CLOSED** | `0` pemakaian `innerHTML` di `resources/views/activities/index.blade.php`; memakai DOM API + `textContent`. |
| SEC-04 | Validasi `source` & `id` endpoint detail | **P1 High** | **CLOSED** | Allowlist 3 tabel + regex `/^[1-9][0-9]*$/` + `match ($source)` statis. |
| SEC-05 | Kredensial sensitif di objek JSON terstruktur | **P1 High** | **CLOSED** | `sanitizePayload()` rekursif menyamarkan semua kunci `isSensitiveKey()` termasuk nested object & embedded JSON. |
| SEC-05b (R1.1) | Pola teks bebas melewatkan `token`, `otp`, `pin`, variasi `-`, `=>`, kutip JSON | **P1 High** | **CLOSED** | `sanitizeInlineText()` disamakan dengan `isSensitiveKey()` + `Bearer`/`Basic`. |
| **SEC-05e (R2.1)** | **Awalan kalimat non-sensitif (`Verifikasi: token=CONTOHUJI`) melewatkan nilai sensitif** | **P1 High** | **CLOSED** | Regex tahap 2 kini hanya mencocokkan kunci sensitif secara langsung (prefix/suffix dibatasi `0..32` untuk mencegah ReDoS). Lulus uji HTTP HTML daftar, detail JSON, dan pencarian (`ActivityLogTest` SQLite & MySQL + Chrome R2.5). |
| **SEC-05f (R2.2)** | **Batas 5.000 kandidat pencarian menimbulkan inkonsistensi hitungan anti-oracle** | **P1 High** | **CLOSED** | Diganti `searchWithConsistentSanitization()` (Set A murni SQL + Set B keyset-streaming `O(500)` tanpa batas 5.000, *fail-closed* bersih pada `50.000` dengan banner peringatan tanpa hasil parsial). Lulus uji `4.999`, `5.000`, `5.001`, dan campuran `5.001 + 1`. |
| SEC-05c (R1.2) | Salah label aksi (`Data Baru` / `Data Dihapus`) dari ketersediaan payload satu sisi | **P1 High** | **CLOSED** | Makna aksi eksplisit dipisahkan dari severity warna dan label payload netral (`Data sebelum`, `Data sesudah`, `Perbandingan`). |
| **SEC-05d (R1.3 + R2.3)** | **Guard isolasi database dapat dialihkan `url`/`DB_URL`/`read`/`write` atau jalur baca `selectOne()`** | **P1 High** | **CLOSED** | `IsolatedDatabaseGuard` menolak `connections.*.url`, `DB_URL`, dan konfigurasi `read`/`write` terpisah pra-koneksi pada semua driver, memvalidasi `ConfigurationUrlParser`, serta mem-probe **PDO tulis aktual** (`getPdo()`). Lulus `IsolatedDatabaseGuardTest` (`5/5`, `29` asersi). |
| SEC-06 | Kebocoran isi mentah JSON rusak | **P1 Medium** | **CLOSED** | `decodePayload()` mengembalikan `status: 'invalid_json'`, `data: null`; terverifikasi di browser R2.5 (`audit_logs #101`). |
| SEC-07 | Data internal (`ip_address`, `user_agent`) & caching | **P1 Medium** | **CLOSED** | Dihapus dari respons; `Cache-Control: max-age=0, no-store, private` terverifikasi via `fetch` di Chrome R2.5. |
| SEC-08 | Race condition modal detail (termasuk race `hidden.bs.modal` terlambat yang ditemukan saat R2.5) | **P1 Medium** | **CLOSED** | `AbortController` + `activeRequestId` + guard `modalOpenSeq`/`activeHideSeq`; lulus `race_out_of_order_guard` dan `keyboard_enter_escape_focus_restore` di Chrome R2.5. |
| SEC-09 | SQL injection / salah tafsir wildcard pencarian | **P1 Medium** | **CLOSED** | Parameter binding + `escapeLike()` (`ESCAPE '!'`). |
| SEC-10 | `innerHTML` pada komponen layout global lama | **Low (Out of Scope)** | **OPEN** | `ai-floating-widget.blade.php` dan `template-selector-modal.blade.php` (di luar cakupan 1A). |

---

## 2. Risiko Tersisa

1. **Teks bebas tak berlabel:** kredensial tanpa label/pemisah (`key=val` / `Bearer` / `Basic`) tidak dapat dijamin 100% terdeteksi otomatis.
2. **Batas *fail-closed* `MAX_VERIFIABLE_SET_B = 50000`:** mencegah DoS memori/CPU bila pencarian sangat umum mencocokkan >50.000 baris berpola sensitif (menampilkan peringatan tanpa hasil parsial).
3. **Komponen global di luar cakupan (`SEC-10`).**
