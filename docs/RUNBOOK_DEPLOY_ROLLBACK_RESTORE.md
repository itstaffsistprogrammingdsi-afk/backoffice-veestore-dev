# Runbook Deploy, Rollback, dan Restore — Backoffice Vee Store

**Versi:** 1.0 — 21 Desember 2026  
**Cakupan:** aplikasi `backoffice-veestore-dev`, database operasional `pgsql`, database backoffice `immostore_backoffice`, aset upload, dan konfigurasi secret.  
**Catatan:** nilai RTO, RPO, jadwal backup, retensi, dan kontak persetujuan harus diisi/disahkan oleh pemilik layanan. Dokumen ini menyediakan prosedur minimum yang dapat dijalankan dan diuji.

## 1. Peran dan persetujuan

| Aktivitas | Pelaksana minimum | Persetujuan |
|---|---|---|
| Deploy aplikasi | DevOps/Backend | Tech lead + pemilik operasional |
| Menjalankan migration/seeder | Backend/DevOps | Tech lead; untuk DB bersama koordinasi pemilik POS/WMS/E-Commerce |
| Restore database | DBA/DevOps | Pemilik data + manajemen; insiden tercatat |
| Rollback aplikasi | DevOps | Tech lead |
| Rotasi kredensial | Pemilik sistem terkait | Manajemen/keamanan |

Kontak dan kanal eskalasi: **isi sebelum go-live** (nama, kanal, nomor, jam layanan).

## 2. Sebelum deploy

- [ ] Catat commit/rilis yang akan dipasang dan commit yang saat ini berjalan di produksi.
- [ ] Ambil backup/snapshot kedua database (`pgsql` dan `immostore_backoffice`) serta storage upload/`public/uploads`; verifikasi backup dapat dibaca.
- [ ] Verifikasi `.env` produksi: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` tersedia, `APP_URL` benar, kredensial DB dan layanan tidak memakai akun bersama pengembangan.
- [ ] Pastikan perubahan skema yang dibutuhkan sudah dikoordinasikan dan diuji di staging.
- [ ] Review `BackofficeSecurityPermissionSeeder` bersama pemilik bisnis; ingat seeder role utama dapat menyinkronkan ulang izin, sedangkan `BackofficeSecurityPermissionSeeder` hanya menambah.
- [ ] Siapkan rencana rollback dan seseorang yang dapat memutuskan rollback.

## 3. Langkah deploy

1. Aktifkan mode pemeliharaan bila diperlukan:

```bash
php artisan down --render=errors::503
```

2. Ambil rilis dan pasang dependency:

```bash
git fetch --all
git checkout <commit-rilis>
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build:vite
```

3. Jalankan migration hanya bila sudah disetujui dan diuji:

```bash
php artisan migrate --force
```

4. Jalankan seeder izin aditif untuk rilis keamanan 21 Desember 2026:

```bash
php artisan db:seed --class=BackofficeSecurityPermissionSeeder --force
```

5. Bersihkan/refresh cache aplikasi:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

6. Nonaktifkan pemeliharaan dan lakukan smoke test:

```bash
php artisan up
```

### Smoke test minimum

- [ ] Login Superadmin berhasil; halaman laporan terbuka.
- [ ] Login pengguna non-otoritas: membuka `/management/role-permissions`, `/management/user-roles`, `/management/roles-backoffice`, atau `/master-data/users` tanpa izin menghasilkan `403`.
- [ ] Superadmin masih dapat membuka dan mengubah pengaturan role/user.
- [ ] Role yang berwenang dapat membuka menu ecommerce, settings, dan ekspor data customer setelah seeder izin dijalankan.
- [ ] Upload gambar JPG/PNG/WEBP berhasil; file tersimpan dengan ekstensi sesuai MIME. File bernama `.html`/`.svg` yang bukan gambar ditolak.
- [ ] `POST /login` lebih dari batas menampilkan `429`/pesan limit.
- [ ] Panggilan tool AI/`query_data` ke tabel `users` ditolak dan tidak mengembalikan baris.
- [ ] Job queue/ekspor laporan berjalan sesuai konfigurasi environment.
- [ ] Log aplikasi tidak menunjukkan error kritis setelah 15 menit pertama.

## 4. Rollback aplikasi

Rollback aplikasi hanya mengembalikan kode dan aset; **jangan** langsung menjalankan `migrate:rollback` pada database bersama tanpa persetujuan dan uji restore.

1. Aktifkan pemeliharaan.
2. Checkout commit produksi sebelumnya; jalankan `composer install --no-dev --optimize-autoloader` dan `npm ci && npm run build:vite`.
3. Jika rilis sudah menjalankan migration yang tidak kompatibel mundur, hentikan dan eskalasi ke DBA; pulihkan dari backup ke instance terisolasi lebih dulu.
4. Bersihkan cache dan jalankan smoke test.
5. Catat alasan rollback, waktu, commit, dan dampak.

Izin yang sudah ditambahkan seeder aditif dapat dibiarkan atau dinonaktifkan melalui menu Role Permissions setelah rollback; jangan hapus baris permission secara manual di database tanpa audit.

## 5. Backup dan restore

### Backup minimum

- Database operasional (`pgsql`) — jadwal dan retensi: **isi & sahkan**.
- Database backoffice (`immostore_backoffice`) — jadwal dan retensi: **isi & sahkan**.
- File upload publik/privat dan file `.env`/secret dikelola di secret manager, bukan Git.
- Simpan backup di lokasi terpisah dari server aplikasi dan uji restore secara berkala.

### Prosedur restore

1. Deklarasikan insiden, tentukan titik pemulihan (timestamp backup) dan persetujuan.
2. Siapkan database **instance terisolasi** untuk verifikasi restore.
3. Restore dump/snapshot ke instance tersebut menggunakan prosedur PostgreSQL yang disetujui DBA.
4. Validasi jumlah tabel, migrasi, data kunci (user, role, produk, stok, order), dan uji login pada instance staging yang mengarah ke restore.
5. Setelah disetujui, arahkan layanan ke database hasil restore atau lakukan restore produksi sesuai prosedur DBA.
6. Dokumentasikan RTO/RPO aktual, kehilangan data (jika ada), dan tindakan pencegahan.

Target awal yang perlu disepakati: RTO/RPO belum ditetapkan dalam repo; isi di sini setelah disetujui pemilik layanan.

## 6. Uji restore wajib

Sebelum go-live dan minimal berkala:

- [ ] Restore backup terakhir ke instance terisolasi berhasil.
- [ ] Aplikasi dapat login dan membaca data inti pada instance hasil restore.
- [ ] Catat waktu restore aktual dan selisih data terhadap titik backup.
- [ ] Simpan bukti hasil uji pada tiket perubahan.
