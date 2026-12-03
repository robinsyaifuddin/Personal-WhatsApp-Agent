<?php
/**
 * Auto-Unzipper Script for Hostinger
 */
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json');

$zipFile = __DIR__ . '/../wa-agent.zip';
if (!file_exists($zipFile)) {
    $zipFile = __DIR__ . '/wa-agent.zip';
}

if (!file_exists($zipFile)) {
    http_response_code(404);
    echo json_encode([
        'status' => 'error',
        'message' => 'File wa-agent.zip tidak ditemukan di public_html. Silakan upload wa-agent.zip terlebih dahulu.'
    ]);
    exit;
}

$zip = new ZipArchive();
if ($zip->open($zipFile) === TRUE) {
    $targetDir = __DIR__ . '/../';
    $zip->extractTo($targetDir);
    $zip->close();
    
    echo json_encode([
        'status' => 'success',
        'message' => 'Berhasil! wa-agent.zip telah di-extract secara otomatis di Hostinger.'
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Gagal meng-extract wa-agent.zip.'
    ]);
}
