<?php
/**
 * Template konfigurasi server Laundry (PMI 1326 - Studi Kasus 2).
 *
 * Cara pakai:
 * 1. Salin file ini menjadi `config.php` di folder yang sama.
 * 2. Isi kredensial database MySQL (default XAMPP/Laragon: user root, pass kosong).
 * 3. Isi `omni_api_key` dan `omni_model` sesuai informasi di ruang ujian.
 *
 * PENTING: Jangan menaruh API key di JavaScript browser dan
 * JANGAN ikut mengumpulkan file `config.php` yang berisi API key asli.
 */
return [
    // Konfigurasi basis data MySQL
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'db_laundry',
    'db_user' => 'root',
    'db_pass' => '',

    // Konfigurasi OmniRoute (hanya dipakai di sisi server melalui PHP cURL)
    'omni_url' => 'https://omni.ib-center.com/v1/chat/completions',
    'omni_api_key' => 'ISI_API_KEY_DISINI',
    'omni_model' => 'ISI_NAMA_MODEL_DISINI',
    'omni_connect_timeout' => 5,
    'omni_timeout' => 12,
];
