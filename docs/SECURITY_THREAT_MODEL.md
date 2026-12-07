# SECURITY THREAT MODEL

**Project:** Public Secure API Platform  
**Phase:** 1 — System Design  
**Metode:** STRIDE + analisis kontrol  
**Status:** Draft revisi  
**Tanggal:** 2 Desember 2026

> **Catatan status:** PHP 8.5, Laravel 13, domain `api.example.com`, Cloudflare Origin CA, `league/oauth2-server`, penutupan MSSQL 1433, Cloudflare Pro + fitur edge, model satu subdomain + namespace route, business API configurable, dan retensi audit 90 hari **sudah APPROVED**. Redis, kapasitas, mTLS, rate limit, 2FA support, multi-client, backup, dan OIDC **belum disetujui**. Lihat `SYSTEM_ARCHITECTURE.md`. Model tiga subdomain (`api.`, `admin.`, `developer.`) tidak dipakai (P-13, 4 Des 2026).

---

## 1. Ruang Lingkup

Aset yang dilindungi:
- Client secret dan credential.
- Access/refresh token.
- Private signing key.
- Data client dan developer.
- Audit log dan security event.
- Konfigurasi server dan database.
- Ketersediaan layanan API.

Trust boundary:
1. Internet → Cloudflare.
2. Cloudflare → Nginx origin.
3. Nginx → PHP-FPM.
4. Aplikasi → MySQL / database cache.
5. Aplikasi → webhook client.
6. Admin → dashboard.
7. Developer → portal.

---

## 2. Aset dan Klasifikasi

| Aset | Klasifikasi | Dampak jika bocor |
|---|---|---|
| Client secret | Rahasia | Akses tidak sah |
| Private key JWT | Kritis | Forge token |
| Access/refresh token | Rahasia | Session hijack |
| Password hash | Sensitif | Credential attack |
| Data client | Internal | Kebocoran bisnis |
| Audit log | Sensitif | Hilang bukti |
| Konfigurasi server | Sensitif | Kompromi |
| Kredensial DB | Kritis | Kompromi data |

---

## 3. STRIDE Summary

| STRIDE | Ancaman utama | Kontrol |
|---|---|---|
| Spoofing | Secret/token dicuri, brute force | Rotasi, hash, 2FA, rate limit, TLS |
| Tampering | JWT diubah, webhook dipalsukan | RS256, HMAC, validasi |
| Repudiation | Admin menyangkal aksi | Audit log + hash chain |
| Information Disclosure | Secret di log, error verbose | Redaksi, error generik |
| Denial of Service | Flood, payload besar | Cloudflare, rate limit, body limit |
| Elevation of Privilege | Scope escalation, IDOR, XSS | Default deny, policy, escaping |

---

## 4. Threat Register

| # | STRIDE | Ancaman | Vektor | Dampak | Mitigasi | Residual |
|---|---|---|---|---|---|---|
| 1 | Spoofing | Client secret dicuri | Repo, log, malware | Akses tidak sah | Hash, rotasi, IP allowlist, mTLS opsional | Sedang |
| 2 | Spoofing | Token replay | Intersepsi | Akses tidak sah | TLS, TTL 15m, jti denylist | Rendah |
| 3 | Spoofing | Brute force admin | Login publik | Ambil alih | 2FA, lockout, Cloudflare Access | Rendah |
| 4 | Spoofing | Credential stuffing | Password lemah | Ambil alih | Password policy, 2FA, rate limit | Rendah |
| 5 | Tampering | JWT diubah | Client | Eskalasi | RS256, signature, claim validation | Rendah |
| 6 | Tampering | Webhook dipalsukan | Endpoint publik | Aksi tidak sah | HMAC + timestamp + event id | Rendah |
| 7 | Tampering | SQL injection | Input | Kompromi DB | Eloquent, binding, validasi | Rendah |
| 8 | Repudiation | Admin menyangkal aksi | — | Sulit audit | Audit log, hash chain, request id | Rendah |
| 9 | Info Disclosure | Secret di log | Logging buruk | Kebocoran | Redaksi, larangan log header | Rendah |
| 10 | Info Disclosure | Error verbose | Exception | Bocor struktur | Problem+json generik | Rendah |
| 11 | Info Disclosure | Directory listing | Nginx | Bocor file | `autoindex off` | Rendah |
| 12 | DoS | Flood request | Botnet | Down | Cloudflare, rate limit | Sedang |
| 13 | DoS | Payload besar | Upload | Memory habis | Body limit, validasi | Sedang |
| 14 | DoS | ReDoS | Regex | CPU tinggi | Regex aman, timeout | Rendah |
| 15 | Elevation | Scope escalation | Token request | Akses data | Subset check, default deny | Rendah |
| 16 | Elevation | IDOR | ID enumerable | Akses resource | ULID, policy ownership | Rendah |
| 17 | Elevation | Mass assignment | Request body | Ubah field | `$fillable`, FormRequest | Rendah |
| 18 | Elevation | XSS | Dashboard | Session theft | Escaping, CSP | Rendah |
| 19 | Elevation | CSRF | Form admin | Aksi atas nama admin | CSRF token, SameSite | Rendah |
| 20 | Elevation | SSRF webhook (DNS rebinding/redirect) | URL webhook | Akses internal | Resolve + pin IP, validasi semua IP, larang redirect, blok metadata/loopback | Sedang |
| 21 | Elevation | Open redirect | redirect_uri | Phishing | Exact match | Rendah |
| 22 | Elevation | Host header injection | Host header | Routing/cache abuse | `server_name` eksplisit | Rendah |
| 23 | Elevation | JWT alg confusion | Token | Bypass | Allowlist RS256 | Rendah |
| 24 | Elevation | Key compromise | File system | Forge token | 600, rotasi, backup offline | Sedang |
| 25 | Elevation | Origin bypass | Akses langsung IP | Serang origin | Firewall Cloudflare IP/mTLS | Sedang |
| 26 | Elevation | TLS downgrade | MITM | Intersepsi | Full Strict, TLS 1.2/1.3, HSTS | Rendah |
| 27 | Elevation | Refresh reuse | Token bocor | Sesi panjang | Rotasi + reuse detection | Rendah |
| 28 | Elevation | PKCE downgrade | Code interception | Ambil code | Wajib S256 | Rendah |
| 29 | Elevation | OAuth mix-up | Client salah | Token ke pihak salah | Issuer/audience validation | Rendah |
| 30 | Elevation | Session fixation | Login | Ambil alih | Regenerate session | Rendah |

---

## 5. Analisis Khusus

### 5.1 OAuth Client Credentials

- Secret harus di-hash (Argon2id/bcrypt).
- Secret hanya ditampilkan sekali.
- Rotasi dengan overlap 24 jam.
- IP allowlist opsional.
- Client status diperiksa setiap request.
- Rate limit `/oauth/token`.

### 5.2 Authorization Code + PKCE

- PKCE S256 wajib untuk public client.
- `redirect_uri` exact match.
- `state` wajib.
- Code single-use, TTL 5 menit, disimpan hash.
- Tolak `code_challenge_method=plain`.

### 5.3 JWT RS256

- Tolak `none` dan HS256.
- Validasi `kid`, `iss`, `aud`, `exp`, `nbf`, `jti`.
- Private key 600, di luar webroot, tidak di database/Git.
- JWKS cache maksimal 5 menit + ETag; refresh saat `kid` baru.
- Rotasi rutin 90 hari; rotasi darurat jika key bocor.
- Key lama dipertahankan minimal 30 menit (> TTL access token + leeway) setelah rotasi.
- Revoke massal token key lama memakai `jti` di `oauth_access_tokens`/`token_revocations`.

### 5.4 Token Revocation

- Denylist `jti` sampai `exp` di tabel `token_revocations` + database cache.
- Revoke refresh family.
- Revoke client → semua token.
- Cleanup scheduler.
- Token mentah tidak pernah dicatat; revoke memakai header Bearer, bukan body.
- Refresh token dan authorization code disimpan sebagai hash.

### 5.5 RBAC & Scope

- Default deny.
- Scope subset.
- Policy ownership.
- Guard terpisah.
- Audit perubahan role.

### 5.6 IDOR

- Gunakan ULID, bukan sequential ID.
- Policy memeriksa `owner_user_id`.
- Query selalu di-scope ke client/user.
- Test IDOR di Phase 6.

### 5.7 Rate Limiting

- Cloudflare edge.
- Nginx `limit_req`.
- Laravel per client/endpoint.
- **Tahap awal: database cache/counter.** Redis hanya future option (belum disetujui).
- Catatan: rate limit berbasis database kurang atomic/cepat dibanding Redis; perlu validasi beban (P-14).
- 429 + Retry-After.

### 5.8 Credential Lifecycle

- Generate secret acak 256-bit.
- Hash di `api_client_credentials.secret_hash` (Argon2id/bcrypt).
- Prefix untuk identifikasi.
- Rotasi berkala dengan maksimal 2 credential aktif (1 `active`, 1 `rotating`), overlap 24 jam.
- Revokasi segera.
- Secret asli tidak pernah ditampilkan ulang.
- Audit dengan fingerprint hash, bukan secret.

### 5.9 IP Allowlist

- CIDR IPv4/IPv6.
- Validasi setiap request.
- Perubahan butuh approval.
- Jangan percaya `X-Forwarded-For` tanpa proxy tepercaya.

### 5.10 Webhook Security

- HTTPS wajib.
- HMAC-SHA256.
- Timestamp tolerance 5 menit.
- Event ID dedupe.
- Blok private/link-local/loopback/unique-local/metadata IP.
- **DNS rebinding:** resolve sebelum request, validasi semua IP, pin IP untuk koneksi.
- **Redirect:** `FOLLOWLOCATION=false`; jika diizinkan, validasi ulang target dan batasi 1 redirect.
- Tolak port/skema tidak wajar; timeout dan batas ukuran response.
- Retry backoff.
- Secret terenkripsi.
- Egress firewall/allowlist bila memungkinkan.

### 5.11 Audit Logging

- Redaksi secret/token/password.
- Append-only.
- Hash chain.
- Retensi 90 hari (P-12 APPROVED).
- Akses terbatas.

### 5.12 Cloudflare WAF

- Plan **Pro** (APPROVED, P-09).
- Managed Rules + OWASP.
- Rate limit edge + `/oauth/token`, login.
- Bot management.
- Cloudflare Access untuk path `/admin/*` dan `/developer/*` pada host tunggal.
- Full (Strict).
- Origin protection.

### 5.13 TLS Full (Strict)

- Cloudflare Origin CA (APPROVED, P-10).
- TLS 1.2/1.3.
- HSTS.
- Redirect HTTP → HTTPS.
- OCSP stapling.

### 5.14 Origin Protection

- Firewall hanya Cloudflare IP atau mTLS.
- Jangan expose port selain 80/443.
- Admin via Cloudflare Access.
- Health check internal.

### 5.15 Satu Host, Banyak Namespace

Karena `/admin/*`, `/developer/*`, `/api/v1/*`, dan `/oauth/*` berbagi satu origin (`api.example.com`), namespace **bukan** batas keamanan dengan sendirinya. Kontrol wajib:

- **Middleware/guard:** setiap namespace didaftarkan pada route group eksplisit; route tanpa middleware izin ditolak (default deny).
- **Session/CSRF:** `/admin/*` dan `/developer/*` memakai session + CSRF; `/api/v1/*` memakai guard `api` stateless tanpa session/CSRF; `/oauth/token` tidak mewarisi middleware `web` admin/developer.
- **Cookie scope:** `psapi_admin_session` path `/admin`, `psapi_developer_session` path `/developer`; `HttpOnly`, `Secure`, `SameSite=Lax/Strict`; tidak dikirim ke `/api/v1/*` atau `/oauth/*`.
- **CORS:** hanya endpoint yang membutuhkan; `/api/v1/*` memakai Bearer JWT sehingga credentialed CORS dilarang; admin/developer same-origin.
- **Rate limit:** per namespace dan per client/endpoint; `/oauth/token` dan login dibatasi lebih ketat.
- **Trust boundary:** Cloudflare → Nginx → aplikasi tetap satu origin; pemisahan ditegakkan middleware, guard, authorization, dan audit log, bukan pemisahan host.
- **Cloudflare Access:** policy berbasis path (`/admin/*`, `/developer/*`), bukan host terpisah.
- **XSS/session crossing:** CSP, escaping Blade, cookie path scope, dan CSRF melindungi session admin/developer dari route publik pada origin yang sama.

---

## 6. Risiko yang Memerlukan Keputusan Pengguna

> Bagian ini **bukan** daftar risiko yang sudah diterima. Semua item masih memerlukan keputusan eksplisit.

| Risiko | Status | Opsi / Catatan |
|---|---|---|
| Kapasitas 2.2 GB + Redis | **Pending (P-05/P-06/P-07/P-08)** | Redis future; swap/FPM/queue adalah rekomendasi, bukan keputusan final. |
| MSSQL `1433` terbuka | **Resolved (P-02 APPROVED)** | Port ditutup dari internet; implementasi firewall di PHASE 2. |
| Audit retention 90 hari | **Resolved (P-12 APPROVED, 4 Des 2026)** | Retensi 90 hari; scheduler cleanup menyusul. |
| Routing satu subdomain vs tiga subdomain | **Resolved (P-13 APPROVED, 4 Des 2026)** | Satu subdomain `api.example.com` + namespace route; cookie path-scoped; guard/middleware dipisah per namespace. |
| Kompatibilitas package OAuth pada PHP 8.5/Laravel 13 | **Verifikasi teknis** | PHP 8.5, Laravel 13, dan `league/oauth2-server` sudah APPROVED (P-21); kompatibilitas belum diuji. |
| Cloudflare plan | **Resolved (P-09 APPROVED)** | Pro + WAF Managed Rules, Bot Management, edge rate limit, Access. |
| mTLS origin | **Pending (P-11)** | Tidak menghambat PHASE 2. |

**Catatan:** MSSQL 1433 sudah diputuskan **ditutup dari internet** (P-02). Port tidak boleh dibuka kembali tanpa keputusan baru. Implementasi firewall dilakukan di PHASE 2.

---

## 7. Checklist Kontrol

### Aplikasi
- [ ] Validasi input semua endpoint
- [ ] FormRequest untuk request kompleks
- [ ] Policy untuk resource
- [ ] CSRF pada form
- [ ] Escaping Blade
- [ ] CSP
- [ ] Rate limit
- [ ] Idempotency
- [ ] Error generik
- [ ] Log redaksi

### OAuth/JWT
- [ ] RS256 only
- [ ] PKCE S256
- [ ] Exact redirect URI
- [ ] State
- [ ] Token TTL
- [ ] Revocation
- [ ] JWKS
- [ ] Key rotation
- [ ] Secret hash
- [ ] Secret tampil sekali

### Infrastruktur
- [ ] Cloudflare WAF
- [ ] Full (Strict)
- [ ] Firewall
- [ ] SSH hardening
- [ ] fail2ban
- [ ] Auto update
- [ ] Backup
- [ ] Monitoring
- [ ] Log rotation
- [ ] Least privilege DB

### Operasional
- [ ] Runbook insiden
- [ ] Rotasi key
- [ ] Rotasi secret
- [ ] Restore test
- [ ] Akses admin terbatas
- [ ] Audit review berkala

---

## 8. Rencana Pengujian Keamanan (Phase 6)

- Authentication bypass.
- Authorization/scope.
- IDOR.
- SQL injection.
- XSS.
- CSRF.
- Rate limit.
- Token validation (alg, exp, aud, iss, kid).
- Credential exposure.
- SSRF webhook.
- Open redirect.
- Host header.
- File upload.
- Error handling.
- Log redaction.
- Key rotation.
- Revocation.

---

## 9. Yang Masih TBD

- ~~Paparan MSSQL~~ — ditutup dari internet (P-02 APPROVED); implementasi firewall PHASE 2.
- Scheduler cleanup retensi audit 90 hari (P-12 APPROVED).
- Kebijakan password dan 2FA (P-15).
- ~~Provider WAF/plan Cloudflare~~ — Pro + fitur edge (P-09 APPROVED); implementasi PHASE 2.
- Runbook insiden.
- Apakah mTLS untuk origin (P-11).
- Strategi rate limit berbasis database vs Redis (P-14).
- Kompatibilitas `league/oauth2-server` dengan Laravel 13/PHP 8.5 (P-21 sudah APPROVED; verifikasi teknis masih TBD).
