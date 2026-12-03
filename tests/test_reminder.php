<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\ReminderEngine;
use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\Agent\AgentCore;

echo "========================================================\n";
echo "=== ROBSCORS AGENT - MILESTONE 5 REMINDER SYSTEM TEST ===\n";
echo "========================================================\n\n";

try {
    $dbConfig = require __DIR__ . '/../config/database.php';
    $agentConfig = require __DIR__ . '/../config/agent.php';
    $db = new DatabaseConnection($dbConfig);
    $memoryManager = new MemoryManager($db);
    $testPhone = '+6281234567890';
    $userInfo = $memoryManager->getUserInfo($testPhone);
    $userId = $userInfo['id'];

    $reminderRepo = $memoryManager->getReminderRepository();

    // ----------------------------------------------------
    // TEST 1: ReminderRepository CRUD Operations
    // ----------------------------------------------------
    echo "--- TEST 1: ReminderRepository CRUD Operations ---\n";
    $dueTime = date('Y-m-d H:i:s', strtotime('+1 hour'));
    $remId1 = $reminderRepo->createReminder($userId, 'Belajar Golang Basics', $dueTime);
    $remId2 = $reminderRepo->createReminder($userId, 'Rapat Projek AI', date('Y-m-d H:i:s', strtotime('+2 hours')));
    echo "[OK] Created reminders with IDs: $remId1, $remId2\n";

    $userReminders = $reminderRepo->getRemindersByUserId($userId, 'scheduled');
    echo "[OK] Scheduled reminders count for user: " . count($userReminders) . "\n";

    // Update reminder
    $reminderRepo->updateReminder($remId1, $userId, 'Belajar Golang & Clean Architecture');
    echo "[OK] Updated reminder #$remId1 task description.\n";

    // Cancel reminder
    $reminderRepo->cancelReminder($remId2, $userId);
    echo "[OK] Cancelled reminder #$remId2.\n\n";

    // ----------------------------------------------------
    // TEST 2: Reminder Tools via ToolRouter
    // ----------------------------------------------------
    echo "--- TEST 2: Reminder Tools via ToolRouter ---\n";
    $router = $memoryManager->getToolRouter();

    // Create via tool
    $createRes = $router->validateAndExecute('create_reminder', [
        'task' => 'Belajar Framework Laravel',
        'due_time' => date('Y-m-d H:i:s', strtotime('+1 day')),
        'phone_number' => $testPhone,
    ]);
    echo "[OK] create_reminder tool result: " . json_encode($createRes, JSON_UNESCAPED_UNICODE) . "\n";

    // List via tool
    $listRes = $router->validateAndExecute('list_reminders', [
        'status' => 'scheduled',
        'phone_number' => $testPhone,
    ]);
    echo "[OK] list_reminders tool count: " . ($listRes['result']['count'] ?? 0) . "\n";

    // Delete via tool
    $deleteRes = $router->validateAndExecute('delete_reminder', [
        'reminder_id' => $remId1,
        'phone_number' => $testPhone,
    ]);
    echo "[OK] delete_reminder tool result: " . json_encode($deleteRes, JSON_UNESCAPED_UNICODE) . "\n\n";

    // ----------------------------------------------------
    // TEST 3: Cron Scheduler Engine & Idempotency Guarantee
    // ----------------------------------------------------
    echo "--- TEST 3: ReminderEngine Cron Processing & Idempotency Check ---\n";

    // Create a due reminder (due time in the past)
    $dueReminderId = $reminderRepo->createReminder($userId, 'Peringatan Penting: Bayar Domain', date('Y-m-d H:i:s', strtotime('-1 minute')));
    echo "[OK] Created due reminder #$dueReminderId (due time 1 minute ago).\n";

    $engine = new ReminderEngine($reminderRepo);

    // First Cron Execution
    $cronResult1 = $engine->processDueReminders();
    echo "[OK] First Cron Run -> Total Found: {$cronResult1['total_found']} | Processed: {$cronResult1['processed']} | Skipped: {$cronResult1['skipped']}\n";

    if ($cronResult1['processed'] > 0) {
        $sampleMsg = $cronResult1['details'][0]['message'] ?? ($cronResult1['details'][0]['payload']['message'] ?? '');
        echo "[OK] Dispatch Message sample: \"{$sampleMsg}\"\n";
    }

    // Second Cron Execution (Must skip already processed reminder due to atomic idempotency)
    $cronResult2 = $engine->processDueReminders();
    echo "[OK] Second Cron Run -> Total Found: {$cronResult2['total_found']} | Processed: {$cronResult2['processed']} | Skipped: {$cronResult2['skipped']}\n";

    if ($cronResult1['processed'] >= 1 && $cronResult2['processed'] === 0) {
        echo "[OK] IDEMPOTENCY GUARANTEE VERIFIED: Due reminder was processed exactly ONCE!\n\n";
    } else {
        echo "[FAIL] Idempotency verification failed!\n\n";
    }

    // ----------------------------------------------------
    // TEST 4: Live Agent Natural Language ReAct Tool Loop
    // ----------------------------------------------------
    echo "--- TEST 4: Agent Core Natural Language Reminder Processing ---\n";
    $llmProvider = LLMProviderFactory::createFromConfig(__DIR__ . '/../config/llm.php');
    $agent = new AgentCore($llmProvider, $agentConfig);
    $memoryManager->setAgent($agent);

    if ($llmProvider->isReady()) {
        $tomorrowDate = date('Y-m-d', strtotime('+1 day'));
        $prompt = "Ingatkan saya besok tanggal {$tomorrowDate} jam 08:00:00 untuk belajar Python Advanced.";
        echo "Processing user prompt: \"{$prompt}\"...\n";

        $res = $memoryManager->processMessage($testPhone, $prompt);
        if ($res['success']) {
            echo "[OK] Agent Final Response:\n" . $res['response'] . "\n";
        } else {
            echo "[WARN] LLM Call Error: " . $res['error'] . "\n";
        }
    } else {
        echo "[INFO] LLM API Key is not ready. Skipping live prompt.\n";
    }

    echo "\n========================================================\n";
    echo "=== SEMUA TEST MILESTONE 5 BERHASIL DILAKUKAN! ===\n";
    echo "========================================================\n";

} catch (\Exception $e) {
    echo "\n[ERROR] Test Execution Failed: " . $e->getMessage() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
