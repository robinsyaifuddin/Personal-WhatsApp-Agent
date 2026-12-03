<?php
/**
 * ROBSCORS AI WhatsApp Agent - Root Onboarding & Entry Point
 * Mengarahkan pengunjung root domain (https://lightgreen-lion-806988.hostingersite.com)
 * ke Admin Dashboard / Login Page secara otomatis.
 */

// Auto-Extract wa-agent.zip jika file zip ada di root directory
$autoZip = __DIR__ . '/wa-agent.zip';
if (file_exists($autoZip) && class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($autoZip) === TRUE) {
        $zip->extractTo(__DIR__);
        $zip->close();
        @unlink($autoZip);
    }
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: public/admin/index.php');
    exit;
} else {
    header('Location: public/admin/login.php');
    exit;
}
