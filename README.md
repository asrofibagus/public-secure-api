# Public Secure API Platform

Platform API publik yang aman untuk integrasi client, dengan admin dashboard, developer portal, OAuth 2.0, RBAC/scope, audit, dan business API yang configurable.

> **Status proyek:** tahap awal pengembangan. Fondasi Laravel, namespace route, desain migration, dan skeleton test sudah tersedia. Provisioning database, implementasi login/OAuth, dan deployment produksi **belum** dilakukan.

## Fitur yang Direncanakan

- API publik `/api/v1/*` dengan OAuth 2.0 Bearer JWT (stateless).
- Admin dashboard dengan session, CSRF, dan 2FA.
- Developer portal untuk pengelolaan client dan subscription.
- RBAC berbasis role, permission, dan scope.
- Audit trail dengan retensi terkonfigurasi.
- Business API yang configurable per tenant.

## Arsitektur

Satu host dengan pemisahan namespace path:

| Path | Fungsi | Autentikasi |
|---|---|---|
| `/api/v1/*` | Public Business API | OAuth Bearer JWT (stateless) |
| `/admin/*` | Admin dashboard | Session + CSRF + 2FA |
| `/developer/*` | Developer portal | Session + CSRF + email terverifikasi |
| `/oauth/*` | OAuth 2.0 | Client auth sesuai grant |
| `/.well-known/jwks.json` | Public signing keys | Publik |

## Persyaratan

- PHP **8.3+** (diuji pada PHP 8.5)
- Composer 2.x
- Node.js 20+ (untuk build asset)
- MySQL 8 (opsional untuk test; test memakai SQLite in-memory)

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Sesuaikan kredensial database pada `.env` bila ingin menjalankan aplikasi dengan MySQL.

> **Catatan:** migration belum dijalankan dan belum divalidasi terhadap database produksi. Jangan menjalankan `php artisan migrate` pada lingkungan produksi tanpa review.

## Menjalankan Test

```bash
php artisan test
```

Test menggunakan SQLite in-memory (lihat `phpunit.xml`), sehingga tidak memerlukan service database eksternal.

## Struktur Proyek

```text
app/            Kode aplikasi (controller, middleware, model, provider)
bootstrap/      Bootstrap aplikasi
config/         Konfigurasi Laravel
database/       Migration, factory, seeder
docs/           Dokumentasi desain
public/         Webroot
resources/      View, CSS, JavaScript
routes/         Definisi route per namespace
tests/          Test unit dan feature
```

## Dokumentasi

- [API Specification](docs/API_SPECIFICATION.md)
- [System Architecture](docs/SYSTEM_ARCHITECTURE.md)
- [Infrastructure Design](docs/INFRASTRUCTURE_DESIGN.md)
- [OAuth & JWT Design](docs/OAUTH_JWT_DESIGN.md)
- [RBAC & Scope Matrix](docs/RBAC_SCOPE_MATRIX.md)
- [Database Dictionary](docs/DATABASE_DICTIONARY.md)
- [Database ERD](docs/DATABASE_ERD.md)
- [Security Threat Model](docs/SECURITY_THREAT_MODEL.md)
- [Backup & Rollback Plan](docs/BACKUP_ROLLBACK_PLAN.md)
- [Resource Estimation](docs/RESOURCE_ESTIMATION.md)
- [Database Migration Design](docs/PHASE2_MIGRATION_DESIGN.md)

## Keamanan

Jangan membuka issue publik untuk kerentanan keamanan. Ikuti prosedur pada [SECURITY.md](SECURITY.md).

Jangan pernah meng-commit `.env`, kredensial, private key, atau dump database.

## Kontribusi

Lihat [CONTRIBUTING.md](CONTRIBUTING.md) dan [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).

## Lisensi

Dirilis di bawah lisensi MIT. Lihat [LICENSE](LICENSE).

Copyright (c) 2026 Asrofi Bagus Bakhtiar.
