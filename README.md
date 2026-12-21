# ImmoStore Backoffice (Vee Store)

Aplikasi backoffice Laravel untuk operasional retail Vee Store: master data, stok gudang/toko, order dan retur cabang, e-commerce, promo/voucher, loyalty, monitoring, laporan, role/permission, audit, dan asisten AI.

## Stack

- PHP 8.4, Laravel 13
- PostgreSQL: database operasional bersama (`pgsql`) dan database backoffice (`immostore_backoffice`), serta koneksi POS (`pos`) untuk handoff tertentu.
- Inertia 3 + Vue 3 + TypeScript + Vite
- Spatie Permission, Laravel AI

## Persiapan lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
npm ci
npm run build:vite
php artisan serve
```

Sesuaikan kredensial database dan layanan pada `.env`. Jangan commit `.env` atau kredensial asli.

## Database dan seeder

- Skema inti operasional dimiliki bersama oleh POS, WMS, E-Commerce, dan Backoffice. File `database/schema/pgsql-schema.sql` di repo ini tidak berisi dump skema lengkap.
- Jalankan migration/seeder hanya pada environment yang dituju dan setelah backup. Jangan menjalankan `db:seed` destruktif pada database bersama/produksi.
- Setelah deploy perubahan izin Backoffice, jalankan seeder aditif:

```bash
php artisan db:seed --class=BackofficeSecurityPermissionSeeder
```

## Test

`phpunit.xml` memaksa database test terpisah:

- `DB_DATABASE=veestore_test`
- `IMS_BO_DB_DATABASE=veestore_bo_test`
- `POS_DB_DATABASE=veestore_pos_test`

`tests/TestCase.php` menolak test yang membutuhkan database apabila nama database tidak mengandung `test`. Feature test membutuhkan salinan skema/data yang sudah disanitasi pada database test tersebut; jangan arahkan ke database bersama/produksi.

```bash
php artisan test --testsuite=Unit
```

Lihat `docs/testing-isolation.md` untuk detail.

## Pemeriksaan kualitas

```bash
composer audit
composer analyse
composer lint
npm audit --omit=dev
npm run typecheck
npm run build:vite
```

## Dokumentasi

- `docs/architecture.md`
- `docs/erd.md`
- `docs/route-inventory.md`
- `docs/RUNBOOK_DEPLOY_ROLLBACK_RESTORE.md`
- `docs/testing-isolation.md`
- `docs/AUDIT_ENGINEERING_VEE_STORE_BACKOFFICE_REPORT_PERBAIKAN.md`
- `docs/AUDIT_GAP_LAPORAN_EKOSISTEM_RETAIL.md`
- `docs/UJI_KELAYAKAN_GO_LIVE_BACKOFFICE.md`
