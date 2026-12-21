# Report Perbaikan Audit Engineering — Backoffice Vee Store

**Tanggal:** 21 Desember 2026  
**Repo:** `backoffice-veestore-dev`  
**Status:** Perbaikan kode selesai dan terverifikasi statis; verifikasi runtime berbasis database bersama belum dilakukan.

## Ringkasan yang sudah diperbaiki

| Temuan | Perbaikan | File utama |
|---|---|---|
| BO-01 Role/permission tanpa otorisasi | Route dan controller role/permission sekarang memakai izin eksplisit; hanya Superadmin yang boleh mengubah peran privileged; pengguna tidak dapat mengubah peran/hak akses sendiri; perubahan hak akses dibatasi pada izin yang dimiliki aktor. | `routes/web.php`, `BackofficeRoleController.php`, `UserRoleController.php`, `RolePermissionController.php`, `PrivilegedAccess.php` |
| BO-02 Manajemen user tanpa otorisasi | Izin view/create/update/delete user eksplisit; aktor non-Superadmin tidak dapat mengubah akun sendiri atau akun dengan hak lebih tinggi; hapus akun sendiri diblokir; password baru minimal 8 karakter. | `routes/web.php`, `UserManageController.php`, `PrivilegedAccess.php` |
| BO-03 Query AI berpotensi membocorkan hash password | Tabel `users` diblokir pada tool query/schema; deteksi tabel/kata kunci tidak lagi bergantung pada pola `FROM/JOIN` sederhana sehingga `ONLY`, schema-qualified, quoted identifier, dan comma join tertutup; kolom sensitif ditolak berdasarkan identifier SQL, termasuk jika diberi alias. | `QueryDataTool.php`, `config/assistant.php` |
| BO-04 Login tanpa rate limit | Named rate limiter `login` ditambahkan: 5 percobaan/menit per login+IP dan 20 percobaan/menit per IP; middleware dipasang pada `POST /login`. | `RouteServiceProvider.php`, `routes/web.php` |
| BO-05 Izin baca dipakai untuk aksi sensitif | `PUT` order/rejection ecommerce memakai izin `update ecommerce-orders`; ekspor data customer memakai izin khusus; seluruh halaman/aksi settings dan integrations memakai izin view/update; request validasi settings ikut memeriksa izin. | `routes/web.php`, `EcommerceOrderController.php`, `MonitoringDataCustomerController.php`, request settings, `IntegrationController.php` |
| BO-06 Ekstensi upload dari nama klien | Ekstensi file kini ditentukan dari MIME terdeteksi server dengan allowlist JPG/PNG/WEBP, bukan `getClientOriginalExtension()`. | `UploadedImageExtension.php`, `BrandLogoStorage.php`, `EcommerceBannerController.php`, `ProductController.php`, `ProductCategoryController.php`, `StoreController.php` |
| BO-07 Dependency rentan | `composer update` untuk paket terdampak berhasil; `composer audit` bersih. `axios` dinaikkan ke `^1.22.0`; `npm audit --omit=dev` bersih. | `composer.lock`, `package.json`, `package-lock.json` |
| BO-09 Race condition penerimaan order cabang | Validasi status, pembacaan order/detail, pengecekan qty, update, dan penyelesaian reservasi dipindahkan ke dalam satu transaksi dengan `lockForUpdate()`. | `OrderCabangController.php` |

## Bukti verifikasi

- `php -l` seluruh file PHP yang diubah: tidak ada syntax error.
- `vendor/bin/pint` pada file yang diubah: selesai.
- `vendor/bin/phpstan analyse` pada kelas inti yang diubah: **OK, no errors**.
- `php artisan route:list`: middleware izin baru terpasang pada route yang dituju.
- Pemeriksaan guard SQL via tinker: query ke `users` (termasuk variasi `ONLY` dan daftar tabel dipisah koma) ditolak; kolom `password` yang dialias ditolak; query produk biasa tetap lolos.
- `composer audit --format=summary`: **No security vulnerability advisories found.**
- `npm audit --omit=dev`: **0 vulnerabilities** pada dependency produksi.
- `npm run typecheck`: lulus.
- `npm run build:vite`: lulus.

## Langkah deploy yang wajib dilakukan

1. Jalankan seeder izin baru pada environment tujuan setelah review:
   `php artisan db:seed --class=BackofficeSecurityPermissionSeeder`
   Seeder ini hanya menambah izin baru dan melampirkan ke role terkait tanpa menghapus izin lama. Tanpa langkah ini, Superadmin tetap dapat mengakses karena bypass Gate, tetapi role operasional (Management/Marketing/Finance) dapat kehilangan akses ke menu yang kini diproteksi.
2. Review hasil pembagian izin default: `update ecommerce-orders` diberikan ke Marketing, Finance, Management; `export monitoring-data-customer` ke Marketing dan Management; izin settings ke Management; izin manajemen role/user hanya ke Superadmin. Sesuaikan melalui menu Role Permissions bila keputusan bisnis berbeda.
3. Audit file lama di `public/uploads/` untuk memastikan tidak ada file dengan ekstensi aktif yang diunggah sebelum perbaikan.
4. Rotasi kredensial WMS yang disebut pada temuan K1 di luar repo ini tetap wajib dan tidak dapat diselesaikan dari repo Backoffice.

## Lanjutan: isolasi test, CI, dan dokumentasi

- `phpunit.xml` memaksa database test terpisah (`veestore_test`, `veestore_bo_test`, `veestore_pos_test`).
- `tests/TestCase.php` menolak test fitur/database yang mengarah ke database dengan nama tanpa penanda `test`.
- Workflow `.github/workflows/quality.yml` ditambahkan: Composer audit, Pint, PHPStan, dan unit test. Workflow frontend ditambah `npm audit --omit=dev`.
- `composer lint` diperluas ke file yang diubah; `composer validate` lulus.
- `composer analyse` seluruh aplikasi: **OK, no errors**.
- `php artisan test --testsuite=Unit`: **29 passed (124 assertions)** lalu menjadi **31 passed** setelah test resolver ekstensi upload ditambahkan.
- Feature test terisolasi dijalankan pada cluster PostgreSQL sementara berisi skema saja (tanpa data produksi): otorisasi manajemen, rate limit login, guard query AI, MCP, dan halaman manajemen/auth lulus (**19 feature test terkait lulus**).
- Staging `https://next1.techfiqs.com/login` masih menyajikan build lama dari `main` `f112b66`; perubahan ini belum di-commit/di-deploy ke staging.
- Dokumentasi ditambahkan/diperbarui: `README.md`, `CHANGELOG.md`, `docs/testing-isolation.md`, dan `docs/RUNBOOK_DEPLOY_ROLLBACK_RESTORE.md`.

## Belum diselesaikan dalam perubahan ini

- Feature test end-to-end seluruh aplikasi belum dapat dijalankan karena skema/data operasional lengkap belum tersedia di repo; subset test keamanan/otorisasi sudah lulus di cluster PostgreSQL sementara. CI saat ini baru menjalankan unit test.
- Nilai RTO/RPO, jadwal backup, retensi, dan kontak eskalasi pada runbook masih perlu diisi dan disahkan pemilik layanan.
- Verifikasi runtime BO-09 (dua request bersamaan) membutuhkan staging PostgreSQL terisolasi.
- Sisa backlog struktural BO-10 (perapian controller besar dan duplikasi query) tetap perlu dikerjakan bertahap.
