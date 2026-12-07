# RESOURCE ESTIMATION

**Project:** Public Secure API Platform  
**Phase:** 1 — System Design  
**Basis:** Audit Phase 0 + desain infrastruktur  
**Status:** Draft revisi — estimasi, bukan keputusan  
**Tanggal:** 2 Desember 2026

> **Catatan status:** Angka adalah estimasi. Swap, worker count, Redis, dan upgrade kapasitas **belum disetujui** (P-05..P-08). PHP 8.5 dan Laravel 13 sudah APPROVED.

---

## 1. Ringkasan

VPS saat ini: **1 vCPU, 2.2 GiB RAM, swap 256 MiB, disk 40 GB (27 GB free)**.  
Kondisi: RAM terpakai ±1.5 GiB, swap **100% terpakai**, sisa RAM ±99 MiB.  
Kesimpulan: kapasitas **tidak cukup** untuk platform baru + Redis + queue + MSSQL + tiga aplikasi existing tanpa mitigasi ketat. Untuk tahap awal, Redis **tidak** termasuk; cache/queue memakai database.

---

## 2. Data Audit Phase 0

| Item | Nilai |
|---|---|
| OS | Ubuntu 24.04.5 LTS |
| CPU | 1 vCPU |
| RAM | 2.2 GiB |
| Swap | 256 MiB, used 256 MiB (100%) |
| Disk | 40 GB, used 11 GB (30%), free 27 GB |
| MySQL | 8.0.46, ±335 MB RSS |
| MSSQL | Active, ±318 MB RSS |
| Nginx | ±10 MB |
| PHP-FPM 8.5 existing | ±250–400 MB |
| OpenCode/dev tools | ±300–600 MB |
| Load average | 0.44 / 0.37 / 0.26 |
| Uptime | 10 hari 22 jam |

**Catatan:** angka RSS adalah perkiraan dari audit; penggunaan aktual dapat berubah.

---

## 3. Estimasi Platform Baru

| Komponen | RAM rendah | RAM tinggi | Catatan |
|---|---:|---:|---|
| PHP-FPM pool `psapi` (4 worker) | 160 MB | 300 MB | 40–75 MB/worker; 4 worker = rekomendasi |
| Queue worker (1) | 60 MB | 100 MB | `--memory=128`; 1 worker = rekomendasi |
| Scheduler | 30 MB | 60 MB | Periodik |
| MySQL tambahan | 100 MB | 200 MB | Buffer/query |
| Nginx (shared) | 5 MB | 10 MB | |
| Cache/queue DB | 20 MB | 40 MB | Tahap awal |
| Monitoring/log | 30 MB | 50 MB | |
| **Total tanpa Redis** | **±405 MB** | **±760 MB** | Sesuai keputusan awal |
| Redis (future option) | 50 MB | 192 MB | **Belum disetujui (P-05)** |
| **Total dengan Redis** | **±455 MB** | **±952 MB** | Hanya jika disetujui |

---

## 4. Proyeksi Total

| Skenario | Perkiraan RAM | Status |
|---|---:|---|
| Existing saja | ±1.5 GB | Swap penuh |
| Existing + platform tanpa Redis (rendah) | ±1.9 GB | Mendekati batas aman 2.2 GB |
| Existing + platform tanpa Redis (tinggi) | ±2.26 GB | **OOM risk** |
| Existing + platform + Redis (tinggi) | ±2.45 GB | **OOM** |
| Setelah pindahkan OpenCode (-300–600 MB) | ±1.3–2.1 GB | Masih mepet |
| Setelah upgrade 4 GB | ±2.26 GB | Aman |
| Setelah upgrade 8 GB | ±2.26–2.45 GB | Nyaman + Redis/queue |

**Batas aman:** sisakan minimal 20–25% RAM untuk page cache dan lonjakan. Angka ini belum divalidasi dengan pengukuran beban nyata.

---

## 5. Skenario Kapasitas

### Skenario A — Tetap 2.2 GB (kondisi saat ini)

Mitigasi yang **diusulkan** (belum disetujui):

- Swap (usulan 4 GB — P-06).
- PHP-FPM `max_children=4` (P-07).
- Queue 1 worker, `--memory=128` (P-08).
- Cache/queue database (disetujui).
- **Tanpa Redis** pada tahap awal.
- Pindahkan OpenCode/tool development.
- Matikan service yang tidak perlu.
- Monitoring OOM dan restart otomatis.

Risiko:
- OOM saat lonjakan.
- 1 vCPU bottleneck.
- Swap I/O lambat.
- Performa tidak stabil.

**Status:** dapat dijalankan untuk staging/uji terbatas, **tidak disarankan untuk produksi**. Semua mitigasi di atas masih memerlukan persetujuan.

### Skenario B — Upgrade 4 GB / 2 vCPU

- Aman untuk platform + queue tanpa MSSQL berat.
- Redis hanya jika disetujui (opsional).
- Disarankan jika MSSQL dipindah/dibatasi.
- Swap 2–4 GB (usulan).

### Skenario C — Upgrade 8 GB / 4 vCPU (rekomendasi)

- Aman untuk platform + queue + monitoring + Redis (jika disetujui).
- Ruang untuk pertumbuhan usage log.
- Swap 4 GB (usulan).
- Dapat memisahkan DB jika perlu.

### Skenario D — Pisahkan DB

- MySQL/MSSQL di server terpisah.
- VPS aplikasi 2 vCPU/4 GB.
- Keamanan dan performa lebih baik.

---

## 6. Disk

| Item | Estimasi |
|---|---|
| Kode + vendor | 200–400 MB |
| Database `psapi` awal | < 100 MB |
| Usage log 90 hari | 1–5 GB (tergantung traffic) |
| Audit log 90 hari | 500 MB–2 GB |
| Backup lokal | 2–10 GB |
| Log | 1–3 GB |
| **Total** | **±5–20 GB** |

Disk 27 GB free cukup untuk awal, tetapi retensi dan backup harus dipantau. Backup offsite wajib.

---

## 7. CPU

- 1 vCPU cukup untuk traffic rendah (< 50 req/s) tanpa kompresi berat.
- PHP-FPM 4 worker + MySQL + Redis + queue pada 1 vCPU akan contention.
- Rekomendasi minimal 2 vCPU untuk produksi; 4 vCPU untuk kenyamanan.

---

## 8. Bandwidth

- Response API kecil (JSON).
- Webhook dan upload dapat menambah.
- Cloudflare membantu cache/static.
- Monitoring bandwidth bulanan TBD.

---

## 9. Rekomendasi

1. **Jangka pendek:** mitigasi Skenario A (usulan, pending) + pindahkan OpenCode; tetap tanpa Redis.
2. **Sebelum produksi:** upgrade ke minimal 4 GB RAM / 2 vCPU; ideal 8 GB / 4 vCPU (pending).
3. **Redis:** hanya jika disetujui, ukuran menyesuaikan hasil ukur; monitoring eviction.
4. **Queue:** database dulu; Redis queue hanya setelah kapasitas cukup dan disetujui.
5. **Backup:** offsite R2 (pending), retensi ketat.
6. **Monitoring:** OOM, disk, 5xx, 429, queue backlog.
7. **Rate limit:** validasi beban database sebelum produksi; Redis adalah peningkatan, bukan syarat awal.

---

## 10. Tabel Keputusan

| Keputusan | Dampak Resource | Status |
|---|---|---|
| PHP 8.5 FPM | +160–300 MB | APPROVED (P-03) |
| Redis | +50–192 MB | Future option (P-05) |
| Queue database | +20–40 MB | Disetujui |
| Queue Redis | +50–100 MB | Future option |
| Admin/developer dashboard | +20–50 MB | Rekomendasi |
| Usage log 90 hari | +1–5 GB disk | Retensi 90 hari (P-12 APPROVED) |
| Backup lokal | +2–10 GB disk | Rekomendasi |

---

## 11. Yang Masih TBD

- Trafik aktual/estimasi request per hari.
- Ukuran payload rata-rata.
- Jumlah client aktif.
- Scheduler cleanup retensi audit 90 hari (P-12 APPROVED).
- Provider backup (P-18).
- ~~Paparan MSSQL~~ — ditutup dari internet (P-02 APPROVED); implementasi firewall di PHASE 2.
- Apakah staging diperlukan.
- Keputusan swap/FPM/queue/Redis (P-05..P-08).
- ~~OAuth library final~~ — `league/oauth2-server` (P-21 APPROVED); verifikasi kompatibilitas masih diperlukan.
