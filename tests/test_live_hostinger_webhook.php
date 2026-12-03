<?php

$url = 'https://lightgreen-lion-806988.hostingersite.com/public/webhook.php';

$payload = [
    'typeWebhook' => 'incomingMessageReceived',
    'instanceData' => [
        'idInstance' => 710522727999,
        'wid' => '710522727999@c.us'
    ],
    'timestamp' => time(),
    'idMessage' => 'TEST_LIVE_WEBHOOK_' . time(),
    'senderData' => [
        'chatId' => '6288808696850@c.us',
        'sender' => '6288808696850@c.us',
        'senderName' => 'Robin Test'
    ],
    'messageData' => [
        'typeMessage' => 'textMessage',
        'textMessageData' => [
            'textMessage' => 'hai malam'
        ]
    ]
];

echo "Menguji POST request ke Live Webhook Hostinger...\n";
echo "URL: {$url}\n\n";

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

echo "HTTP Status Code : {$httpCode}\n";
if ($error) {
    echo "cURL Error       : {$error}\n";
}
echo "Response Body    : {$response}\n";
