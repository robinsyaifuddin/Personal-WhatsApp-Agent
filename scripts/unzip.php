<?php
/**
 * Standalone Auto-Unzipper Script for Hostinger
 * Buka di browser: https://lightgreen-lion-806988.hostingersite.com/unzip.php
 */
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json');

$zipFile = __DIR__ . '/wa-agent.zip';
if (!file_exists($zipFile)) {
    $zipFile = __DIR__ . '/public/wa-agent.zip';
}

if (!file_exists($zipFile)) {
    http_response_code(404);
    echo json_encode([
        'status' => 'error',
        'message' => 'File wa-agent.zip tidak ditemukan. Silakan upload wa-agent.zip terlebih dahulu.'
    ]);
    exit;
}

$zip = new ZipArchive();
if ($zip->open($zipFile) === TRUE) {
    $zip->extractTo(__DIR__);
    $zip->close();
    
    echo json_encode([
        'status' => 'success',
        'message' => 'Berhasil! wa-agent.zip telah di-extract secara otomatis di Hostinger. Webhook & Reta AI sudah siap aktif 100%!'
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Gagal meng-extract wa-agent.zip.'
    ]);
}
