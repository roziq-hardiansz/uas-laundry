<?php
/**
 * Analisis catatan cucian melalui OmniRoute (sisi server only).
 * Mengembalikan kategori (biasa | noda | rawan_luntur) dan saran singkat
 * tanpa menjanjikan noda pasti hilang.
 *
 * Jika AI gagal, lambat, atau output tidak valid -> HTTP 503 agar frontend
 * tetap mengizinkan petugas memilih kategori manual dan menyimpan pesanan.
 */
require_once __DIR__ . '/auth_check.php';

require_method('POST');

$body = read_json_body();
$catatan = trim((string) (isset($body['catatan']) ? $body['catatan'] : ''));

if ($catatan === '') {
    error_response('CATATAN_KOSONG', 'Isi catatan cucian terlebih dahulu sebelum dianalisis oleh AI.', 422);
}

if (str_len($catatan) > 2000) {
    error_response('VALIDASI_GAGAL', 'Catatan cucian maksimal 2000 karakter.', 422);
}

$cfg = get_config();
$apiKey = trim((string) (isset($cfg['omni_api_key']) ? $cfg['omni_api_key'] : ''));
$model = trim((string) (isset($cfg['omni_model']) ? $cfg['omni_model'] : ''));
$endpoint = trim((string) (isset($cfg['omni_url']) ? $cfg['omni_url'] : 'https://omni.ib-center.com/v1/chat/completions'));
$connectTimeout = isset($cfg['omni_connect_timeout']) ? (int) $cfg['omni_connect_timeout'] : 5;
$timeout = isset($cfg['omni_timeout']) ? (int) $cfg['omni_timeout'] : 12;

if ($apiKey === '' || $apiKey === 'ISI_API_KEY_DISINI') {
    error_response(
        'AI_BELUM_KONFIGURASI',
        'API key OmniRoute belum diisi pada file server config.php. Silakan pilih kategori secara manual dan simpan pesanan.',
        503,
        ['ai_berhasil' => false]
    );
}

if ($model === '' || $model === 'ISI_NAMA_MODEL_DISINI') {
    error_response(
        'AI_BELUM_KONFIGURASI',
        'Nama model OmniRoute belum diisi pada file server config.php. Silakan pilih kategori secara manual dan simpan pesanan.',
        503,
        ['ai_berhasil' => false]
    );
}

if (!function_exists('curl_init')) {
    error_response(
        'AI_CURL_TIDAK_ADA',
        'Ekstensi PHP cURL belum aktif di server. Aktifkan extension=curl di php.ini atau pilih kategori secara manual.',
        503,
        ['ai_berhasil' => false]
    );
}

$systemPrompt = "Anda adalah asisten klasifikasi catatan cucian laundry.\n"
    . "Balas HANYA JSON valid tanpa markdown dan tanpa teks tambahan dengan format:\n"
    . "{\"kategori\":\"biasa|noda|rawan_luntur\",\"saran_penanganan\":\"maksimal 180 karakter\"}\n"
    . "Aturan wajib:\n"
    . "1. Nilai kategori HANYA boleh salah satu: biasa, noda, atau rawan_luntur.\n"
    . "2. Jika catatan menyebut luntur/batik baru/jangan dicampur sekaligus ada noda, prioritaskan rawan_luntur.\n"
    . "3. saran_penanganan singkat, praktis untuk petugas laundry, bahasa Indonesia.\n"
    . "4. DILARANG menjanjikan atau menyatakan noda pasti/dijamin/100% hilang.";

$payload = [
    'model' => $model,
    'temperature' => 0.2,
    'messages' => [
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'user', 'content' => $catatan],
    ],
];

$ch = curl_init($endpoint);
if ($ch === false) {
    error_response('AI_GAGAL', 'Gagal menyiapkan koneksi AI. Silakan pilih kategori secara manual dan simpan pesanan.', 503, ['ai_berhasil' => false]);
}
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey,
    ],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_CONNECTTIMEOUT => $connectTimeout,
    CURLOPT_TIMEOUT => $timeout,
]);

$raw = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($raw === false || $curlErr !== '' || $httpCode < 200 || $httpCode >= 300) {
    error_response(
        'AI_GAGAL',
        'Layanan AI sedang gangguan atau lambat. Pesanan tetap bisa disimpan dengan memilih kategori secara manual.',
        503,
        ['ai_berhasil' => false]
    );
}

$decoded = json_decode($raw, true);
$content = '';
if (is_array($decoded) && isset($decoded['choices'][0]['message']['content'])) {
    $content = trim((string) $decoded['choices'][0]['message']['content']);
}

// Bersihkan blok markdown ```json ... ``` jika model menambahkannya
$content = preg_replace('/^```(?:json)?\s*/i', '', $content);
$content = preg_replace('/\s*```$/', '', $content);
$content = trim($content);

$hasil = json_decode($content, true);

// Jika masih gagal decode (ada teks pengantar), coba ambil objek JSON pertama {...}
if (!is_array($hasil) && preg_match('/\{[\s\S]*\}/', $content, $matches)) {
    $hasil = json_decode($matches[0], true);
}

$allowedKategori = ['biasa', 'noda', 'rawan_luntur'];
$kategori = is_array($hasil) && isset($hasil['kategori']) ? trim((string) $hasil['kategori']) : '';
$saranRaw = is_array($hasil) && isset($hasil['saran_penanganan']) ? trim((string) $hasil['saran_penanganan']) : '';

if (!is_array($hasil) || !in_array($kategori, $allowedKategori, true) || $saranRaw === '') {
    error_response(
        'AI_FORMAT_TIDAK_SAH',
        'Jawaban AI tidak sesuai format yang diharapkan. Silakan pilih kategori secara manual dan simpan pesanan.',
        503,
        ['ai_berhasil' => false]
    );
}

// Pemeriksaan ulang: dilarang menjanjikan noda pasti hilang
$cekSaran = sanitize_saran_tanpa_janji($saranRaw);

json_response([
    'ai_berhasil' => true,
    'kategori' => $kategori,
    'saran_penanganan' => $cekSaran['teks'],
    'filter_janji_diterapkan' => $cekSaran['difilter'],
], 200);
