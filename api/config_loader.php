<?php
/**
 * Memuat konfigurasi aplikasi secara aman:
 * 1. Nilai bawaan diambil dari config.example.php (aman tanpa API key).
 * 2. Jika file config.php tersedia (lokal, tidak dikumpulkan), nilainya menimpa default.
 * 3. Environment variable OMNI_API_KEY / OMNI_MODEL juga didukung bila diset.
 */
$basePath = dirname(__DIR__);
$config = require $basePath . '/config.example.php';

$localPath = $basePath . '/config.php';
if (is_file($localPath)) {
    $local = require $localPath;
    if (is_array($local)) {
        $config = array_merge($config, $local);
    }
}

$envKey = getenv('OMNI_API_KEY');
if ($envKey !== false && trim($envKey) !== '') {
    $config['omni_api_key'] = trim($envKey);
}

$envModel = getenv('OMNI_MODEL');
if ($envModel !== false && trim($envModel) !== '') {
    $config['omni_model'] = trim($envModel);
}

return $config;
