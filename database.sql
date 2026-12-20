-- Basis data: db_laundry
-- Studi Kasus 2: Laundry (UAS Praktikum Pemrograman API - PMI 1326)
-- Catatan: Setelah mengimpor file ini di phpMyAdmin, jalankan
-- http://localhost/uas_laundry/setup_petugas.php satu kali untuk membuat
-- 4 akun petugas (menggunakan password_hash asli PHP) dan 5 pesanan contoh.

CREATE DATABASE IF NOT EXISTS db_laundry
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_laundry;

CREATE TABLE IF NOT EXISTS petugas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pelanggan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  no_hp VARCHAR(20) NOT NULL UNIQUE,
  alamat TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pelanggan_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pesanan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pelanggan_id INT NOT NULL,
  petugas_id INT NOT NULL,
  berat_kg DECIMAL(6,2) NOT NULL,
  paket ENUM('reguler', 'kilat') NOT NULL DEFAULT 'reguler',
  catatan TEXT NULL,
  kategori ENUM('biasa', 'noda', 'rawan_luntur') NOT NULL DEFAULT 'biasa',
  saran_penanganan VARCHAR(255) NULL,
  sumber_kategori ENUM('ai', 'manual') NOT NULL DEFAULT 'manual',
  status ENUM('diterima', 'dicuci', 'disetrika', 'siap', 'diambil', 'batal') NOT NULL DEFAULT 'diterima',
  waktu_masuk DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pesanan_pelanggan
    FOREIGN KEY (pelanggan_id) REFERENCES pelanggan(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_pesanan_petugas
    FOREIGN KEY (petugas_id) REFERENCES petugas(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  KEY idx_pesanan_kerja (status, paket, waktu_masuk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Data contoh pelanggan (memuat 2 pelanggan bernama "Dewi" dengan nomor HP berbeda)
INSERT IGNORE INTO pelanggan (nama, no_hp, alamat) VALUES
  ('Dewi Sari', '081234567890', 'Jl. Zainal Abidin Pagar Alam No. 12, Bandar Lampung'),
  ('Dewi Lestari', '081298765432', 'Jl. Teuku Umar Gang Melati No. 8, Kedaton'),
  ('Budi Santoso', '085211223344', 'Jl. Pramuka No. 27, Rajabasa'),
  ('Rina Wati', '081377889900', 'Jl. Imam Bonjol No. 45, Langkapura');
