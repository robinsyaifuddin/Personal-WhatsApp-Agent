<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\WhatsApp\WhatsAppAdapterFactory;

$targetPhone = $argv[1] ?? '';
$messageText = $argv[2] ?? 'Halo! Ini pesan tes dari ROBSCORS AI Agent via Green-API Hostinger.';

if (empty($targetPhone)) {
    echo "========================================================\n";
    echo "=== SCRIPT TES KIRIM PESAN WHATSAPP LANGSUNG         ===\n";
    echo "========================================================\n\n";
    echo "Cara Penggunaan:\n";
    echo "  php tes_kirim_wa.php <NOMOR_HP_TUJUAN> \"<PESAN>\"\n\n";
    echo "Contoh:\n";
    echo "  php tes_kirim_wa.php 6281234567890 \"Halo ini tes chat AI\"\n\n";
    exit(1);
}

echo "Mengirim pesan WhatsApp...\n";
echo "Nomor Tujuan : {$targetPhone}\n";
echo "Isi Pesan    : \"{$messageText}\"\n\n";

try {
    $waConfig = require __DIR__ . '/../config/whatsapp.php';
    $adapter = WhatsAppAdapterFactory::create($waConfig);
    
    $result = $adapter->sendMessage($targetPhone, $messageText);
    
    if ($result['success']) {
        echo "✅ PESAN BERHASIL TERKIRIM KE WHATSAPP!\n";
        echo "Message ID : " . $result['message_id'] . "\n";
    } else {
        echo "❌ PESAN GAGAL TERKIRIM!\n";
        echo "Error      : " . $result['error'] . "\n";
    }
} catch (\Throwable $e) {
    echo "❌ EXCEPTION ERROR: " . $e->getMessage() . "\n";
}
