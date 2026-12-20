# Daftar Endpoint API — Sistem Pencatatan Laundry

- **Base URL lokal:** `http://localhost/uas_laundry`
- **Format Data:** `application/json` (UTF-8)
- **Autentikasi:** PHP Session Cookie (`LAUNDRY_SESS`, HttpOnly, SameSite=Lax). Seluruh endpoint kecuali `POST /api/login.php` dan `POST /api/logout.php` mengembalikan HTTP `401` bila belum login.

## Ringkasan 10 Endpoint

| No | Metode | Alamat | Auth | Fungsi |
| :-: | :--- | :--- | :-: | :--- |
| 1 | `POST` | `/api/login.php` | Tidak | Login petugas & membuat sesi |
| 2 | `POST` | `/api/logout.php` | Tidak | Mengakhiri sesi login |
| 3 | `GET` | `/api/me.php` | Ya | Mengecek sesi petugas yang sedang aktif |
| 4 | `GET` | `/api/pelanggan.php?q=` | Ya | Daftar atau cari pelanggan lewat nama / no HP |
| 5 | `POST` | `/api/pelanggan.php` | Ya | Menambah pelanggan baru (`no_hp` unik, `alamat` wajib) |
| 6 | `GET` | `/api/pelanggan_detail.php?id={id}` | Ya | Detail pelanggan beserta seluruh riwayat pesanan |
| 7 | `GET` | `/api/pesanan.php` | Ya | Daftar kerja aktif (`kilat` teratas, waktu masuk `ASC`, tanpa `diambil`/`batal`) |
| 8 | `POST` | `/api/pesanan.php` | Ya | Menyimpan pesanan baru (hasil AI maupun manual) |
| 9 | `PATCH` | `/api/pesanan.php?id={id}` | Ya | Mengubah status (termasuk `batal`) dan/atau kategori manual |
| 10 | `POST` | `/api/ai_analisis.php` | Ya | Menganalisis catatan cucian melalui OmniRoute di sisi server |

---

## Detail Contoh Permintaan & Jawaban

### 1. `POST /api/login.php`
Mengautentikasi petugas laundry.

- **Request:**
```json
{
  "username": "sri",
  "password": "laundry123"
}
```
- **Response `200 OK`:**
```json
{
  "ok": true,
  "petugas": {
    "id": 1,
    "username": "sri",
    "nama_lengkap": "Bu Sri (Pemilik)"
  }
}
```
- **Response `401 Unauthorized`:**
```json
{
  "error": {
    "code": "LOGIN_GAGAL",
    "message": "Nama pengguna atau kata sandi salah."
  }
}
```

### 2. `POST /api/logout.php`
Menghapus sesi petugas aktif.

- **Request:** *(tanpa body)*
- **Response `200 OK`:**
```json
{
  "ok": true,
  "message": "Berhasil keluar dari aplikasi."
}
```

### 3. `GET /api/me.php`
Mengambil informasi petugas yang sedang login.

- **Request:** *(tanpa body)*
- **Response `200 OK`:**
```json
{
  "ok": true,
  "petugas": {
    "id": 1,
    "username": "sri",
    "nama_lengkap": "Bu Sri (Pemilik)"
  }
}
```
- **Response `401 Unauthorized`:**
```json
{
  "error": {
    "code": "BELUM_LOGIN",
    "message": "Silakan masuk terlebih dahulu menggunakan akun petugas."
  }
}
```

### 4. `GET /api/pelanggan.php?q=dewi`
Menampilkan seluruh pelanggan atau mencari berdasarkan nama atau nomor HP (parameter `q` opsional).

- **Response `200 OK`:**
```json
{
  "items": [
    {
      "id": 2,
      "nama": "Dewi Lestari",
      "no_hp": "081298765432",
      "alamat": "Jl. Teuku Umar Gang Melati No. 8, Kedaton",
      "created_at": "2026-12-20 09:00:00",
      "total_pesanan": 1
    },
    {
      "id": 1,
      "nama": "Dewi Sari",
      "no_hp": "081234567890",
      "alamat": "Jl. Zainal Abidin Pagar Alam No. 12, Bandar Lampung",
      "created_at": "2026-12-20 09:00:00",
      "total_pesanan": 2
    }
  ],
  "total": 2
}
```

### 5. `POST /api/pelanggan.php`
Menambah pelanggan baru. Nomor HP dinormalisasi (`+62`, spasi, dan tanda hubung diseragamkan menjadi awalan `0`) lalu dipastikan unik.

- **Request:**
```json
{
  "nama": "Dewi Anggraini",
  "no_hp": "0812-5555-6666",
  "alamat": "Jl. Kartini No. 19, Tanjung Karang"
}
```
- **Response `201 Created`:**
```json
{
  "id": 5,
  "nama": "Dewi Anggraini",
  "no_hp": "081255556666",
  "alamat": "Jl. Kartini No. 19, Tanjung Karang",
  "total_pesanan": 0
}
```
- **Response `409 Conflict` (nomor HP duplikat):**
```json
{
  "error": {
    "code": "DUPLIKAT_NO_HP",
    "message": "Nomor HP sudah terdaftar untuk pelanggan lain (Dewi Sari). Satu nomor HP hanya boleh untuk satu pelanggan."
  }
}
```

### 6. `GET /api/pelanggan_detail.php?id=1`
Mengambil detail satu pelanggan beserta seluruh riwayat pesanannya (termasuk yang berstatus `diambil` maupun `batal`).

- **Response `200 OK`:**
```json
{
  "pelanggan": {
    "id": 1,
    "nama": "Dewi Sari",
    "no_hp": "081234567890",
    "alamat": "Jl. Zainal Abidin Pagar Alam No. 12, Bandar Lampung",
    "created_at": "2026-12-20 09:00:00"
  },
  "riwayat": [
    {
      "id": 1,
      "waktu_masuk": "2026-12-20 11:00:00",
      "berat_kg": 4,
      "paket": "reguler",
      "catatan": "Pakaian harian campur, kaos dan celana kerja biasa.",
      "kategori": "biasa",
      "saran_penanganan": "Cuci reguler sesuai warna terang dan gelap.",
      "sumber_kategori": "manual",
      "status": "dicuci",
      "nama_petugas": "Bu Sri (Pemilik)"
    }
  ],
  "total_riwayat": 1
}
```
- **Response `404 Not Found`:**
```json
{
  "error": {
    "code": "TIDAK_DITEMUKAN",
    "message": "Pelanggan tidak ditemukan."
  }
}
```

### 7. `GET /api/pesanan.php`
Mengambil daftar kerja aktif. Paket `kilat` selalu tampil di urutan teratas, selebihnya urut `waktu_masuk ASC`. Status `diambil` dan `batal` otomatis disembunyikan.
Query opsional: `?semua=1` (tampilkan semua termasuk `diambil` dan `batal`), `?paket=kilat|reguler`, `?status=diterima|dicuci|disetrika|siap|diambil|batal`.

- **Response `200 OK`:**
```json
{
  "items": [
    {
      "id": 2,
      "pelanggan_id": 2,
      "petugas_id": 1,
      "nama_pelanggan": "Dewi Lestari",
      "no_hp": "081298765432",
      "alamat": "Jl. Teuku Umar Gang Melati No. 8, Kedaton",
      "nama_petugas": "Bu Sri (Pemilik)",
      "berat_kg": 2.5,
      "paket": "kilat",
      "catatan": "Kemeja putih kena kopi dan ada batik baru rawan luntur, jangan dicampur.",
      "kategori": "rawan_luntur",
      "saran_penanganan": "Pisahkan batik baru dari kemeja putih, cuci terpisah dengan air dingin. Hasil noda kopi bergantung kondisi kain.",
      "sumber_kategori": "ai",
      "status": "diterima",
      "waktu_masuk": "2026-12-20 14:30:00",
      "updated_at": "2026-12-20 14:30:00"
    }
  ],
  "total": 1,
  "ringkasan": {
    "aktif": 3,
    "kilat_aktif": 1,
    "siap_ambil": 0,
    "selesai_atau_batal": 2
  }
}
```

### 8. `POST /api/pesanan.php`
Menyimpan pesanan baru. `saran_penanganan` diperiksa ulang oleh server agar tidak memuat janji noda pasti hilang sebelum disimpan ke basis data.

- **Request:**
```json
{
  "pelanggan_id": 2,
  "berat_kg": 2.5,
  "paket": "kilat",
  "catatan": "Kemeja putih kena kopi dan batik baru luntur.",
  "kategori": "rawan_luntur",
  "saran_penanganan": "Pisahkan batik baru dan cuci dengan air dingin.",
  "sumber_kategori": "ai"
}
```
- **Response `201 Created`:**
```json
{
  "id": 6,
  "pelanggan_id": 2,
  "berat_kg": 2.5,
  "paket": "kilat",
  "catatan": "Kemeja putih kena kopi dan batik baru luntur.",
  "kategori": "rawan_luntur",
  "saran_penanganan": "Pisahkan batik baru dan cuci dengan air dingin.",
  "sumber_kategori": "ai",
  "saran_difilter": false,
  "status": "diterima"
}
```

### 9. `PATCH /api/pesanan.php?id=6`
Mengubah status pesanan (termasuk menandai `batal`) dan/atau mengganti kategori secara manual. Bila field `kategori` dikirim, `sumber_kategori` otomatis diubah menjadi `"manual"`.

- **Request:**
```json
{
  "status": "dicuci",
  "kategori": "noda"
}
```
- **Response `200 OK`:**
```json
{
  "id": 6,
  "pelanggan_id": 2,
  "petugas_id": 1,
  "berat_kg": 2.5,
  "paket": "kilat",
  "catatan": "Kemeja putih kena kopi dan batik baru luntur.",
  "kategori": "noda",
  "saran_penanganan": "Pisahkan batik baru dan cuci dengan air dingin.",
  "sumber_kategori": "manual",
  "status": "dicuci",
  "waktu_masuk": "2026-12-20 14:30:00",
  "updated_at": "2026-12-20 14:35:00"
}
```

### 10. `POST /api/ai_analisis.php`
Mengirim catatan cucian dari server PHP ke OmniRoute (`https://omni.ib-center.com/v1/chat/completions`), memvalidasi format JSON, memastikan kategori termasuk daftar yang sah, serta menyaring kalimat janji noda pasti hilang.

- **Request:**
```json
{
  "catatan": "Kemeja putih kena kopi terus ada batik baru lunturan jangan dicampur."
}
```
- **Response `200 OK`:**
```json
{
  "ai_berhasil": true,
  "kategori": "rawan_luntur",
  "saran_penanganan": "Pisahkan batik baru dari kemeja putih, cuci terpisah dengan air dingin. Hasil penanganan noda bergantung kondisi kain.",
  "filter_janji_diterapkan": false
}
```
- **Response `503 Service Unavailable` (AI gangguan / timeout / belum dikonfigurasi):**
```json
{
  "ai_berhasil": false,
  "error": {
    "code": "AI_GAGAL",
    "message": "Layanan AI sedang gangguan atau lambat. Pesanan tetap bisa disimpan dengan memilih kategori secara manual."
  }
}
```
