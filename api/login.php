<?php
require_once __DIR__ . '/db.php';

require_method('POST');
start_app_session();

$body = read_json_body();
$username = trim((string) (isset($body['username']) ? $body['username'] : ''));
$password = (string) (isset($body['password']) ? $body['password'] : '');

if ($username === '' || $password === '') {
    error_response('VALIDASI_GAGAL', 'Nama pengguna dan kata sandi wajib diisi.', 422);
}

try {
    $pdo = get_pdo();
    $jumlahPetugas = (int) $pdo->query('SELECT COUNT(*) FROM petugas')->fetchColumn();
    if ($jumlahPetugas === 0) {
        error_response(
            'PETUGAS_BELUM_DISETUP',
            'Akun petugas belum tersedia. Jalankan setup_petugas.php satu kali terlebih dahulu.',
            503
        );
    }

    $stmt = $pdo->prepare('SELECT id, username, password_hash, nama_lengkap FROM petugas WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $petugas = $stmt->fetch();

    if (!$petugas || !password_verify($password, $petugas['password_hash'])) {
        error_response('LOGIN_GAGAL', 'Nama pengguna atau kata sandi salah.', 401);
    }

    session_regenerate_id(true);
    $_SESSION['petugas_id'] = (int) $petugas['id'];
    $_SESSION['username'] = $petugas['username'];
    $_SESSION['nama_lengkap'] = $petugas['nama_lengkap'];

    json_response([
        'ok' => true,
        'petugas' => [
            'id' => (int) $petugas['id'],
            'username' => $petugas['username'],
            'nama_lengkap' => $petugas['nama_lengkap'],
        ],
    ], 200);
} catch (Throwable $e) {
    error_response('SERVER_ERROR', 'Terjadi kesalahan saat memproses login.', 500);
}
