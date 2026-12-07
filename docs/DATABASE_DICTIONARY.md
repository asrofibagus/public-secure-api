# DATABASE DATA DICTIONARY

**Project:** Public Secure API Platform  
**Database:** `psapi`  
**Phase:** 1 — System Design  
**Status:** Draft revisi — belum ada database/migration  
**Tanggal:** 2 Desember 2026

> **Catatan status:** Tidak ada database/migration yang dibuat. Skema ini rancangan dan memerlukan persetujuan Phase 2.

---

## 1. Konvensi

| Item | Aturan |
|---|---|
| Engine | InnoDB |
| Charset | `utf8mb4` |
| Collation | `utf8mb4_unicode_ci` |
| Internal PK | `BIGINT UNSIGNED AUTO_INCREMENT` |
| Public ID | `CHAR(26)` ULID |
| Boolean | `TINYINT(1)` |
| Timestamp | `TIMESTAMP` / `DATETIME` |
| JSON | `JSON` |
| IP | `VARBINARY(16)` |
| Uang/kuota | `BIGINT UNSIGNED` (satuan request) |
| Soft delete | `deleted_at` hanya pada tabel yang memerlukan |

**Prinsip:** jangan menyimpan secret, token, atau password dalam bentuk plaintext. Kolom yang menyimpan hash diberi akhiran `_hash`. **Sumber kebenaran credential adalah `api_client_credentials.secret_hash`**, bukan tabel OAuth client.

---

## 2. User & Access

### 2.1 `users`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | Internal ID |
| `public_id` | CHAR(26) | No | UK | ULID untuk API |
| `name` | VARCHAR(150) | No | | Nama lengkap |
| `email` | VARCHAR(190) | No | UK | Login, unik |
| `password_hash` | VARCHAR(255) | No | | Hash Argon2id/bcrypt |
| `status` | ENUM('pending','active','suspended','disabled') | No | Default 'pending' | Status akun |
| `email_verified_at` | TIMESTAMP | Yes | NULL | Verifikasi email |
| `two_factor_secret` | TEXT | Yes | NULL | Terenkripsi |
| `two_factor_confirmed_at` | TIMESTAMP | Yes | NULL | Konfirmasi 2FA |
| `last_login_at` | TIMESTAMP | Yes | NULL | Login terakhir |
| `last_login_ip` | VARCHAR(45) | Yes | NULL | IPv4/IPv6 |
| `remember_token` | VARCHAR(100) | Yes | NULL | Laravel remember token |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |
| `deleted_at` | TIMESTAMP | Yes | NULL | Soft delete |

**Index:** `email` unique, `public_id` unique, `status`.

### 2.2 `roles`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `slug` | VARCHAR(50) | No | UK | `super_admin`, `platform_admin`, `security_officer`, `support`, `developer` |
| `name` | VARCHAR(100) | No | | Nama tampilan |
| `description` | VARCHAR(255) | Yes | NULL | |
| `is_system` | TINYINT(1) | No | Default 0 | Role bawaan tidak dapat dihapus |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 2.3 `permissions`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `slug` | VARCHAR(100) | No | UK | Contoh `clients.approve` |
| `name` | VARCHAR(150) | No | | Nama tampilan |
| `group_name` | VARCHAR(50) | No | | Grup UI |
| `description` | VARCHAR(255) | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 2.4 `role_user`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `role_id` | BIGINT UNSIGNED | No | PK, FK → roles.id | |
| `user_id` | BIGINT UNSIGNED | No | PK, FK → users.id | |
| `created_at` | TIMESTAMP | Yes | NULL | |

**Index:** `(user_id, role_id)` unique.

### 2.5 `permission_role`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `permission_id` | BIGINT UNSIGNED | No | PK, FK → permissions.id | |
| `role_id` | BIGINT UNSIGNED | No | PK, FK → roles.id | |
| `created_at` | TIMESTAMP | Yes | NULL | |

---

## 3. API Client

### 3.1 `api_clients`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `public_id` | CHAR(26) | No | UK | ID eksternal (OAuth client_id publik) |
| `owner_user_id` | BIGINT UNSIGNED | No | FK → users.id | Developer pemilik |
| `name` | VARCHAR(150) | No | | Nama client |
| `description` | TEXT | Yes | NULL | Use case |
| `client_type` | ENUM('confidential','public') | No | Default 'confidential' | |
| `status` | ENUM('draft','pending','approved','suspended','revoked') | No | Default 'draft' | |
| `contact_email` | VARCHAR(190) | No | | Kontak teknis |
| `redirect_uris` | JSON | Yes | NULL | Array URI exact match |
| `allowed_origins` | JSON | Yes | NULL | CORS allowlist |
| `grant_types` | JSON | No | | `client_credentials`, `authorization_code` |
| `approved_by` | BIGINT UNSIGNED | Yes | FK → users.id | Admin |
| `approved_at` | TIMESTAMP | Yes | NULL | |
| `suspended_at` | TIMESTAMP | Yes | NULL | |
| `revoked_at` | TIMESTAMP | Yes | NULL | |
| `revoke_reason` | TEXT | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

**Index:** `status`, `owner_user_id`, `public_id` unique.

**Catatan:** `public_id` adalah client ID eksternal yang dipakai di OAuth. Tidak ada kolom `oauth_client_id` dan tidak ada tabel `oauth_clients`. Credential ada di `api_client_credentials`.

### 3.2 `api_client_credentials`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK → api_clients.id | |
| `secret_hash` | VARCHAR(255) | No | | Hash secret, bukan plaintext |
| `secret_prefix` | VARCHAR(12) | No | | Identifikasi aman |
| `status` | ENUM('active','rotating','revoked','expired') | No | Default 'active' | |
| `last_used_at` | TIMESTAMP | Yes | NULL | |
| `expires_at` | TIMESTAMP | Yes | NULL | |
| `rotated_from_id` | BIGINT UNSIGNED | Yes | FK → self | Riwayat rotasi |
| `created_by` | BIGINT UNSIGNED | Yes | FK → users.id | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `revoked_at` | TIMESTAMP | Yes | NULL | |

**Index:** `(api_client_id, status)`, `secret_prefix`.

**Aturan:** maksimal 2 credential aktif per client: satu `active` dan satu `rotating` selama overlap 24 jam. Secret asli tidak pernah disimpan; hanya `secret_hash`. `secret_prefix` hanya untuk identifikasi aman, bukan rahasia.

### 3.3 `api_client_ips`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK → api_clients.id | |
| `cidr` | VARCHAR(45) | No | | IPv4/IPv6 CIDR |
| `description` | VARCHAR(255) | Yes | NULL | |
| `status` | ENUM('active','disabled') | No | Default 'active' | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

**Index:** `(api_client_id, cidr)` unique.

---

## 4. OAuth Integration

> Tabel OAuth adalah metadata untuk adapter `league/oauth2-server`. Skema ini **bukan** skema Passport. Tidak ada `oauth_clients` atau `oauth_scopes`. Client dan scope memakai `api_clients` dan `api_scopes`.

### 4.1 `oauth_access_tokens`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `jti` | VARCHAR(64) | No | UK | JWT ID (ULID 26 karakter) |
| `api_client_id` | BIGINT UNSIGNED | No | FK → api_clients.id | |
| `user_id` | BIGINT UNSIGNED | Yes | FK → users.id | Null untuk client credentials |
| `scopes` | TEXT | Yes | NULL | Space-separated |
| `token_type` | ENUM('access') | No | Default 'access' | |
| `expires_at` | TIMESTAMP | No | Index | |
| `revoked_at` | TIMESTAMP | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |

**Index:** `jti` unique, `(api_client_id, expires_at)`, `(expires_at)`.

**Catatan:** JWT tidak disimpan mentah. Baris ini hanya metadata untuk revoke massal dan audit.

### 4.2 `oauth_refresh_tokens`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK → api_clients.id | |
| `family_id` | BIGINT UNSIGNED | No | FK → oauth_token_families.id | |
| `token_hash` | CHAR(64) | No | UK | SHA-256 token opaque |
| `parent_id` | BIGINT UNSIGNED | Yes | FK → self | Riwayat rotasi |
| `expires_at` | TIMESTAMP | No | Index | 30 hari |
| `used_at` | TIMESTAMP | Yes | NULL | Diisi saat dipakai |
| `revoked_at` | TIMESTAMP | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |

**Catatan:** reuse token yang sudah `used_at` → revoke seluruh family. Token mentah tidak disimpan.

### 4.3 `oauth_token_families`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK → api_clients.id | |
| `user_id` | BIGINT UNSIGNED | Yes | FK → users.id | |
| `revoked_at` | TIMESTAMP | Yes | NULL | Revoke seluruh family |
| `created_at` | TIMESTAMP | Yes | NULL | |

### 4.4 `oauth_authorization_codes`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK → api_clients.id | |
| `user_id` | BIGINT UNSIGNED | Yes | FK → users.id | |
| `code_hash` | CHAR(64) | No | UK | SHA-256 authorization code |
| `scopes` | TEXT | Yes | NULL | |
| `redirect_uri` | VARCHAR(2048) | No | | Exact match |
| `code_challenge` | VARCHAR(255) | Yes | NULL | PKCE |
| `code_challenge_method` | VARCHAR(10) | Yes | NULL | `S256` |
| `expires_at` | TIMESTAMP | No | | 5 menit |
| `consumed_at` | TIMESTAMP | Yes | NULL | Single-use |
| `revoked_at` | TIMESTAMP | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 4.5 `oauth_signing_keys` (rekomendasi)

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `kid` | VARCHAR(64) | No | UK | Key ID |
| `public_key` | TEXT | No | | Public key (PEM/JWK) |
| `status` | ENUM('active','retiring','retired') | No | Default 'active' | |
| `activated_at` | TIMESTAMP | No | | |
| `retired_at` | TIMESTAMP | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |

**Catatan:** private key **tidak** disimpan di database; disimpan di file terenkripsi 600 di luar webroot. Tabel ini hanya metadata public key untuk JWKS.

---

## 5. Scopes & Permissions

### 5.1 `api_scopes`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `slug` | VARCHAR(100) | No | UK | `resource:action` |
| `name` | VARCHAR(150) | No | | Nama tampilan |
| `resource` | VARCHAR(50) | No | | Contoh `profile` |
| `action` | VARCHAR(50) | No | | Contoh `read` |
| `description` | TEXT | Yes | NULL | |
| `is_default` | TINYINT(1) | No | Default 0 | Scope default plan |
| `status` | ENUM('active','disabled') | No | Default 'active' | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 5.2 `api_client_scopes`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK | |
| `api_scope_id` | BIGINT UNSIGNED | No | FK | |
| `granted_by` | BIGINT UNSIGNED | Yes | FK → users.id | |
| `granted_at` | TIMESTAMP | Yes | NULL | |
| `expires_at` | TIMESTAMP | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |

**Unique:** `(api_client_id, api_scope_id)`.

---

## 6. API Catalog

### 6.1 `api_products`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `public_id` | CHAR(26) | No | UK | |
| `slug` | VARCHAR(100) | No | UK | |
| `name` | VARCHAR(150) | No | | |
| `description` | TEXT | Yes | NULL | |
| `version` | VARCHAR(20) | No | | `v1` |
| `status` | ENUM('active','deprecated','disabled') | No | | |
| `owner_team` | VARCHAR(100) | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 6.2 `api_endpoints`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_product_id` | BIGINT UNSIGNED | No | FK | |
| `method` | VARCHAR(10) | No | | GET/POST/PUT/DELETE |
| `path` | VARCHAR(255) | No | | `/api/v1/...` |
| `route_name` | VARCHAR(150) | Yes | NULL | Laravel route name |
| `api_scope_id` | BIGINT UNSIGNED | Yes | FK | Scope wajib |
| `description` | TEXT | Yes | NULL | |
| `status` | ENUM('active','deprecated','disabled') | No | | |
| `version` | VARCHAR(20) | No | | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

**Unique:** `(method, path, version)`.

### 6.3 `api_endpoint_permissions`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_endpoint_id` | BIGINT UNSIGNED | No | FK | |
| `permission_id` | BIGINT UNSIGNED | Yes | FK | |
| `api_scope_id` | BIGINT UNSIGNED | Yes | FK | |
| `effect` | ENUM('allow','deny') | No | **Default 'deny'** | Default deny |
| `created_at` | TIMESTAMP | Yes | NULL | |

**Unique:** `(api_endpoint_id, permission_id, api_scope_id)`.

**Aturan:** ketiadaan mapping = deny. Baris `allow` harus eksplisit. Baris `deny` menimpa allow bila terjadi konflik (deny precedence).

---

## 7. Subscription, Quota, Rate Limit

### 7.1 `api_plans`

| Kolom | Tipe | Null | Key/Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `slug` | VARCHAR(50) | No | UK | `free`, `basic`, `pro` |
| `name` | VARCHAR(100) | No | | |
| `description` | TEXT | Yes | NULL | |
| `rate_limit_per_minute` | INT UNSIGNED | No | | |
| `rate_limit_per_day` | INT UNSIGNED | No | | |
| `quota_per_month` | BIGINT UNSIGNED | No | | |
| `burst_limit` | INT UNSIGNED | No | | |
| `status` | ENUM('active','disabled') | No | Default 'active' | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 7.2 `api_subscriptions`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK | |
| `api_plan_id` | BIGINT UNSIGNED | No | FK | |
| `status` | ENUM('pending','active','suspended','expired','cancelled') | No | | |
| `starts_at` | TIMESTAMP | No | | |
| `ends_at` | TIMESTAMP | Yes | NULL | |
| `approved_by` | BIGINT UNSIGNED | Yes | FK | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 7.3 `api_quotas`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK | |
| `period_type` | ENUM('daily','monthly') | No | | |
| `period_start` | DATE | No | | |
| `period_end` | DATE | No | | |
| `limit_value` | BIGINT UNSIGNED | No | | |
| `used_value` | BIGINT UNSIGNED | No | Default 0 | |
| `status` | ENUM('active','exhausted','reset') | No | Default 'active' | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

**Unique:** `(api_client_id, period_type, period_start)`.

### 7.4 `api_rate_limits`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | Yes | FK | Null = default plan |
| `api_plan_id` | BIGINT UNSIGNED | Yes | FK | |
| `window_seconds` | INT UNSIGNED | No | | |
| `max_requests` | INT UNSIGNED | No | | |
| `strategy` | ENUM('fixed_window','sliding_window','token_bucket') | No | | |
| `status` | ENUM('active','disabled') | No | | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

**Unique:** `(api_client_id, api_plan_id, window_seconds)`.

**Catatan:** rate limit tahap awal dievaluasi di aplikasi + database cache. Redis hanya future option; belum disetujui.

---

## 8. Usage

### 8.1 `api_usage_logs`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `request_id` | CHAR(26) | No | UK | Korelasi |
| `api_client_id` | BIGINT UNSIGNED | Yes | FK | Null untuk unauthenticated |
| `user_id` | BIGINT UNSIGNED | Yes | FK | Jika user context |
| `api_endpoint_id` | BIGINT UNSIGNED | Yes | FK | |
| `method` | VARCHAR(10) | No | | |
| `path` | VARCHAR(255) | No | | |
| `status_code` | SMALLINT UNSIGNED | No | | |
| `latency_ms` | INT UNSIGNED | No | | |
| `ip_address` | VARBINARY(16) | Yes | | |
| `user_agent` | VARCHAR(255) | Yes | | |
| `bytes_in` | INT UNSIGNED | No | Default 0 | |
| `bytes_out` | INT UNSIGNED | No | Default 0 | |
| `rate_limited` | TINYINT(1) | No | Default 0 | |
| `created_at` | TIMESTAMP | No | | |

**Index:** `(api_client_id, created_at)`, `(status_code, created_at)`, `(api_endpoint_id, created_at)`.

### 8.2 `api_usage_daily`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `usage_date` | DATE | No | | |
| `api_client_id` | BIGINT UNSIGNED | No | FK | |
| `api_endpoint_id` | BIGINT UNSIGNED | Yes | FK | |
| `total_requests` | BIGINT UNSIGNED | No | Default 0 | |
| `success_requests` | BIGINT UNSIGNED | No | Default 0 | 2xx |
| `client_error_requests` | BIGINT UNSIGNED | No | Default 0 | 4xx |
| `server_error_requests` | BIGINT UNSIGNED | No | Default 0 | 5xx |
| `rate_limited_requests` | BIGINT UNSIGNED | No | Default 0 | 429 |
| `avg_latency_ms` | INT UNSIGNED | No | Default 0 | |
| `api_endpoint_key` | BIGINT UNSIGNED | No | Generated STORED | `COALESCE(api_endpoint_id, 0)` untuk unique yang benar |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

**Unique:** `(usage_date, api_client_id, api_endpoint_key)`.

**Catatan:** `api_endpoint_id` tetap nullable (NULL = agregat tanpa endpoint). MySQL mengizinkan banyak NULL pada unique key, sehingga unique langsung tidak efektif. Generated stored column `api_endpoint_key BIGINT UNSIGNED AS (COALESCE(api_endpoint_id, 0)) STORED` memastikan hanya satu baris per client/endpoint/hari. `api_client_id` NOT NULL; request anonim tidak diagregasi.

---

## 9. Audit & Security

### 9.1 `audit_logs`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `request_id` | CHAR(26) | Yes | Index | |
| `actor_type` | VARCHAR(20) | No | | `user`, `api_client`, `system` |
| `actor_id` | BIGINT UNSIGNED | Yes | | |
| `api_client_id` | BIGINT UNSIGNED | Yes | FK | |
| `action` | VARCHAR(100) | No | Index | |
| `entity_type` | VARCHAR(100) | Yes | | |
| `entity_id` | BIGINT UNSIGNED | Yes | | |
| `before_data` | JSON | Yes | NULL | Redacted |
| `after_data` | JSON | Yes | NULL | Redacted |
| `ip_address` | VARBINARY(16) | Yes | | |
| `user_agent` | VARCHAR(255) | Yes | | |
| `hash_prev` | CHAR(64) | Yes | | SHA-256 |
| `hash_current` | CHAR(64) | Yes | | SHA-256 |
| `created_at` | TIMESTAMP | No | Index | |

### 9.2 `security_events`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `request_id` | CHAR(26) | Yes | | |
| `event_type` | VARCHAR(100) | No | Index | |
| `severity` | ENUM('low','medium','high','critical') | No | Index | |
| `api_client_id` | BIGINT UNSIGNED | Yes | FK | |
| `user_id` | BIGINT UNSIGNED | Yes | FK | |
| `ip_address` | VARBINARY(16) | Yes | | |
| `details` | JSON | Yes | NULL | Redacted |
| `created_at` | TIMESTAMP | No | Index | |

### 9.3 `failed_authentications`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `identifier_hash` | VARCHAR(64) | No | Index | Hash email/client id |
| `api_client_id` | BIGINT UNSIGNED | Yes | FK | |
| `ip_address` | VARBINARY(16) | Yes | | |
| `user_agent` | VARCHAR(255) | Yes | | |
| `reason` | VARCHAR(100) | No | | |
| `created_at` | TIMESTAMP | No | Index | |

### 9.4 `blocked_ips`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `cidr` | VARCHAR(45) | No | UK | |
| `reason` | VARCHAR(255) | Yes | NULL | |
| `blocked_by` | BIGINT UNSIGNED | Yes | FK | |
| `expires_at` | TIMESTAMP | Yes | NULL | Null = permanen |
| `created_at` | TIMESTAMP | Yes | NULL | |

### 9.5 `credential_rotations`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK | |
| `credential_id` | BIGINT UNSIGNED | Yes | FK | |
| `rotated_by` | BIGINT UNSIGNED | Yes | FK | |
| `reason` | VARCHAR(255) | Yes | NULL | |
| `old_fingerprint` | CHAR(64) | Yes | | Hash prefix |
| `new_fingerprint` | CHAR(64) | Yes | | Hash prefix |
| `created_at` | TIMESTAMP | No | | |

### 9.6 `token_revocations`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `jti` | VARCHAR(64) | No | UK | ID token (ULID 26 karakter) |
| `api_client_id` | BIGINT UNSIGNED | Yes | FK | |
| `user_id` | BIGINT UNSIGNED | Yes | FK | |
| `expires_at` | TIMESTAMP | No | Index | |
| `reason` | VARCHAR(100) | Yes | NULL | |
| `created_at` | TIMESTAMP | No | | |

---

## 10. Webhook & Idempotency

### 10.1 `webhook_endpoints`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `public_id` | CHAR(26) | No | UK | |
| `api_client_id` | BIGINT UNSIGNED | No | FK | |
| `url` | VARCHAR(2048) | No | | Wajib HTTPS |
| `secret_encrypted` | TEXT | No | | Enkripsi Laravel |
| `events` | JSON | No | | Allowlist event |
| `description` | TEXT | Yes | NULL | |
| `status` | ENUM('active','disabled') | No | Default 'active' | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 10.2 `webhook_deliveries`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `webhook_endpoint_id` | BIGINT UNSIGNED | No | FK | |
| `event_id` | CHAR(26) | No | UK | Deduplikasi |
| `event_type` | VARCHAR(100) | No | Index | |
| `payload` | JSON | No | | |
| `status` | ENUM('pending','delivered','failed','retrying') | No | Index | |
| `attempts` | INT UNSIGNED | No | Default 0 | |
| `response_code` | SMALLINT UNSIGNED | Yes | NULL | |
| `response_body` | TEXT | Yes | NULL | Truncated |
| `next_retry_at` | TIMESTAMP | Yes | NULL | |
| `delivered_at` | TIMESTAMP | Yes | NULL | |
| `created_at` | TIMESTAMP | No | | |

### 10.3 `idempotency_keys`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `api_client_id` | BIGINT UNSIGNED | No | FK | |
| `idempotency_key` | VARCHAR(100) | No | | |
| `request_hash` | CHAR(64) | No | | SHA-256 payload |
| `response_code` | SMALLINT UNSIGNED | No | | |
| `response_body` | LONGTEXT | No | | |
| `locked_at` | TIMESTAMP | Yes | NULL | |
| `expires_at` | TIMESTAMP | No | Index | |
| `created_at` | TIMESTAMP | No | | |

**Unique:** `(api_client_id, idempotency_key)`.

---

## 11. System

### 11.1 `system_settings`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `key` | VARCHAR(100) | No | UK | |
| `value` | JSON/TEXT | Yes | NULL | Terenkripsi jika sensitif |
| `group_name` | VARCHAR(50) | No | | |
| `updated_by` | BIGINT UNSIGNED | Yes | FK | |
| `created_at` | TIMESTAMP | Yes | NULL | |
| `updated_at` | TIMESTAMP | Yes | NULL | |

### 11.2 `notifications`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `user_id` | BIGINT UNSIGNED | No | FK | |
| `type` | VARCHAR(100) | No | | |
| `title` | VARCHAR(150) | No | | |
| `body` | TEXT | Yes | NULL | |
| `read_at` | TIMESTAMP | Yes | NULL | |
| `created_at` | TIMESTAMP | Yes | NULL | |

### 11.3 `maintenance_logs`

| Kolom | Tipe | Null | Key | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK, AI | |
| `action` | VARCHAR(100) | No | | |
| `description` | TEXT | Yes | NULL | |
| `performed_by` | BIGINT UNSIGNED | Yes | FK | |
| `created_at` | TIMESTAMP | No | | |

---

## 12. Catatan Implementasi

- Gunakan `$table->ulid('public_id')->unique()` untuk ULID.
- Gunakan `encrypted` cast untuk `two_factor_secret`, `secret_encrypted`, dan nilai setting sensitif.
- Gunakan `hashed` cast atau `Hash::make()` untuk `api_client_credentials.secret_hash`; verifikasi dengan `Hash::check()`.
- Jangan menyimpan secret/token/code plaintext. Access token JWT tidak disimpan; refresh token dan authorization code disimpan sebagai `_hash`.
- `api_client_credentials` adalah satu-satunya sumber kebenaran credential; jangan menambahkan kolom secret di tabel lain.
- Terapkan foreign key constraint dan index.
- Untuk `api_usage_daily`, gunakan generated stored column `api_endpoint_key` untuk unique yang benar saat `api_endpoint_id` NULL.
- Retensi 90 hari untuk usage/audit (P-12 APPROVED, 4 Des 2026); scheduler membersihkan data lama.
- Backup sebelum migration.
- Tidak ada migration yang dijalankan pada Phase 1.

---

## 13. Yang Masih TBD

- Skema final OAuth mengikuti adapter `league/oauth2-server` (bukan Passport). Passport **tidak dipakai** (P-21 APPROVED).
- Partitioning `api_usage_logs`.
- Scheduler cleanup retensi audit 90 hari (P-12 APPROVED).
- Kebijakan soft delete.
- Tabel business API (Employee Advance, Purchase Order Cancellation, workflow approval configurable) akan dirancang di Phase 2; P-19 sudah APPROVED. Nilai level/threshold/jabatan approver disimpan sebagai konfigurasi tenant, bukan hardcoded.
- ~~Apakah `oauth_signing_keys` digunakan~~ — tabel metadata public key disertakan (APPROVED, 4 Des 2026).
- Penanganan usage request anonim.
