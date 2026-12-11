# Sistem Informasi Perpustakaan (`perpustakaan`)

Aplikasi pengolahan data perpustakaan berbasis **PHP Native**, **MySQL/MariaDB**, dan **Bootstrap 5** untuk Project UAS Mata Kuliah Basis Data (`KTI620111`).

## Struktur Berkas
Semua berkas berada dalam satu folder (tanpa subfolder).
- `koneksi.php` — Konfigurasi koneksi MySQLi dan helper format tanggal/Rupiah/sorting.
- `database.sql` — Script SQL lengkap (7 tabel berelasi, `ALTER TABLE`, dan data uji).
- `header.php` & `footer.php` — Template antarmuka responsif berbasis Bootstrap 5.
- `style.css` & `app.js` — Styling dashboard, mode cetak laporan, dan interaksi form.
- `index.php` — Halaman Dashboard (statistik ringkas, peminjaman aktif, buku terpopuler, distribusi kategori).
- `kategori.php` — CRUD Kategori Buku + pencarian & pengurutan.
- `buku.php` — CRUD Data Buku + pencarian judul/penulis, filter kategori & stok, serta pengurutan.
- `anggota.php` — CRUD Data Anggota (termasuk kolom `email` hasil `ALTER TABLE`) + pencarian & pengurutan.
- `peminjaman.php` — Transaksi Peminjaman multi-buku (`peminjaman` + `detail_peminjaman`), pengurangan stok otomatis, detail transaksi, edit, dan hapus.
- `pengembalian.php` — Pencatatan pengembalian buku, penambahan stok otomatis, dan perhitungan denda otomatis (`Rp 1.000/hari`).
- `denda.php` — Pengelolaan tagihan denda (`Belum` / `Lunas`), pelunasan cepat, edit, dan hapus.
- `laporan.php` — Laporan & Rekapitulasi dengan filter tanggal, fungsi agregat SQL (`COUNT`, `SUM`, `AVG`, `MIN`, `MAX`), `JOIN`, `GROUP BY`, `ORDER BY`, dan tombol cetak.

## Cara Menjalankan di XAMPP
1. Salin folder `sistem-informasi-perpustakaan` ke dalam `C:\xampp\htdocs\`.
2. Jalankan **Apache** dan **MySQL** melalui XAMPP Control Panel.
3. Buka **phpMyAdmin** (`http://localhost/phpmyadmin`), lalu pastikan database `perpustakaan` sudah ada (atau impor file `database.sql`).
4. Jika port atau password MySQL/MariaDB berbeda dari default XAMPP (`root` tanpa password, port `3306`), sesuaikan konstanta di `koneksi.php`.
5. Buka browser dan akses `http://localhost/sistem-informasi-perpustakaan/`.
