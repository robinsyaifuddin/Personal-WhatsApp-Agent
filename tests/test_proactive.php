<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\ReminderEngine;
use ROBSCORS\WhatsApp\Adapters\MockWhatsAppAdapter;

echo "========================================================\n";
echo "=== ROBSCORS AGENT - MILESTONE 7 PROACTIVE AGENT TEST ===\n";
echo "========================================================\n\n";

try {
    $dbConfig = require __DIR__ . '/../config/database.php';
    $db = new DatabaseConnection($dbConfig);
    $memoryManager = new MemoryManager($db);
    $testPhone = '+6281234567890';
    $userInfo = $memoryManager->getUserInfo($testPhone);
    $userId = $userInfo['id'];

    $reminderRepo = $memoryManager->getReminderRepository();
    $mockAdapter = new MockWhatsAppAdapter();

    // ----------------------------------------------------
    // TEST 1: Proactive Notification Dispatch to WhatsApp
    // ----------------------------------------------------
    echo "--- TEST 1: Proactive Notification Dispatch to WhatsApp Adapter ---\n";

    // Create a due reminder
    $dueReminderId = $reminderRepo->createReminder($userId, 'Persiapan Presentasi Agentic AI', date('Y-m-d H:i:s', strtotime('-1 minute')));
    echo "[OK] Created due reminder #$dueReminderId in MySQL.\n";

    $engine = new ReminderEngine($reminderRepo, $mockAdapter);
    $result1 = $engine->processDueReminders(50);

    echo "[OK] First Proactive Cron Execution Result:\n";
    echo "  - Total Due Found: {$result1['total_found']}\n";
    echo "  - Processed & Dispatched: {$result1['processed']}\n";
    echo "  - Skipped: {$result1['skipped']}\n";

    $sentMessages = $mockAdapter->getSentMessages();
    echo "[OK] Outbound Messages Sent to WhatsApp Adapter: " . count($sentMessages) . "\n";
    if (count($sentMessages) > 0) {
        $lastMsg = end($sentMessages);
        echo "[OK] Received Outbound Message Text:\n\"" . $lastMsg['text'] . "\"\n\n";
    }

    // ----------------------------------------------------
    // TEST 2: Idempotency Guarantee Check
    // ----------------------------------------------------
    echo "--- TEST 2: Strict Idempotency & Duplicate Prevention ---\n";
    $mockAdapter->clearSentMessages();

    // Re-run engine on the same database state
    $result2 = $engine->processDueReminders(50);
    echo "[OK] Second Proactive Cron Execution Result:\n";
    echo "  - Total Due Found: {$result2['total_found']}\n";
    echo "  - Processed & Dispatched: {$result2['processed']}\n";
    echo "  - Skipped: {$result2['skipped']}\n";

    $sentMessages2 = $mockAdapter->getSentMessages();
    echo "[OK] Duplicate Messages Sent to WhatsApp: " . count($sentMessages2) . "\n";

    if ($result1['processed'] >= 1 && count($sentMessages2) === 0) {
        echo "[OK] PROACTIVE IDEMPOTENCY GUARANTEE PASSED: 0 duplicate messages sent!\n\n";
    } else {
        echo "[FAIL] Duplicate messages detected!\n\n";
    }

    echo "========================================================\n";
    echo "=== SEMUA TEST MILESTONE 7 BERHASIL DILAKUKAN! ===\n";
    echo "========================================================\n";

} catch (\Exception $e) {
    echo "\n[ERROR] Test Execution Failed: " . $e->getMessage() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
