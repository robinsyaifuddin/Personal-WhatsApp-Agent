<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\WhatsApp\WhatsAppAdapterFactory;
use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;

echo "=== TEST GREEN-API ADAPTER ===\n\n";

// 1. Test Factory Creation
try {
    $config = require __DIR__ . '/../config/whatsapp.php';
    echo "Provider saat ini di config: " . ($config['provider'] ?? 'none') . "\n";
    
    $adapter = WhatsAppAdapterFactory::create($config);
    echo "Nama Gateway: " . $adapter->getGatewayName() . "\n";
    echo "Status Ready: " . ($adapter->isReady() ? "SIAP (Credentials terisi)" : "BELUM SIAP (IdInstance/Token belum diisi di .env)") . "\n\n";
} catch (\Throwable $e) {
    echo "ERROR Factory: " . $e->getMessage() . "\n\n";
}

// 2. Test Dummy Webhook Parsing
echo "--- Testing Webhook Parsing ---\n";
$greenApiAdapter = new GreenApiAdapter('1101234567', 'test_token');

$dummyWebhookPayload = [
    'typeWebhook' => 'incomingMessageReceived',
    'instanceData' => [
        'idInstance' => 1101234567,
        'wid' => '1101234567@c.us',
        'typeInstance' => 'wa'
    ],
    'timestamp' => 1700000000,
    'idMessage' => 'F001234567890',
    'senderData' => [
        'chatId' => '6281234567890@c.us',
        'sender' => '6281234567890@c.us',
        'senderName' => 'Budi Santoso'
    ],
    'messageData' => [
        'typeMessage' => 'textMessage',
        'textMessageData' => [
            'textMessage' => 'Halo AI Agent, bisakah buatkan reminder?'
        ]
    ]
];

$parsed = $greenApiAdapter->parseInboundWebhook($dummyWebhookPayload);
echo "Hasil Parse Webhook:\n";
print_r($parsed);

if ($parsed && $parsed['phone_number'] === '+6281234567890' && $parsed['message'] === 'Halo AI Agent, bisakah buatkan reminder?') {
    echo "\n✅ SUCCESS: Parsing Inbound Webhook Green-API Berhasil Valid!\n";
} else {
    echo "\n❌ FAILED: Parsing Inbound Webhook Gagal!\n";
}
