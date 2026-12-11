-- ============================================================================
-- Database: perpustakaan
-- Project UAS Basis Data (KTI620111) - Sistem Informasi Perpustakaan
-- ============================================================================

CREATE DATABASE IF NOT EXISTS perpustakaan
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE perpustakaan;

-- 1. Tabel Kategori
CREATE TABLE IF NOT EXISTS kategori (
  id_kategori INT AUTO_INCREMENT PRIMARY KEY,
  nama_kategori VARCHAR(50) NOT NULL
);

-- 2. Tabel Buku
CREATE TABLE IF NOT EXISTS buku (
  id_buku INT AUTO_INCREMENT PRIMARY KEY,
  id_kategori INT NOT NULL,
  judul VARCHAR(150) NOT NULL,
  penulis VARCHAR(100) NOT NULL,
  tahun_terbit YEAR,
  stok INT NOT NULL DEFAULT 0,
  FOREIGN KEY (id_kategori) REFERENCES kategori(id_kategori)
);

-- 3. Tabel Anggota
CREATE TABLE IF NOT EXISTS anggota (
  id_anggota INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  alamat VARCHAR(150),
  no_hp VARCHAR(15)
);

-- 4. Tabel Peminjaman
CREATE TABLE IF NOT EXISTS peminjaman (
  id_peminjaman INT AUTO_INCREMENT PRIMARY KEY,
  id_anggota INT NOT NULL,
  tanggal_pinjam DATE NOT NULL,
  jatuh_tempo DATE NOT NULL,
  FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota)
);

-- 5. Tabel Detail Peminjaman
CREATE TABLE IF NOT EXISTS detail_peminjaman (
  id_detail INT AUTO_INCREMENT PRIMARY KEY,
  id_peminjaman INT NOT NULL,
  id_buku INT NOT NULL,
  FOREIGN KEY (id_peminjaman) REFERENCES peminjaman(id_peminjaman) ON DELETE CASCADE,
  FOREIGN KEY (id_buku) REFERENCES buku(id_buku)
);

-- 6. Tabel Pengembalian
CREATE TABLE IF NOT EXISTS pengembalian (
  id_pengembalian INT AUTO_INCREMENT PRIMARY KEY,
  id_detail INT NOT NULL UNIQUE,
  tanggal_kembali DATE NOT NULL,
  FOREIGN KEY (id_detail) REFERENCES detail_peminjaman(id_detail) ON DELETE CASCADE
);

-- 7. Tabel Denda
CREATE TABLE IF NOT EXISTS denda (
  id_denda INT AUTO_INCREMENT PRIMARY KEY,
  id_pengembalian INT NOT NULL UNIQUE,
  jumlah_denda INT NOT NULL,
  status_bayar ENUM('Belum','Lunas') NOT NULL DEFAULT 'Belum',
  FOREIGN KEY (id_pengembalian) REFERENCES pengembalian(id_pengembalian) ON DELETE CASCADE
);

-- Implementasi ALTER TABLE: menambah kolom email pada tabel anggota
ALTER TABLE anggota ADD COLUMN email VARCHAR(100);

-- Data Uji Awal (Minimal 10 record pada tabel utama)
INSERT INTO kategori (nama_kategori) VALUES
('Teknologi'),('Pendidikan'),('Fiksi'),('Sains'),('Sejarah'),
('Agama'),('Ekonomi'),('Bahasa'),('Matematika'),('Psikologi');

INSERT INTO buku (id_kategori,judul,penulis,tahun_terbit,stok) VALUES
(1,'Dasar Basis Data','Andi Saputra',2021,5),
(1,'Pemrograman Web PHP','Budi Raharjo',2022,4),
(2,'Strategi Pembelajaran','Sri Wahyuni',2020,3),
(3,'Senja di Pesisir','Dina Lestari',2019,2),
(4,'Pengantar Fisika','Rudi Hartono',2018,3),
(5,'Sejarah Nusantara','Agus Salim',2017,2),
(7,'Ekonomi Dasar','Maya Sari',2021,3),
(8,'Tata Bahasa Indonesia','Nur Aini',2020,4),
(9,'Statistika Terapan','Hendra Wijaya',2023,5),
(10,'Psikologi Belajar','Lina Marlina',2022,3);

INSERT INTO anggota (nama,alamat,no_hp) VALUES
('Ahmad Fauzi','Rajabasa','081200000001'),
('Bunga Citra','Kedaton','081200000002'),
('Chandra Putra','Sukarame','081200000003'),
('Dewi Anggraini','Way Halim','081200000004'),
('Eko Prasetyo','Kemiling','081200000005'),
('Fitri Handayani','Teluk Betung','081200000006'),
('Gilang Ramadhan','Tanjung Karang','081200000007'),
('Hana Safitri','Labuhan Ratu','081200000008'),
('Indra Gunawan','Sukabumi','081200000009'),
('Jihan Aulia','Panjang','081200000010');

INSERT INTO peminjaman (id_anggota,tanggal_pinjam,jatuh_tempo) VALUES
(1,'2026-10-01','2026-10-08'),(2,'2026-10-05','2026-10-12'),
(3,'2026-10-10','2026-10-17'),(4,'2026-10-15','2026-10-22'),
(5,'2026-10-20','2026-10-27'),(6,'2026-11-02','2026-11-09'),
(7,'2026-11-10','2026-11-17'),(8,'2026-11-25','2026-12-02'),
(9,'2026-12-05','2026-12-12'),(10,'2026-12-08','2026-12-15');

INSERT INTO detail_peminjaman (id_peminjaman,id_buku) VALUES
(1,1),(1,2),(2,3),(2,4),(3,1),(4,5),(5,6),(5,7),(6,2),(7,8),(8,1),(9,9),(10,10);

INSERT INTO pengembalian (id_detail,tanggal_kembali) VALUES
(1,'2026-10-07'),(2,'2026-10-08'),(3,'2026-10-15'),(4,'2026-10-15'),
(5,'2026-10-16'),(6,'2026-10-27'),(7,'2026-10-26'),(8,'2026-10-27'),
(9,'2026-11-11'),(10,'2026-11-21');

INSERT INTO denda (id_pengembalian,jumlah_denda,status_bayar) VALUES
(3,3000,'Lunas'),(4,3000,'Lunas'),(6,5000,'Belum'),(9,2000,'Lunas'),(10,4000,'Belum');
