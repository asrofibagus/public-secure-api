# INFRASTRUCTURE DESIGN

**Project:** Public Secure API Platform  
**Domain:** `api.example.com` **— APPROVED (P-01)**  
**Phase:** 1 — System Design  
**Status:** Draft revisi — belum ada perubahan infrastruktur  
**Tanggal:** 2 Desember 2026

> **Catatan status:** Redis, swap, jumlah worker, mTLS, rate limit, 2FA support, multi-client, backup, dan OIDC **belum disetujui**. Retensi audit = **90 hari** (P-12 APPROVED, 4 Des 2026). MSSQL 1433 ditutup dari internet (P-02 APPROVED), Cloudflare Pro + fitur edge (P-09 APPROVED), model **satu subdomain + namespace route** (P-13 APPROVED, 4 Des 2026). Sertifikat origin = **Cloudflare Origin CA** (P-10 APPROVED); OAuth library = **`league/oauth2-server`** (P-21 APPROVED); domain = **`api.example.com`** (P-01 APPROVED). Lihat `SYSTEM_ARCHITECTURE.md`.

---

## 1. Tujuan

Merancang infrastruktur platform pada VPS dengan pertimbangan kebutuhan awal: 1 vCPU, 2.2 GiB RAM, swap 256 MiB, MySQL 8, Nginx, dan Cloudflare.

---

## 2. Topologi

```mermaid
flowchart LR
    U["Client / Browser"] --> CF["Cloudflare<br/>DNS, WAF, DDoS, TLS"]
    CF -->|"Full (Strict)"| NG["Nginx<br/>api.example.com<br/>/admin /developer /api/v1 /oauth"]
    NG --> FPM["PHP-FPM 8.5<br/>pool psapi"]
    FPM --> APP["Laravel 13"]
    APP --> DB[("MySQL 8<br/>psapi")]
    APP --> CACHE[("Database Cache")]
    APP --> QUEUE[("Database Queue")]
    WORKER["Queue Worker"] --> QUEUE
    CRON["Scheduler"] --> DB
    APP --> LOG["Logs"]
    BACKUP["Backup Job"] --> R2["Cloudflare R2"]
    CACHE -.->|"FUTURE, perlu approval"| REDIS[("Redis")]
```

---

## 3. Komponen

| Komponen | Versi/Status | Peran |
|---|---|---|
| OS | Ubuntu 24.04.5 LTS | Host |
| Nginx | 1.24.0 | Web server/reverse proxy |
| PHP-FPM | 8.5 (APPROVED, P-03) | Runtime platform |
| Laravel | 13.x (APPROVED, P-04) | Aplikasi |
| MySQL | 8.0.46 | Database |
| Redis | **Future option — belum disetujui (P-05)** | Cache/rate limit peningkatan |
| Cloudflare | Aktif (DNS) | Edge security |
| MSSQL | Existing | Tidak diubah |
| Git | 2.43.0 | Version control |
| Restic | Akan dipasang (setelah approval P-18) | Backup |

---

## 4. Domain dan Routing

Model **satu subdomain + namespace route** (**domain `api.example.com` APPROVED P-01; routing P-13 APPROVED 4 Des 2026**):

| Host | Path | Backend | Akses |
|---|---|---|---|
| `api.example.com` | `/oauth/*` | OAuth controller | Client auth sesuai grant; tanpa session/CSRF web |
| `api.example.com` | `/.well-known/*` | Static/controller | Publik |
| `api.example.com` | `/api/v1/*` | API | OAuth JWT saja (stateless) |
| `api.example.com` | `/health` | Health | Internal/Cloudflare Access |
| `api.example.com` | `/admin/*` | Admin dashboard | Session + CSRF + 2FA + Cloudflare Access (path policy) |
| `api.example.com` | `/developer/*` | Developer portal | Session + CSRF + login + Cloudflare Access (path policy) |

Nginx memakai satu `server_name api.example.com` eksplisit. Tidak memakai default `_` untuk platform, dan tidak ada server block untuk `api.`, `admin.`, atau `developer.`.

Cookie session memakai nama dan path berbeda pada host yang sama: `psapi_admin_session` (path `/admin`) dan `psapi_developer_session` (path `/developer`), dengan `HttpOnly`, `Secure`, dan `SameSite`. Cookie tidak boleh berlaku untuk `/api/v1/*` atau `/oauth/*`.

---

## 5. Nginx

### 5.1 Konfigurasi Utama

- TLS 1.2/1.3 saja.
- HSTS.
- `server_tokens off`.
- `client_max_body_size 10m` (usulan).
- `autoindex off`.
- Security headers:
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: DENY`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy`
  - CSP (dashboard/portal)
- `fastcgi_pass unix:/run/php/php8.5-fpm-psapi.sock`.
- `limit_req` untuk `/oauth/token` dan login.
- Timeout aman.
- Log akses/error terpisah.

### 5.2 Larangan

- Jangan expose `.env`, `.git`, storage.
- Jangan izinkan directory listing.
- Jangan gunakan default server `_` untuk platform.
- Jangan longgarkan TLS demi kompatibilitas lama.

---

## 6. PHP-FPM 8.5

- Pool terpisah: `psapi`.
- User: `psapi` (bukan root).
- Socket: `/run/php/php8.5-fpm-psapi.sock` (PHP 8.5 APPROVED, P-03).
- `pm=dynamic`.
- `pm.max_children=4` — **rekomendasi, belum disetujui (P-07)**.
- `pm.start_servers=2` — rekomendasi.
- `pm.min_spare_servers=1` — rekomendasi.
- `pm.max_spare_servers=3` — rekomendasi.
- `memory_limit=256M` — rekomendasi.
- `max_execution_time=30`.
- `upload_max_filesize=10M`.
- `post_max_size=12M`.
- OPcache aktif.
- `display_errors=Off`, `log_errors=On`.
- Jangan mencampur pool dengan aplikasi existing.

> Nilai worker/memory di atas adalah usulan mitigasi kapasitas, bukan konfigurasi final yang telah disetujui.

---

## 7. MySQL

- Database: `psapi`.
- User dedicated: `psapi_app` dengan grant hanya ke `psapi`.
- Bind `127.0.0.1`.
- Charset `utf8mb4`.
- Backup sebelum migration.
- `sql_mode` strict dipertahankan.
- Koneksi via socket/localhost.
- Jangan grant `SUPER`, `FILE`, `PROCESS`.
- Pertimbangkan read-only user untuk reporting (TBD).

---

## 8. Redis (Future Option — Belum Disetujui)

Redis **tidak** termasuk arsitektur tahap awal. Keputusan awal pengguna: database cache dan database queue; Redis hanya opsi masa depan (D-04/P-05).

Jika nanti disetujui, usulan konfigurasi:

- Bind `127.0.0.1:6379`.
- `protected-mode yes`.
- Tetap gunakan password untuk defense in depth.
- `maxmemory` menyesuaikan hasil pengukuran (usulan 192 MB — belum final).
- `maxmemory-policy allkeys-lru`.
- Persistence: `appendonly no` untuk cache/rate limit.
- Bisa digunakan untuk cache dan rate limit setelah kapasitas disetujui.
- Queue tetap database pada tahap awal; Redis queue hanya setelah kapasitas dinaikkan.
- Monitoring memory dan eviction.

**Status:** rancangan opsional, bukan dependency. Platform harus berjalan tanpa Redis.

---

## 9. Cloudflare

| Fitur | Rencana |
|---|---|
| DNS | Satu record `api` → origin (tanpa record `api`, `admin`, `developer`) |
| Proxy | ON |
| SSL/TLS | Full (Strict) |
| Origin Cert | **Cloudflare Origin CA** (APPROVED, P-10) |
| Plan | **Pro** (APPROVED, P-09) |
| WAF | Managed Rules + OWASP (APPROVED, P-09) |
| Rate Limit | Edge rate limit + `/oauth/token`, login (APPROVED, P-09) |
| Bot Management | ON (APPROVED, P-09) |
| Always Use HTTPS | ON |
| HSTS | ON setelah verifikasi |
| Access | Path `/admin/*` dan `/developer/*` pada host tunggal (APPROVED, P-09) |
| Origin protection | Firewall hanya Cloudflare IP / mTLS |

**Catatan:** Plan Cloudflare Pro dan fitur edge sudah disetujui (P-09). Verifikasi entitlement plan dilakukan saat implementasi berikutnya. mTLS origin masih pending P-11.

---

## 10. Firewall dan Port

| Port | Akses | Catatan |
|---|---|---|
| 22 | SSH | Restrict IP, key-only (rekomendasi) |
| 80 | Cloudflare | Redirect ke 443 |
| 443 | Cloudflare | Aplikasi |
| 3306 | Localhost | MySQL |
| 6379 | Localhost | Redis **future option** (belum disetujui) |
| 1433 | Existing MSSQL | **Ditutup dari internet** (P-02 APPROVED, opsi A); MSSQL tetap untuk akses lokal |
| 8080/8081/8090 | Existing apps | Tidak diubah |

UFW existing mengizinkan 22, 80, 443, 8090, 8081. Perubahan firewall memerlukan persetujuan implementasi berikutnya. Keputusan P-02 sudah menetapkan port 1433 **ditutup dari internet**; jangan menganggap paparan internet disetujui. Implementasi aturan firewall dilakukan di implementasi berikutnya.

---

## 11. TLS

- Ganti self-signed dengan **Cloudflare Origin CA** (APPROVED, P-10).
- Sertifikat hanya perlu mencakup host `api.example.com`; tidak perlu SAN/wildcard untuk `api.`, `admin.`, atau `developer.`.
- Full (Strict).
- HSTS setelah masa uji.
- Renewal mengikuti masa berlaku Cloudflare Origin CA (bukan certbot/Let's Encrypt).
- Simpan private key `600`.

---

## 12. Direktori dan User

Tiga path harus dibedakan:

| Kategori | Path | Isi | Status |
|---|---|---|---|
| Proyek/source | `/srv/example-app` | Repo, dokumentasi desain, source code | Ada (dokumentasi) |
| Release | `/var/www/example-app/releases/<YYYY-MM-DD-HHMM>` | Artefak rilis, vendor, build | Belum dibuat |
| Produksi | `/var/www/example-app/current` → symlink ke release | Webroot aktif: `current/public` | Belum dibuat |

```text
# PATH RANCANGAN — BELUM DIBUAT
/var/www/example-app/
├── current -> releases/2026-12-xx/
├── releases/
│   └── 2026-12-xx/
├── shared/
│   ├── .env
│   ├── storage/
│   └── oauth-keys/
└── ...
```

- User deploy: `deploy` (bukan root).
- User PHP-FPM: `example_app`.
- Permission:
  - `.env` 600.
  - `oauth-keys` 700, private key 600.
  - `storage` 750.
- Webroot hanya `public/`.
- Jangan menjalankan aplikasi produksi langsung dari `/srv/example-app`.
- `/srv/example-app` adalah area pengembangan/dokumentasi, bukan webroot.

---

## 13. Manual Release

Karena keputusan adalah **manual release**:

```text
1. Backup DB + config
2. Buat release baru: releases/YYYY-MM-DD-HHMM
3. Upload/clone kode
4. composer install --no-dev --optimize-autoloader
5. php artisan migrate --force (setelah approval)
6. php artisan config:cache / route:cache / view:cache
7. Symlink current -> release baru
8. Restart PHP-FPM pool + queue worker (setelah approval)
9. Smoke test
10. Jika gagal: symlink ke release sebelumnya
```

- Tidak ada CI/CD.
- Setiap release diberi tag Git.
- Rollback = symlink + restore DB jika perlu.
- **Contoh di atas adalah rancangan; belum dijalankan.**
- Backup sebelum migration wajib; migration hanya setelah approval.
- Path release: `/var/www/example-app/releases/<timestamp>`; path produksi: `/var/www/example-app/current/public`.

---

## 14. Service Operasional

| Service | Mekanisme |
|---|---|
| PHP-FPM | systemd `php8.5-fpm` |
| Queue | systemd `example-app-queue.service` |
| Scheduler | cron `php artisan schedule:run` |
| Redis | systemd `redis-server` — **hanya jika future option disetujui** |
| Nginx | systemd `nginx` |
| Backup | systemd timer / cron |
| Log rotation | logrotate |

### Contoh unit queue (rancangan — belum dibuat)

```ini
[Unit]
Description=PSAPI Queue Worker
After=network.target mysql.service

[Service]
User=psapi
Restart=always
RestartSec=5
ExecStart=/usr/bin/php8.5 /var/www/example-app/current/artisan queue:work --sleep=3 --tries=3 --max-time=3600 --memory=128
MemoryMax=192M

[Install]
WantedBy=multi-user.target
```

> Queue memakai database, bukan Redis. Jumlah worker 1 adalah **rekomendasi** (P-08), bukan keputusan final.

---

## 15. Monitoring dan Logging

- Health endpoint `/health` (DB, database cache, queue, disk). Redis **tidak** wajib; jika future Redis aktif, tambahkan cek opsional.
- Uptime monitor eksternal.
- Log Laravel + Nginx + PHP-FPM.
- Log rotation 14–30 hari.
- Alert:
  - 5xx rate.
  - 429 rate.
  - Queue backlog.
  - Disk > 80%.
  - Memory > 90%.
  - OOM killer.
- Audit log review berkala.

---

## 16. Kapasitas

Kondisi saat ini:
- 1 vCPU, 2.2 GiB RAM, swap 256 MiB (100% terpakai).
- MySQL ±335 MB, MSSQL ±318 MB, PHP-FPM existing ±250–400 MB.
- Platform baru tanpa Redis: perkiraan ±375–760 MB (lihat `RESOURCE_ESTIMATION.md`).

Mitigasi yang **diusulkan** (belum disetujui):
- Swap 4 GB (P-06).
- PHP-FPM max 4 worker (P-07).
- Queue 1 worker (P-08).
- Pindahkan OpenCode/tool development.
- Monitoring OOM.
- Redis **tidak** termasuk rencana awal.

Rekomendasi jangka panjang: 4 vCPU / 8 GB RAM. Kapasitas 2.2 GB dinilai tidak memadai untuk produksi tanpa mitigasi ketat, dan mitigasi tersebut tetap berisiko.

---

## 17. Backup Infrastruktur

- MySQL `psapi` harian.
- **Binlog** untuk RPO ≤ 15 menit; arsip binlog offsite ≤ 15 menit (jika disetujui, P-17).
- Konfigurasi Nginx/PHP/systemd.
- `.env` terenkripsi.
- OAuth keys terenkripsi.
- Offsite Cloudflare R2 + restic (setelah approval P-18).
- Retensi 7 harian / 4 mingguan / 12 bulanan.
- Verifikasi checksum harian; uji restore kuartalan.
- RPO/RTO adalah target, **belum tervalidasi**.

Detail: `BACKUP_ROLLBACK_PLAN.md`.

---

## 18. Perubahan yang Akan Dilakukan di implementasi berikutnya (Butuh Approval)

1. Tambah swap 4 GB (P-06).
2. Aktifkan/instal PHP-FPM 8.5 (APPROVED, P-03) + pool `example_app`.
3. **Opsional:** instal Redis + ekstensi PHP redis hanya jika disetujui (P-05).
4. Buat database `psapi` + user.
5. Tambah Nginx server block + TLS.
6. Buat direktori deploy + user.
7. Install restic + konfigurasi backup (P-18).
8. Konfigurasi Cloudflare (satu DNS record, WAF Managed Rules, Bot Management, edge rate limit, Access path policy `/admin/*` dan `/developer/*`) untuk `api.example.com` (P-01/P-09/P-13 APPROVED); verifikasi entitlement Pro saat implementasi.
9. Hardening SSH/fail2ban/auto update (rekomendasi).
10. Tutup MSSQL 1433 dari internet (P-02 APPROVED, opsi A).

**Belum ada yang dilakukan.** Setiap item memerlukan persetujuan eksplisit dan tidak otomatis termasuk tahap fondasi.

---

## 19. Yang Masih TBD

- ~~Domain final~~ — `api.example.com` (P-01 APPROVED).
- ~~Routing~~ — satu subdomain `api.example.com` + namespace route `/admin`, `/developer`, `/api/v1`, `/oauth` (P-13 APPROVED).
- ~~Cloudflare plan dan fitur WAF~~ — Pro + WAF Managed Rules, Bot Management, edge rate limit, Access (P-09 APPROVED); implementasi berikutnya.
- ~~Origin CA vs Let's Encrypt~~ — Cloudflare Origin CA (P-10 APPROVED).
- ~~Paparan MSSQL~~ — ditutup dari internet (P-02 APPROVED); implementasi firewall pada tahap berikutnya.
- Provider email.
- Bucket R2 (P-18).
- Apakah staging environment diperlukan.
- Apakah mTLS origin digunakan (P-11).
- ~~OAuth library final~~ — `league/oauth2-server` (P-21 APPROVED); verifikasi kompatibilitas masih diperlukan.
- Redis dan kapasitas (P-05/P-06/P-07/P-08).
- Strategi rate limit database (P-14).
