# OAUTH 2.0 & JWT DESIGN

**Project:** Public Secure API Platform  
**Domain:** `api.example.com` **— APPROVED (P-01)**  
**Phase:** 1 — System Design  
**Status:** Draft revisi — belum ada implementasi  
**Tanggal:** 2 Desember 2026

> **Catatan status:** OAuth library = **`league/oauth2-server`** (P-21 APPROVED), domain = **`api.example.com`** (P-01 APPROVED), sertifikat origin = **Cloudflare Origin CA** (P-10 APPROVED). **PHP 8.5 dan Laravel 13 sudah APPROVED** (A-01/A-02). Redis belum disetujui. Kompatibilitas library dengan Laravel 13/PHP 8.5 masih wajib diverifikasi. Lihat `SYSTEM_ARCHITECTURE.md` (R-01..R-06, P-01, P-10, P-21).

---

## 1. Tujuan

Merancang OAuth 2.0 Server dan JWT RS256 dengan **`league/oauth2-server`** (P-21 APPROVED), termasuk grant, token, revocation, JWKS, dan key rotation.

---

## 2. Keputusan Teknologi

| Komponen | Keputusan |
|---|---|
| OAuth Server | `league/oauth2-server` 9.x — APPROVED (P-21) |
| JWT | `lcobucci/jwt` 5.x |
| Algoritma | RS256 |
| PSR-7 | `nyholm/psr7` atau implementasi kompatibel |
| Framework | **Laravel 13** — APPROVED (A-01) |
| PHP | **PHP 8.5 FPM** — APPROVED (A-02) |
| Grants | Client Credentials, Authorization Code + PKCE |
| Token | JWT access token + opaque refresh token |
| JWKS | Endpoint custom `/.well-known/jwks.json` |
| Revocation | Denylist `jti` + revoke refresh family |
| Sumber credential | **`api_client_credentials.secret_hash` satu-satunya sumber kebenaran** |
| Client registry | **`api_clients`** (tidak ada tabel `oauth_clients` terpisah) |
| Scope registry | **`api_scopes` / `api_client_scopes`** (tidak ada `oauth_scopes` terpisah) |

**Catatan:** `league/oauth2-server` tidak menyediakan integrasi Laravel siap pakai. Kita perlu membuat:
- `ClientRepository`, `ScopeRepository`, `AccessTokenRepository`, `RefreshTokenRepository`, `AuthCodeRepository`.
- `AuthorizationServer` dan `ResourceServer`.
- Middleware validasi token.
- Endpoint JWKS.
- Penyesuaian PSR-7 request/response.

Kompleksitas ini lebih tinggi daripada Passport dan wajib diuji menyeluruh di Phase 3/6.

### 2.1 Evaluasi: League vs Passport

| Aspek | Laravel Passport | `league/oauth2-server` | Keputusan |
|---|---|---|---|
| Skema DB | Tabel Passport (`oauth_clients`, `oauth_access_tokens`, dll. dengan kolom khas Passport) | Repository disediakan aplikasi; skema bebas | **League**, agar skema sesuai desain |
| JWT | Mendukung JWT via Passport keys | Perlu integrasi `lcobucci/jwt` sendiri | League + custom JWT |
| Integrasi Laravel | Siap pakai | Manual (PSR-7, repository) | Kompleksitas lebih tinggi |
| Kontrol | Terbatas pada konvensi Passport | Penuh atas tabel/flow | League |
| Risiko utama | Mencampur skema Passport dengan asumsi League | Implementasi adapter harus benar | Diuji Phase 2/3 |

**Keputusan:** gunakan League, **bukan** Passport (P-21 APPROVED). Semua tabel OAuth dirancang ulang dan tidak memakai kolom khas Passport (`personal_access_client`, `password_client`, `revoked` pada client).

> **Status:** ini **keputusan final** (P-21 APPROVED, 3 Desember 2026). Kompatibilitas League dengan Laravel 13/PHP 8.5 tetap wajib diverifikasi melalui dokumentasi resmi dan pengujian sebelum implementasi.

### 2.2 Sumber Kebenaran Credential

- **Satu-satunya sumber kebenaran:** `api_client_credentials.secret_hash`.
- `api_clients` menyimpan metadata client (status, tipe, grant, redirect URI, owner).
- **Tidak ada** kolom `secret` di tabel client mana pun.
- Saat client authentication, `ClientRepository`:
  1. Mencari `api_clients` berdasarkan `client_id` publik.
  2. Mengambil credential `status='active'` (atau `status='rotating'` selama overlap).
  3. Memverifikasi secret dengan hash (Argon2id/bcrypt).
  4. Mengembalikan `ClientEntity` ke League.
- OAuth client ID yang dipakai eksternal adalah **`api_clients.public_id` (ULID 26 karakter)**; bukan primary key internal dan bukan ID `psapi_*` terpisah.

### 2.3 Pemetaan Adapter League → Tabel

| League repository/interface | Tabel sumber | Kolom kunci | Catatan |
|---|---|---|---|
| `ClientRepositoryInterface` | `api_clients` + `api_client_credentials` | `public_id`, `secret_hash`, `status`, `grant_types`, `redirect_uris` | Validasi secret di sini; tidak ada `oauth_clients` |
| `ScopeRepositoryInterface` | `api_scopes` + `api_client_scopes` | `slug`, `status`, `api_client_id` | Hanya scope yang di-grant |
| `AccessTokenRepositoryInterface` | `oauth_access_tokens` + `token_revocations` | `jti`, `api_client_id`, `expires_at`, `revoked_at` | Token JWT tetap dicatat metadata-nya |
| `RefreshTokenRepositoryInterface` | `oauth_refresh_tokens` + `oauth_token_families` | `token_hash`, `family_id`, `used_at`, `revoked_at` | Rotasi + reuse detection |
| `AuthCodeRepositoryInterface` | `oauth_authorization_codes` | `code_hash`, `api_client_id`, `user_id`, `expires_at` | Single-use, hash |
| `UserRepositoryInterface` | `users` | `id`, `status` | Hanya authorization code flow |
| `AccessTokenEntity` (custom) | — | `jti`, `scope`, `aud`, `iss` | Ditandatangani `lcobucci/jwt` RS256 |
| JWKS controller | `oauth_signing_keys` (disarankan) | `kid`, `public_key`, `status` | Public key saja yang diekspos |

> **Catatan:** tabel `oauth_signing_keys` bersifat rekomendasi untuk menyimpan metadata public key dan `kid`. Private key tetap di file terenkripsi di luar webroot, bukan di database.

---

## 3. Grant yang Didukung

| Grant | Penggunaan | Client Type |
|---|---|---|
| `client_credentials` | Server-to-server | Confidential |
| `authorization_code` + PKCE | Web/mobile | Public/Confidential |
| `refresh_token` | Perpanjangan sesi | Hasil authorization code |

Tidak didukung pada Phase awal:
- `password` grant (deprecated, tidak aman).
- `implicit` grant (deprecated).
- Device code (dapat ditambahkan nanti).

---

## 4. Client Credentials Flow

```mermaid
sequenceDiagram
    participant C as Client Server
    participant O as OAuth Server
    participant R as Resource Server
    participant D as MySQL + DB cache

    C->>O: POST /oauth/token
    Note over C,O: Authorization: Basic base64(client_id:secret)<br/>grant_type=client_credentials<br/>scope=profile:read usage:read
    O->>D: Validasi client, secret hash, status, IP, scope
    alt valid
        O->>O: Buat JWT RS256 (15 menit)
        O-->>C: 200 access_token, token_type, expires_in, scope
    else invalid
        O-->>C: 401 invalid_client
    end
    C->>R: GET /api/v1/...
    Note over C,R: Authorization: Bearer eyJ...
    R->>R: Validasi signature, iss, aud, exp, nbf, jti, scope
    R-->>C: 200 response
```

**Aturan:**
- Client harus `approved` dan tidak `suspended/revoked`.
- Secret dibandingkan dengan hash; secret asli tidak pernah dikembalikan.
- Scope yang diminta harus subset dari grant client.
- IP allowlist divalidasi jika aktif.
- Tidak menerbitkan refresh token.
- Token TTL 15 menit.

---

## 5. Authorization Code + PKCE Flow

```mermaid
sequenceDiagram
    participant U as User
    participant A as Web/Mobile App
    participant O as OAuth Server
    participant API as Resource Server

    A->>A: Generate code_verifier (43-128 char)<br/>code_challenge = BASE64URL(SHA256(verifier))
    A->>O: GET /oauth/authorize?response_type=code<br/>&client_id=...&redirect_uri=...<br/>&scope=...&state=...<br/>&code_challenge=...&code_challenge_method=S256
    O->>U: Login + consent
    U-->>O: Approve
    O-->>A: 302 redirect_uri?code=...&state=...
    A->>A: Verifikasi state
    A->>O: POST /oauth/token<br/>grant_type=authorization_code<br/>code=...&code_verifier=...<br/>&redirect_uri=...&client_id=...
    O->>O: Validasi code, PKCE, redirect exact, single-use
    O-->>A: access_token + refresh_token
    A->>API: Bearer access_token
    API-->>A: Response
```

**Aturan:**
- PKCE **wajib** untuk public client; direkomendasikan untuk semua.
- `code_challenge_method` harus `S256`; tolak `plain`.
- Authorization code TTL 5 menit, single-use, disimpan sebagai hash.
- `redirect_uri` harus exact match dengan yang terdaftar.
- `state` wajib dan diverifikasi.
- Refresh token rotating; reuse terdeteksi → revoke seluruh family.
- Public client tidak menyimpan secret.

---

## 6. Refresh Token Flow

```mermaid
sequenceDiagram
    participant A as App
    participant O as OAuth Server

    A->>O: POST /oauth/token<br/>grant_type=refresh_token<br/>refresh_token=...
    O->>O: Validasi refresh token, client, family
    alt valid
        O->>O: Rotasi refresh token
        O-->>A: access_token baru + refresh_token baru
    else reuse terdeteksi
        O->>O: Revoke seluruh token family
        O-->>A: 400 invalid_grant
    end
```

**Aturan:**
- Refresh token lama langsung dicabut setelah dipakai.
- Deteksi reuse → cabut semua token family.
- TTL refresh 30 hari.
- Refresh hanya untuk authorization code flow.

---

## 7. JWT Architecture

### 7.1 Header

```json
{
  "alg": "RS256",
  "typ": "JWT",
  "kid": "psapi-2026-12"
}
```

### 7.2 Payload

```json
{
  "iss": "https://api.example.com",
  "sub": "01J...CLIENT_ULID",
  "aud": "https://api.example.com",
  "exp": 1790000000,
  "nbf": 1789999100,
  "iat": 1789999100,
  "jti": "01J...JTI",
  "client_id": "01J...CLIENT_ULID",
  "scope": "profile:read usage:read",
  "token_type": "access",
  "ver": 1
}
```

| Claim | Wajib | Keterangan |
|---|---|---|
| `iss` | Ya | `https://api.example.com` |
| `sub` | Ya | ULID client/user |
| `aud` | Ya | `https://api.example.com` |
| `exp` | Ya | 15 menit |
| `nbf` | Ya | Waktu terbit |
| `iat` | Ya | Waktu terbit |
| `jti` | Ya | ID unik untuk revocation |
| `client_id` | Ya | Client ID |
| `scope` | Ya | Space-separated |
| `token_type` | Ya | `access` |
| `ver` | Ya | Versi token |

### 7.3 Algoritma dan Kunci

| Aspek | Keputusan |
|---|---|
| Algoritma | RS256 (RSA + SHA-256) |
| Panjang kunci | RSA 4096-bit |
| Private key | File terenkripsi, permission 600, di luar webroot |
| Public key | Dipublikasikan via JWKS |
| `kid` | Unik per key |
| Rotasi | 90 hari + grace period |
| Backup | Offline terenkripsi |

### 7.4 JWKS

`GET /.well-known/jwks.json`:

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

- Hanya public key; private key tidak pernah diekspos.
- `Cache-Control: public, max-age=300`.
- ETag untuk caching.
- Saat rotasi, publikasikan **key baru dan key lama** dalam satu JWKS sampai access token yang ditandatangani key lama kedaluwarsa (minimal 30 menit, lebih aman 24 jam).
- Resource server wajib menangani `kid` yang belum ada di cache: refresh JWKS sekali sebelum menolak token.
- Jangan cache JWKS lebih dari 5 menit.

### 7.5 Validasi Token

Urutan wajib:
1. Ambil `Authorization: Bearer`.
2. Parse header; **tolak alg selain RS256**.
3. Cari `kid` di JWKS; tolak jika tidak dikenal.
4. Verifikasi signature.
5. Validasi `iss` exact.
6. Validasi `aud` exact.
7. Validasi `exp` dan `nbf` dengan leeway 60 detik.
8. Cek `jti` di denylist.
9. Cek client status dan subscription.
10. Cek scope endpoint.
11. Cek IP allowlist.
12. Lanjut ke policy/controller.

**Tolak:** `alg=none`, HS256, token tanpa `kid`, token kedaluwarsa, audience salah, signature invalid.

---

## 8. Token Revocation

### 8.1 Revoke Token

```http
POST /api/v1/auth/revoke
Authorization: Bearer <token>
```

- Token diambil dari header `Authorization`, bukan dari body/log.
- Validasi kepemilikan token (`client_id`/`sub`).
- Simpan `jti` di `token_revocations` sampai `exp`.
- Jika token adalah access token dari authorization code flow, revoke refresh token family terkait.
- Respons `204 No Content`.
- Token mentah tidak pernah dicatat ke log/audit; hanya `jti`, `client_id`, dan timestamp.

### 8.2 Revoke Client

- Admin revoke client → semua access/refresh token client dicabut.
- `api_clients.status = revoked`, seluruh `api_client_credentials` → `revoked`.
- Webhook dinonaktifkan.
- Audit log dicatat.
- Client tidak dapat memperoleh token baru.
- Revokasi final; client baru harus dibuat dengan ID baru.

### 8.3 Denylist

- Tabel `token_revocations` untuk Phase awal.
- **Database cache** untuk denylist (Redis hanya future option).
- Scheduler membersihkan `jti` yang sudah `exp`.
- Index `(jti)` unik dan `(expires_at)` untuk cleanup.
- Jika database cache tidak tersedia, revocation tetap benar tetapi lebih lambat (query DB).

### 8.4 Penanganan Token Mentah

| Token | Penyimpanan | Logging |
|---|---|---|
| Access token (JWT) | Tidak disimpan mentah; metadata `jti` + claims | Dilarang; hanya `jti` |
| Refresh token | `token_hash` (SHA-256) | Dilarang |
| Authorization code | `code_hash` (SHA-256) | Dilarang |
| Client secret | `secret_hash` (Argon2id/bcrypt) | Dilarang |

- Jangan pernah mengembalikan token di response selain endpoint token yang sah.
- Jangan menyimpan token di query string.
- Revoke tidak menerima token mentah di body yang bisa tersimpan di access log; gunakan header.

---

## 9. Key Rotation

```mermaid
flowchart LR
    A["Generate key pair baru<br/>kid baru"] --> B["Simpan private key baru<br/>600, di luar webroot"]
    B --> C["Publikasikan public key baru di JWKS<br/>(key lama tetap ada)"]
    C --> D["Token baru ditandatangani key baru"]
    D --> E["Tunggu minimal 30 menit<br/>(> TTL access token + leeway)"]
    E --> F["Hapus key lama dari JWKS<br/>dan arsipkan private key lama"]
    F --> G["Backup & audit"]
```

**Aturan rotasi rutin:**

- Rotasi rutin setiap 90 hari.
- Access token TTL 15 menit; refresh token 30 hari **tidak** memperpanjang kebutuhan key lama karena refresh menghasilkan access token baru dengan key aktif.
- Key lama dipertahankan di JWKS minimal **30 menit** setelah rotasi (melebihi 15 menit TTL + 60 detik leeway). Untuk keamanan operasional, 24 jam diperbolehkan.
- JWKS di-cache maksimal 5 menit; resource server me-refresh saat menemukan `kid` baru.
- Private key tidak pernah masuk Git/log/database.
- Semua rotasi dicatat di `audit_logs` dan `credential_rotations`.

**Rotasi darurat (key dicurigai bocor):**

1. Generate key pair baru dan `kid` baru.
2. Publikasikan public key baru di JWKS.
3. Tandatangani token baru dengan key baru.
4. Revoke semua token yang masih valid yang ditandatangani key lama (masukkan `jti` ke `token_revocations`) atau turunkan TTL.
5. Hapus key lama dari JWKS segera setelah token lama tidak valid.
6. Rotasi semua credential client jika kebocoran mencakup secret.
7. Audit dan laporan insiden.

> **Catatan:** langkah revoke massal membutuhkan daftar `jti` aktif. Karena itu `oauth_access_tokens` tetap menyimpan metadata `jti` meskipun access token berupa JWT.

---

## 10. Client Registration & Credential Lifecycle

### 10.1 Registrasi

1. Developer registrasi + verifikasi email.
2. Mengisi form client.
3. Status `pending`.
4. Admin review.
5. Approve → generate `client_id` (stabil, publik) + secret.
6. Secret **hanya** disimpan sebagai `api_client_credentials.secret_hash`.
7. Secret ditampilkan **sekali**.
8. Developer menyimpan di secret manager.

### 10.2 Rotasi Secret

- Developer/admin meminta rotasi.
- Credential baru dibuat dengan `status='active'`; credential lama menjadi `status='rotating'` selama overlap 24 jam.
- **Maksimal 2 credential aktif** per client: satu `active`, satu `rotating`.
- Setelah overlap, credential lama otomatis `revoked` oleh scheduler.
- Rotasi dapat dipaksa segera (revoke credential lama tanpa overlap) untuk insiden.
- Notifikasi email.
- Audit log + `credential_rotations` (fingerprint hash, bukan secret).
- Secret asli tidak pernah dapat ditampilkan ulang.

### 10.3 Revokasi

- Client `revoked`.
- Semua credential `revoked`.
- Semua access/refresh token dicabut (denylist `jti` + revoke family).
- Webhook dinonaktifkan.
- Client ID tidak digunakan ulang.
- Revokasi bersifat final.

---

## 11. Error Response

| Kondisi | HTTP | Error |
|---|---|---|
| Client tidak dikenal | 401 | `invalid_client` |
| Secret salah | 401 | `invalid_client` |
| Grant tidak didukung | 400 | `unsupported_grant_type` |
| Scope tidak diizinkan | 400 | `invalid_scope` |
| Code/verifier salah | 400 | `invalid_grant` |
| Token kedaluwarsa | 401 | `invalid_token` |
| Rate limit | 429 | `too_many_requests` |
| Client suspended | 403 | `access_denied` |

Format error OAuth mengikuti RFC 6749:

```json
{
  "error": "invalid_client",
  "error_description": "Client authentication failed.",
  "request_id": "01J..."
}
```

Jangan bocorkan detail internal (stack trace, query, secret).

---

## 12. Security Controls

| Kontrol | Implementasi |
|---|---|
| PKCE | Wajib untuk public client, S256 |
| Redirect URI | Exact match, tanpa wildcard |
| State | Wajib, random, sekali pakai |
| Secret | Hash, tampil sekali, rotasi |
| Token | RS256, TTL pendek, `jti` |
| Revocation | Denylist + revoke family |
| Rate limit | `/oauth/token` per IP + client |
| Brute force | Lockout + Cloudflare |
| Logging | Tanpa token/secret, hanya `jti`/client |
| TLS | Full (Strict) |
| Headers | `Cache-Control: no-store` untuk token |

---

## 13. Rencana Pengujian (Phase 3/6)

- Client credentials valid/invalid.
- Scope subset/escalation.
- Authorization code + PKCE valid.
- PKCE salah/absent.
- Redirect URI mismatch.
- State mismatch.
- Code reuse.
- Refresh token rotation + reuse detection.
- Revocation access/refresh.
- JWT signature/alg confusion/`kid` invalid.
- Expired/nbf/iss/aud salah.
- Key rotation + JWKS cache.
- Rate limit `/oauth/token`.
- Client suspended/revoked.

---

## 14. Yang Masih TBD

- PSR-7 implementation final.
- Detail repository `league/oauth2-server` dan pengujian kompatibilitas Laravel 13/PHP 8.5 (P-21 sudah APPROVED; verifikasi teknis masih TBD).
- Format token introspection (jika diperlukan).
- Apakah OpenID Connect diperlukan (P-20).
- Kebijakan MFA untuk authorization code flow.
- Retensi token revocation.
- Apakah tabel `oauth_signing_keys` diperlukan atau cukup file + metadata di `credential_rotations`.
