# Changelog

## 2026-12-21

### Keamanan dan kontrol akses

- Menambahkan otorisasi eksplisit pada route dan controller manajemen role, permission, user, settings, order/rejection e-commerce, dan ekspor data customer.
- Membatasi perubahan role/hak akses oleh non-Superadmin, termasuk larangan self-escalation dan perubahan akun sendiri melalui manajemen user.
- Menambahkan rate limit login dan memperkuat validasi password akun baru/reset (minimal 8 karakter).
- Memperbaiki guard query AI: tabel `users` diblokir, deteksi tabel/kolom sensitif tidak mudah dilewati variasi sintaks SQL/alias.

### Upload, stok, dan dependency

- Ekstensi gambar upload ditentukan dari MIME server dengan allowlist JPG/PNG/WEBP.
- Menambahkan lock transaksi pada penerimaan order cabang untuk mencegah race condition.
- Memperbarui dependency PHP dan axios; audit produksi bersih.

### Testing dan dokumentasi

- Menambahkan guard database test dan konfigurasi database test terpisah di `phpunit.xml`.
- Menambahkan workflow CI kualitas PHP dan audit dependency frontend.
- Menambahkan runbook deploy/rollback/restore dan dokumentasi isolasi test; memperbarui README.
