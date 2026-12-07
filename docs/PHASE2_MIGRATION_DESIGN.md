# PHASE 2 — DATABASE MIGRATION DESIGN

**Project:** Public Secure API Platform  
**Fase:** 2 — Project Foundation  
**Increment:** Database Migration Design  
**Status:** **DESIGN ONLY — belum dieksekusi**  
**Tanggal:** 4 Desember 2026

> **Batas increment:** Dokumen ini dan file migration hanya merupakan **desain**. Tidak ada database `psapi`, user MySQL, atau tabel yang dibuat. Tidak ada `php artisan migrate` yang dijalankan terhadap MySQL. Migration belum menjadi persetujuan produksi.

---

## 1. Ringkasan

Increment ini menerjemahkan `docs/DATABASE_DICTIONARY.md` dan `docs/DATABASE_ERD.md` menjadi file migration Laravel 13.

| Item | Hasil |
|---|---|
| Tabel domain | **36** |
| Tabel framework Laravel | **7** (`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`) |
| Total tabel fisik | **43** |
| File migration proyek | **11** file baru |
| File migration framework yang disesuaikan | **1** (`0001_01_01_000000_create_users_table.php`) |
| Database dibuat | **Tidak** |
| Migration dijalankan ke MySQL | **Tidak** |
| Seeder/model dibuat | **Tidak** |
| Tabel business API | **Belum** — menunggu desain lanjutan (P-19 configurable) |

---

## 2. Inventaris Tabel dan File Migration

### 2.1 Framework Laravel

| Tabel | File | Catatan |
|---|---|---|
| `password_reset_tokens`, `sessions` | `0001_01_01_000000_create_users_table.php` | Dipertahankan dari skeleton |
| `cache`, `cache_locks` | `0001_01_01_000001_create_cache_table.php` | Database cache; Redis DEFERRED (P-05) |
| `jobs`, `job_batches`, `failed_jobs` | `0001_01_01_000002_create_jobs_table.php` | Database queue |

### 2.2 Tabel domain

| Grup | Tabel | File migration |
|---|---|---|
| User & Access | `users` | `0001_01_01_000000_create_users_table.php` (dimodifikasi) |
| User & Access | `roles`, `permissions`, `role_user`, `permission_role` | `2026_12_04_090000_create_roles_and_permissions_tables.php` |
| API Client | `api_clients`, `api_client_credentials`, `api_client_ips` | `2026_12_04_090100_create_api_clients_tables.php` |
| Scopes | `api_scopes`, `api_client_scopes` | `2026_12_04_090200_create_api_scopes_tables.php` |
| OAuth | `oauth_token_families`, `oauth_access_tokens`, `oauth_refresh_tokens`, `oauth_authorization_codes`, `oauth_signing_keys` | `2026_12_04_090300_create_oauth_tables.php` |
| Katalog API | `api_products`, `api_endpoints`, `api_endpoint_permissions` | `2026_12_04_090400_create_api_catalog_tables.php` |
| Plan & Limit | `api_plans`, `api_subscriptions`, `api_quotas`, `api_rate_limits` | `2026_12_04_090500_create_api_plan_tables.php` |
| Usage | `api_usage_logs`, `api_usage_daily` | `2026_12_04_090600_create_api_usage_tables.php` |
| Audit & Security | `audit_logs`, `security_events`, `failed_authentications`, `blocked_ips`, `credential_rotations`, `token_revocations` | `2026_12_04_090700_create_audit_security_tables.php` |
| Webhook | `webhook_endpoints`, `webhook_deliveries` | `2026_12_04_090800_create_webhook_tables.php` |
| Idempotency | `idempotency_keys` | `2026_12_04_090900_create_idempotency_keys_table.php` |
| Sistem | `system_settings`, `notifications`, `maintenance_logs` | `2026_12_04_091000_create_system_tables.php` |

**Urutan eksekusi** mengikuti dependensi foreign key: user/RBAC → client → scope → OAuth → katalog → plan/limit → usage → audit → webhook → idempotency → sistem.

---

## 3. Keputusan Desain dalam Increment Ini

Keputusan berikut adalah **keputusan desain migration**. Status approval pengguna dicatat pada kolom status; item yang masih `PENDING_USER` tidak berubah statusnya.

| ID | Keputusan | Status |
|---|---|---|
| D-MIG-01 | Tabel `users` mengikuti dictionary (`public_id`, `password_hash`, `status`, soft delete), bukan skema bawaan Laravel. `password_reset_tokens` dan `sessions` tetap memakai skema framework. Model `User` dan `UserFactory` diselaraskan ke `password_hash`/`public_id`. | Desain |
| D-MIG-02 | `oauth_signing_keys` disertakan sebagai **tabel metadata public key**. Private key tetap di file terenkripsi di luar webroot. | **APPROVED** — pengguna memilih menyertakan tabel metadata (4 Des 2026) |
| D-MIG-03 | Retensi audit **tidak** di-encode di migration. Index `created_at` disiapkan; cleanup menjadi tugas scheduler. Retensi operasional ditetapkan **90 hari**; scheduler belum dibuat. | **APPROVED** — P-12 = 90 hari (pengguna, 4 Des 2026) |
| D-MIG-04 | Rate limit memakai tabel database dan cache database; tidak ada Redis. Nilai rate limit tidak di-seed dan belum final. | P-14 tetap PENDING_USER |
| D-MIG-05 | Foreign key memakai aturan: `restrict` untuk owner client, `cascade` untuk data turunan, `set null` untuk referensi audit/usage agar riwayat tidak hilang. | Desain |
| D-MIG-06 | Tipe MySQL khusus: `VARBINARY(16)` untuk IP, generated stored column untuk `api_usage_daily.api_endpoint_key`, `ENUM` untuk status, `utf8mb4_unicode_ci`. | Desain |
| D-MIG-07 | `api_endpoint_permissions` dan `api_rate_limits` memakai unique index yang mencakup kolom nullable. MySQL mengizinkan banyak `NULL`, sehingga keunikan **tidak sepenuhnya ditegakkan**; aplikasi wajib menormalkan data. | Risiko terdokumentasi |
| D-MIG-08 | `system_settings.value` memakai `TEXT` agar dapat menyimpan nilai terenkripsi; `notifications` memakai bentuk kustom (`user_id`, `type`, `title`, `body`, `read_at`), bukan bentuk database notification Laravel. | Desain |
| D-MIG-09 | Tidak ada seeder, model, factory, atau tabel business API pada increment ini. | Sesuai batas |
| D-MIG-10 | `created_at` pada tabel yang memerlukan timestamp wajib memakai `useCurrent()`; tabel dengan `timestamps()` tetap nullable mengikuti Laravel. | Deviasi kecil dari dictionary, terdokumentasi |
| D-MIG-11 | `api_clients.owner_user_id` memakai index, **bukan** unique, agar keputusan P-16 (developer multi-client) tetap terbuka. | P-16 tetap PENDING_USER |

---

## 4. Deviasi dan Catatan terhadap Dictionary/ERD

| Item | Dictionary/ERD | Implementasi | Alasan/tindakan |
|---|---|---|---|
| `users` | `password_hash`, `public_id`, status, soft delete | Sama | Skema bawaan Laravel diganti |
| `oauth_signing_keys` | Rekomendasi/TBD | Tabel dibuat | Metadata-only; disetujui pengguna 4 Des 2026. Private key tetap di file terenkripsi di luar webroot. |
| `created_at` beberapa tabel | Nullable | Sebagian `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Memastikan urutan/audit; dapat diselaraskan sebelum eksekusi jika nullability ketat diperlukan |
| `system_settings.value` | JSON/TEXT | `TEXT` | Mendukung nilai terenkripsi |
| `notifications` | Tabel kustom | Tabel kustom | Tidak memakai skema database notification Laravel; trait `Notifiable` pada model `User` perlu disesuaikan sebelum channel database dipakai |
| `sessions` | Tidak dirinci | Skema framework | Isolasi admin/developer direncanakan di cookie/path + middleware, bukan kolom tabel |
| `api_endpoint_permissions` unique | Unique 3 kolom | Unique 3 kolom | NULL membuat unique tidak efektif; aplikasi wajib enforce default-deny |
| `api_rate_limits` unique | Unique 3 kolom | Unique 3 kolom | Sama; baris default plan perlu dinormalkan |
| `api_usage_logs` partitioning | TBD | Belum dipartisi | Menunggu volume nyata |
| Tabel business API | Akan dirancang Phase 2 | Belum dibuat | P-19 configurable; desain tabel menyusul |
| Audit hash chain | Disebut di desain | Hanya kolom `hash_prev`/`hash_current` | Implementasi rantai hash belum dibuat |
| Retensi/cleanup | 90 hari | Belum ada scheduler | P-12 sudah APPROVED (90 hari); scheduler menyusul |

### 4.1 Aturan aplikasi yang tidak di-encode di migration

Aturan berikut adalah aturan bisnis/keamanan dan **tidak** dapat diwakili oleh constraint sederhana. Semuanya harus ditegakkan di service/action/request validation:

- Maksimal **2 credential aktif** per client: satu `active`, satu `rotating`.
- Maksimal **satu subscription aktif** per client.
- `redirect_uris` divalidasi **exact match** tanpa wildcard.
- `grant_types` divalidasi terhadap `client_type` (`client_credentials` hanya confidential).
- CIDR pada `api_client_ips` dan `blocked_ips` divalidasi.
- URL webhook wajib HTTPS dan lolos pemeriksaan SSRF (blok private/loopback/link-local/metadata).
- Default deny pada `api_endpoint_permissions`; baris `allow` harus eksplisit dan `deny` menang atas `allow`.
- Rotasi key/JWKS dan reuse detection refresh token.
- Rantai hash audit (`hash_current = SHA256(hash_prev + canonical_payload)`) dan redaksi data sensitif.
- Cleanup retensi usage/audit/idempotency/webhook delivery oleh scheduler.

---

## 5. Validasi yang Dilakukan

| Pemeriksaan | Metode | Hasil |
|---|---|---|
| Sintaks PHP | `php -l` pada seluruh file migration | **PASS** |
| Kompilasi schema SQLite | `php artisan migrate --pretend` dengan database sementara di `/tmp/opencode` | **PASS**, exit 0; migration tidak dieksekusi |
| Kompilasi schema MySQL | Compile-only memakai koneksi MySQL palsu (tanpa PDO), seluruh migration | **PASS** — 14 file terkompilasi |
| Bentuk SQL MySQL | Pemeriksaan output compile | `varbinary(16)`, `bigint unsigned as (COALESCE(...)) stored`, `enum`, foreign key sesuai |
| Test suite | `php artisan test` | **PASS** — 2 test, 2 assertion |
| Eksekusi MySQL nyata | Tidak dilakukan | **Belum divalidasi** |
| Rollback | Tidak dijalankan | **Belum divalidasi** |
| Performa index/foreign key | Tidak diuji | **Belum divalidasi** |

**Bukti file sementara:** `/tmp/opencode/p2_migrate_pretend.txt`, `/tmp/opencode/psapi_migration_check.sqlite` (hanya untuk pretend; bukan database proyek).

---

## 6. Gate Sebelum Migration Dieksekusi

| Gate | Status | Catatan |
|---|---|---|
| Persetujuan eksekusi migration | **Belum** | Diperlukan sebelum `php artisan migrate` |
| Pembuatan database/user MySQL `psapi` | **Belum** | Perubahan server; perlu approval dan kredensial |
| Review desain migration | **Belum** | Terutama FK delete behavior dan unique-with-NULL |
| Keputusan `oauth_signing_keys` | **APPROVED** | Tabel metadata public key disetujui 4 Des 2026 |
| P-12 retensi audit | **APPROVED** | Retensi 90 hari; scheduler cleanup belum dibuat |
| P-14 nilai rate limit | **PENDING_USER** | Tidak menghambat struktur; menghambat nilai final |
| Backup sebelum migration | **Belum** | Wajib untuk eksekusi non-lokal |
| Uji di environment non-produksi | **Belum** | Wajib sebelum produksi |
| P-15/P-16/P-17/P-18/P-20 | **PENDING_USER** | Tidak menghambat 36 tabel inti; menghambat fitur terkait |

---

## 7. Yang Sengaja Belum Dilakukan

- Tidak membuat database `psapi` atau user MySQL.
- Tidak menjalankan `php artisan migrate` terhadap MySQL.
- Tidak membuat seeder role/permission/scope/plan.
- Tidak membuat model Eloquent, factory, atau policy.
- Tidak membuat tabel business API (Employee Advance, PO Cancellation, workflow approval).
- Tidak membuat partisi `api_usage_logs`.
- Tidak membuat scheduler retensi/cleanup.
- Tidak mengubah Nginx, PHP-FPM, Cloudflare, DNS, firewall, atau service.
- Tidak mengubah `.env` selain konfigurasi lokal yang sudah ada.

---

## 8. Rekomendasi Increment Berikutnya

1. **Review migration** — setujui atau revisi FK delete behavior, `oauth_signing_keys`, dan unique-with-NULL.
2. **Pilih jalur berikutnya:**
   - **Jalur A (disarankan):** lanjut ke skeleton route/guard/session tanpa database, sambil menunggu approval provisioning.
   - **Jalur B:** provisioning database `psapi` + user, lalu eksekusi migration di environment non-produksi dan uji rollback.
3. **Sebelum produksi:** putuskan P-14, siapkan backup, dan jalankan migration di staging.

`Migration design selesai. Tidak ada database atau tabel yang dibuat. Eksekusi migration menunggu approval terpisah.`
