# DATABASE ERD

**Project:** Public Secure API Platform  
**Database:** `psapi`  
**Phase:** 1 — System Design  
**Status:** Draft revisi — belum ada database/migration yang dibuat  
**Tanggal:** 2 Desember 2026

> **Catatan status:** Skema ini adalah rancangan. Tidak ada database/migration. OAuth library = **`league/oauth2-server`** (P-21 APPROVED), domain = **`api.example.com`** (P-01 APPROVED), sertifikat origin = **Cloudflare Origin CA** (P-10 APPROVED). Redis belum disetujui. **PHP 8.5 dan Laravel 13 sudah APPROVED**. Lihat `SYSTEM_ARCHITECTURE.md`.

---

## 1. Konvensi

- Engine: InnoDB.
- Charset: `utf8mb4`, collation `utf8mb4_unicode_ci`.
- Primary key internal: `BIGINT UNSIGNED AUTO_INCREMENT`.
- Public identifier: `CHAR(26)` ULID (`public_id`) untuk entitas yang diekspos ke API.
- Foreign key: `BIGINT UNSIGNED`.
- Timestamp: `created_at`, `updated_at`; soft delete hanya jika diperlukan.
- JSON digunakan untuk data fleksibel (scope, redirect URI, metadata), bukan untuk data yang sering difilter.
- **Client registry tunggal:** `api_clients`. Tidak ada tabel `oauth_clients` terpisah.
- **Sumber kebenaran credential:** `api_client_credentials.secret_hash`. Tidak ada kolom secret di tabel client.
- **Scope registry tunggal:** `api_scopes` dan `api_client_scopes`. Tidak ada `oauth_scopes` terpisah.
- Tabel OAuth hanya menyimpan metadata token/code untuk revocation, audit, dan adapter `league/oauth2-server`; token/code disimpan sebagai hash atau `jti`.
- Nama tabel `snake_case`, plural.
- Index wajib untuk kolom filter: `api_client_id`, `created_at`, `status`.

---

## 2. Daftar Tabel

### User & Access
- `users`
- `roles`
- `permissions`
- `role_user`
- `permission_role`

### API Client
- `api_clients`
- `api_client_credentials`
- `api_client_ips`

### OAuth Integration
- `oauth_access_tokens`
- `oauth_refresh_tokens`
- `oauth_token_families`
- `oauth_authorization_codes`
- `oauth_signing_keys` (rekomendasi metadata public key; private key tetap di file)

### Scopes & Permissions
- `api_scopes`
- `api_client_scopes`

### API Catalog
- `api_products`
- `api_endpoints`
- `api_endpoint_permissions`

### Subscription, Quota, Rate Limit
- `api_plans`
- `api_subscriptions`
- `api_quotas`
- `api_rate_limits`

### Usage
- `api_usage_logs`
- `api_usage_daily`

### Audit & Security
- `audit_logs`
- `security_events`
- `failed_authentications`
- `blocked_ips`
- `credential_rotations`
- `token_revocations`

### Webhook & Idempotency
- `webhook_endpoints`
- `webhook_deliveries`
- `idempotency_keys`

### System
- `system_settings`
- `notifications`
- `maintenance_logs`

### 2.1 Tujuan & Relasi Tabel

| Tabel | Tujuan | Relasi utama |
|---|---|---|
| `users` | Akun admin/developer | `role_user`, `api_clients.owner_user_id` |
| `roles`, `permissions`, `role_user`, `permission_role` | RBAC | `users` |
| `api_clients` | Registry client (satu-satunya) | `users`, `api_client_credentials`, `api_client_ips`, `api_client_scopes`, `api_subscriptions`, `webhook_endpoints` |
| `api_client_credentials` | Hash secret + rotasi (sumber kebenaran) | `api_clients` |
| `api_client_ips` | IP allowlist | `api_clients` |
| `oauth_access_tokens` | Metadata access token/JWT | `api_clients`, `users` |
| `oauth_refresh_tokens` | Hash refresh token + rotasi | `api_clients`, `oauth_token_families` |
| `oauth_token_families` | Keluarga refresh token untuk reuse detection | `api_clients`, `users` |
| `oauth_authorization_codes` | Hash authorization code + PKCE | `api_clients`, `users` |
| `oauth_signing_keys` | Metadata public key/`kid` (rekomendasi) | — |
| `api_scopes`, `api_client_scopes` | Scope registry dan grant | `api_clients` |
| `api_products`, `api_endpoints` | Katalog API | `api_products` |
| `api_endpoint_permissions` | Mapping endpoint → permission/scope (default deny) | `api_endpoints`, `permissions`, `api_scopes` |
| `api_plans`, `api_subscriptions`, `api_quotas`, `api_rate_limits` | Plan, langganan, kuota, rate limit | `api_clients`, `api_plans` |
| `api_usage_logs`, `api_usage_daily` | Log dan agregat usage | `api_clients`, `api_endpoints` |
| `audit_logs`, `security_events`, `failed_authentications`, `blocked_ips` | Audit & keamanan | `users`, `api_clients` |
| `credential_rotations`, `token_revocations` | Riwayat rotasi & denylist | `api_clients`, `users` |
| `webhook_endpoints`, `webhook_deliveries` | Webhook | `api_clients` |
| `idempotency_keys` | Idempotensi request | `api_clients` |
| `system_settings`, `notifications`, `maintenance_logs` | Operasional | `users` |

---

## 3. ERD — User & Administrator

```mermaid
erDiagram
    USERS ||--o{ ROLE_USER : has
    ROLES ||--o{ ROLE_USER : assigned
    ROLES ||--o{ PERMISSION_ROLE : grants
    PERMISSIONS ||--o{ PERMISSION_ROLE : included

    USERS {
        bigint id PK
        char public_id UK
        varchar name
        varchar email UK
        varchar password_hash
        enum status
        timestamp email_verified_at
        text two_factor_secret
        timestamp two_factor_confirmed_at
        timestamp last_login_at
        varchar last_login_ip
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    ROLES {
        bigint id PK
        varchar slug UK
        varchar name
        varchar description
        boolean is_system
        timestamp created_at
        timestamp updated_at
    }

    PERMISSIONS {
        bigint id PK
        varchar slug UK
        varchar name
        varchar group_name
        varchar description
        timestamp created_at
        timestamp updated_at
    }

    ROLE_USER {
        bigint role_id FK
        bigint user_id FK
        timestamp created_at
    }

    PERMISSION_ROLE {
        bigint permission_id FK
        bigint role_id FK
        timestamp created_at
    }
```

**Catatan:**
- `users` menampung admin dan developer; pemisahan akses melalui role dan guard.
- `two_factor_secret` disimpan terenkripsi (Laravel `encrypted` cast), bukan plaintext.
- `email` unik; verifikasi wajib untuk developer.
- `status`: `pending`, `active`, `suspended`, `disabled`.

---

## 4. ERD — API Client

```mermaid
erDiagram
    USERS ||--o{ API_CLIENTS : owns
    API_CLIENTS ||--o{ API_CLIENT_CREDENTIALS : has
    API_CLIENTS ||--o{ API_CLIENT_IPS : restricts

    API_CLIENTS {
        bigint id PK
        char public_id UK
        bigint owner_user_id FK
        varchar name
        text description
        enum client_type
        enum status
        varchar contact_email
        json redirect_uris
        json allowed_origins
        json grant_types
        bigint approved_by FK
        timestamp approved_at
        timestamp suspended_at
        timestamp revoked_at
        text revoke_reason
        timestamp created_at
        timestamp updated_at
    }

    API_CLIENT_CREDENTIALS {
        bigint id PK
        bigint api_client_id FK
        varchar secret_hash
        varchar secret_prefix
        enum status
        timestamp last_used_at
        timestamp expires_at
        bigint rotated_from_id FK
        bigint created_by FK
        timestamp created_at
        timestamp revoked_at
    }

    API_CLIENT_IPS {
        bigint id PK
        bigint api_client_id FK
        varchar cidr
        varchar description
        enum status
        timestamp created_at
        timestamp updated_at
    }
```

**Catatan:**
- `api_client_credentials` adalah **satu-satunya sumber kebenaran** secret. Tidak ada `oauth_clients` dan tidak ada kolom secret di `api_clients`.
- `status`: `draft`, `pending`, `approved`, `suspended`, `revoked`.
- `client_type`: `confidential` (server-to-server) atau `public` (PKCE).
- `redirect_uris` disimpan sebagai array JSON dan divalidasi exact match (tanpa wildcard).
- `grant_types` divalidasi terhadap tipe client: `client_credentials` hanya confidential; `authorization_code` boleh public/confidential.
- Maksimal 2 credential aktif per client (1 `active`, 1 `rotating`).

---

## 5. ERD — OAuth Integration

```mermaid
erDiagram
    API_CLIENTS ||--o{ OAUTH_ACCESS_TOKENS : issues
    API_CLIENTS ||--o{ OAUTH_REFRESH_TOKENS : issues
    API_CLIENTS ||--o{ OAUTH_AUTHORIZATION_CODES : issues
    API_CLIENTS ||--o{ OAUTH_TOKEN_FAMILIES : owns
    OAUTH_TOKEN_FAMILIES ||--o{ OAUTH_REFRESH_TOKENS : contains
    USERS ||--o{ OAUTH_ACCESS_TOKENS : user_context
    USERS ||--o{ OAUTH_AUTHORIZATION_CODES : user_context

    OAUTH_ACCESS_TOKENS {
        bigint id PK
        varchar jti UK
        bigint api_client_id FK
        bigint user_id FK
        varchar scopes
        enum token_type
        timestamp expires_at
        timestamp revoked_at
        timestamp created_at
    }

    OAUTH_REFRESH_TOKENS {
        bigint id PK
        bigint api_client_id FK
        bigint family_id FK
        char token_hash UK
        bigint parent_id FK
        timestamp expires_at
        timestamp used_at
        timestamp revoked_at
        timestamp created_at
    }

    OAUTH_TOKEN_FAMILIES {
        bigint id PK
        bigint api_client_id FK
        bigint user_id FK
        timestamp revoked_at
        timestamp created_at
    }

    OAUTH_AUTHORIZATION_CODES {
        bigint id PK
        bigint api_client_id FK
        bigint user_id FK
        char code_hash UK
        text scopes
        varchar redirect_uri
        varchar code_challenge
        varchar code_challenge_method
        timestamp expires_at
        timestamp consumed_at
        timestamp revoked_at
        timestamp created_at
        timestamp updated_at
    }

    OAUTH_SIGNING_KEYS {
        bigint id PK
        varchar kid UK
        text public_key
        enum status
        timestamp activated_at
        timestamp retired_at
        timestamp created_at
    }
```

**Catatan:**
- Nama tabel mengikuti adapter yang kita buat, **bukan** skema Passport. Tidak ada `oauth_clients`/`oauth_scopes`.
- `api_client_id` adalah FK ke `api_clients.id`; client ID eksternal tetap `api_clients.public_id`.
- Access token berupa JWT; tabel `oauth_access_tokens` menyimpan metadata `jti` untuk revoke massal/audit. Token mentah tidak disimpan.
- `oauth_refresh_tokens.token_hash` menyimpan SHA-256 token opaque. Rotasi: baris lama `used_at` diisi, baris baru dibuat dengan `parent_id`.
- Reuse token yang sudah `used_at` → revoke seluruh `oauth_token_families` terkait.
- Authorization code disimpan sebagai hash, single-use, TTL 5 menit.
- `code_challenge_method` wajib `S256` untuk public client.
- `oauth_signing_keys` hanya menyimpan public key dan metadata; private key di file terenkripsi di luar webroot.
- Detail pemetaan adapter ada di `OAUTH_JWT_DESIGN.md` §2.3.

---

## 6. ERD — Scopes & Permissions

```mermaid
erDiagram
    API_CLIENTS ||--o{ API_CLIENT_SCOPES : granted
    API_SCOPES ||--o{ API_CLIENT_SCOPES : contains
    API_SCOPES ||--o{ API_ENDPOINTS : protects
    API_ENDPOINTS ||--o{ API_ENDPOINT_PERMISSIONS : requires
    PERMISSIONS ||--o{ API_ENDPOINT_PERMISSIONS : maps

    API_SCOPES {
        bigint id PK
        varchar slug UK
        varchar name
        varchar resource
        varchar action
        text description
        boolean is_default
        enum status
        timestamp created_at
        timestamp updated_at
    }

    API_CLIENT_SCOPES {
        bigint id PK
        bigint api_client_id FK
        bigint api_scope_id FK
        bigint granted_by FK
        timestamp granted_at
        timestamp expires_at
    }

    API_ENDPOINT_PERMISSIONS {
        bigint id PK
        bigint api_endpoint_id FK
        bigint permission_id FK
        bigint api_scope_id FK
        enum effect
        timestamp created_at
    }
```

**Catatan:**
- Scope slug format `resource:action`, contoh `profile:read`, `usage:read`.
- Unique constraint `(api_client_id, api_scope_id)`.
- `effect`: `allow` atau `deny`; **default `deny`**.
- Ketiadaan mapping endpoint → permission dianggap **deny**.
- Unique `(api_endpoint_id, permission_id, api_scope_id)`.
- Scope `admin:*` tidak diterbitkan ke client publik.

---

## 7. ERD — API Products & Endpoints

```mermaid
erDiagram
    API_PRODUCTS ||--o{ API_ENDPOINTS : contains
    API_ENDPOINTS ||--o{ API_USAGE_LOGS : logged

    API_PRODUCTS {
        bigint id PK
        char public_id UK
        varchar slug UK
        varchar name
        text description
        varchar version
        enum status
        varchar owner_team
        timestamp created_at
        timestamp updated_at
    }

    API_ENDPOINTS {
        bigint id PK
        bigint api_product_id FK
        varchar method
        varchar path
        varchar route_name
        bigint api_scope_id FK
        text description
        enum status
        varchar version
        timestamp created_at
        timestamp updated_at
    }
```

**Catatan:**
- Unique `(method, path, version)`.
- `status`: `active`, `deprecated`, `disabled`.
- Endpoint bisnis belum dibuat; tabel ini menyiapkan katalog.

---

## 8. ERD — Subscription, Quota & Rate Limit

```mermaid
erDiagram
    API_CLIENTS ||--o{ API_SUBSCRIPTIONS : subscribes
    API_PLANS ||--o{ API_SUBSCRIPTIONS : defines
    API_CLIENTS ||--o{ API_QUOTAS : consumes
    API_PLANS ||--o{ API_RATE_LIMITS : configures

    API_PLANS {
        bigint id PK
        varchar slug UK
        varchar name
        text description
        int rate_limit_per_minute
        int rate_limit_per_day
        bigint quota_per_month
        int burst_limit
        enum status
        timestamp created_at
        timestamp updated_at
    }

    API_SUBSCRIPTIONS {
        bigint id PK
        bigint api_client_id FK
        bigint api_plan_id FK
        enum status
        timestamp starts_at
        timestamp ends_at
        bigint approved_by FK
        timestamp created_at
        timestamp updated_at
    }

    API_QUOTAS {
        bigint id PK
        bigint api_client_id FK
        enum period_type
        date period_start
        date period_end
        bigint limit_value
        bigint used_value
        enum status
        timestamp created_at
        timestamp updated_at
    }

    API_RATE_LIMITS {
        bigint id PK
        bigint api_client_id FK
        bigint api_plan_id FK
        int window_seconds
        int max_requests
        enum strategy
        enum status
        timestamp created_at
        timestamp updated_at
    }
```

**Catatan:**
- Unique `(api_client_id, period_type, period_start)` pada `api_quotas`.
- Unique `(api_client_id, api_plan_id, window_seconds)` pada `api_rate_limits`.
- `period_type`: `daily`, `monthly`.
- `strategy`: `fixed_window`, `sliding_window`, `token_bucket`.
- Satu client dapat memiliki satu subscription aktif.
- Rate limit tahap awal dievaluasi di aplikasi + database cache, bukan Redis. Redis adalah future option.

---

## 9. ERD — Usage Logs

```mermaid
erDiagram
    API_CLIENTS ||--o{ API_USAGE_LOGS : generates
    API_ENDPOINTS ||--o{ API_USAGE_LOGS : records
    API_CLIENTS ||--o{ API_USAGE_DAILY : aggregates

    API_USAGE_LOGS {
        bigint id PK
        char request_id UK
        bigint api_client_id FK
        bigint user_id FK
        bigint api_endpoint_id FK
        varchar method
        varchar path
        smallint status_code
        int latency_ms
        varbinary ip_address
        varchar user_agent
        int bytes_in
        int bytes_out
        boolean rate_limited
        timestamp created_at
    }

    API_USAGE_DAILY {
        bigint id PK
        date usage_date
        bigint api_client_id FK
        bigint api_endpoint_id FK
        bigint api_endpoint_key "generated: COALESCE(api_endpoint_id,0)"
        bigint total_requests
        bigint success_requests
        bigint client_error_requests
        bigint server_error_requests
        bigint rate_limited_requests
        int avg_latency_ms
        timestamp created_at
        timestamp updated_at
    }
```

**Catatan:**
- `api_usage_logs` adalah tabel besar; disarankan partition bulanan atau arsip berkala.
- Index: `(api_client_id, created_at)`, `(status_code, created_at)`, `(api_endpoint_id, created_at)`.
- `ip_address` disimpan sebagai `VARBINARY(16)` (IPv4/IPv6).
- Retensi 90 hari (P-12 APPROVED, 4 Des 2026); scheduler cleanup menyusul.
- `api_usage_daily` untuk dashboard agar tidak selalu agregasi tabel besar.
- **Unique constraint dengan `api_endpoint_id` NULL:** MySQL mengizinkan banyak NULL pada unique key, sehingga duplikat bisa terjadi. Solusi: tambahkan generated stored column `api_endpoint_key BIGINT UNSIGNED AS (COALESCE(api_endpoint_id, 0)) STORED` dan unique `(usage_date, api_client_id, api_endpoint_key)`.
- `api_usage_daily.api_client_id` NOT NULL; request tanpa client (unauthenticated) tidak diagregasi ke tabel ini. Jika diperlukan, gunakan client sistem terpisah (pending).

---

## 10. ERD — Audit & Security Events

```mermaid
erDiagram
    USERS ||--o{ AUDIT_LOGS : actor
    API_CLIENTS ||--o{ AUDIT_LOGS : actor_client
    API_CLIENTS ||--o{ SECURITY_EVENTS : source
    API_CLIENTS ||--o{ FAILED_AUTHENTICATIONS : attempts

    AUDIT_LOGS {
        bigint id PK
        char request_id
        varchar actor_type
        bigint actor_id
        bigint api_client_id FK
        varchar action
        varchar entity_type
        bigint entity_id
        json before_data
        json after_data
        varbinary ip_address
        varchar user_agent
        char hash_prev
        char hash_current
        timestamp created_at
    }

    SECURITY_EVENTS {
        bigint id PK
        char request_id
        varchar event_type
        enum severity
        bigint api_client_id FK
        bigint user_id FK
        varbinary ip_address
        json details
        timestamp created_at
    }

    FAILED_AUTHENTICATIONS {
        bigint id PK
        varchar identifier_hash
        bigint api_client_id FK
        varbinary ip_address
        varchar user_agent
        varchar reason
        timestamp created_at
    }
```

**Catatan:**
- `actor_type`: `user`, `api_client`, `system`.
- `before_data`/`after_data` wajib melalui redaksi; jangan menyimpan secret/token/password.
- `hash_current = SHA256(hash_prev + canonical_payload)` untuk tamper evidence.
- `severity`: `low`, `medium`, `high`, `critical`.
- `identifier_hash` = hash dari email/client id, bukan nilai mentah.

---

## 11. ERD — Webhooks

```mermaid
erDiagram
    API_CLIENTS ||--o{ WEBHOOK_ENDPOINTS : owns
    WEBHOOK_ENDPOINTS ||--o{ WEBHOOK_DELIVERIES : attempts

    WEBHOOK_ENDPOINTS {
        bigint id PK
        char public_id UK
        bigint api_client_id FK
        varchar url
        text secret_encrypted
        json events
        text description
        enum status
        timestamp created_at
        timestamp updated_at
    }

    WEBHOOK_DELIVERIES {
        bigint id PK
        bigint webhook_endpoint_id FK
        char event_id UK
        varchar event_type
        json payload
        enum status
        int attempts
        smallint response_code
        text response_body
        timestamp next_retry_at
        timestamp delivered_at
        timestamp created_at
    }
```

**Catatan:**
- URL wajib HTTPS; blok private IP, loopback, link-local, dan metadata endpoint.
- `secret_encrypted` digunakan untuk HMAC-SHA256 signature.
- `event_id` unik untuk deduplikasi.
- `status`: `pending`, `delivered`, `failed`, `retrying`.
- Retry exponential backoff; maksimal 5–8 percobaan.
- Retensi delivery 30 hari (TBD).

---

## 12. ERD — Idempotency

```mermaid
erDiagram
    API_CLIENTS ||--o{ IDEMPOTENCY_KEYS : sends

    IDEMPOTENCY_KEYS {
        bigint id PK
        bigint api_client_id FK
        varchar idempotency_key
        char request_hash
        smallint response_code
        longtext response_body
        timestamp locked_at
        timestamp expires_at
        timestamp created_at
    }
```

**Catatan:**
- Unique `(api_client_id, idempotency_key)`.
- `request_hash` mendeteksi payload berbeda dengan key yang sama → `409 Conflict`.
- TTL 24 jam; cleanup oleh scheduler.
- Response disimpan untuk replay yang konsisten.

---

## 13. Relasi Antar Domain (Ringkas)

| Dari | Ke | Relasi |
|---|---|---|
| `users` | `api_clients` | owner |
| `api_clients` | `api_client_credentials` | 1:N (maks. 2 aktif) |
| `api_clients` | `api_client_ips` | 1:N |
| `api_clients` | `api_client_scopes` | 1:N |
| `api_scopes` | `api_client_scopes` | 1:N |
| `api_clients` | `oauth_access_tokens` | 1:N |
| `api_clients` | `oauth_refresh_tokens` | 1:N |
| `api_clients` | `oauth_token_families` | 1:N |
| `oauth_token_families` | `oauth_refresh_tokens` | 1:N |
| `api_clients` | `oauth_authorization_codes` | 1:N |
| `api_clients` | `api_subscriptions` | 1:N |
| `api_plans` | `api_subscriptions` | 1:N |
| `api_clients` | `api_usage_logs` | 1:N |
| `api_endpoints` | `api_usage_logs` | 1:N |
| `api_clients` | `webhook_endpoints` | 1:N |
| `webhook_endpoints` | `webhook_deliveries` | 1:N |
| `api_clients` | `idempotency_keys` | 1:N |
| `users`/`api_clients` | `audit_logs` | actor |

---

## 14. Strategi Migration (Phase 2)

Urutan yang disarankan:
1. Users, roles, permissions.
2. API clients, credentials, IPs.
3. Scopes & client scopes.
4. OAuth token tables (`oauth_access_tokens`, `oauth_refresh_tokens`, `oauth_token_families`, `oauth_authorization_codes`, `oauth_signing_keys`) sesuai adapter League.
5. Products, endpoints, endpoint permissions (default deny).
6. Plans, subscriptions, quotas, rate limits.
7. Usage logs & daily aggregates.
8. Audit, security, failed auth, blocked IP, rotations, revocations.
9. Webhooks & deliveries.
10. Idempotency.
11. System settings, notifications, maintenance logs.

**Belum ada migration yang dibuat.** Semua migration memerlukan persetujuan Phase 2.

---

## 15. Yang Masih TBD

- Skema final adapter `league/oauth2-server` (nama kolom dapat disesuaikan saat Phase 2/3, tetapi tidak boleh kembali ke skema Passport). Passport **tidak dipakai** (P-21 APPROVED).
- Partitioning/arsip `api_usage_logs`.
- Scheduler cleanup retensi audit 90 hari (P-12 APPROVED).
- Kebijakan soft delete per tabel.
- Tabel business API (Employee Advance, Purchase Order Cancellation, workflow approval configurable) akan dirancang di Phase 2; P-19 sudah APPROVED. Jangan hardcode jumlah level/threshold/jabatan approver; nilai disimpan sebagai konfigurasi tenant.
- ~~Apakah `oauth_signing_keys` dipakai~~ — tabel metadata public key disertakan (APPROVED, 4 Des 2026); private key tetap di file terenkripsi.
- Penanganan usage request anonim (client sistem vs tidak diagregasi).
