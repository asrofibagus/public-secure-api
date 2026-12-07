# Contributing

Terima kasih atas minat Anda untuk berkontribusi.

## Alur Kontribusi

1. Fork repository dan buat branch dari `main`.
2. Gunakan nama branch yang deskriptif, misalnya `feat/oauth-token-endpoint` atau `fix/session-cookie-path`.
3. Buat perubahan yang fokus dan mudah direview.
4. Jalankan test sebelum membuka pull request.
5. Buka pull request dengan deskripsi yang jelas.

## Standar Commit

Gunakan format Conventional Commits:

```text
<type>(<scope>): <ringkasan>

<body opsional>
```

Contoh tipe: `feat`, `fix`, `docs`, `refactor`, `test`, `chore`, `ci`.

## Menjalankan Test

```bash
composer install
php artisan test
```

Test menggunakan SQLite in-memory dan tidak memerlukan database eksternal.

## Checklist Pull Request

- [ ] Perubahan sesuai dengan lingkup yang dijelaskan.
- [ ] Test lulus (`php artisan test`).
- [ ] Tidak menambahkan secret, `.env`, private key, atau dump database.
- [ ] Tidak menambahkan informasi infrastruktur internal.
- [ ] Dokumentasi diperbarui bila perilaku berubah.
- [ ] Tidak ada whitespace atau file yang tidak relevan.

## Hal yang Tidak Boleh Di-commit

- `.env` dan turunannya.
- Kredensial, API key, token, private key, atau sertifikat.
- Dump database atau data pelanggan.
- Path, hostname, IP, atau domain internal.
- Catatan proses internal dan laporan operasional.

## Gaya Kode

Proyek menggunakan Laravel Pint. Jalankan:

```bash
./vendor/bin/pint
```

## Pertanyaan

Buka issue untuk pertanyaan umum. Untuk kerentanan keamanan, ikuti [SECURITY.md](SECURITY.md).
