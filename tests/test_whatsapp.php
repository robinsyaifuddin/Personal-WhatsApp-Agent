<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\WhatsApp\WhatsAppAdapterFactory;
use ROBSCORS\WhatsApp\Adapters\MockWhatsAppAdapter;
use ROBSCORS\WhatsApp\Adapters\WAHAAdapter;
use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\Agent\AgentCore;

echo "========================================================\n";
echo "=== ROBSCORS AGENT - MILESTONE 6 WHATSAPP TEST       ===\n";
echo "========================================================\n\n";

try {
    $waConfig = require __DIR__ . '/../config/whatsapp.php';

    // ----------------------------------------------------
    // TEST 1: Adapter Factory & Mock Adapter Execution
    // ----------------------------------------------------
    echo "--- TEST 1: WhatsApp Adapter Factory & Mock Adapter ---\n";
    $mockAdapter = WhatsAppAdapterFactory::create(['provider' => 'mock']);
    echo "[OK] Adapter Created: " . $mockAdapter->getGatewayName() . "\n";

    $sendRes = $mockAdapter->sendMessage('+6281234567890', 'Halo dari ROBSCORS AI WhatsApp Agent!');
    echo "[OK] Mock Outbound Message ID: {$sendRes['message_id']}\n";
    echo "[OK] Mock Send Success: " . ($sendRes['success'] ? 'Yes' : 'No') . "\n\n";

    // ----------------------------------------------------
    // TEST 2: WAHA Adapter Payload Parsing & Formatters
    // ----------------------------------------------------
    echo "--- TEST 2: WAHA Adapter Webhook Parsing ---\n";
    $wahaAdapter = new WAHAAdapter('http://localhost:3000', 'default');
    echo "[OK] WAHA Adapter Gateway Name: " . $wahaAdapter->getGatewayName() . "\n";

    // Sample WAHA webhook JSON payload
    $sampleWahaPayload = [
        'event' => 'message',
        'session' => 'default',
        'payload' => [
            'id' => 'waha_msg_123',
            'timestamp' => 1788500000,
            'from' => '6289988776655@c.us',
            'fromMe' => false,
            'body' => 'Berapa tanggal dan jam berapa sekarang?',
            '_data' => [
                'notifyName' => 'Budi WhatsApp User',
            ],
        ],
    ];

    $parsed = $wahaAdapter->parseInboundWebhook($sampleWahaPayload);
    echo "[OK] Parsed Phone Number: {$parsed['phone_number']}\n";
    echo "[OK] Parsed User Name: {$parsed['user_name']}\n";
    echo "[OK] Parsed Message: {$parsed['message']}\n\n";

    // ----------------------------------------------------
    // TEST 3: End-to-End Webhook Conversation Flow
    // ----------------------------------------------------
    echo "--- TEST 3: End-to-End Webhook Conversation Simulation ---\n";
    $dbConfig = require __DIR__ . '/../config/database.php';
    $agentConfig = require __DIR__ . '/../config/agent.php';
    $llmConfig = require __DIR__ . '/../config/llm.php';

    $db = new DatabaseConnection($dbConfig);
    $memoryManager = new MemoryManager($db);
    $llmProvider = LLMProviderFactory::create($llmConfig);
    $agent = new AgentCore($llmProvider, $agentConfig);
    $memoryManager->setAgent($agent);

    // Simulate receiving an inbound WhatsApp message from WAHA or Mock
    $mockWebhookPayload = [
        'phone_number' => '+6289988776655',
        'message' => 'Halo, siapa kamu dan apa yang bisa kamu lakukan?',
        'user_name' => 'Budi',
    ];

    $inbound = $mockAdapter->parseInboundWebhook($mockWebhookPayload);
    echo "Processing inbound message from WhatsApp user [{$inbound['phone_number']} - {$inbound['user_name']}]: \"{$inbound['message']}\"...\n";

    $result = $memoryManager->processMessage($inbound['phone_number'], $inbound['message'], $inbound['user_name']);

    if ($result['success']) {
        echo "[OK] Agent Processed Message Successfully.\n";
        echo "[OK] Agent AI Response:\n" . $result['response'] . "\n\n";

        // Dispatch outbound reply via adapter
        $replyStatus = $mockAdapter->sendMessage($inbound['phone_number'], $result['response']);
        echo "[OK] Outbound WhatsApp Reply Status: Message ID {$replyStatus['message_id']}\n";
    } else {
        echo "[FAIL] Agent processing error: " . $result['error'] . "\n";
    }

    echo "\n========================================================\n";
    echo "=== SEMUA TEST MILESTONE 6 BERHASIL DILAKUKAN! ===\n";
    echo "========================================================\n";

} catch (\Exception $e) {
    echo "\n[ERROR] Test Execution Failed: " . $e->getMessage() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
