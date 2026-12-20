# Daftar Kebutuhan Aplikasi — Sistem Pencatatan Laundry

- **Mata Kuliah:** PMI 1326 Pemrograman API (UAS Praktikum)
- **NIM:** 25781101
- **Studi Kasus:** Studi Kasus 2 — Laundry
- **Tanggal Penyusunan:** 20 Desember 2026

## 1. Masalah yang Diselesaikan

1. Nota kertas sering hilang, lecek, dan tulisannya tidak terbaca sehingga menimbulkan salah paham dengan pelanggan.
2. Terjadi kesalahan pengiriman cucian ke rumah pelanggan yang salah karena pencatatan nama kembar (empat pelanggan bernama Dewi) dan alamat yang tidak tercatat rapi.
3. Catatan khusus cucian dari pelanggan sering panjang dan terlewat dibaca oleh petugas saat mencuci.

## 2. Pengguna (Aktor)

- **Petugas Laundry (4 orang):** pemilik, kasir, kurir, dan petugas cuci. Seluruh petugas masuk ke aplikasi menggunakan nama pengguna dan kata sandi.
- **Pelanggan:** **tidak** menggunakan dan tidak memiliki akses login ke aplikasi.

## 3. Kebutuhan Fungsional Final (Keputusan Akhir)

| Kode | Kebutuhan | Keterangan / Aturan Bisnis |
| :--- | :--- | :--- |
| KF-01 | Login & Logout Petugas | Hanya 4 akun petugas. Autentikasi memakai username dan password (hash aman di DB). Aturan kata sandi dibuat praktis agar petugas tidak mudah lupa. |
| KF-02 | Kelola Data Pelanggan | Field wajib: `nama`, `no_hp`, dan `alamat`. Alamat wajib ada agar kurir tidak salah antar. |
| KF-03 | Identitas Unik Nomor HP | Satu nomor HP hanya boleh dimiliki **satu pelanggan** (tidak boleh duplikat; dinormalisasi dari spasi/tanda hubung/`+62`). |
| KF-04 | Pencarian Pelanggan | Pencarian pelanggan dapat dilakukan menggunakan **nama** maupun **nomor HP**. |
| KF-05 | Riwayat Pesanan Pelanggan | Saat data satu pelanggan dibuka, tampil seluruh riwayat pesanan: waktu masuk, paket, berat, kategori, catatan, dan status (termasuk `diambil` dan `batal`). |
| KF-06 | Pencatatan Pesanan Baru | Mencatat siapa pelanggannya, berat (kg), paket (`reguler` atau `kilat`), catatan cucian, kategori (`biasa`, `noda`, atau `rawan_luntur`), saran penanganan, dan status awal `diterima`. |
| KF-07 | Pengelolaan Status & Pembatalan | Pilihan status: `diterima`, `dicuci`, `disetrika`, `siap`, `diambil`, dan `batal`. Pembatalan **ditandai status `batal`**, bukan dihapus dari basis data. |
| KF-08 | Urutan Daftar Kerja Aktif | Pesanan paket **`kilat` selalu tampil paling atas**, selebihnya urut **waktu masuk paling awal** (`ASC`). |
| KF-09 | Penyaringan Daftar Kerja | Pesanan dengan status **`diambil`** atau **`batal`** **tidak tampil** pada daftar kerja aktif (tetap tersimpan untuk riwayat). |
| KF-10 | Klasifikasi Catatan dengan AI (OmniRoute) | AI membaca catatan cucian lalu mengusulkan kategori (`biasa`, `noda`, atau `rawan_luntur`) serta saran penanganan singkat. |
| KF-11 | Kontrol Manusia atas Kategori | Petugas **wajib bisa mengganti kategori** secara manual baik sebelum pesanan disimpan maupun setelah disimpan di daftar kerja. |
| KF-12 | Larangan Janji Berlebihan AI | AI dan saran penanganan yang disimpan **dilarang menjanjikan noda pasti/dijamin hilang** (dicegah melalui system prompt dan pemeriksaan server). |
| KF-13 | Fallback Saat AI Gangguan | Jika layanan AI gagal, lambat, atau belum dikonfigurasi, sistem menampilkan pesan pemberitahuan yang jelas dan **pesanan tetap bisa disimpan** dengan kategori pilihan manual petugas. |

## 4. Perubahan dari Usulan Awal Selama Percakapan

1. **Pengenalan pelanggan:** awalnya diusulkan cukup lewat nama karena hafal wajah → keputusan akhir wajib memakai **nomor HP unik**, sedangkan nama tetap bisa dipakai mencari.
2. **Urutan daftar kerja:** awalnya diusulkan siapa datang duluan dikerjakan duluan → keputusan akhir **paket `kilat` diletakkan paling atas**, sisanya baru urut waktu masuk.

## 5. Usulan yang Ditolak / Di Luar Cakupan

| Usulan | Alasan Ditolak |
| :--- | :--- |
| Poin member (10 kali cuci gratis 1 kali) | Ditolak pemilik karena margin keuntungan usaha masih tipis. |
| Peta pelacakan posisi motor kurir | Ditolak karena area pengantaran hanya satu kampung. |
| Portal / akun login pelanggan | Aplikasi hanya dipakai internal oleh 4 petugas laundry. |

## 6. Kebutuhan Keamanan Dasar & Teknis

1. Backend menggunakan PHP + MySQL (PDO prepared statements untuk mencegah SQL Injection).
2. Minimal 5 endpoint API (implementasi menyediakan 10 endpoint JSON).
3. Password petugas disimpan dalam bentuk hash menggunakan `password_hash()` dan diverifikasi dengan `password_verify()`.
4. Seluruh endpoint selain `login.php` dan `logout.php` mewajibkan sesi aktif (`401 Unauthorized` bila belum login).
5. API key OmniRoute hanya disimpan di file server (`config.php`, tidak dikumpulkan) dan tidak pernah ditaruh di JavaScript browser.
6. Keluaran AI divalidasi (parsing JSON, whitelist kategori, filter kalimat janji) sebelum dipakai maupun disimpan ke basis data.
7. Output di antarmuka HTML di-escape (`escapeHtml`) untuk mencegah XSS.
