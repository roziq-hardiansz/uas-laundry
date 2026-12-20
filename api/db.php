<?php
/**
 * Helper bersama: konfigurasi sesi PHP, koneksi PDO MySQL, respons JSON,
 * validasi/normalisasi nomor HP, dan saringan kalimat janji AI.
 */

function start_app_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    // Kompatibel PHP 7.3+ dan PHP 8.x
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $isHttps,
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $isHttps, true);
    }

    session_name('LAUNDRY_SESS');
    session_start();
}

function get_config()
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config_loader.php';
    }
    return $cfg;
}

function get_pdo()
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $cfg = get_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $cfg['db_host'],
        $cfg['db_port'],
        $cfg['db_name']
    );

    $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function json_response($data, $statusCode = 200)
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function error_response($code, $message, $statusCode = 400, $extra = [])
{
    $payload = array_merge($extra, [
        'error' => [
            'code' => $code,
            'message' => $message,
        ],
    ]);
    json_response($payload, $statusCode);
}

function require_method($allowedMethods)
{
    $method = strtoupper(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET');
    $allowed = array_map('strtoupper', (array) $allowedMethods);
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        error_response('METODE_TIDAK_DIIZINKAN', 'Metode HTTP tidak diizinkan untuk endpoint ini.', 405);
    }
    return $method;
}

function read_json_body()
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        error_response('BODY_KOSONG', 'Body permintaan JSON tidak boleh kosong.', 400);
    }

    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        error_response('JSON_TIDAK_SAH', 'Format JSON tidak valid.', 400);
    }

    return $data;
}

/**
 * Normalisasi nomor HP agar "0812-3456-7890" dan "+62 812 3456 7890"
 * dianggap sama sebagai "081234567890".
 */
function normalize_no_hp($raw)
{
    $cleaned = preg_replace('/[\s\-\.\(\)]+/', '', trim((string) $raw));
    if (strpos($cleaned, '+62') === 0) {
        $cleaned = '0' . substr($cleaned, 3);
    } elseif (strpos($cleaned, '62') === 0 && strlen($cleaned) >= 10) {
        $cleaned = '0' . substr($cleaned, 2);
    }
    return $cleaned;
}

function str_len($text)
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

function str_limit($text, $maxLen)
{
    return function_exists('mb_substr')
        ? mb_substr($text, 0, $maxLen, 'UTF-8')
        : substr($text, 0, $maxLen);
}

/**
 * Memastikan saran penanganan tidak menjanjikan noda pasti hilang
 * (sesuai keputusan pemilik laundry pada Studi Kasus 2).
 */
function sanitize_saran_tanpa_janji($saran)
{
    $teks = trim((string) $saran);
    if ($teks === '') {
        return ['teks' => '', 'difilter' => false];
    }

    $polaJanji = '/(?<!tidak\s)(?<!belum\s)(?<!bukan\s)\b(pasti\s+(?:hilang|bersih|terangkat|lenyap)|dijamin\s+(?:hilang|bersih|terangkat|beres)|jamin(?:an)?\s+(?:noda\s+)?(?:hilang|bersih|total)|100\s*%\s*(?:hilang|bersih)|bakal\s+hilang|tentu\s+hilang|tidak\s+mungkin\s+gagal)\b/i';

    if (preg_match($polaJanji, $teks)) {
        return [
            'teks' => 'Tangani sesuai jenis kain dan pisahkan bila berisiko luntur; hasil penghilangan noda bergantung pada kondisi kain.',
            'difilter' => true,
        ];
    }

    return [
        'teks' => str_limit($teks, 220),
        'difilter' => false,
    ];
}
