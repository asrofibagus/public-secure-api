# SYSTEM ARCHITECTURE

**Project:** Public Secure API Platform  
**Domain:** `api.example.com` **— APPROVED (P-01)**  
**Phase:** 1 — System Design  
**Status:** Draft revisi — menunggu persetujuan Phase 2  
**Tanggal:** 2 Desember 2026

> **Catatan status:** Dokumen ini telah dikoreksi melalui review internal dan revisi desain. **PHP 8.5, Laravel 13, domain `api.example.com`, Cloudflare Origin CA, `league/oauth2-server`, penutupan MSSQL 1433, Cloudflare Pro + fitur edge, model satu subdomain + namespace route, business API configurable, dan retensi audit 90 hari sudah APPROVED.** Kapasitas, Redis, mTLS, rate limit, 2FA support, multi-client, backup, dan OIDC belum disetujui. Lihat `SYSTEM_ARCHITECTURE.md`. Model tiga subdomain (`api.`, `admin.`, `developer.`) tidak dipakai (P-13, 4 Des 2026).

---

## 1. Tujuan Dokumen

Dokumen ini menjelaskan arsitektur sistem Public Secure API Platform: komponen, tanggung jawab, alur request, batas modul, dan keputusan teknologi. Dokumen ini menjadi acuan untuk Phase 2 (Project Foundation) dan fase berikutnya.

---

## 2. Ruang Lingkup

Termasuk:
- Public API dan OAuth 2.0 Server.
- Admin Dashboard.
- Developer Portal.
- API client management.
- RBAC dan scope.
- Rate limit, quota, usage monitoring.
- Audit trail dan security event.
- Webhook dan idempotency.
- Integrasi Cloudflare, Nginx, PHP-FPM, MySQL. Redis **tidak** termasuk dependency tahap awal; Redis hanya opsi masa depan.

Tidak termasuk:
- Endpoint bisnis di luar scope spesifikasi kebutuhan bisnis (Employee Advance dan Purchase Order Cancellation); penambahan domain bisnis baru memerlukan persetujuan. Workflow approval mengikuti desain configurable P-19.
- Deployment produksi (Phase 8).
- Perubahan konfigurasi server (dilakukan di Phase 2 dengan persetujuan).

---

## 3. Keputusan Teknologi

| Komponen | Keputusan |
|---|---|
| Framework | **Laravel 13** — APPROVED (A-01) |
| Bahasa | **PHP 8.5 FPM** — APPROVED (A-02) |
| Database | MySQL 8 (`psapi`) — **disetujui** |
| Frontend | Laravel Blade + Tailwind CSS + Alpine.js |
| OAuth Server | `league/oauth2-server` (bukan Passport) — APPROVED P-21 |
| JWT | RS256 (`lcobucci/jwt`) |
| PSR-7 Bridge | `nyholm/psr7` (atau implementasi PSR-7 yang kompatibel) |
| Cache | **Database cache** untuk tahap awal — **disetujui**; Redis future option |
| Rate Limit | Database (counter/atomic) untuk tahap awal — rekomendasi R-14; Redis future option |
| Queue | **Database queue** untuk tahap awal — **disetujui**; Redis future option |
| Session | Database session |
| Web Server | Nginx |
| Edge Security | Cloudflare WAF, DDoS, TLS |
| API Docs | OpenAPI 3.x |
| Version Control | Git |
| Release | Manual release + symlink |
| OS | Ubuntu 24.04 LTS |

### Catatan Kompatibilitas

- `laravel/framework` 13.45.x mensyaratkan PHP `^8.3`; **PHP 8.5.12** memenuhi constraint versi. Namun kompatibilitas ekosistem package dan Composer 2.7.1 pada PHP 8.5 **belum diuji**. PHP 8.5 = APPROVED (A-02); verifikasi kompatibilitas tetap menjadi gate Phase 2/3.
- `league/oauth2-server` 9.x membutuhkan implementasi PSR-7. Library **sudah diputuskan** (P-21 APPROVED), tetapi kompatibilitas dengan Laravel 13/PHP 8.5 **belum diverifikasi**.
- `lcobucci/jwt` 5.x digunakan untuk signing/verifikasi RS256.
- Kompatibilitas runtime wajib diuji di Phase 2/3. Jangan mengklaim sudah teruji sebelum ada bukti.
- **Passport tidak dipakai** (P-21 APPROVED: `league/oauth2-server`).
- **Redis tidak dianggap tersedia.** Keputusan awal adalah database cache dan database queue. Redis hanya boleh ditambahkan setelah persetujuan kapasitas (P-05).

---

## 4. Prinsip Arsitektur

1. **Secure by Design** — keamanan menjadi bagian dari desain, bukan tambahan.
2. **Least Privilege** — user, client, dan service hanya mendapat akses minimum.
3. **Defense in Depth** — Cloudflare, Nginx, middleware, policy, database.
4. **Separation of Concerns** — API, admin, developer, OAuth dipisahkan.
5. **API Versioning** — prefix `/api/v1`.
6. **Centralized Authentication** — satu OAuth Server.
7. **Centralized Authorization** — RBAC + scope + policy.
8. **Comprehensive Audit Logging** — semua aktivitas penting dicatat.
9. **Fail Secure** — default deny.
10. **Backward Compatibility** — perubahan API mengikuti versi.

---

## 5. Arsitektur Tingkat Tinggi

```mermaid
flowchart TB
    subgraph EDGE["Edge / Cloudflare"]
        CF["DNS, WAF, DDoS, Bot Management, TLS"]
    end

    subgraph WEB["Web Layer - Nginx"]
        NG["TLS termination, routing, headers, body limit"]
    end

    subgraph APP["Laravel 13 Application - PHP 8.5 FPM"]
        OAUTH["OAuth 2.0 Server<br/>league/oauth2-server + JWT RS256"]
        GW["API Gateway Middleware<br/>auth, scope, rate limit, audit"]
        CLIENT["Client Management"]
        RBAC["RBAC + Scope Authorization"]
        USAGE["Usage, Quota, Rate Limit"]
        AUDIT["Audit & Security Events"]
        HOOK["Webhook Delivery"]
        ADMIN["Admin Dashboard - Blade"]
        DEV["Developer Portal - Blade"]
        DOCS["OpenAPI 3 Docs"]
    end

    subgraph DATA["Data Layer (tahap awal)"]
        DB[("MySQL 8<br/>psapi")]
        CACHE[("Database Cache")]
        QUEUE[("Database Queue")]
        FILES[("Local Storage")]
        REDIS["Redis<br/>FUTURE OPTION<br/>belum disetujui"]:::future
    end

    subgraph OPS["Operations"]
        SCHED["Laravel Scheduler"]
        WORKER["Queue Worker"]
        BACKUP["Backup & Restore"]
        MON["Monitoring & Logs"]
    end

    CF --> NG
    NG --> OAUTH
    NG --> GW
    NG --> ADMIN
    NG --> DEV
    GW --> RBAC
    RBAC --> DB
    OAUTH --> DB
    CLIENT --> DB
    USAGE --> CACHE
    USAGE --> DB
    AUDIT --> QUEUE
    QUEUE --> DB
    HOOK --> QUEUE
    ADMIN --> DB
    DEV --> DB
    DOCS --> FILES
    SCHED --> DB
    WORKER --> QUEUE
    BACKUP --> DB
    MON --> APP
    CACHE -.->|"opsional, perlu approval"| REDIS

    classDef future stroke-dasharray: 5 5,fill:#f5f5f5,color:#666;
```

---

## 6. Komponen dan Tanggung Jawab

| Komponen | Tanggung Jawab | Batasan |
|---|---|---|
| Cloudflare | DNS, WAF, DDoS, TLS, rate limit edge | Tidak menyimpan data bisnis |
| Nginx | TLS termination, routing, header, body limit | Tanpa logic bisnis |
| OAuth Server | Grant, token, revocation, JWKS | Hanya autentikasi |
| API Gateway Middleware | Validasi token, scope, client, IP, rate limit, request ID | Tidak mengakses data bisnis langsung |
| Client Management | Registrasi, approval, suspend, revoke, rotasi | Tidak menampilkan secret berulang |
| RBAC | Role/permission admin & developer | Tidak mencampur guard |
| Usage & Quota | Log request, agregasi, counter | Tidak menyimpan payload sensitif |
| Audit & Security | Audit trail, security event, failed auth | Append-only, redacted |
| Webhook | Delivery, signature, retry | SSRF protection |
| Admin Dashboard | Operasional platform | Guard `admin` |
| Developer Portal | Self-service developer | Guard `developer` |
| Documentation | OpenAPI, panduan OAuth | Read-only untuk developer |

---

## 7. Layout Domain dan Route

Model **satu subdomain + namespace route** (P-13 APPROVED, 4 Desember 2026); domain `api.example.com` (P-01 APPROVED):

```text
https://api.example.com/
├── admin/                              # Admin Dashboard — session + CSRF + 2FA
├── developer/                          # Developer Portal — session + CSRF + email verified
├── api/v1/                             # Public API — OAuth Bearer JWT, stateless
├── oauth/                              # OAuth 2.0 endpoints (client auth sesuai grant)
├── .well-known/jwks.json               # Public keys (publik, cache)
├── .well-known/openid-configuration    # TBD (hanya jika OIDC)
└── health                              # Health check internal
```

| Host | Path | Guard | Autentikasi | Akses |
|---|---|---|---|---|
| `api.example.com` | `/oauth/*` | Client/PKCE | OAuth grant | Publik via Cloudflare |
| `api.example.com` | `/api/v1/*` | `api` (stateless) | **OAuth Bearer JWT saja** | Client terautentikasi |
| `api.example.com` | `/.well-known/*` | Public | Tidak ada | Publik, cache di Cloudflare |
| `api.example.com` | `/admin/*` | `admin` session | Session + CSRF + 2FA + Cloudflare Access | Admin |
| `api.example.com` | `/developer/*` | `developer` session | Session + CSRF + email verified + Cloudflare Access | Developer |

**Aturan pemisahan:**

- `/api/v1/*` **tidak** memakai session dan **tidak** memakai CSRF; guard `api` stateless. Tidak ada route `/api/v1/admin/*` atau `/api/v1/developer/*`.
- `/admin/*` dan `/developer/*` adalah route web berbasis session, bukan API bearer; CSRF wajib pada semua state-changing request.
- `/oauth/token` tidak mewarisi middleware session/CSRF web; autentikasi client mengikuti grant.
- Cookie session admin dan developer memakai nama dan path berbeda pada host yang sama: `psapi_admin_session` (path `/admin`) dan `psapi_developer_session` (path `/developer`), dengan `HttpOnly`, `Secure`, dan `SameSite`.
- Cookie session tidak boleh dikirim ke `/api/v1/*` atau `/oauth/*`.
- Redirect login berbeda: `/admin/login` dan `/developer/login`.
- CORS hanya diaktifkan untuk endpoint yang membutuhkan; `/api/v1/*` memakai Bearer JWT sehingga tidak memakai credentialed CORS. Admin/developer same-origin.
- Rate limit dipisah per namespace dan per client/endpoint; `/oauth/token` dan login memiliki limit lebih ketat.
- Cloudflare Access diterapkan pada path `/admin/*` dan `/developer/*` (P-09 APPROVED).
- Trust boundary tidak lagi dibentuk oleh host terpisah; pemisahan ditegakkan oleh middleware, guard, route group, rate limit, authorization, dan audit log per namespace.

### 7.1 Batas Kepercayaan

| Batas | Dari | Ke | Kontrol |
|---|---|---|---|
| TB-1 | Internet | Cloudflare | WAF, DDoS, TLS |
| TB-2 | Cloudflare | Nginx origin | Full (Strict), firewall Cloudflare IP / mTLS |
| TB-3 | Nginx | PHP-FPM | Unix socket, permission |
| TB-4 | Aplikasi | MySQL | Localhost, user least privilege |
| TB-5 | Aplikasi | Webhook client | HTTPS, HMAC, SSRF protection |
| TB-6 | Admin | `api.example.com/admin/*` | Session + CSRF + 2FA + Cloudflare Access (path policy) |
| TB-7 | Developer | `api.example.com/developer/*` | Session + CSRF + email verified + Cloudflare Access (path policy) |
| TB-8 | API client | `api.example.com/api/v1/*` | Bearer JWT, tanpa session/CSRF |

---

## 8. Alur Request

### 8.1 Public API

```mermaid
sequenceDiagram
    participant C as Client
    participant CF as Cloudflare
    participant N as Nginx
    participant M as Gateway Middleware
    participant R as Resource
    participant D as MySQL

    C->>CF: HTTPS + Bearer JWT
    CF->>N: Forward (WAF lolos)
    N->>M: Request
    M->>M: Validasi JWT, scope, client, IP
    M->>M: Rate limit (database cache; Redis future)
    M->>R: Authorized request
    R->>D: Query
    D-->>R: Data
    R-->>C: Response + request_id
    M->>D: Usage log (async/sync)
```

### 8.2 Admin Dashboard

```mermaid
sequenceDiagram
    participant A as Admin
    participant CF as Cloudflare Access
    participant N as Nginx
    participant S as Admin Guard
    participant D as MySQL

    A->>CF: HTTPS
    CF->>CF: Access policy + 2FA
    CF->>N: Forward
    N->>S: Session + CSRF
    S->>D: Query admin
    D-->>A: Response
```

### 8.3 Developer Portal

```mermaid
sequenceDiagram
    participant D as Developer
    participant N as Nginx
    participant G as Developer Guard
    participant DB as MySQL

    D->>N: Login
    N->>G: Session + CSRF
    G->>DB: Verifikasi
    DB-->>D: Dashboard
```

---

## 9. Modul Aplikasi (Usulan Struktur)

```text
app/
├── Modules/
│   ├── Identity/
│   ├── OAuth/
│   ├── ApiGateway/
│   ├── ClientManagement/
│   ├── AccessControl/
│   ├── ApiCatalog/
│   ├── Usage/
│   ├── Audit/
│   ├── Security/
│   ├── Webhook/
│   ├── Admin/
│   └── Developer/
├── Http/
│   ├── Middleware/
│   └── Requests/
├── Policies/
├── Providers/
└── Support/
```

Setiap modul memiliki controller, request, service, repository (jika perlu), policy, dan test sendiri.

---

## 10. Batasan dan Asumsi

- **Redis belum tersedia dan tidak menjadi dependency tahap awal.** Cache dan queue memakai database. Redis hanya opsi masa depan (P-05).
- VPS tetap 2.2 GiB RAM; mitigasi kapasitas wajib, tetapi swap 4 GB / FPM 4 / queue 1 belum disetujui (P-06, P-07, P-08).
- MSSQL tetap berjalan. Port **1433 ditutup dari internet** (P-02 APPROVED, opsi A); MSSQL tetap diakses aplikasi lokal. Perubahan firewall di PHASE 2.
- Tiga aplikasi Laravel existing tetap berjalan; platform baru tidak boleh mengganggunya.
- TLS existing self-signed; akan diganti dengan **Cloudflare Origin CA** (P-10 APPROVED) sebelum produksi.
- Business API: domain Employee Advance dan Purchase Order Cancellation disetujui (spesifikasi kebutuhan bisnis) dengan multi-level approval dan workflow **configurable per tenant** (P-19 APPROVED); nilai level/threshold/approver diisi saat konfigurasi tenant.
- Detail provider email dan bucket backup masih TBD.
- Domain `api.example.com` sudah final (P-01 APPROVED); model routing **satu subdomain + namespace route** sudah ditetapkan (P-13 APPROVED).

---

## 11. Yang Masih TBD

- ~~Konfirmasi domain final~~ — `api.example.com` (P-01 APPROVED).
- ~~Model routing~~ — satu subdomain `api.example.com` + namespace route `/admin`, `/developer`, `/api/v1`, `/oauth` (P-13 APPROVED).
- Verifikasi kompatibilitas `league/oauth2-server`/Laravel 13/PHP 8.5. Runtime PHP 8.5, Laravel 13, dan library OAuth sudah APPROVED (A-01/A-02/P-21).
- Instalasi Redis dan waktu (P-05).
- Mitigasi kapasitas final: swap, limit worker, pemindahan OpenCode (P-06/P-07/P-08).
- ~~Paparan MSSQL~~ — ditutup dari internet (P-02 APPROVED); implementasi firewall di PHASE 2.
- ~~Retensi audit~~ — ditetapkan 90 hari (P-12 APPROVED, 4 Des 2026); scheduler cleanup menyusul.
- Provider email transaksional dan kredensial.
- Bucket/akun Cloudflare R2 (P-18).
- ~~Scope dan mekanisme business API~~ — scope spesifikasi kebutuhan bisnis + workflow configurable (P-19 APPROVED); nilai tenant diisi saat konfigurasi.
- mTLS origin (P-11). Cloudflare plan sudah ditetapkan Pro + fitur edge (P-09 APPROVED); origin certificate Cloudflare Origin CA (P-10 APPROVED).

---

## 12. Dokumen Terkait

- `DATABASE_ERD.md`
- `DATABASE_DICTIONARY.md`
- `OAUTH_JWT_DESIGN.md`
- `RBAC_SCOPE_MATRIX.md`
- `API_SPECIFICATION.md`
- `SECURITY_THREAT_MODEL.md`
- `INFRASTRUCTURE_DESIGN.md`
- `RESOURCE_ESTIMATION.md`
- `BACKUP_ROLLBACK_PLAN.md`
