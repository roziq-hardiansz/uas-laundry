<?php
/**
 * Middleware pemeriksaan sesi login petugas.
 * Semua endpoint selain login.php dan logout.php wajib menyertakan file ini.
 */
require_once __DIR__ . '/db.php';

start_app_session();

if (empty($_SESSION['petugas_id'])) {
    error_response(
        'BELUM_LOGIN',
        'Silakan masuk terlebih dahulu menggunakan akun petugas.',
        401
    );
}
