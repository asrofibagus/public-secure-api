# API SPECIFICATION

**Project:** Public Secure API Platform  
**Base URL:** `https://api.example.com` — domain APPROVED (P-01), model satu subdomain + namespace route APPROVED (P-13, 4 Des 2026)  
**API Prefix:** `/api/v1`  
**Admin Prefix:** `/admin`  
**Developer Prefix:** `/developer`  
**OAuth Prefix:** `/oauth`  
**Phase:** 1 — System Design  
**Status:** Draft revisi — belum ada implementasi  
**Tanggal:** 2 Desember 2026

> **Catatan status:** `/api/v1/*` hanya untuk OAuth Bearer JWT, stateless, tanpa session/CSRF, pada host `api.example.com`. Admin dan developer memakai route web session + CSRF di namespace `/admin/*` dan `/developer/*` pada host yang sama (bukan `/api/v1/*`). OAuth berada di `/oauth/*`; JWKS di `/.well-known/jwks.json`. Model satu subdomain + namespace route = P-13 APPROVED (4 Des 2026).

---

## 1. Konvensi

| Item | Aturan |
|---|---|
| Host | `api.example.com` untuk semua namespace: `/api/v1/*`, `/admin/*`, `/developer/*`, `/oauth/*`, `/.well-known/*` (P-13) |
| Format | JSON (`application/json`) |
| Error | RFC 7807 (`application/problem+json`) |
| Auth | `Authorization: Bearer <jwt>` (hanya `/api/v1/*`) |
| Request ID | `X-Request-ID` (server membuat jika tidak ada) |
| Idempotency | `Idempotency-Key` untuk POST/PUT/PATCH transaksional |
| Versioning | Path `/api/v1` |
| Time | ISO 8601 UTC |
| ID eksternal | ULID |
| Pagination | Cursor/limit (default 20, max 100) |
| Rate limit | Header `X-RateLimit-*` |

---

## 2. Header Standar

### Request

| Header | Wajib | Keterangan |
|---|---|---|
| `Authorization` | Ya (API) | `Bearer <jwt>` |
| `Content-Type` | Ya (body) | `application/json` |
| `Accept` | Disarankan | `application/json` |
| `X-Request-ID` | Tidak | Korelasi |
| `Idempotency-Key` | Kondisional | Operasi transaksional |
| `User-Agent` | Tidak | Audit |

### Response

| Header | Keterangan |
|---|---|
| `X-Request-ID` | ID request |
| `X-RateLimit-Limit` | Batas window |
| `X-RateLimit-Remaining` | Sisa |
| `X-RateLimit-Reset` | Unix reset |
| `Retry-After` | Saat 429 |
| `Cache-Control` | `no-store` untuk token |

---

## 3. Error Format

```json
{
  "type": "https://api.example.com/problems/validation-error",
  "title": "Validation Error",
  "status": 422,
  "detail": "The given data was invalid.",
  "instance": "/api/v1/example",
  "request_id": "01J...",
  "errors": {
    "name": ["The name field is required."]
  }
}
```

| Status | Arti |
|---|---|
| 400 | Bad request / invalid grant |
| 401 | Unauthenticated / invalid token |
| 403 | Forbidden / scope kurang |
| 404 | Tidak ditemukan |
| 409 | Konflik idempotency |
| 422 | Validasi gagal |
| 429 | Rate limit |
| 500 | Internal error (tanpa detail sensitif) |

---

## 4. OAuth Endpoints

### 4.1 `POST /oauth/token`

**Client Credentials:**
```http
POST /oauth/token
Authorization: Basic base64(client_id:secret)
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials&scope=profile%3Aread%20usage%3Aread
```

**Authorization Code:**
```http
POST /oauth/token
Content-Type: application/x-www-form-urlencoded

grant_type=authorization_code&code=...&redirect_uri=...&client_id=...&code_verifier=...
```

**Refresh:**
```http
POST /oauth/token
Content-Type: application/x-www-form-urlencoded

grant_type=refresh_token&refresh_token=...&client_id=...
```

**Response 200:**
```json
{
  "access_token": "eyJhbGciOiJSUzI1NiIs...",
  "token_type": "Bearer",
  "expires_in": 900,
  "scope": "profile:read usage:read",
  "refresh_token": "..." 
}
```

> `refresh_token` hanya untuk authorization code flow.

### 4.2 `GET /.well-known/jwks.json`

```json
{
  "keys": [
    {
      "kty": "RSA",
      "use": "sig",
      "alg": "RS256",
      "kid": "psapi-2026-12",
      "n": "...",
      "e": "AQAB"
    }
  ]
}
```

### 4.3 `GET /.well-known/openid-configuration`

TBD — hanya jika OpenID Connect diaktifkan.

---

## 5. Auth Endpoints

### 5.1 `GET /api/v1/auth/me`

**Auth:** Bearer, scope `profile:read`

```json
{
  "client": {
    "public_id": "01J...",
    "name": "Example Client",
    "status": "approved",
    "scopes": ["profile:read", "usage:read"]
  },
  "token": {
    "jti": "01J...",
    "expires_at": "2026-12-02T04:00:00Z"
  }
}
```

### 5.2 `POST /api/v1/auth/revoke`

**Auth:** Bearer

```http
POST /api/v1/auth/revoke
Authorization: Bearer eyJ...
```

- Token diambil dari header, bukan body.
- Token mentah tidak dicatat di log.
- Bila token berasal dari authorization code flow, refresh token family terkait dicabut.

**Response:** `204 No Content`

---

## 6. Developer Endpoints (Web Session)

> **Bukan `/api/v1`.** Host: `api.example.com`, namespace `/developer/*`. Guard: `developer` session + CSRF + Cloudflare Access (path policy). Hanya resource milik sendiri. Tidak memakai Bearer JWT.

| Method | Path | Deskripsi |
|---|---|---|
| GET | `/developer/clients` | List client |
| POST | `/developer/clients` | Ajukan client |
| GET | `/developer/clients/{public_id}` | Detail |
| POST | `/developer/clients/{public_id}/rotate-secret` | Rotasi secret |
| GET | `/developer/usage` | Usage sendiri |
| GET | `/developer/webhooks` | List webhook |
| POST | `/developer/webhooks` | Buat webhook |
| DELETE | `/developer/webhooks/{public_id}` | Hapus webhook |
| GET | `/developer/webhooks/{public_id}/deliveries` | Riwayat delivery |

### 6.1 `POST /developer/clients`

```json
{
  "name": "My Integration",
  "description": "Server-to-server integration",
  "client_type": "confidential",
  "grant_types": ["client_credentials"],
  "scopes": ["profile:read", "usage:read"],
  "contact_email": "dev@example.com"
}
```

**Response 201:**
```json
{
  "public_id": "01J...",
  "status": "pending",
  "message": "Client submitted for approval."
}
```

### 6.2 `POST /developer/clients/{public_id}/rotate-secret`

```json
{
  "reason": "Scheduled rotation"
}
```

**Response 200:** secret baru ditampilkan **sekali**.

---

## 7. Admin Endpoints (Web Session)

> **Bukan `/api/v1`.** Host: `api.example.com`, namespace `/admin/*`. Guard: `admin` session + CSRF + permission. Cloudflare Access (path policy) + 2FA.

| Method | Path | Permission |
|---|---|---|
| GET | `/admin/clients` | `clients.view` |
| POST | `/admin/clients` | `clients.create` |
| GET | `/admin/clients/{public_id}` | `clients.view` |
| PUT | `/admin/clients/{public_id}` | `clients.update` |
| POST | `/admin/clients/{public_id}/approve` | `clients.approve` |
| POST | `/admin/clients/{public_id}/suspend` | `clients.suspend` |
| POST | `/admin/clients/{public_id}/revoke` | `clients.revoke` |
| POST | `/admin/clients/{public_id}/rotate-credentials` | `credentials.rotate` |
| GET/POST/PUT/DELETE | `/admin/scopes` | `scopes.manage` |
| GET/POST/PUT | `/admin/plans` | `plans.manage` |
| GET/POST/PUT | `/admin/subscriptions` | `subscriptions.manage` |
| GET | `/admin/usage` | `usage.view` |
| GET | `/admin/audit-logs` | `audit.view` |
| GET | `/admin/security-events` | `security.view` |
| GET/POST/DELETE | `/admin/blocked-ips` | `blocked_ips.manage` |
| GET/POST/PUT | `/admin/users` | `users.manage` |
| GET/PUT | `/admin/settings` | `settings.view/manage` |
| POST | `/admin/keys/rotate` | `keys.rotate` |

### 7.1 `POST /admin/clients/{public_id}/approve`

```json
{
  "plan_id": 2,
  "scopes": ["profile:read", "usage:read"],
  "ip_allowlist": ["203.0.113.0/24"]
}
```

**Response 200:**
```json
{
  "public_id": "01J...",
  "status": "approved",
  "client_id": "01J...",
  "client_secret": "ditampilkan-sekali"
}
```

> Secret hanya dikembalikan sekali; tidak disimpan plaintext.

### 7.2 `GET /admin/usage`

Query: `?from=2026-12-01&to=2026-12-31&client_id=...&endpoint=...&status=...&page=1&limit=50`

```json
{
  "data": [
    {
      "date": "2026-12-02",
      "client": "Example Client",
      "total": 1200,
      "success": 1180,
      "rate_limited": 20,
      "avg_latency_ms": 85
    }
  ],
  "meta": {
    "page": 1,
    "limit": 50,
    "total": 1
  }
}
```

### 7.3 `GET /admin/audit-logs`

Query: `?actor=...&action=...&from=...&to=...`

```json
{
  "data": [
    {
      "id": "01J...",
      "action": "client.approved",
      "actor": "admin@example.com",
      "entity": "api_client:01J...",
      "ip": "203.0.113.10",
      "created_at": "2026-12-02T03:00:00Z"
    }
  ]
}
```

---

## 8. Public API Endpoints

| Method | Path | Auth | Scope |
|---|---|---|---|
| GET | `/api/v1/ping` | Public | — |
| GET | `/api/v1/health` | Internal | — |
| GET | `/api/v1/usage` | Bearer | `usage:read` |
| GET | `/api/v1/webhooks` | Bearer | `webhooks:read` |
| POST | `/api/v1/webhooks` | Bearer | `webhooks:write` |
| DELETE | `/api/v1/webhooks/{public_id}` | Bearer | `webhooks:write` |
| GET | `/api/v1/openapi.json` | Public | — |

### 8.1 `GET /api/v1/ping`

```json
{
  "status": "ok",
  "time": "2026-12-02T03:00:00Z",
  "request_id": "01J..."
}
```

### 8.2 `POST /api/v1/webhooks`

```json
{
  "url": "https://example.com/webhooks/psapi",
  "events": ["client.approved", "usage.quota_reached"],
  "description": "Production webhook"
}
```

**Response 201:** secret webhook ditampilkan sekali.

### 8.3 Business API — Employee Advance

**Auth:** Bearer JWT + scope. Client harus `approved` dan subscription aktif. Scope mengikuti spesifikasi kebutuhan bisnis; workflow approval **configurable per tenant** (P-19 APPROVED). Jumlah level, threshold, jabatan approver, dan matriks kewenangan diisi saat konfigurasi tenant; jangan mengarang nilai di dokumen.

**Alur:** `Draft → Submitted → Verification → Approval Level 1..N → Approved`. Alternatif akhir: `Rejected`; `Cancelled` hanya jika kebijakan pembatalan pengajuan diizinkan.

| Method | Path | Scope |
|---|---|---|
| POST | `/api/v1/employee-advances` | `employee_advance.create` |
| GET | `/api/v1/employee-advances` | `employee_advance.read` |
| GET | `/api/v1/employee-advances/{id}` | `employee_advance.read` |
| POST | `/api/v1/employee-advances/{id}/verify` | `employee_advance.verify` |
| POST | `/api/v1/employee-advances/{id}/approve` | `employee_advance.approve` |
| POST | `/api/v1/employee-advances/{id}/reject` | `employee_advance.reject` |
| POST | `/api/v1/employee-advances/{id}/settle` | `employee_advance.settle` |

**Aturan:**
- Setiap level approval mencatat status, approver, timestamp, komentar, dan urutan proses.
- Approval memeriksa approver assignment, approval level aktif, tenant/company, status transaksi, dan segregation of duties.
- Settlement adalah proses terpisah dari approval dan pencairan.
- `POST` transaksional wajib memakai `Idempotency-Key`.
- Transaksi harus dikunci/dilindungi dari concurrency saat approval dan settlement.

### 8.4 Business API — Purchase Order Cancellation

**Alur:** `Cancellation Requested → Verification → Approval Level 1..N → Approved → Cancellation Executed`. Jika ditolak, PO tidak boleh berubah menjadi `cancelled`.

| Method | Path | Scope |
|---|---|---|
| POST | `/api/v1/purchase-orders/{id}/cancellation-requests` | `purchase_order.cancel.request` |
| GET | `/api/v1/purchase-orders/{id}/cancellation-requests` | `purchase_order.read` |
| GET | `/api/v1/purchase-orders/{id}/cancellation-requests/{requestId}` | `purchase_order.read` |
| POST | `/api/v1/purchase-orders/{id}/cancellation-requests/{requestId}/verify` | `purchase_order.cancel.verify` |
| POST | `/api/v1/purchase-orders/{id}/cancellation-requests/{requestId}/approve` | `purchase_order.cancel.approve` |
| POST | `/api/v1/purchase-orders/{id}/cancellation-requests/{requestId}/reject` | `purchase_order.cancel.reject` |

**Aturan:**
- Validasi status PO dan transaksi terkait dilakukan kembali sebelum eksekusi pembatalan.
- Tidak semua PO dapat dibatalkan; PO yang sudah menerima barang, memiliki invoice, pembayaran, atau transaksi lanjutan mengikuti business rules yang terdokumentasi.
- Approval memeriksa approver assignment, level aktif, tenant/company, status transaksi, dan segregation of duties.
- `POST` transaksional wajib memakai `Idempotency-Key`.

> Endpoint di §8.3–§8.4 berasal dari spesifikasi kebutuhan bisnis. Scope disetujui; jumlah level, nominal threshold, jabatan approver, matriks kewenangan, delegation, resubmission, kondisi PO, settlement, dan tenant/company disetujui sebagai **konfigurasi runtime per tenant** (P-19 APPROVED). Nilai bisnis aktual tidak dikarang di dokumen.

---

## 9. Rate Limit & Quota

### 9.1 Header

```http
X-RateLimit-Limit: 60
X-RateLimit-Remaining: 42
X-RateLimit-Reset: 1790000060
```

### 9.2 429 Response

```json
{
  "type": "https://api.example.com/problems/rate-limited",
  "title": "Too Many Requests",
  "status": 429,
  "detail": "Rate limit exceeded for this client.",
  "request_id": "01J...",
  "retry_after": 30
}
```

### 9.3 Quota

- Kuota bulanan dihitung dari `api_quotas`.
- Jika habis → `429` atau `403 quota_exceeded`.
- Header `X-Quota-Limit`, `X-Quota-Remaining`, `X-Quota-Reset` (usulan).

---

## 10. Idempotency

Untuk `POST/PUT/PATCH` transaksional:

```http
Idempotency-Key: 6f1c2b7e-...
```

Aturan:
- Key unik per client.
- Payload sama + key sama → response sama.
- Payload beda + key sama → `409 Conflict`.
- TTL 24 jam.
- Response disimpan.

---

## 11. Pagination

```json
{
  "data": [],
  "meta": {
    "page": 1,
    "limit": 20,
    "total": 100,
    "next_cursor": "01J..."
  }
}
```

- Default 20, max 100.
- Filter dan sort divalidasi allowlist.

---

## 12. Webhook Payload

Header:
```http
X-PSAPI-Event: client.approved
X-PSAPI-Delivery: 01J...
X-PSAPI-Timestamp: 1790000000
X-PSAPI-Signature: sha256=...
```

Signature:
```text
HMAC-SHA256(secret, timestamp + "." + raw_body)
```

Aturan:
- Tolak timestamp > 5 menit.
- Deduplikasi `X-PSAPI-Delivery`.
- Retry exponential backoff.
- HTTPS wajib.
- Blok private IP, loopback, link-local, unique-local, dan metadata endpoint (`169.254.169.254`).
- **DNS rebinding:** resolve hostname sebelum request, validasi **semua** IP hasil resolve, lalu koneksikan ke IP yang tervalidasi (pin IP). Jangan resolve ulang di layer koneksi tanpa validasi.
- **Redirect SSRF:** nonaktifkan redirect (`CURLOPT_FOLLOWLOCATION=false`). Jika redirect diperlukan, validasi ulang setiap target dan batasi maksimal 1 redirect.
- Tolak skema selain `https`.
- Tolak port non-standar kecuali diizinkan eksplisit.
- Egress firewall membatasi tujuan webhook keluar (jika memungkinkan).
- Timeout koneksi/response pendek; batasi ukuran response.
- Secret webhook disimpan terenkripsi; signature memakai HMAC-SHA256.

---

## 13. Versioning

- Versi di path: `/api/v1`.
- Perubahan breaking → `/api/v2`.
- Perubahan non-breaking → dokumentasi + deprecation.
- Endpoint deprecated mengembalikan header `Deprecation` dan `Sunset`.
- Client diberi notifikasi minimal 90 hari sebelum sunset.

---

## 14. OpenAPI

- Spesifikasi di `docs/openapi.yaml` (dibuat Phase 2/3).
- UI dokumentasi di `/developer/docs`.
- Contoh request/response.
- Security scheme: `bearerAuth` + `oauth2`.

---

## 15. Yang Masih TBD

- ~~Domain final~~ — sudah ditetapkan: `api.example.com` (P-01 APPROVED); satu subdomain + namespace route `/admin`, `/developer`, `/api/v1`, `/oauth` (P-13 APPROVED, 4 Des 2026).
- ~~Scope dan mekanisme business API~~ — scope spesifikasi kebutuhan bisnis + workflow configurable (P-19 APPROVED); nilai tenant diisi saat konfigurasi.
- Format quota header final.
- Apakah cursor pagination atau page-based.
- OpenID Connect (P-20).
- Webhook event catalog final.
- Batas ukuran payload/upload.
- Kebijakan API deprecation.
- Kebijakan rate limit berbasis database (P-14).
