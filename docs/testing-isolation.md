# Isolasi Database Test

Tanggal: 21 Desember 2026

## Prinsip

Test tidak boleh diarahkan ke database bersama/produksi (`pgsql`, `immostore_backoffice`, `pos`). Sejak perubahan ini:

1. `phpunit.xml` memaksa nama database test:
   - `DB_DATABASE=veestore_test`
   - `IMS_BO_DB_DATABASE=veestore_bo_test`
   - `POS_DB_DATABASE=veestore_pos_test`
2. `tests/TestCase.php` memeriksa nama database sebelum trait test berjalan. Test fitur (dan test unit yang memakai database) akan gagal cepat jika nama database tidak mengandung `test`.
3. CI `.github/workflows/quality.yml` menjalankan audit Composer, Pint, PHPStan, dan unit test tanpa database bersama.

## Menyiapkan lingkungan test lokal/staging

Buat tiga database PostgreSQL terpisah, misalnya:

```sql
CREATE DATABASE veestore_test;
CREATE DATABASE veestore_bo_test;
CREATE DATABASE veestore_pos_test;
```

Isi skema dan data uji yang sudah disanitasi. **Jangan** menyalin langsung dump data produksi tanpa proses sanitasi PII dan kredensial.

Untuk feature test yang memerlukan data seperti Superadmin dan tabel operasional, gunakan snapshot database test yang dikelola terpisah. Unit test dapat dijalankan tanpa database:

```bash
php artisan test --testsuite=Unit
```

Untuk feature test pada database test yang sudah disiapkan:

```bash
php artisan test --testsuite=Feature
```

## Batasan saat ini

- Skema inti operasional belum tersedia lengkap di migration repo (database dimiliki bersama POS/WMS/E-Commerce). Karena itu CI saat ini hanya menjalankan unit test; feature test end-to-end perlu environment staging dengan database test tersendiri sampai skema/snapshot test resmi tersedia.
- Jangan menghapus guard di `tests/TestCase.php` atau mengubah nama database test agar menunjuk database bersama.
