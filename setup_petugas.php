<?php
/**
 * Skrip inisialisasi 1 kali untuk membuat:
 * - 4 akun petugas laundry (password di-hash dengan password_hash()).
 * - 5 pesanan contoh (agar urutan kilat di atas, serta filter diambil/batal langsung terlihat).
 *
 * Hanya boleh dijalankan dari localhost/127.0.0.1 atau CLI.
 * Setelah selesai setup, disarankan menghapus file ini sebelum publikasi.
 */
$isCli = (PHP_SAPI === 'cli');
$remoteAddr = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
if (!$isCli && !in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    echo 'Akses ditolak. Skrip ini hanya boleh dijalankan dari localhost.';
    exit;
}

if (!$isCli) {
    header('Content-Type: text/html; charset=utf-8');
}

require_once __DIR__ . '/api/db.php';

$akunPetugas = [
    ['username' => 'sri',  'nama_lengkap' => 'Bu Sri (Pemilik)', 'password' => 'laundry123'],
    ['username' => 'gea',  'nama_lengkap' => 'Gea (Kasir)',      'password' => 'laundry123'],
    ['username' => 'baki', 'nama_lengkap' => 'Baki (Kurir)',     'password' => 'laundry123'],
    ['username' => 'rani', 'nama_lengkap' => 'Rani (Petugas)',   'password' => 'laundry123'],
];

$log = [];

try {
    $pdo = get_pdo();

    // 1. Buat 4 akun petugas secara idempoten (tidak duplikat bila dijalankan ulang)
    $stmtCek = $pdo->prepare('SELECT id FROM petugas WHERE username = ?');
    $stmtIns = $pdo->prepare(
        'INSERT INTO petugas (username, password_hash, nama_lengkap) VALUES (?, ?, ?)'
    );

    $dibuat = 0;
    foreach ($akunPetugas as $p) {
        $stmtCek->execute([$p['username']]);
        if ($stmtCek->fetch()) {
            $log[] = "Petugas '{$p['username']}' sudah ada (dilewati).";
            continue;
        }
        $hash = password_hash($p['password'], PASSWORD_DEFAULT);
        $stmtIns->execute([$p['username'], $hash, $p['nama_lengkap']]);
        $dibuat++;
        $log[] = "Petugas '{$p['username']}' ({$p['nama_lengkap']}) berhasil dibuat.";
    }

    // 2. Pastikan 4 pelanggan contoh ada (bila user belum mengimpor bagian INSERT SQL)
    $pelangganContoh = [
        ['Dewi Sari',    '081234567890', 'Jl. Zainal Abidin Pagar Alam No. 12, Bandar Lampung'],
        ['Dewi Lestari', '081298765432', 'Jl. Teuku Umar Gang Melati No. 8, Kedaton'],
        ['Budi Santoso', '085211223344', 'Jl. Pramuka No. 27, Rajabasa'],
        ['Rina Wati',    '081377889900', 'Jl. Imam Bonjol No. 45, Langkapura'],
    ];
    $stmtCekPl = $pdo->prepare('SELECT id FROM pelanggan WHERE no_hp = ?');
    $stmtInsPl = $pdo->prepare('INSERT INTO pelanggan (nama, no_hp, alamat) VALUES (?, ?, ?)');
    foreach ($pelangganContoh as $pl) {
        $stmtCekPl->execute([$pl[1]]);
        if (!$stmtCekPl->fetch()) {
            $stmtInsPl->execute($pl);
            $log[] = "Pelanggan contoh '{$pl[0]}' ({$pl[1]}) ditambahkan.";
        }
    }

    // 3. Tambah 5 pesanan contoh bila tabel pesanan masih kosong
    $jumlahPesanan = (int) $pdo->query('SELECT COUNT(*) FROM pesanan')->fetchColumn();
    if ($jumlahPesanan === 0) {
        $petugasId = (int) $pdo->query("SELECT id FROM petugas WHERE username = 'sri' LIMIT 1")->fetchColumn();
        if ($petugasId <= 0) {
            $petugasId = (int) $pdo->query('SELECT id FROM petugas ORDER BY id ASC LIMIT 1')->fetchColumn();
        }

        $getPl = function ($noHp) use ($pdo) {
            $st = $pdo->prepare('SELECT id FROM pelanggan WHERE no_hp = ? LIMIT 1');
            $st->execute([$noHp]);
            return (int) $st->fetchColumn();
        };

        $pesananContoh = [
            // Masuk lebih dulu, reguler -> tetap berada di bawah kilat
            [
                $getPl('081234567890'), $petugasId, 4.00, 'reguler',
                'Pakaian harian campur, kaos dan celana kerja biasa.',
                'biasa', 'Cuci reguler sesuai warna terang dan gelap.', 'manual', 'dicuci',
                date('Y-m-d H:i:s', strtotime('-4 hours')),
            ],
            // Masuk lebih belakangan, KILAT -> harus tampil paling atas
            [
                $getPl('081298765432'), $petugasId, 2.50, 'kilat',
                'Kemeja putih kena kopi dan ada batik baru rawan luntur, jangan dicampur.',
                'rawan_luntur', 'Pisahkan batik baru dari kemeja putih, cuci terpisah dengan air dingin. Hasil noda kopi bergantung kondisi kain.', 'ai', 'diterima',
                date('Y-m-d H:i:s', strtotime('-30 minutes')),
            ],
            // Masuk di tengah, reguler -> nomor 3 di daftar kerja
            [
                $getPl('085211223344'), $petugasId, 3.00, 'reguler',
                'Kemeja kerja kena tinta pulpen di bagian saku depan.',
                'noda', 'Oleskan pembersih lembut di area noda sebelum dicuci; hasil bergantung jenis kain.', 'ai', 'disetrika',
                date('Y-m-d H:i:s', strtotime('-2 hours')),
            ],
            // Sudah diambil -> TIDAK tampil di daftar kerja aktif, tetap tampil di riwayat Dewi Sari
            [
                $getPl('081234567890'), $petugasId, 5.20, 'kilat',
                'Sprei dan sarung bantal katun putih.',
                'biasa', 'Cuci terpisah dari pakaian berwarna.', 'manual', 'diambil',
                date('Y-m-d H:i:s', strtotime('-2 days')),
            ],
            // Dibatalkan -> TIDAK tampil di daftar kerja aktif, tetap tampil di riwayat Rina Wati
            [
                $getPl('081377889900'), $petugasId, 1.50, 'reguler',
                'Jaket jeans, pelanggan berubah pikiran.',
                'biasa', 'Pesanan dibatalkan sebelum dicuci.', 'manual', 'batal',
                date('Y-m-d H:i:s', strtotime('-1 day')),
            ],
        ];

        $stmtInsPs = $pdo->prepare(
            'INSERT INTO pesanan
             (pelanggan_id, petugas_id, berat_kg, paket, catatan, kategori, saran_penanganan, sumber_kategori, status, waktu_masuk)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($pesananContoh as $ps) {
            if ($ps[0] > 0) {
                $stmtInsPs->execute($ps);
            }
        }
        $log[] = '5 pesanan contoh berhasil ditambahkan.';
    } else {
        $log[] = "Tabel pesanan sudah berisi {$jumlahPesanan} baris (data contoh dilewati).";
    }

    $log[] = "Selesai! Total akun petugas baru: {$dibuat}.";
    $sukses = true;
} catch (Throwable $e) {
    $sukses = false;
    $log[] = 'Galat: ' . $e->getMessage();
    $log[] = 'Pastikan database db_laundry sudah dibuat dengan mengimpor database.sql terlebih dahulu.';
}

if ($isCli) {
    echo implode(PHP_EOL, $log) . PHP_EOL;
    exit($sukses ? 0 : 1);
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Setup Petugas - Laundry</title>
  <style>
    body { font-family: system-ui, "Segoe UI", sans-serif; background: #f4f6f9; color: #1f2933; margin: 0; padding: 2rem 1rem; }
    .card { max-width: 640px; margin: 0 auto; background: #fff; border: 1px solid #d5dbe3; border-radius: 10px; padding: 1.5rem; }
    h1 { color: #14467a; margin-top: 0; font-size: 1.35rem; }
    ul { padding-left: 1.25rem; line-height: 1.7; }
    table { width: 100%; border-collapse: collapse; margin: 1rem 0; font-size: .95rem; }
    th, td { border-bottom: 1px solid #e2e8f0; text-align: left; padding: .5rem; }
    .btn { display: inline-block; background: #14467a; color: #fff; text-decoration: none; padding: .6rem 1rem; border-radius: 6px; font-weight: 600; }
    .note { background: #fffbeb; border-left: 4px solid #d97706; padding: .75rem 1rem; font-size: .9rem; margin-top: 1rem; }
  </style>
</head>
<body>
  <div class="card">
    <h1><?php echo $sukses ? 'Inisialisasi Selesai' : 'Inisialisasi Gagal'; ?></h1>
    <ul>
      <?php foreach ($log as $item): ?>
        <li><?php echo htmlspecialchars($item, ENT_QUOTES, 'UTF-8'); ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($sukses): ?>
      <h3>Akun Petugas (4 Orang)</h3>
      <table>
        <thead><tr><th>Username</th><th>Nama</th><th>Kata Sandi Demo</th></tr></thead>
        <tbody>
          <?php foreach ($akunPetugas as $p): ?>
            <tr>
              <td><code><?php echo htmlspecialchars($p['username'], ENT_QUOTES, 'UTF-8'); ?></code></td>
              <td><?php echo htmlspecialchars($p['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td><code><?php echo htmlspecialchars($p['password'], ENT_QUOTES, 'UTF-8'); ?></code></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <a class="btn" href="index.html">Buka Aplikasi Laundry</a>
      <div class="note">
        <strong>Catatan keamanan:</strong> Hapus file <code>setup_petugas.php</code> setelah selesai dipakai. Jangan menyimpan API key asli di JavaScript browser maupun di berkas pengumpulan.
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
