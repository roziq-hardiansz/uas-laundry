<?php
require_once __DIR__ . '/auth_check.php';

require_method('GET');

json_response([
    'ok' => true,
    'petugas' => [
        'id' => (int) $_SESSION['petugas_id'],
        'username' => (string) $_SESSION['username'],
        'nama_lengkap' => (string) $_SESSION['nama_lengkap'],
    ],
], 200);
