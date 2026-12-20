# Sistem Pencatatan Laundry (UAS Praktikum Pemrograman API — PMI 1326)

- **Studi Kasus:** 2 — Laundry (`NIM 25781101`)
- **Teknologi:** PHP (PDO + cURL), MySQL, HTML/CSS/JavaScript murni
- **Integrasi AI:** OmniRoute (`https://omni.ib-center.com/v1/chat/completions`) khusus sisi server

## Cara Pasang & Menjalankan (XAMPP / Laragon)

1. **Ekstrak folder `uas_laundry`** ke direktori web server Anda:
   - XAMPP: `C:\xampp\htdocs\uas_laundry`
   - Laragon: `C:\laragon\www\uas_laundry`
2. **Nyalakan Apache dan MySQL** pada XAMPP / Laragon.
3. **Pastikan ekstensi PHP `curl` dan `pdo_mysql` aktif** di `php.ini` (bawaan XAMPP/Laragon biasanya sudah aktif).
4. **Impor basis data:**
   - Buka `http://localhost/phpmyadmin`
   - Klik tab **Import** → pilih file `database.sql` → klik **Go**.
5. **Jalankan inisialisasi akun petugas (1 kali):**
   - Buka `http://localhost/uas_laundry/setup_petugas.php`
   - Skrip ini membuat 4 akun petugas dengan `password_hash()` asli PHP dan 5 pesanan contoh.
6. **Pasang konfigurasi OmniRoute (agar fitur AI aktif):**
   - Salin `config.example.php` menjadi **`config.php`**.
   - Isi `omni_api_key` dan `omni_model` sesuai yang diberikan di ruang ujian.
   - *(Jika kredensial MySQL Anda bukan `root` tanpa password, sesuaikan juga `db_user` / `db_pass` di `config.php`.)*
7. **Buka aplikasi:**
   - `http://localhost/uas_laundry/index.html`

## Akun Petugas Demo (4 Orang)

| Username | Nama | Kata Sandi Demo |
| :--- | :--- | :--- |
| `sri` | Bu Sri (Pemilik) | `laundry123` |
| `gea` | Gea (Kasir) | `laundry123` |
| `baki` | Baki (Kurir) | `laundry123` |
| `rani` | Rani (Petugas) | `laundry123` |

## Checklist Sebelum Pengumpulan

1. Pastikan file **`config.php`** (berisi API key asli) **TIDAK ikut dikumpulkan**.
2. File yang disertakan: `DAFTAR_KEBUTUHAN.md`, `DAFTAR_ENDPOINT.md`, `database.sql`, `config.example.php`, kode sumber PHP/HTML/CSS/JS.
3. Hapus `setup_petugas.php` bila aplikasi akan dipasang di server publik.

## 7 Skenario Uji Cepat Sebelum Demo

1. **Nomor HP duplikat:** Tambah pelanggan dengan `no_hp` `0812-3456-7890` → ditolak `409 DUPLIKAT_NO_HP` karena sudah dipakai Dewi Sari.
2. **Nama kembar:** Cari `Dewi` di halaman Pelanggan → Dewi Sari dan Dewi Lestari muncul lengkap dengan nomor HP dan alamat berbeda.
3. **Prioritas kilat:** Di Daftar Kerja, pesanan `kilat` milik Dewi Lestari tampil paling atas meski waktu masuknya lebih baru daripada pesanan reguler.
4. **Status diambil & batal:** Pesanan yang diubah menjadi `diambil` atau `batal` hilang dari Daftar Kerja aktif, namun tetap ada bila mencentang **Tampilkan diambil & batal** atau membuka **Riwayat** pelanggan.
5. **Ubah kategori AI:** Klik **Analisis Catatan (AI)** pada form Pesanan Baru → ubah dropdown kategori manual → badge otomatis berubah dari `AI` menjadi `Manual`.
6. **Fallback AI gagal:** Biarkan `config.php` kosong atau isi API key salah sementara → muncul peringatan fallback warna kuning, dan **pesanan tetap berhasil disimpan**.
7. **Keamanan login:** Buka `http://localhost/uas_laundry/api/pesanan.php` di browser sebelum login → mengembalikan HTTP `401 BELUM_LOGIN`.

## Peta Kode untuk Perubahan Kecil Saat Tanya Jawab

- **Aturan urutan daftar kerja (`kilat` di atas, waktu masuk):** `api/pesanan.php` bagian `ORDER BY (p.paket = 'kilat') DESC, p.waktu_masuk ASC, p.id ASC`.
- **Daftar status & kategori yang diperbolehkan:** `api/pesanan.php` variabel `$ALLOWED_PAKET`, `$ALLOWED_KATEGORI`, `$ALLOWED_STATUS`.
- **Prompt AI & filter larangan janji noda:** `api/ai_analisis.php` variabel `$systemPrompt` dan fungsi `sanitize_saran_tanpa_janji()` di `api/db.php`.
- **Normalisasi nomor HP unik:** fungsi `normalize_no_hp()` di `api/db.php`.
