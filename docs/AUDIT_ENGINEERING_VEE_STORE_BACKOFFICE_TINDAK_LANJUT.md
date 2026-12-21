# Tindak lanjut audit engineering Vee Store — Backoffice

**Klasifikasi:** Rahasia internal  
**Sumber:** *Laporan Audit Engineering Ekosistem Vee Store*, CTO DSI, 20 Desember 2026, khususnya Lampiran D (hal. 46–54), serta temuan lintas aplikasi (hal. 2–11).  
**Basis audit:** `f112b66e74c8c7c2abd4fd5b676319bd38a576d6` (19 Desember 2026). HEAD lokal saat dokumen ini dibuat: `a779a367ab8d0bff61ddb9560ed07fc8de1864a1`. **Temuan belum diverifikasi ulang secara dinamis dan belum dinyatakan sudah diperbaiki.** Nomor baris di bawah merujuk pada laporan; cek kembali sebelum mengubah kode.

Dokumen ini adalah **daftar kerja untuk repo `backoffice-veestore-dev`**, bukan salinan lengkap laporan 65 halaman atau bukti kondisi produksi. Temuan untuk repo lain disajikan hanya bila ada ketergantungan lintas aplikasi. Jangan menjalankan test pada database bersama/produksi: laporan menyebut test saat ini bergantung pada PostgreSQL berisi data asli dan konfigurasi test tidak memaksa DB terpisah.

## Tindakan segera di luar repo ini

- [ ] **K1 lintas aplikasi — pemilik WMS/operasional:** rotasi password superadmin production yang tertulis di seeder `immo-warehouse`, cabut sesi/token terkait, periksa log akses, dan pastikan `db:seed` destruktif tidak dijalankan di DB bersama. Menghapus password dari kode saja tidak cukup karena ada di riwayat Git. **Jangan tulis password baru ke dokumen/tiket.**
- [ ] Konfirmasi akun/role yang telah mendapat hak Superadmin secara tidak sah, dengan koordinasi pemilik identitas dan audit log. Tabel `users` dipakai bersama oleh Backoffice, POS, WMS, dan e-commerce.
- [ ] Pastikan versi/branch yang benar-benar berjalan di produksi sebelum menyebut sebuah celah telah tertutup. Laporan hanya mengaudit kode secara statis; konfigurasi produksi tidak diperiksa.

## Daftar perbaikan Backoffice

Status awal seluruh butir: **belum diverifikasi / belum ditutup**. Gunakan satu PR atau rangkaian PR kecil per kelompok risiko, sertakan pengujian negatif, dan mintakan review dari pemilik domain.

### P0 — tutup akses tidak sah lebih dulu

#### BO-01 · Critical · Manajemen role/permission tanpa otorisasi (K2; Lampiran D C1)

- **Lokasi:** `routes/web.php:187,599-609`; `app/Http/Controllers/Management/BackofficeRoleController.php`, `UserRoleController.php`, `RolePermissionController.php`.
- **Masalah:** route management berada dalam grup `auth` tanpa pembatasan khusus. Pengguna backoffice biasa dapat mengubah role/permission, termasuk memberi dirinya Superadmin; `Gate::before` kemudian memberi akses penuh.
- **Perbaikan:** sepakati matriks izin bersama pemilik bisnis; batasi seluruh endpoint role/permission pada route **dan** aksi sensitif di controller/policy. Jangan hanya menyembunyikan menu. Cegah pemberian role yang melampaui kewenangan pelaku, termasuk perubahan terhadap akun sendiri. Audit penugasan role yang sudah ada.
- **Selesai bila:** user dengan akses backoffice minimal mendapat `403` untuk baca/ubah role dan permission; admin yang sah dapat menjalankan tugasnya; upaya self-escalation ditolak dan tercatat.

#### BO-02 · Critical · Manajemen user tanpa otorisasi (K2; Lampiran D C2)

- **Lokasi:** `routes/web.php:546-549`; `app/Http/Controllers/MasterData/UserManageController.php:80-139`.
- **Masalah:** route buat/ubah/hapus user hanya memerlukan login; `update()` menerima `password` dan `backoffice_access`. Karena tabel `users` dipakai lintas aplikasi, perubahan akun di sini berdampak juga ke POS/WMS/e-commerce.
- **Perbaikan:** wajibkan izin terpisah untuk melihat, membuat, mengubah akses, reset password, dan menonaktifkan user. Lindungi target ber-privilege lebih tinggi dan akun lintas aplikasi; tentukan satu pemilik manajemen identitas. Tinjau syarat password minimal 6 karakter dan prosedur reset.
- **Selesai bila:** user biasa tidak dapat membuat user atau mengubah password/akses siapa pun (`403`), termasuk dengan request langsung; admin yang sah dibatasi sesuai cakupan target dan aksinya; tes mencakup akun Superadmin dan akun aplikasi lain.

#### BO-03 · High · Asisten AI berpotensi mengungkap hash password (K12; Lampiran D C3)

- **Lokasi:** `app/Ai/Mcp/Tools/QueryDataTool.php:174-213`; `config/assistant.php:107-130`.
- **Masalah:** pencocokan tabel `users` lewat regex dapat dilewati dengan bentuk SQL seperti `FROM ONLY users` atau daftar tabel dipisahkan koma. Redaksi hanya melihat nama kolom hasil sehingga alias dapat menyembunyikan `password`. Ini **terbukti secara statis**, bukan pengujian DB/LLM.
- **Perbaikan:** segera blokir akses `users`/kolom sensitif pada tool query. Untuk kontrol permanen, gunakan kredensial DB read-only dengan hak `GRANT` terbatas pada tabel/kolom yang memang boleh dibaca; jangan jadikan regex atau redaksi alias sebagai satu-satunya batas keamanan.
- **Selesai bila:** semua bentuk query ke hash/credential ditolak pada level DB atau tool, termasuk alias dan `ONLY`; tes mencakup variasi sintaks dan peran tanpa izin data karyawan.

#### BO-04 · High · Login tanpa batas percobaan (K11; Lampiran D C5)

- **Lokasi:** `routes/web.php:167-170`; `app/Http/Controllers/Auth/AuthController.php:41-107`.
- **Masalah:** `POST /login` tanpa throttle atau `RateLimiter` khusus. Berbeda dari WMS/POS, login Backoffice menurut audit belum dibatasi.
- **Perbaikan:** batasi percobaan berdasarkan kombinasi identitas akun dan IP, perhatikan proxy tepercaya serta pesan error yang tidak membocorkan keberadaan akun; pertimbangkan MFA untuk admin.
- **Selesai bila:** percobaan beruntun mencapai `429`/lockout sesuai kebijakan, login normal tetap berfungsi, dan tes mencakup reset jendela pembatasan.

#### BO-05 · Medium · Izin route tidak sesuai aksi (Lampiran D C6)

- **Lokasi:** `routes/web.php:368-372` (`PUT` order menggunakan izin `view ecommerce-orders`), `:933-938` (ekspor customer), `:311-313` (pengaturan poin).
- **Masalah:** izin baca dapat dipakai mengubah order; route ekspor data pelanggan dan ubah aturan poin tidak punya izin khusus menurut audit.
- **Perbaikan:** inventarisasi seluruh route mutasi dan ekspor, pasang izin *write/export* sesuai aksi, lalu cek controller. Bedakan izin baca data dan ekspor data pribadi.
- **Selesai bila:** akun hanya-baca tidak dapat melakukan `PUT` order, mengubah poin, atau mengekspor data pelanggan; akun berizin tetap dapat melakukannya.

### P1 — keamanan input dan dependency

#### BO-06 · Medium · Ekstensi upload berasal dari nama kiriman klien (Lampiran D C4)

- **Lokasi:** `app/Http/Controllers/MasterData/EcommerceBannerController.php:488-506`, `StoreController.php:776-793`, `ProductController.php:481-483`; `app/Domain/Catalog/Support/BrandLogoStorage.php:12-26` (pastikan path sebenarnya saat mengedit).
- **Masalah:** file disimpan di `public/` dengan ekstensi dari `getClientOriginalExtension()` walaupun validasi `mimes` mengecek isi file. Skenario XSS dengan file polyglot **belum diuji runtime** dan bergantung konfigurasi web server.
- **Perbaikan:** tentukan ekstensi dari tipe yang dideteksi server, gunakan nama acak, batasi ekstensi yang diizinkan, dan evaluasi lokasi penyimpanan serta header saat file disajikan.
- **Selesai bila:** nama klien `*.html`/`*.svg` pada file yang berpura-pura sebagai gambar tidak pernah menghasilkan aset publik dengan ekstensi aktif; upload gambar sah masih berhasil.

#### BO-07 · High/Medium · Dependency rentan dan versi tidak selaras (K16; Lampiran D C7)

- **Lokasi:** `composer.lock`, `package.json`, `package-lock.json`, `.github/workflows/ui-quality.yml`.
- **Masalah menurut audit:** Laravel 13.40.0 dan sejumlah Symfony memiliki advisory; axios 1.4.0 tidak memenuhi kebutuhan Inertia (`^1.15.2`), sementara Vite dan rantai Mix lama menambah advisory tooling. Angka Composer di PDF berasal dari pencocokan API Packagist **perkiraan**, bukan `composer audit` resmi.
- **Perbaikan:** jalankan `composer audit` dan `npm audit --omit=dev` terkini; nilai keterjangkauan tiap advisory; update patch/minor yang kompatibel dan regenerasi lockfile; uji regresi. Tinjau pelepasan Mix bila build produksi sudah menggunakan Vite.
- **Selesai bila:** tidak ada advisory critical/high yang dapat dijangkau tanpa keputusan pengecualian tertulis, dependency tree valid (`npm ls`), build dan test lulus.

### P2 — pengaman regresi dan stabilitas

#### BO-08 · Test terisolasi dan CI yang benar-benar menguji (Lampiran D kategori 3/7)

- **Lokasi:** `phpunit.xml`, `tests/Concerns/InteractsWithBackofficeAdmin.php`, `.github/workflows/ui-quality.yml`, `phpstan.neon`.
- **Masalah:** workflow hanya menjalankan typecheck/build frontend dan lint PHP terbatas; tidak menjalankan test, PHPStan, maupun audit dependency. Test mengambil Superadmin dari DB berisi data asli dan tidak memaksa DB test terpisah.
- **Perbaikan berurutan:** (1) cegah test berjalan pada DB bersama/produksi; (2) siapkan skema dan fixture PostgreSQL test terisolasi tanpa data pelanggan asli; (3) tambahkan tes otorisasi BO-01–BO-05; (4) jalankan test, analisis statis, dan audit di CI setelah lingkungan siap. Tingkatkan cakupan Pint/PHPStan bertahap, bukan menonaktifkan pemeriksaan.
- **Selesai bila:** test dapat dijalankan dari checkout baru pada DB khusus test tanpa ketergantungan data asli, PR gagal saat tes otorisasi negatif gagal, dan perintah CI terdokumentasi.

#### BO-09 · Konsistensi transaksi penerimaan order cabang (dugaan Lampiran D)

- **Lokasi:** `app/Http/Controllers/Reports/OrderCabangController.php:274-334`; lihat juga `StockReservationService::completeStoreOrder`.
- **Masalah:** audit menduga validasi status dan baca detail di luar transaksi memungkinkan dua submit paralel. **Belum terbukti lewat uji konkurensi.**
- **Perbaikan:** uji paralel pada Postgres test, baru putuskan penggunaan lock header/status dan transaksi menyeluruh; pastikan cakupan per cabang sesuai kebijakan bisnis.
- **Selesai bila:** pemrosesan ulang/bersamaan tidak menggandakan penerimaan maupun stok, dan user cabang lain ditolak bila memang tidak berwenang.

#### BO-10 · Skema, dokumentasi, dan pekerjaan struktural

- **Lokasi:** `database/schema/pgsql-schema.sql` (dilaporkan kosong), `README.md`, `CHANGELOG.md`, `routes/web.php`, `app/Http/Controllers/Monitoring/`, `app/Http/Controllers/Reports/`.
- **Masalah:** skema DB operasional di luar repo; banyak `hasTable/hasColumn` runtime, controller dan halaman besar, dua build system, README/CHANGELOG template, tanpa runbook deploy/rollback/backup yang lengkap.
- **Perbaikan:** catat pemilik dan versi skema operasional; sediakan skema sanitasi untuk test; tulis langkah setup/deploy/rollback/restore; pecah kode setelah kontrol keamanan dan test utama tersedia. Jangan menyalin dump data produksi ke Git.
- **Selesai bila:** developer baru bisa menyiapkan lingkungan test dari dokumen, deploy/rollback punya prosedur yang diuji, dan perubahan skema terdeteksi sebelum rilis.

## Urutan kerja dan dependensi

| Tahap | Fokus | Bukti penutupan minimum |
| --- | --- | --- |
| Hari ini | Rotasi kredensial WMS K1 (di luar repo), koordinasi investigasi akses; siapkan pembatasan BO-01/BO-02 | Bukti rotasi di kanal rahasia, hasil audit role, PR otorisasi + tes negatif |
| 0–30 hari | BO-01 s.d. BO-07; inventarisasi seluruh route sensitif | Matriks hak akses disetujui, test `403` dan `429`, query sensitif tertutup, audit dependency diperbarui |
| 31–60 hari | BO-08/BO-09; CI dan DB test terisolasi | Test uang/stok/otorisasi dapat berjalan aman pada PR; uji submit paralel |
| 61–90 hari | BO-10; kurangi duplikasi dan rapikan dokumentasi | Runbook deploy/rollback/backup, pemilik skema, pengurangan risiko struktural terukur |

## Hal yang harus dikonfirmasi sebelum menutup temuan

1. SHA dan konfigurasi yang sedang berjalan di produksi, termasuk versi DB, proxy, dan hak akses DB tool AI.
2. Matriks role/permission yang disetujui, serta siapa pemilik tunggal perubahan akun `users` lintas aplikasi.
3. Apakah ada akses Superadmin, ekspor data pelanggan, atau query AI yang tidak sah di log historis.
4. Hasil `composer audit`, `npm audit`, test PHP, dan pengujian runtime setelah tersedia lingkungan terisolasi. PDF tidak menjalankan test PHP/PHPStan/Composer resmi.
5. Apakah dugaan race, scoping cabang, dan skenario upload polyglot dapat direproduksi pada staging aman; jangan menyamakannya dengan temuan yang sudah teruji runtime.

**Referensi silang:** `docs/architecture.md`, `docs/route-inventory.md`, `docs/UJI_KELAYAKAN_GO_LIVE_BACKOFFICE.md`, `docs/AUDIT_GAP_LAPORAN_EKOSISTEM_RETAIL.md`. Perbaikan untuk Web, Warehouse, POS, dan Purchase tetap perlu ditangani di repo masing-masing sesuai laporan sumber.
