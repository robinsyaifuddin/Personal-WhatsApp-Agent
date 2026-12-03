<?php

/**
 * ROBSCORS AI WhatsApp Agent - Web & CLI Cron Reminder Processor
 * Script otomatis untuk memeriksa dan mengirimkan pengingat (reminders) jatuh tempo via WhatsApp.
 * Dapat dipanggil via CLI (Crontab) atau HTTP GET (Web Cron / Browser).
 */

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\SettingsRepository;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\ReminderEngine;
use ROBSCORS\WhatsApp\QuotaGuard;
use ROBSCORS\WhatsApp\WhatsAppAdapterFactory;
use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;
use ROBSCORS\Agent\Logger;

$isCli = (php_sapi_name() === 'cli');

if (!$isCli) {
    header('Content-Type: application/json');
}

$startTime = microtime(true);
$timestamp = date('Y-m-d H:i:s');

try {
    $dbConfig = require __DIR__ . '/../config/database.php';
    $agentConfig = require __DIR__ . '/../config/agent.php';
    $llmConfig = require __DIR__ . '/../config/llm.php';
    $waConfig = require __DIR__ . '/../config/whatsapp.php';

    $db = new DatabaseConnection($dbConfig);
    $reminderRepo = new ReminderRepository($db);
    $whatsappAdapter = WhatsAppAdapterFactory::create($waConfig);

    $settingsRepo = new SettingsRepository($db);
    $dynamicSettings = $settingsRepo->getAll(1);
    $quotaGuard = QuotaGuard::fromConfigAndSettings($waConfig, $dynamicSettings);
    if ($whatsappAdapter instanceof GreenApiAdapter) {
        $whatsappAdapter->setAllowedPhones($quotaGuard->getAllowedNumbers(), $quotaGuard->isStrict());
    }

    $llmProvider = null;
    try {
        $llmProvider = LLMProviderFactory::createWithSettings($llmConfig, $dynamicSettings);
    } catch (\Throwable $eLlm) {
        $llmProvider = null;
    }

    $logger = null;
    if ($agentConfig['logging']['enabled'] ?? false) {
        $logger = new Logger(
            $agentConfig['logging']['log_file'] ?? __DIR__ . '/../logs/agent.log',
            'info'
        );
    }

    $engine = new ReminderEngine($reminderRepo, $whatsappAdapter, $logger, $llmProvider, $db);
    $result = $engine->processDueReminders(50);

    $duration = round((microtime(true) - $startTime) * 1000, 2);

    $response = [
        'status' => 'success',
        'timestamp' => $timestamp,
        'duration_ms' => $duration,
        'gateway' => $whatsappAdapter->getGatewayName(),
        'routine_sync' => $result['routine_sync'] ?? ['generated' => 0, 'skipped_past' => 0],
        'total_found' => $result['total_found'],
        'processed' => $result['processed'],
        'skipped' => $result['skipped'],
        'failed' => $result['failed'],
        'details' => $result['details'],
    ];

    if ($isCli) {
        echo "[{$timestamp}] PROACTIVE CRON EXECUTION COMPLETE ({$duration} ms) [Gateway: {$whatsappAdapter->getGatewayName()}]\n";
        echo "Found: {$result['total_found']} | Processed: {$result['processed']} | Skipped: {$result['skipped']} | Failed: {$result['failed']}\n";
        if (!empty($result['details'])) {
            foreach ($result['details'] as $item) {
                if (($item['status'] ?? '') === 'dispatched') {
                    echo "  - [DISPATCHED] Reminder #{$item['reminder_id']} -> {$item['phone_number']}: \"{$item['task']}\"\n";
                } else {
                    echo "  - [FAILED] Reminder #{$item['reminder_id']}: " . ($item['error'] ?? 'Unknown error') . "\n";
                }
            }
        }
    } else {
        echo json_encode($response, JSON_PRETTY_PRINT);
    }

} catch (\Throwable $e) {
    $errResp = [
        'status' => 'error',
        'timestamp' => $timestamp,
        'error' => $e->getMessage(),
    ];
    if ($isCli) {
        echo "[{$timestamp}] PROACTIVE CRON ERROR: " . $e->getMessage() . "\n";
        exit(1);
    } else {
        http_response_code(500);
        echo json_encode($errResp);
    }
}
