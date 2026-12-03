<?php

$payload = [
    'typeWebhook' => 'incomingMessageReceived',
    'instanceData' => [
        'idInstance' => 710522727999,
        'wid' => '710522727999@c.us'
    ],
    'timestamp' => time(),
    'idMessage' => 'TEST12345',
    'senderData' => [
        'chatId' => '6281234567890@c.us',
        'sender' => '6281234567890@c.us',
        'senderName' => 'Penguji'
    ],
    'messageData' => [
        'typeMessage' => 'textMessage',
        'textMessageData' => [
            'textMessage' => 'Halo AI Agent, siapa kamu?'
        ]
    ]
];

$ch = curl_init('http://localhost/wa-agent/public/webhook.php');
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: {$httpCode}\n";
echo "Response: {$response}\n";
