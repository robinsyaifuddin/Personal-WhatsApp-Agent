<?php

/**
 * ROBSCORS AI WhatsApp Agent - Inbound Webhook Endpoint
 * Menerima HTTP POST webhook dari WAHA / WhatsApp Gateway, memproses pesan dengan AI Agent & MySQL Memory,
 * dan mengirim pesan balasan secara otomatis.
 */

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\Agent\AgentCore;
use ROBSCORS\WhatsApp\WhatsAppAdapterFactory;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\ReminderEngine;

header('Content-Type: application/json');

// Log setiap request masuk untuk debugging
$logFile = __DIR__ . '/../logs/webhook_debug.log';
$logEntry = "[" . date('Y-m-d H:i:s') . "] METHOD: " . ($_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN') . PHP_EOL;

// Hanya terima HTTP POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    file_put_contents($logFile, $logEntry . "REJECTED: Method Not Allowed" . PHP_EOL . PHP_EOL, FILE_APPEND);
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed. Use POST.']);
    exit;
}

// Tangkap raw JSON body
$rawBody = file_get_contents('php://input');
file_put_contents($logFile, $logEntry . "BODY: " . $rawBody . PHP_EOL, FILE_APPEND);
if (empty($rawBody)) {
    http_response_code(400);
    echo json_encode(['error' => 'Empty payload body.']);
    exit;
}

$payload = json_decode($rawBody, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON payload.']);
    exit;
}

// Auto-Extract wa-agent.zip jika ada paket zip baru yang diupload ke server
$autoZip = __DIR__ . '/../wa-agent.zip';
if (!file_exists($autoZip)) {
    $autoZip = __DIR__ . '/wa-agent.zip';
}
if (file_exists($autoZip) && class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($autoZip) === TRUE) {
        $zip->extractTo(__DIR__ . '/../');
        $zip->close();
        @unlink($autoZip);
    }
}

try {
    // 1. Inisialisasi WhatsApp Adapter
    $waConfig = require __DIR__ . '/../config/whatsapp.php';
    $whatsappAdapter = WhatsAppAdapterFactory::create($waConfig);

    // Deteksi khusus webhook quotaExceeded dari Green-API agar tercatat jelas di log
    if (($payload['typeWebhook'] ?? '') === 'quotaExceeded') {
        $quotaDesc = $payload['quotaData']['description'] ?? 'Monthly quota exceeded';
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] GREEN-API QUOTA EXCEEDED: {$quotaDesc}" . PHP_EOL . PHP_EOL, FILE_APPEND);
        http_response_code(200);
        echo json_encode(['status' => 'ignored', 'reason' => 'Green-API quotaExceeded: ' . $quotaDesc]);
        exit;
    }

    // 2. Parse inbound webhook payload
    $inboundMessage = $whatsappAdapter->parseInboundWebhook($payload);
    if ($inboundMessage === null) {
        // Event lain (misal status update, acknowledgment, atau pesan dari bot sendiri)
        http_response_code(200);
        echo json_encode(['status' => 'ignored', 'reason' => 'Non-user message event or self message.']);
        exit;
    }

    $phoneNumber = $inboundMessage['phone_number'];
    $userText = $inboundMessage['message'];
    $userName = $inboundMessage['user_name'] ?? null;
    $messageId = $inboundMessage['message_id'] ?? null;

    // Deduplikasi Pesan (Prevent Infinite Retry Spam Loop dari Webhook Gateway)
    if (!empty($messageId)) {
        $processedMsgFile = __DIR__ . '/../logs/processed_messages.json';
        $processedMsgs = [];
        if (file_exists($processedMsgFile)) {
            $rawCache = @file_get_contents($processedMsgFile);
            $processedMsgs = json_decode($rawCache, true) ?: [];
        }
        
        $now = time();
        // Bersihkan cache pesan yang lebih dari 15 menit (900 detik)
        $processedMsgs = array_filter($processedMsgs, fn($ts) => ($now - $ts) < 900);

        if (isset($processedMsgs[$messageId])) {
            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] DUPLICATE IGNORED: Message ID {$messageId} already processed." . PHP_EOL . PHP_EOL, FILE_APPEND);
            http_response_code(200);
            echo json_encode(['status' => 'ignored', 'reason' => 'Duplicate message ID within 15 minutes.']);
            exit;
        }

        // Tandai messageId ini telah diproses
        $processedMsgs[$messageId] = $now;
        @file_put_contents($processedMsgFile, json_encode($processedMsgs));
    }

    // 2.5 Filter Otorisasi User Berbasis Database (Shield Kuota GREEN-API Developer)
    $dbConfig = require __DIR__ . '/../config/database.php';
    $db = new DatabaseConnection($dbConfig);
    $pdo = $db->getConnection();

    // Read Dynamic Settings untuk fitur Whitelist & QuotaGuard
    $settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
    $dynamicSettings = $settingsRepo->getAll(1);

    $quotaGuard = \ROBSCORS\WhatsApp\QuotaGuard::fromConfigAndSettings($waConfig, $dynamicSettings);
    if ($whatsappAdapter instanceof \ROBSCORS\WhatsApp\Adapters\GreenApiAdapter) {
        $whatsappAdapter->setAllowedPhones($quotaGuard->getAllowedNumbers(), $quotaGuard->isStrict());
    }

    $normalizedSenderPhone = \ROBSCORS\Memory\UserRepository::normalizePhoneNumber($phoneNumber);

    // Strict Quota Guard: hanya layani 1 nomor owner utama + maks 1 nomor test (tolak semua grup/nomor lain)
    if (!$quotaGuard->isAllowed($normalizedSenderPhone)) {
        file_put_contents(
            $logFile,
            "[" . date('Y-m-d H:i:s') . "] REJECTED (QUOTA GUARD): Nomor {$phoneNumber} (Normalized: {$normalizedSenderPhone}) tidak masuk daftar izin (Owner: {$quotaGuard->getOwnerPhone()}" . ($quotaGuard->getTestPhone() ? ", Test: {$quotaGuard->getTestPhone()}" : "") . ")." . PHP_EOL . PHP_EOL,
            FILE_APPEND
        );
        http_response_code(200);
        echo json_encode([
            'status' => 'ignored',
            'reason' => 'Diblokir QuotaGuard: bot hanya melayani nomor owner dan maksimal 1 nomor test.',
        ]);
        exit;
    }

    $enableWhitelist = ($dynamicSettings['enable_user_whitelist'] ?? '1') !== '0' && ($dynamicSettings['enable_user_whitelist'] ?? 'true') !== 'false';

    if ($enableWhitelist) {
        $cleanPhoneDigits = preg_replace('/[^\d]/', '', $phoneNumber);

        $stmtAuthCheck = $pdo->prepare("
            SELECT id, name FROM users 
            WHERE phone_number = :normalized_phone 
               OR phone_number = :raw_phone 
               OR REPLACE(REPLACE(phone_number, '+', ''), '-', '') = :clean_digits 
            LIMIT 1
        ");
        $stmtAuthCheck->execute([
            'normalized_phone' => $normalizedSenderPhone,
            'raw_phone'        => $phoneNumber,
            'clean_digits'     => $cleanPhoneDigits
        ]);
        $allowedUser = $stmtAuthCheck->fetch(\PDO::FETCH_ASSOC);

        // Jika nomor adalah test_phone_number yang dikonfigurasi di QuotaGuard, izinkan walau belum ada di tabel users
        if (!$allowedUser && $quotaGuard->getTestPhone() !== $normalizedSenderPhone) {
            file_put_contents(
                $logFile, 
                "[" . date('Y-m-d H:i:s') . "] REJECTED (UNAUTHORIZED): Nomor {$phoneNumber} (Normalized: {$normalizedSenderPhone}) tidak terdaftar di database users." . PHP_EOL . PHP_EOL, 
                FILE_APPEND
            );
            http_response_code(200);
            echo json_encode([
                'status' => 'ignored', 
                'reason' => 'Nomor WhatsApp Anda tidak terdaftar di sistem. Akses ditolak untuk menghemat kuota.'
            ]);
            exit;
        }
    }

    // Kirim indikator "mengetik..." (typing presence) ke WhatsApp pengguna secara instan
    $whatsappAdapter->sendTypingPresence($phoneNumber);

    // 3. Load komponen Core Agent & Memory System
    $llmConfig = require __DIR__ . '/../config/llm.php';
    $agentConfig = require __DIR__ . '/../config/agent.php';
    
    // Fitur Reset Chat Otomatis jika User Ketik 'reset' / '/reset' / 'mulai ulang'
    $cleanUserMsg = strtolower(trim($userText));
    if (in_array($cleanUserMsg, ['reset', '/reset', 'mulai ulang', 'reset chat', 'bersihkan chat'])) {
        $pdo = $db->getConnection();
        $userRow = $pdo->prepare("SELECT id FROM users WHERE phone_number = :phone");
        $userRow->execute(['phone' => $phoneNumber]);
        $uId = $userRow->fetchColumn();
        if ($uId) {
            $convRow = $pdo->prepare("SELECT id FROM conversations WHERE user_id = :uid AND status = 'active'");
            $convRow->execute(['uid' => $uId]);
            $cId = $convRow->fetchColumn();
            if ($cId) {
                $pdo->exec("DELETE FROM messages WHERE conversation_id = {$cId}");
                $pdo->exec("UPDATE conversations SET status = 'archived' WHERE id = {$cId}");
            }
        }
        $resetReply = "haii, aku reta..aku di sini yang temenin kamu kalo km butuh, klo ada perlu chat aku apa aja keperluan kamu yaa, makasih udah mau hubungi aku. jangan marahin aku kalo aku salah jawab, krna aku msih dikembangin dan terus belajar..";
        $whatsappAdapter->sendMessage($phoneNumber, $resetReply);
        echo json_encode(['status' => 'success', 'agent_response' => $resetReply]);
        exit;
    }
    
    // Read Dynamic Persona & Settings from Database
    $settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
    $dynamicSettings = $settingsRepo->getAll(1);
    
    if (!empty($dynamicSettings['system_instruction'])) {
        $agentConfig['system_instruction'] = $dynamicSettings['system_instruction'];
    }
    if (!empty($dynamicSettings['temperature'])) {
        $agentConfig['temperature'] = (float) $dynamicSettings['temperature'];
    }
    if (!empty($dynamicSettings['max_tokens'])) {
        $agentConfig['max_tokens'] = (int) $dynamicSettings['max_tokens'];
    }

    if (!empty($dynamicSettings['primary_provider'])) {
        $llmConfig['primary_provider'] = $dynamicSettings['primary_provider'];
    }
    if (!empty($dynamicSettings['backup_provider'])) {
        $llmConfig['backup_provider'] = $dynamicSettings['backup_provider'];
    }
    if (!empty($dynamicSettings['groq_api_key']) && str_starts_with(trim($dynamicSettings['groq_api_key']), 'gsk_')) {
        $llmConfig['groq']['api_key'] = trim($dynamicSettings['groq_api_key']);
    }
    if (!empty($dynamicSettings['gemini_api_key']) && (str_starts_with(trim($dynamicSettings['gemini_api_key']), 'AIzaSy') || str_starts_with(trim($dynamicSettings['gemini_api_key']), 'AIza'))) {
        $llmConfig['gemini']['api_key'] = trim($dynamicSettings['gemini_api_key']);
    }
    if (!empty($dynamicSettings['openai_api_key']) && str_starts_with(trim($dynamicSettings['openai_api_key']), 'sk-')) {
        $llmConfig['openai']['api_key'] = trim($dynamicSettings['openai_api_key']);
    }
    if (!empty($dynamicSettings['deepseek_api_key']) && str_starts_with(trim($dynamicSettings['deepseek_api_key']), 'sk-')) {
        $llmConfig['deepseek']['api_key'] = trim($dynamicSettings['deepseek_api_key']);
    }

    $memoryManager = new MemoryManager($db);
    $memoryManager->setWhatsAppAdapter($whatsappAdapter);

    $llmProvider = LLMProviderFactory::create($llmConfig);
    $agent = new AgentCore($llmProvider, $agentConfig);
    $memoryManager->setAgent($agent);

    // 3.5 Check & Handle Pure Emoji Reactions (👍, ❤️, 😂, 😮, 😢, 🙏, 🤝)
    $emojiHandler = new \ROBSCORS\Agent\EmojiReactionHandler();
    $detectedEmoji = $emojiHandler->detectEmoji($userText);

    if ($detectedEmoji !== null && $emojiHandler->isPureEmoji($userText)) {
        $pdo = $db->getConnection();
        $userRow = $pdo->prepare("SELECT id FROM users WHERE phone_number = :phone");
        $userRow->execute(['phone' => $phoneNumber]);
        $uId = $userRow->fetchColumn();
        $history = [];
        $cId = null;

        if ($uId) {
            $convRow = $pdo->prepare("SELECT id FROM conversations WHERE user_id = :uid AND status = 'active'");
            $convRow->execute(['uid' => $uId]);
            $cId = $convRow->fetchColumn();
            if ($cId) {
                $convRepo = new \ROBSCORS\Memory\ConversationRepository($db);
                $history = $convRepo->getConversationHistory((int)$cId);
            }
        }

        $emojiRes = $emojiHandler->handleEmojiResponse($detectedEmoji, $phoneNumber, $memoryManager, $history);
        if (!empty($emojiRes['handled'])) {
            $responseText = $emojiRes['response'];
            
            // Simpan riwayat percakapan emoji
            if ($uId && $cId) {
                $convRepo = new \ROBSCORS\Memory\ConversationRepository($db);
                $convRepo->saveMessage((int)$cId, 'user', $userText);
                $convRepo->saveMessage((int)$cId, 'assistant', $responseText);
            }

            usleep(rand(1000000, 2000000));
            $sendResult = $whatsappAdapter->sendMessage($phoneNumber, $responseText);

            file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] EMOJI HANDLED ({$detectedEmoji}): Replied to {$phoneNumber}" . PHP_EOL . PHP_EOL, FILE_APPEND);

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'emoji' => $detectedEmoji,
                'agent_response' => $responseText,
                'send_result' => $sendResult,
            ]);
            exit;
        }
    }

    // 4. Proses pesan melalui Agent & Memory
    $agentResult = $memoryManager->processMessage($phoneNumber, $userText, $userName);

    if (!$agentResult['success']) {
        throw new \Exception("Agent processing error: " . ($agentResult['error'] ?? 'Unknown error'));
    }

    $responseText = $agentResult['response'];

    // Simulasi Waktu Ketik Manusia (Human Typing Simulation Delay 1.5 - 3 detik agar terkesan mengetik di HP)
    usleep(rand(1500000, 3000000));

    // 5. Kirim pesan balasan WhatsApp via WhatsApp Adapter
    $sendResult = $whatsappAdapter->sendMessage($phoneNumber, $responseText);

    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] SUCCESS: Replied to {$phoneNumber} - Result: " . json_encode($sendResult) . PHP_EOL . PHP_EOL, FILE_APPEND);

    // 6. Pasif Check & Dispatch Proactive Reminders yang Jatuh Tempo
    try {
        $reminderRepo = new ReminderRepository($db);
        $reminderEngine = new ReminderEngine($reminderRepo, $whatsappAdapter);
        $reminderEngine->processDueReminders(10);
    } catch (\Throwable $eRem) {
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] REMINDER WARNING: " . $eRem->getMessage() . PHP_EOL, FILE_APPEND);
    }

    http_response_code(200);
    echo json_encode([
        'status' => 'success',
        'gateway' => $whatsappAdapter->getGatewayName(),
        'phone_number' => $phoneNumber,
        'agent_response' => $responseText,
        'send_result' => $sendResult,
    ]);

} catch (\Throwable $e) {
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] EXCEPTION: " . $e->getMessage() . PHP_EOL . PHP_EOL, FILE_APPEND);
    
    // Kirim balasan ramah ke WhatsApp pengguna jika terjadi error tak terduga (dengan Cooldown Filter)
    if (isset($whatsappAdapter) && !empty($phoneNumber)) {
        try {
            $cooldownFile = __DIR__ . '/../logs/fallback_cooldown.json';
            $now = time();
            $cooldownData = [];
            if (file_exists($cooldownFile)) {
                $cooldownData = json_decode(@file_get_contents($cooldownFile), true) ?: [];
            }
            $lastFallbackTime = $cooldownData[$phoneNumber] ?? 0;

            // Hanya kirim fallback message jika sudah > 180 detik (3 menit) sejak fallback terakhir ke nomor ini
            if (($now - $lastFallbackTime) >= 180) {
                $cooldownData[$phoneNumber] = $now;
                @file_put_contents($cooldownFile, json_encode($cooldownData));

                $fallbackMsg = "Aduhh maaf yaa, Reta lagi agak pusing/server AI lagi sibuk banget nihh 🥺. Coba chat Reta sebentar lagi yaa!";
                $whatsappAdapter->sendMessage($phoneNumber, $fallbackMsg);
            } else {
                file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] FALLBACK SKIPPED: Cooldown active for {$phoneNumber}" . PHP_EOL . PHP_EOL, FILE_APPEND);
            }
        } catch (\Throwable $eFallback) {
            // Abaikan error balasan fallback
        }
    }

    // PENTING: Kembalikan status HTTP 200 OK agar WhatsApp Gateway menghentikan retry otomatis (anti-spam)
    http_response_code(200);
    echo json_encode([
        'status' => 'error_handled',
        'error' => $e->getMessage(),
    ]);
}
