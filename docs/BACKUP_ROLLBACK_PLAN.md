# BACKUP & ROLLBACK PLAN

**Project:** Public Secure API Platform  
**Phase:** 1 — System Design  
**Status:** Draft revisi — belum ada backup yang dikonfigurasi  
**Tanggal:** 2 Desember 2026

> **Peringatan:** Semua perintah di dokumen ini adalah **RANCANGAN** dan **BELUM dijalankan**. RPO/RTO adalah target yang **belum tervalidasi** melalui uji restore. Lihat `SYSTEM_ARCHITECTURE.md` (R-16/R-17, P-17/P-18).

---

## 1. Tujuan

Menjamin pemulihan data dan layanan setelah kegagalan, kesalahan deploy, atau insiden keamanan, dengan target RPO/RTO yang jelas.

---

## 2. Cakupan Backup

| Objek | Metode | Frekuensi | Retensi |
|---|---|---|---|
| MySQL `psapi` | `mysqldump --single-transaction --routines --triggers` | Harian | 7 harian, 4 mingguan, 12 bulanan |
| MySQL binlog | Binlog server | Berkelanjutan | 7–14 hari |
| Arsip binlog offsite | Kirim ke R2 via restic setiap ≤ 15 menit | Berkelanjutan | 7–14 hari |
| File aplikasi | Git tag + arsip release `/var/www/example-app/releases/` | Setiap release | 5 rilis |
| `.env` | Backup terenkripsi | Setiap perubahan | 3 versi |
| OAuth private key | Backup terenkripsi offline | Setiap rotasi | 2 generasi |
| Nginx config | Arsip terenkripsi | Setiap perubahan | 5 versi |
| PHP-FPM/systemd | Arsip terenkripsi | Setiap perubahan | 5 versi |
| Audit log | Arsip terkompresi | Mingguan | 90 hari (P-12 APPROVED) |
| Dokumentasi | Git | Setiap perubahan | Selamanya |

---

## 3. Target

| Metrik | Target | Status |
|---|---|---|
| RPO | ≤ 15 menit dengan binlog + arsip offsite ≤ 15 menit; ≤ 24 jam tanpa binlog | **Target — belum tervalidasi** |
| RTO | ≤ 2 jam | **Target — belum tervalidasi** |
| Uji restore | Kuartalan | Belum pernah dilakukan |
| Verifikasi backup | Harian (checksum) | Belum dijalankan |

### 3.1 Cara Mencapai RPO ≤ 15 Menit

RPO 15 menit **tidak** dicapai oleh `mysqldump` harian. Implementasi yang diperlukan:

1. Aktifkan MySQL binary log (`log_bin=ON`, `binlog_format=ROW`).
2. Set `binlog_expire_logs_seconds` sesuai retensi (mis. 7–14 hari).
3. Kirim segmen binlog ke penyimpanan offsite (R2) setiap **≤ 15 menit** (cron/systemd timer), bukan hanya harian.
4. Simpan juga snapshot full harian sebagai basis recovery.
5. Untuk point-in-time recovery: restore snapshot terakhir + replay binlog sampai waktu sebelum insiden.
6. Verifikasi bahwa file binlog terarsip benar-benar sampai (checksum + ukuran).
7. Uji restore + replay binlog ke database sementara secara berkala.

> Jika binlog atau pengiriman offsite tidak diaktifkan (P-17), RPO realistis adalah **≤ 24 jam**, bukan 15 menit. Target 15 menit hanya berlaku setelah implementasi dan uji berhasil.

### 3.2 Batas Target

- RPO/RTO belum diukur pada lingkungan nyata.
- Angka ini tidak boleh diklaim sebagai jaminan sampai ada bukti uji restore.

---

## 4. Strategi Penyimpanan

- **Lokal:** direktori backup terenkripsi, permission 700.
- **Offsite:** Cloudflare R2 (S3-compatible) + `restic`.
- **Enkripsi:** restic repository password + enkripsi tambahan.
- **Akses:** credential backup disimpan di secret manager, bukan Git.
- **Immutability:** object lock/versioning jika tersedia.
- **Lokasi:** region terpisah dari server.

### Rencana restic

> **RANCANGAN — BELUM DIJALANKAN.** Placeholder `<account>`/`<bucket>` belum ada.

```text
# RANCANGAN — jangan dijalankan tanpa approval
restic init --repo s3:https://<account>.r2.cloudflarestorage.com/<bucket>
restic backup /var/backups/example-app /var/www/example-app/shared/.env
restic forget --keep-daily 7 --keep-weekly 4 --keep-monthly 12 --prune
restic check
```

**Path yang benar:**
- Proyek/source: `/srv/example-app` (bukan target backup produksi).
- Release: `/var/www/example-app/releases/<timestamp>`.
- Produksi: `/var/www/example-app/current` (symlink) → `current/public` sebagai webroot.
- `.env` produksi: `/var/www/example-app/shared/.env`.

> Perintah di atas hanya rancangan; belum ada restic/R2 yang dikonfigurasi.

---

## 5. Prosedur Backup Harian

> **RANCANGAN — BELUM DIJALANKAN.**

1. Jalankan `mysqldump` ke file `.sql.gz`.
2. Arsipkan binlog terbaru ke offsite setiap ≤ 15 menit (timer terpisah).
3. Backup `.env` (terenkripsi).
4. Backup konfigurasi Nginx/PHP/systemd.
5. Hitung checksum SHA-256.
6. Upload ke R2 via restic.
7. Verifikasi snapshot dan checksum.
8. Catat status ke log.
9. Alert jika gagal.

### Contoh skrip (rancangan — belum dijalankan)

```bash
#!/usr/bin/env bash
set -euo pipefail

DATE=$(date +%F_%H%M)
BACKUP_DIR=/var/backups/example-app
mkdir -p "$BACKUP_DIR"

mysqldump --single-transaction --routines --triggers \
  --defaults-extra-file=/etc/example-app/backup.cnf \
  example_app | gzip > "$BACKUP_DIR/example_app_$DATE.sql.gz"

sha256sum "$BACKUP_DIR/example_app_$DATE.sql.gz" \
  > "$BACKUP_DIR/example_app_$DATE.sql.gz.sha256"

restic backup "$BACKUP_DIR" /var/www/example-app/shared/.env
restic forget --keep-daily 7 --keep-weekly 4 --keep-monthly 12 --prune
restic check
```

**Catatan:** file kredensial backup (`backup.cnf`) harus 600 dan tidak masuk Git.

### Contoh arsip binlog (rancangan — belum dijalankan)

```bash
#!/usr/bin/env bash
# RANCANGAN — belum dijalankan
set -euo pipefail

BINLOG_DIR=/var/lib/mysql
ARCHIVE=/var/backups/example-app/binlog
mkdir -p "$ARCHIVE"

# Salin binlog yang belum terarsip, lalu kirim ke offsite.
mysqlbinlog --read-from-remote-server --host=127.0.0.1 \
  --raw --stop-never-slave-server-id=9999 \
  --result-file="$ARCHIVE/" example_app-bin.000001

restic backup "$ARCHIVE"
sha256sum "$ARCHIVE"/*.0* > "$ARCHIVE/checksums.sha256"
```

> Implementasi final harus memakai user backup dengan hak `REPLICATION SLAVE`/`REPLICATION CLIENT` dan dijadwalkan ≤ 15 menit. Opsi `mysqlbinlog` harus diverifikasi pada MySQL 8.0.46. Belum ada konfigurasi yang dibuat.

---

## 6. Prosedur Restore

### 6.1 Restore Database

1. Hentikan traffic (maintenance mode).
2. Backup kondisi saat ini (jika memungkinkan).
3. Pilih snapshot.
4. Restore ke database sementara.
5. Validasi tabel dan jumlah baris.
6. Rename/swap database.
7. Jalankan migration jika perlu (approval).
8. Smoke test.
9. Aktifkan traffic.

```bash
# RANCANGAN — belum dijalankan
gunzip -c psapi_2026-12-02.sql.gz | mysql psapi
```

Verifikasi checksum sebelum restore:

```bash
sha256sum -c psapi_2026-12-02.sql.gz.sha256
```

### 6.2 Point-in-Time Recovery

1. Restore full backup terakhir.
2. Verifikasi checksum backup dan binlog.
3. Terapkan binlog sampai waktu sebelum insiden (`mysqlbinlog --stop-datetime=...`).
4. Validasi jumlah baris/tabel kunci.
5. Dokumentasikan waktu recovery aktual (untuk validasi RTO/RPO).
6. Uji aplikasi (smoke test).

### 6.3 Restore File/Config

1. Ambil release sebelumnya dari `releases/`.
2. Restore config dari arsip.
3. `nginx -t` sebelum reload.
4. Restart service (approval).

### 6.4 Restore Key

1. Ambil private key dari backup offline terenkripsi.
2. Pasang permission 600.
3. Verifikasi fingerprint.
4. Publikasikan JWKS yang sesuai.
5. Rotasi jika key dicurigai bocor.

---

## 7. Rollback Plan

### 7.1 Trigger

- Smoke test gagal.
- Error rate naik.
- Migrasi merusak data.
- Performa turun drastis.
- Insiden keamanan.

### 7.2 Rollback Code (Manual Release)

```text
1. Identifikasi release sebelumnya.
2. Symlink current -> release sebelumnya.
3. php artisan config:cache / route:cache / view:cache
4. Restart PHP-FPM pool + queue (approval).
5. Smoke test.
6. Monitor.
```

- Tidak menghapus release baru; simpan untuk investigasi.
- Catat di `maintenance_logs` + audit.

### 7.3 Rollback Migration

| Jenis | Tindakan |
|---|---|
| Reversible | `php artisan migrate:rollback --step=1` (approval) |
| Destruktif | Restore backup DB |
| Data besar | Expand/contract; rollback code dulu |

Aturan:
- Setiap migration harus punya `down()` yang aman atau strategi restore.
- Backup sebelum migrate.
- Uji di staging.

### 7.4 Rollback Konfigurasi

- Simpan versi sebelumnya dengan timestamp.
- `nginx -t` sebelum reload.
- Rollback PHP-FPM/systemd.
- Rollback Cloudflare rule via dashboard/API.

### 7.5 Rollback Key Rotation

- Aktifkan kembali public key lama di JWKS.
- Token yang ditandatangani key baru tetap valid jika key baru dipertahankan.
- Jika key baru bermasalah, revoke token baru dan terbitkan ulang.
- Jangan hapus key lama sebelum grace period.

### 7.6 Rollback Credential

- Secret lama tidak dapat dipulihkan (hanya hash).
- Terbitkan secret baru.
- Beri tahu client.
- Revoke secret yang bermasalah.
- Audit.

### 7.7 Rollback Client Revocation

- Revokasi bersifat final.
- Jika perlu, buat client baru dengan ID baru.
- Jangan mengaktifkan kembali client yang sudah revoked tanpa review keamanan.

---

## 8. Matriks Rollback

| Skenario | Data | Code | Config | Key | Waktu |
|---|---|---|---|---|---|
| Bug deploy | Tetap | Symlink | — | — | < 5 menit |
| Migration gagal | Restore | Symlink | — | — | 30–60 menit |
| Nginx error | Tetap | — | Restore | — | < 10 menit |
| Key bocor | Tetap | — | — | Rotasi | 30–60 menit |
| Secret bocor | Tetap | — | — | Rotasi client | 15–30 menit |
| Data korup | Restore/PITR | — | — | — | 1–2 jam |
| Insiden keamanan | Tergantung | Tergantung | Tergantung | Rotasi | 1–4 jam |

---

## 9. Pengujian

Setiap uji harus menghasilkan bukti (log, checksum, waktu):

1. Restore DB ke environment terpisah (bukan produksi).
2. Verifikasi checksum file backup dan binlog.
3. Replay binlog sampai titik waktu tertentu dan bandingkan data.
4. Uji rollback code (symlink ke release sebelumnya).
5. Uji rollback config dengan `nginx -t`.
6. Uji rotasi key dan JWKS.
7. Catat RTO aktual dan RPO yang tercapai.
8. Dokumentasikan hasil dan kegagalan.

**Jadwal:** kuartalan setelah backup diimplementasikan. **Belum pernah dilakukan.**

---

## 10. Dokumentasi dan Audit

- Setiap backup/restore dicatat.
- Setiap rollback dicatat di `maintenance_logs` + `audit_logs`.
- Simpan log minimal 90 hari.
- Review akses backup berkala.

---

## 11. Kondisi Saat Ini

- Belum ada backup database otomatis.
- Belum ada konfigurasi binlog untuk arsip offsite (status binlog perlu diverifikasi; P-17).
- Belum ada backup `.env` yang dikelola sebagai bagian dari platform.
- Belum ada restic/R2.
- Belum ada uji restore.
- Proyek desain ada di `/srv/example-app`; belum ada release/produksi di `/var/www/example-app`.

**Semua konfigurasi backup memerlukan persetujuan implementasi berikutnya.**

---

## 12. Yang Masih TBD

- Akun/bucket Cloudflare R2 (P-18).
- Kredensial restic.
- Apakah binlog diaktifkan dan retensinya (P-17).
- Scheduler cleanup retensi audit 90 hari (P-12 APPROVED).
- Lokasi backup offline untuk key.
- Jadwal maintenance window.
- Metode pengiriman binlog offsite (systemd timer vs cron vs replikasi).
