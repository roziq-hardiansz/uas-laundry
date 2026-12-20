<?php
require_once __DIR__ . '/auth_check.php';

require_method('GET');

$idParam = isset($_GET['id']) ? trim((string) $_GET['id']) : '';
if ($idParam === '' || !ctype_digit($idParam) || (int) $idParam <= 0) {
    error_response('VALIDASI_GAGAL', 'Parameter id pelanggan harus berupa bilangan bulat positif.', 422);
}
$id = (int) $idParam;

try {
    $pdo = get_pdo();

    $stmtPl = $pdo->prepare('SELECT id, nama, no_hp, alamat, created_at FROM pelanggan WHERE id = ? LIMIT 1');
    $stmtPl->execute([$id]);
    $pelanggan = $stmtPl->fetch();

    if (!$pelanggan) {
        error_response('TIDAK_DITEMUKAN', 'Pelanggan tidak ditemukan.', 404);
    }
    $pelanggan['id'] = (int) $pelanggan['id'];

    // Riwayat mencakup seluruh pesanan pelanggan (termasuk diambil dan batal)
    $stmtRw = $pdo->prepare(
        'SELECT ps.id, ps.waktu_masuk, ps.berat_kg, ps.paket, ps.catatan,
                ps.kategori, ps.saran_penanganan, ps.sumber_kategori, ps.status,
                pt.nama_lengkap AS nama_petugas
         FROM pesanan ps
         JOIN petugas pt ON pt.id = ps.petugas_id
         WHERE ps.pelanggan_id = ?
         ORDER BY ps.waktu_masuk DESC, ps.id DESC'
    );
    $stmtRw->execute([$id]);
    $riwayat = $stmtRw->fetchAll();

    foreach ($riwayat as &$row) {
        $row['id'] = (int) $row['id'];
        $row['berat_kg'] = (float) $row['berat_kg'];
    }
    unset($row);

    json_response([
        'pelanggan' => $pelanggan,
        'riwayat' => $riwayat,
        'total_riwayat' => count($riwayat),
    ], 200);
} catch (Throwable $e) {
    error_response('SERVER_ERROR', 'Gagal memuat detail dan riwayat pelanggan.', 500);
}
