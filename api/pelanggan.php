<?php
require_once __DIR__ . '/auth_check.php';

$method = require_method(['GET', 'POST']);

try {
    $pdo = get_pdo();

    if ($method === 'GET') {
        $q = trim((string) (isset($_GET['q']) ? $_GET['q'] : ''));

        if ($q !== '') {
            $qHp = normalize_no_hp($q);
            $likeNama = '%' . $q . '%';
            $likeHp = '%' . ($qHp !== '' ? $qHp : $q) . '%';

            $sql = 'SELECT p.id, p.nama, p.no_hp, p.alamat, p.created_at,
                           COUNT(ps.id) AS total_pesanan
                    FROM pelanggan p
                    LEFT JOIN pesanan ps ON ps.pelanggan_id = p.id
                    WHERE p.nama LIKE ? OR p.no_hp LIKE ?
                    GROUP BY p.id, p.nama, p.no_hp, p.alamat, p.created_at
                    ORDER BY p.nama ASC, p.id ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$likeNama, $likeHp]);
        } else {
            $sql = 'SELECT p.id, p.nama, p.no_hp, p.alamat, p.created_at,
                           COUNT(ps.id) AS total_pesanan
                    FROM pelanggan p
                    LEFT JOIN pesanan ps ON ps.pelanggan_id = p.id
                    GROUP BY p.id, p.nama, p.no_hp, p.alamat, p.created_at
                    ORDER BY p.id DESC';
            $stmt = $pdo->query($sql);
        }

        $items = $stmt->fetchAll();
        foreach ($items as &$row) {
            $row['id'] = (int) $row['id'];
            $row['total_pesanan'] = (int) $row['total_pesanan'];
        }
        unset($row);

        json_response(['items' => $items, 'total' => count($items)], 200);
    }

    // POST: tambah pelanggan baru (1 no_hp hanya boleh 1 pelanggan, alamat wajib)
    $body = read_json_body();
    $nama = trim((string) (isset($body['nama']) ? $body['nama'] : ''));
    $noHpRaw = (string) (isset($body['no_hp']) ? $body['no_hp'] : '');
    $noHp = normalize_no_hp($noHpRaw);
    $alamat = trim((string) (isset($body['alamat']) ? $body['alamat'] : ''));

    $galat = [];
    if ($nama === '' || str_len($nama) < 2 || str_len($nama) > 100) {
        $galat[] = ['field' => 'nama', 'pesan' => 'Nama pelanggan wajib diisi (2-100 karakter).'];
    }
    if (!preg_match('/^[0-9]{8,15}$/', $noHp)) {
        $galat[] = ['field' => 'no_hp', 'pesan' => 'Nomor HP wajib berupa 8-15 digit angka yang valid.'];
    }
    if ($alamat === '' || str_len($alamat) < 5) {
        $galat[] = ['field' => 'alamat', 'pesan' => 'Alamat wajib diisi untuk keperluan pengantaran.'];
    }
    if (!empty($galat)) {
        error_response('VALIDASI_GAGAL', $galat[0]['pesan'], 422, ['rincian' => $galat]);
    }

    $stmtCek = $pdo->prepare('SELECT id, nama FROM pelanggan WHERE no_hp = ? LIMIT 1');
    $stmtCek->execute([$noHp]);
    $existing = $stmtCek->fetch();
    if ($existing) {
        error_response(
            'DUPLIKAT_NO_HP',
            'Nomor HP sudah terdaftar untuk pelanggan lain (' . $existing['nama'] . '). Satu nomor HP hanya boleh untuk satu pelanggan.',
            409
        );
    }

    $stmtIns = $pdo->prepare('INSERT INTO pelanggan (nama, no_hp, alamat) VALUES (?, ?, ?)');
    $stmtIns->execute([$nama, $noHp, $alamat]);
    $idBaru = (int) $pdo->lastInsertId();

    json_response([
        'id' => $idBaru,
        'nama' => $nama,
        'no_hp' => $noHp,
        'alamat' => $alamat,
        'total_pesanan' => 0,
    ], 201);
} catch (PDOException $e) {
    if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
        error_response('DUPLIKAT_NO_HP', 'Nomor HP sudah terdaftar untuk pelanggan lain.', 409);
    }
    error_response('SERVER_ERROR', 'Gagal mengakses data pelanggan.', 500);
} catch (Throwable $e) {
    error_response('SERVER_ERROR', 'Terjadi kesalahan pada server.', 500);
}
