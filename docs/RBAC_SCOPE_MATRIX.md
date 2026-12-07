# RBAC & SCOPE MATRIX

**Project:** Public Secure API Platform  
**Phase:** 1 — System Design  
**Status:** Draft revisi  
**Tanggal:** 2 Desember 2026

> **Catatan status:** Pemisahan route dan guard adalah rekomendasi R-08/R-09. Domain = **`api.example.com`** (P-01 APPROVED), OAuth library = **`league/oauth2-server`** (P-21 APPROVED), routing = **satu subdomain + namespace route `/admin`, `/developer`, `/api/v1`, `/oauth`** (P-13 APPROVED, 4 Des 2026), Cloudflare = **Pro + fitur edge** (P-09 APPROVED), business API = **configurable** (P-19 APPROVED). **PHP 8.5 dan Laravel 13 sudah APPROVED**.

---

## 1. Prinsip

1. **Default deny** — akses hanya diberikan jika eksplisit.
2. **Least privilege** — role minimum yang diperlukan.
3. **Separation of duties** — admin, security, support, developer dipisah.
4. **Scope subset** — client hanya boleh meminta scope yang di-grant.
5. **Ownership** — developer hanya melihat resource miliknya.
6. **Audit** — semua perubahan role/permission dicatat.

---

## 2. Guard dan Aktor

| Aktor | Guard | Autentikasi | Akses |
|---|---|---|---|
| Admin | `admin` | Session + CSRF + 2FA + Cloudflare Access | `api.example.com/admin/*` |
| Developer | `developer` | Session + CSRF + verifikasi email + Cloudflare Access | `api.example.com/developer/*` |
| API Client | `api` (stateless) | OAuth JWT Bearer saja | `api.example.com/api/v1/*` |
| System | internal | Service | Scheduler/queue |

Admin dan developer memakai tabel `users` yang sama, tetapi guard, role, cookie, dan route group terpisah pada host yang sama. `/api/v1/*` tidak memakai session dan tidak memakai CSRF. Cookie memakai nama dan path scope berbeda: `psapi_admin_session` (path `/admin`) dan `psapi_developer_session` (path `/developer`).

---

## 3. Role

| Role | Deskripsi |
|---|---|
| `super_admin` | Akses penuh, termasuk key rotation dan settings |
| `platform_admin` | Operasional client, plan, subscription, usage |
| `security_officer` | Security event, audit, block IP, revoke client |
| `support` | Read-only client/usage untuk bantuan |
| `developer` | Self-service client milik sendiri |

---

## 4. Permission Matrix

| Permission | super_admin | platform_admin | security_officer | support | developer |
|---|---:|---:|---:|---:|---:|
| `clients.view` | ✅ | ✅ | ✅ | ✅ | own |
| `clients.create` | ✅ | ✅ | — | — | own |
| `clients.update` | ✅ | ✅ | — | — | own |
| `clients.approve` | ✅ | ✅ | — | — | — |
| `clients.reject` | ✅ | ✅ | — | — | — |
| `clients.suspend` | ✅ | ✅ | ✅ | — | — |
| `clients.revoke` | ✅ | ✅ | ✅ | — | — |
| `credentials.rotate` | ✅ | ✅ | ✅ | — | own |
| `credentials.view_metadata` | ✅ | ✅ | ✅ | ✅ | own |
| `scopes.view` | ✅ | ✅ | ✅ | ✅ | ✅ |
| `scopes.manage` | ✅ | ✅ | — | — | — |
| `plans.view` | ✅ | ✅ | ✅ | ✅ | ✅ |
| `plans.manage` | ✅ | ✅ | — | — | — |
| `subscriptions.view` | ✅ | ✅ | ✅ | ✅ | own |
| `subscriptions.manage` | ✅ | ✅ | — | — | — |
| `usage.view` | ✅ | ✅ | ✅ | ✅ | own |
| `usage.export` | ✅ | ✅ | ✅ | — | own |
| `audit.view` | ✅ | ✅ | ✅ | — | own |
| `audit.export` | ✅ | ✅ | ✅ | — | — |
| `security.view` | ✅ | ✅ | ✅ | — | — |
| `security.manage` | ✅ | — | ✅ | — | — |
| `blocked_ips.manage` | ✅ | — | ✅ | — | — |
| `users.view` | ✅ | ✅ | ✅ | — | — |
| `users.manage` | ✅ | ✅ | — | — | — |
| `roles.manage` | ✅ | — | — | — | — |
| `settings.view` | ✅ | ✅ | ✅ | — | — |
| `settings.manage` | ✅ | — | — | — | — |
| `keys.view` | ✅ | — | ✅ | — | — |
| `keys.rotate` | ✅ | — | — | — | — |
| `webhooks.manage` | ✅ | ✅ | — | — | own |
| `maintenance.view` | ✅ | ✅ | ✅ | — | — |

**Catatan:** `own` berarti hanya resource milik developer yang login. Policy tetap memeriksa `owner_user_id`.

---

## 5. Scope Public API

| Scope | Deskripsi | Default | Risiko |
|---|---|---|---|
| `profile:read` | Baca profil client | ✅ | Rendah |
| `usage:read` | Baca statistik usage sendiri | ✅ | Rendah |
| `webhooks:read` | Lihat endpoint webhook | — | Rendah |
| `webhooks:write` | Kelola endpoint webhook | — | Sedang |
| `employee_advance.read` | Baca employee advance | — | Sedang |
| `employee_advance.create` | Buat employee advance | — | Sedang |
| `employee_advance.verify` | Verifikasi employee advance | — | Tinggi |
| `employee_advance.approve` | Approve employee advance | — | Tinggi |
| `employee_advance.reject` | Reject employee advance | — | Tinggi |
| `employee_advance.settle` | Settle employee advance | — | Tinggi |
| `purchase_order.read` | Baca purchase order | — | Sedang |
| `purchase_order.cancel.request` | Request pembatalan PO | — | Tinggi |
| `purchase_order.cancel.verify` | Verifikasi pembatalan PO | — | Tinggi |
| `purchase_order.cancel.approve` | Approve pembatalan PO | — | Tinggi |
| `purchase_order.cancel.reject` | Reject pembatalan PO | — | Tinggi |

**Larangan:**
- Scope `admin:*` tidak pernah diterbitkan ke client publik.
- Scope harus format `resource:action`.
- Scope yang tidak dikenal ditolak.

---

## 6. Matriks Endpoint → Scope

| Endpoint | Method | Scope | Role/Guard |
|---|---|---|---|
| `/oauth/token` | POST | — | Client/PKCE |
| `/.well-known/jwks.json` | GET | — | Public |
| `/api/v1/auth/me` | GET | `profile:read` | API client |
| `/api/v1/auth/revoke` | POST | — | API client |
| `/api/v1/usage` | GET | `usage:read` | API client |
| `/api/v1/webhooks` | GET | `webhooks:read` | API client |
| `/api/v1/webhooks` | POST | `webhooks:write` | API client |
| `/api/v1/webhooks/{id}` | DELETE | `webhooks:write` | API client |
| `/developer/clients` | GET/POST | — | Developer session |
| `/developer/clients/{id}` | GET | — | Developer session |
| `/developer/clients/{id}/rotate-secret` | POST | — | Developer session |
| `/developer/usage` | GET | — | Developer session |
| `/developer/webhooks` | GET/POST | — | Developer session |
| `/admin/clients` | GET/POST | — | Admin permission |
| `/admin/clients/{id}/approve` | POST | — | `clients.approve` |
| `/admin/clients/{id}/revoke` | POST | — | `clients.revoke` |
| `/admin/scopes` | * | — | `scopes.manage` |
| `/admin/plans` | * | — | `plans.manage` |
| `/admin/subscriptions` | * | — | `subscriptions.manage` |
| `/admin/usage` | GET | — | `usage.view` |
| `/admin/audit-logs` | GET | — | `audit.view` |
| `/admin/security-events` | GET | — | `security.view` |
| `/admin/blocked-ips` | * | — | `blocked_ips.manage` |
| `/admin/users` | * | — | `users.manage` |
| `/admin/settings` | GET/PUT | — | `settings.view/manage` |
| `/admin/keys/rotate` | POST | — | `keys.rotate` |

**Aturan:** endpoint admin/developer adalah route web session + CSRF, bukan API bearer. Tidak ada `/api/v1/admin/*` atau `/api/v1/developer/*`.

**Host mapping (P-13 APPROVED, 4 Des 2026):** seluruh namespace berada pada satu host `api.example.com` — `/oauth/*`, `/.well-known/*`, dan `/api/v1/*` untuk API/OAuth; `/admin/*` untuk admin; `/developer/*` untuk developer. Tidak ada host `api.`, `admin.`, atau `developer.`.

---

## 7. Plan → Scope

| Plan | Scope Default | Catatan |
|---|---|---|
| Free | `profile:read`, `usage:read` | Rate limit rendah |
| Basic | + `webhooks:read` | |
| Pro | + `webhooks:write` | |
| Enterprise | Custom | Per kontrak |

---

## 8. Aturan Otorisasi

### 8.1 API Client

1. Token valid (signature, iss, aud, exp, nbf, jti).
2. Client status `approved`.
3. Subscription aktif.
4. Scope endpoint ada di token dan grant client.
5. IP allowlist cocok (jika aktif).
6. Resource ownership (jika endpoint mengakses resource client).

### 8.2 Developer

1. Session valid.
2. Email terverifikasi.
3. Resource `owner_user_id` = user login.
4. Aksi rotasi/revoke hanya untuk client sendiri.
5. Tidak dapat melihat secret lama.

### 8.3 Admin

1. Session valid + 2FA.
2. Cloudflare Access lolos.
3. Permission sesuai aksi.
4. Aksi destruktif butuh konfirmasi.
5. Semua aksi masuk audit log.

---

## 9. Policy yang Wajib Dibuat

| Policy | Aturan |
|---|---|
| `ApiClientPolicy` | view/update/rotate/revoke berdasarkan owner/role |
| `ScopePolicy` | hanya admin dengan `scopes.manage` |
| `PlanPolicy` | hanya admin dengan `plans.manage` |
| `SubscriptionPolicy` | admin/manage, developer own read |
| `UsagePolicy` | admin view, developer own |
| `AuditLogPolicy` | admin/security, developer own |
| `SecurityEventPolicy` | security/admin only |
| `WebhookPolicy` | owner + scope |
| `UserPolicy` | `users.manage` |
| `SettingPolicy` | `settings.manage` |

---

## 10. Pemisahan Guard

```php
// routes/admin.php — session admin
Route::middleware(['web:admin', 'auth:admin', '2fa', 'can:access-admin'])
    ->prefix('admin')
    ->group(...);

// routes/developer.php — session developer
Route::middleware(['web:developer', 'auth:developer', 'verified'])
    ->prefix('developer')
    ->group(...);

// routes/api.php — stateless bearer, tanpa session/CSRF
Route::middleware(['api', 'auth:api', 'oauth.token', 'throttle:api'])
    ->prefix('api/v1')
    ->group(...);
```

- `/api/v1/*` memakai guard `api` yang **stateless**: tidak ada session, tidak ada CSRF, tidak ada redirect ke login web.
- Admin dan developer memakai guard session masing-masing pada host yang sama dengan route group `/admin` dan `/developer`.
- Cookie session berbeda dan path-scoped: `psapi_admin_session` (path `/admin`) vs `psapi_developer_session` (path `/developer`) via `config/session.php` atau middleware; `HttpOnly`, `Secure`, `SameSite`.
- Cookie session tidak boleh dikirim ke `/api/v1/*` atau `/oauth/*`.
- Redirect login berbeda: `/admin/login` dan `/developer/login`.
- Rate limit login berbeda dan dipisah per namespace.
- Jangan mendaftarkan route admin/developer di route group `/api/v1/*` atau `/oauth/*`.
- Default deny: route tanpa middleware izin eksplisit harus ditolak.
- CSRF wajib untuk semua state-changing request admin/developer; token bearer tidak memakai CSRF.
- `/oauth/token` tidak mewarisi middleware session/CSRF web; autentikasi client mengikuti grant.
- Cloudflare Access diterapkan pada path `/admin/*` dan `/developer/*` (P-09 APPROVED).
- Path `/admin/*` dan `/developer/*` dipertahankan sebagai namespace route pada host tunggal (P-13 APPROVED).
- CORS hanya untuk endpoint yang membutuhkan; `/api/v1/*` tidak memakai credentialed CORS.

---

## 11. Audit Role/Permission

Dicatat di `audit_logs`:
- Role dibuat/diubah/dihapus.
- Permission diberikan/dicabut.
- User diberi/dicabut role.
- Perubahan scope client.
- Perubahan plan/subscription.

---

## 12. Yang Masih TBD

- Apakah `security_officer` boleh revoke client tanpa approval.
- Kebijakan 2FA untuk `support` (P-15).
- Detail permission UI.
- Scope business API mengikuti spesifikasi kebutuhan bisnis dan workflow configurable (P-19 APPROVED); nilai level/threshold/approver diisi saat konfigurasi tenant.
- Apakah developer dapat membuat lebih dari satu client (P-16).
- ~~OAuth library final~~ — `league/oauth2-server` (P-21 APPROVED); detail adapter masih TBD.
- ~~Model routing~~ — satu subdomain `api.example.com` + namespace route `/admin`, `/developer`, `/api/v1`, `/oauth` (P-13 APPROVED).
- Nama cookie session final dan konfigurasi `web:admin`/`web:developer`.
