<?php
require_once __DIR__ . '/auth_check.php';

$method = require_method(['GET', 'POST', 'PATCH', 'PUT']);

$ALLOWED_PAKET = ['reguler', 'kilat'];
$ALLOWED_KATEGORI = ['biasa', 'noda', 'rawan_luntur'];
$ALLOWED_STATUS = ['diterima', 'dicuci', 'disetrika', 'siap', 'diambil', 'batal'];
$ALLOWED_SUMBER = ['ai', 'manual'];

try {
    $pdo = get_pdo();

    // -----------------------------------------------------------------------
    // GET: Daftar kerja aktif (kilat paling atas, lalu waktu masuk paling awal)
    // Status "diambil" dan "batal" disembunyikan kecuali ?semua=1
    // -----------------------------------------------------------------------
    if ($method === 'GET') {
        $tampilSemua = (isset($_GET['semua']) && (string) $_GET['semua'] === '1');
        $filterPaket = isset($_GET['paket']) ? trim((string) $_GET['paket']) : '';
        $filterStatus = isset($_GET['status']) ? trim((string) $_GET['status']) : '';

        $where = [];
        $params = [];

        if (!$tampilSemua && $filterStatus === '') {
            $where[] = "p.status NOT IN ('diambil', 'batal')";
        }

        if ($filterPaket !== '') {
            if (!in_array($filterPaket, $ALLOWED_PAKET, true)) {
                error_response('VALIDASI_GAGAL', 'Filter paket hanya boleh reguler atau kilat.', 422);
            }
            $where[] = 'p.paket = ?';
            $params[] = $filterPaket;
        }

        if ($filterStatus !== '') {
            if (!in_array($filterStatus, $ALLOWED_STATUS, true)) {
                error_response('VALIDASI_GAGAL', 'Filter status tidak valid.', 422);
            }
            $where[] = 'p.status = ?';
            $params[] = $filterStatus;
        }

        $sql = 'SELECT p.id, p.pelanggan_id, p.petugas_id,
                       pl.nama AS nama_pelanggan, pl.no_hp, pl.alamat,
                       pt.nama_lengkap AS nama_petugas,
                       p.berat_kg, p.paket, p.catatan, p.kategori,
                       p.saran_penanganan, p.sumber_kategori, p.status,
                       p.waktu_masuk, p.updated_at
                FROM pesanan p
                JOIN pelanggan pl ON pl.id = p.pelanggan_id
                JOIN petugas pt ON pt.id = p.petugas_id';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        // Aturan urutan utama: KILAT di atas, selebihnya urut waktu masuk paling awal
        $sql .= " ORDER BY (p.paket = 'kilat') DESC, p.waktu_masuk ASC, p.id ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        foreach ($items as &$row) {
            $row['id'] = (int) $row['id'];
            $row['pelanggan_id'] = (int) $row['pelanggan_id'];
            $row['petugas_id'] = (int) $row['petugas_id'];
            $row['berat_kg'] = (float) $row['berat_kg'];
        }
        unset($row);

        // Ringkasan cepat untuk kartu statistik di halaman daftar kerja
        $statsRow = $pdo->query(
            "SELECT
                SUM(status NOT IN ('diambil', 'batal')) AS aktif,
                SUM(status NOT IN ('diambil', 'batal') AND paket = 'kilat') AS kilat_aktif,
                SUM(status = 'siap') AS siap_ambil,
                SUM(status IN ('diambil', 'batal')) AS selesai_atau_batal
             FROM pesanan"
        )->fetch();

        json_response([
            'items' => $items,
            'total' => count($items),
            'ringkasan' => [
                'aktif' => (int) (isset($statsRow['aktif']) ? $statsRow['aktif'] : 0),
                'kilat_aktif' => (int) (isset($statsRow['kilat_aktif']) ? $statsRow['kilat_aktif'] : 0),
                'siap_ambil' => (int) (isset($statsRow['siap_ambil']) ? $statsRow['siap_ambil'] : 0),
                'selesai_atau_batal' => (int) (isset($statsRow['selesai_atau_batal']) ? $statsRow['selesai_atau_batal'] : 0),
            ],
        ], 200);
    }

    // -----------------------------------------------------------------------
    // POST: Buat pesanan baru
    // -----------------------------------------------------------------------
    if ($method === 'POST') {
        $body = read_json_body();

        $pelangganIdRaw = isset($body['pelanggan_id']) ? $body['pelanggan_id'] : null;
        $beratRaw = isset($body['berat_kg']) ? str_replace(',', '.', trim((string) $body['berat_kg'])) : '';
        $paket = trim((string) (isset($body['paket']) ? $body['paket'] : 'reguler'));
        $catatan = trim((string) (isset($body['catatan']) ? $body['catatan'] : ''));
        $kategori = trim((string) (isset($body['kategori']) ? $body['kategori'] : 'biasa'));
        $saranRaw = trim((string) (isset($body['saran_penanganan']) ? $body['saran_penanganan'] : ''));
        $sumber = trim((string) (isset($body['sumber_kategori']) ? $body['sumber_kategori'] : 'manual'));

        $galat = [];
        $pelangganId = filter_var($pelangganIdRaw, FILTER_VALIDATE_INT);
        if ($pelangganId === false || $pelangganId <= 0) {
            $galat[] = ['field' => 'pelanggan_id', 'pesan' => 'Pelanggan wajib dipilih.'];
        }
        if ($beratRaw === '' || !is_numeric($beratRaw) || (float) $beratRaw <= 0 || (float) $beratRaw > 500) {
            $galat[] = ['field' => 'berat_kg', 'pesan' => 'Berat cucian harus lebih dari 0 dan maksimal 500 kg.'];
        }
        if (!in_array($paket, $ALLOWED_PAKET, true)) {
            $galat[] = ['field' => 'paket', 'pesan' => 'Paket hanya boleh reguler atau kilat.'];
        }
        if (!in_array($kategori, $ALLOWED_KATEGORI, true)) {
            $galat[] = ['field' => 'kategori', 'pesan' => 'Kategori hanya boleh biasa, noda, atau rawan_luntur.'];
        }
        if (!in_array($sumber, $ALLOWED_SUMBER, true)) {
            $sumber = 'manual';
        }
        if (str_len($catatan) > 2000) {
            $galat[] = ['field' => 'catatan', 'pesan' => 'Catatan cucian maksimal 2000 karakter.'];
        }
        if (!empty($galat)) {
            error_response('VALIDASI_GAGAL', $galat[0]['pesan'], 422, ['rincian' => $galat]);
        }

        // Pastikan pelanggan ada
        $stmtPl = $pdo->prepare('SELECT id FROM pelanggan WHERE id = ? LIMIT 1');
        $stmtPl->execute([$pelangganId]);
        if (!$stmtPl->fetch()) {
            error_response('TIDAK_DITEMUKAN', 'Data pelanggan yang dipilih tidak ditemukan.', 404);
        }

        // Pemeriksaan ulang di sisi server sebelum disimpan ke basis data
        $cekSaran = sanitize_saran_tanpa_janji($saranRaw);
        $saranBersih = ($cekSaran['teks'] !== '') ? $cekSaran['teks'] : null;
        $berat = round((float) $beratRaw, 2);
        $petugasId = (int) $_SESSION['petugas_id'];

        $stmtIns = $pdo->prepare(
            'INSERT INTO pesanan
             (pelanggan_id, petugas_id, berat_kg, paket, catatan, kategori, saran_penanganan, sumber_kategori, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmtIns->execute([
            $pelangganId,
            $petugasId,
            $berat,
            $paket,
            $catatan !== '' ? $catatan : null,
            $kategori,
            $saranBersih,
            $sumber,
            'diterima',
        ]);
        $idBaru = (int) $pdo->lastInsertId();

        json_response([
            'id' => $idBaru,
            'pelanggan_id' => $pelangganId,
            'berat_kg' => $berat,
            'paket' => $paket,
            'catatan' => $catatan,
            'kategori' => $kategori,
            'saran_penanganan' => $saranBersih,
            'sumber_kategori' => $sumber,
            'saran_difilter' => $cekSaran['difilter'],
            'status' => 'diterima',
        ], 201);
    }

    // -----------------------------------------------------------------------
    // PATCH / PUT: Ubah status pesanan (termasuk batal) dan/atau kategori manual
    // -----------------------------------------------------------------------
    $body = read_json_body();
    $idRaw = isset($_GET['id']) ? trim((string) $_GET['id']) : (isset($body['id']) ? trim((string) $body['id']) : '');
    if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
        error_response('VALIDASI_GAGAL', 'ID pesanan harus berupa bilangan bulat positif.', 422);
    }
    $id = (int) $idRaw;

    $stmtCek = $pdo->prepare('SELECT * FROM pesanan WHERE id = ? LIMIT 1');
    $stmtCek->execute([$id]);
    $lama = $stmtCek->fetch();
    if (!$lama) {
        error_response('TIDAK_DITEMUKAN', 'Pesanan tidak ditemukan.', 404);
    }

    $fields = [];
    $params = [];

    if (array_key_exists('status', $body)) {
        $statusBaru = trim((string) $body['status']);
        if (!in_array($statusBaru, $ALLOWED_STATUS, true)) {
            error_response('VALIDASI_GAGAL', 'Status tidak valid. Pilihan: diterima, dicuci, disetrika, siap, diambil, batal.', 422);
        }
        $fields[] = 'status = ?';
        $params[] = $statusBaru;
    }

    if (array_key_exists('kategori', $body)) {
        $kategoriBaru = trim((string) $body['kategori']);
        if (!in_array($kategoriBaru, $ALLOWED_KATEGORI, true)) {
            error_response('VALIDASI_GAGAL', 'Kategori hanya boleh biasa, noda, atau rawan_luntur.', 422);
        }
        $fields[] = 'kategori = ?';
        $params[] = $kategoriBaru;
        // Perubahan kategori oleh petugas otomatis ditandai sebagai manual
        $fields[] = 'sumber_kategori = ?';
        $params[] = 'manual';
    }

    if (array_key_exists('paket', $body)) {
        $paketBaru = trim((string) $body['paket']);
        if (!in_array($paketBaru, $ALLOWED_PAKET, true)) {
            error_response('VALIDASI_GAGAL', 'Paket hanya boleh reguler atau kilat.', 422);
        }
        $fields[] = 'paket = ?';
        $params[] = $paketBaru;
    }

    if (array_key_exists('saran_penanganan', $body)) {
        $cekSaran = sanitize_saran_tanpa_janji($body['saran_penanganan']);
        $fields[] = 'saran_penanganan = ?';
        $params[] = $cekSaran['teks'] !== '' ? $cekSaran['teks'] : null;
    }

    if (array_key_exists('catatan', $body)) {
        $catatanBaru = trim((string) $body['catatan']);
        if (str_len($catatanBaru) > 2000) {
            error_response('VALIDASI_GAGAL', 'Catatan maksimal 2000 karakter.', 422);
        }
        $fields[] = 'catatan = ?';
        $params[] = $catatanBaru !== '' ? $catatanBaru : null;
    }

    if (empty($fields)) {
        error_response('VALIDASI_GAGAL', 'Tidak ada data yang diubah. Kirim status, kategori, paket, catatan, atau saran_penanganan.', 422);
    }

    $params[] = $id;
    $sqlUpd = 'UPDATE pesanan SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $stmtUpd = $pdo->prepare($sqlUpd);
    $stmtUpd->execute($params);

    $stmtCek->execute([$id]);
    $terbaru = $stmtCek->fetch();
    $terbaru['id'] = (int) $terbaru['id'];
    $terbaru['pelanggan_id'] = (int) $terbaru['pelanggan_id'];
    $terbaru['petugas_id'] = (int) $terbaru['petugas_id'];
    $terbaru['berat_kg'] = (float) $terbaru['berat_kg'];

    json_response($terbaru, 200);
} catch (Throwable $e) {
    error_response('SERVER_ERROR', 'Terjadi kesalahan saat memproses data pesanan.', 500);
}
