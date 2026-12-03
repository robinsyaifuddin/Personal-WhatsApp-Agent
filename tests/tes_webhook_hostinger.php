<?php

$targetPhone = $argv[1] ?? '';
$userMessage = $argv[2] ?? 'Halo AI Agent, perkenalkan namaku Robin!';

if (empty($targetPhone)) {
    echo "========================================================\n";
    echo "=== SCRIPT TES LIVE WEBHOOK HOSTINGER DARI TERMINAL  ===\n";
    echo "========================================================\n\n";
    echo "Cara Penggunaan:\n";
    echo "  php tes_webhook_hostinger.php <NOMOR_HP_ANDA> \"<PESAN>\"\n\n";
    echo "Contoh:\n";
    echo "  php tes_webhook_hostinger.php 6281234567890 \"Halo AI, siapa kamu?\"\n\n";
    exit(1);
}

// Format nomor HP ke E.164
$cleanDigits = preg_replace('/[^\d]/', '', $targetPhone);
if (str_starts_with($cleanDigits, '0')) {
    $cleanDigits = '62' . substr($cleanDigits, 1);
}
$e164Phone = '+' . $cleanDigits;
$chatId = $cleanDigits . '@c.us';

$url = 'https://lightgreen-lion-806988.hostingersite.com/public/webhook.php';

$payload = [
    'typeWebhook' => 'incomingMessageReceived',
    'instanceData' => [
        'idInstance' => 710522727999,
        'wid' => '710522727999@c.us'
    ],
    'timestamp' => time(),
    'idMessage' => 'TEST_TERMINAL_' . time(),
    'senderData' => [
        'chatId' => $chatId,
        'sender' => $chatId,
        'senderName' => 'Penguji Terminal'
    ],
    'messageData' => [
        'typeMessage' => 'textMessage',
        'textMessageData' => [
            'textMessage' => $userMessage
        ]
    ]
];

echo "Mengirim simulasi pesan masuk ke Live Webhook Hostinger...\n";
echo "URL Webhook  : {$url}\n";
echo "Nomor Pengirim: {$e164Phone}\n";
echo "Pesan        : \"{$userMessage}\"\n\n";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code    : {$httpCode}\n";
if ($error) {
    echo "cURL Error   : {$error}\n";
}
echo "Response Body:\n{$response}\n";
