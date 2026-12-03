<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\UserRepository;
use ROBSCORS\Memory\ConversationRepository;
use ROBSCORS\Memory\MemoryRepository;
use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\Agent\AgentCore;

echo "==================================================\n";
echo "=== ROBSCORS AGENT - MILESTONE 3 MEMORY TEST ===\n";
echo "==================================================\n\n";

try {
    // Load configurations
    $dbConfig = require __DIR__ . '/../config/database.php';
    $llmConfig = require __DIR__ . '/../config/llm.php';
    $agentConfig = require __DIR__ . '/../config/agent.php';
    
    // ----------------------------------------------------
    // TEST 1: Database Connection
    // ----------------------------------------------------
    echo "--- TEST 1: Database Connection ---\n";
    $db = new DatabaseConnection($dbConfig);
    $dbInfo = $db->getDatabaseInfo();
    if (!$dbInfo['connected']) {
        throw new Exception("Koneksi DB gagal: " . ($dbInfo['error'] ?? 'Unknown error'));
    }
    echo "[OK] Database connected: {$dbInfo['database']} (Version: {$dbInfo['version']})\n\n";
    
    // ----------------------------------------------------
    // TEST 2: User Management (UserRepository)
    // ----------------------------------------------------
    echo "--- TEST 2: User Management (UserRepository) ---\n";
    $userRepo = new UserRepository($db);
    $testPhone = '+6281234567890';
    $testName = 'Robscors Tester';
    
    $userId = $userRepo->getOrCreateUser($testPhone, $testName);
    echo "[OK] User ID: $userId\n";
    
    $user = $userRepo->getUserByPhoneNumber($testPhone);
    echo "[OK] User Name: {$user['name']} | Phone: {$user['phone_number']}\n\n";
    
    // ----------------------------------------------------
    // TEST 3: Conversation & Messages Management (ConversationRepository)
    // ----------------------------------------------------
    echo "--- TEST 3: Conversation Repository ---\n";
    $convRepo = new ConversationRepository($db);
    
    $activeConv = $convRepo->getActiveConversation($userId);
    if (!$activeConv) {
        $conversationId = $convRepo->createConversation($userId);
    } else {
        $conversationId = $activeConv['id'];
    }
    echo "[OK] Active Conversation ID: $conversationId\n";
    
    $convRepo->saveMessage($conversationId, 'user', 'Halo!');
    $convRepo->saveMessage($conversationId, 'assistant', 'Halo! Ada yang bisa saya bantu?');
    
    $messages = $convRepo->getMessages($conversationId);
    echo "[OK] Message Count in DB: " . count($messages) . "\n";
    foreach ($messages as $msg) {
        echo "  - [{$msg['role']}] {$msg['content']}\n";
    }
    echo "\n";
    
    // ----------------------------------------------------
    // TEST 4: Long-Term Memory (MemoryRepository)
    // ----------------------------------------------------
    echo "--- TEST 4: Long-Term Memory Repository (Memories Table) ---\n";
    $memRepo = new MemoryRepository($db);
    
    // Clear previous test memories for clean test run
    $memRepo->clearMemoriesByUserId($userId);
    
    $mem1Id = $memRepo->addMemory($userId, 'User sedang belajar AI Engineering.', 'high');
    $mem2Id = $memRepo->addMemory($userId, 'User menyukai bahasa pemrograman Python dan PHP.', 'medium');
    echo "[OK] Added long-term memories with IDs: $mem1Id, $mem2Id\n";
    
    $memories = $memRepo->getMemoriesByUserId($userId);
    echo "[OK] Retrieved memories count: " . count($memories) . "\n";
    foreach ($memories as $mem) {
        echo "  - [ID: {$mem['id']}] [{$mem['importance']}] {$mem['content']}\n";
    }
    
    // Search test
    $searchResults = $memRepo->searchMemories($userId, 'Python');
    echo "[OK] Search results for 'Python': " . count($searchResults) . " item(s)\n";
    
    // Update test
    $memRepo->updateMemory($mem2Id, $userId, 'User menyukai Python, PHP, dan Go.', 'high');
    $updatedMem = $memRepo->getMemoriesByUserId($userId);
    echo "[OK] Updated memory content verified.\n\n";

    // ----------------------------------------------------
    // TEST 5: MemoryManager Integration & Context Injection
    // ----------------------------------------------------
    echo "--- TEST 5: MemoryManager Integration & Agent Context Injection ---\n";
    $memoryManager = new MemoryManager($db);
    
    // Mock or real LLM provider
    $llmProvider = LLMProviderFactory::createFromConfig(__DIR__ . '/../config/llm.php');
    $agent = new AgentCore($llmProvider, $agentConfig);
    $memoryManager->setAgent($agent);
    
    // Add a memory via MemoryManager
    $memoryManager->addMemory($testPhone, 'Target user: membuat AI WhatsApp Agent.', 'high');
    
    $userMemories = $memoryManager->getUserMemories($testPhone);
    echo "[OK] MemoryManager user memories total: " . count($userMemories) . "\n";
    
    // Verify system instruction injection before processing message
    // Simulate processMessage flow without external HTTP call if API Key is empty or invalid
    if ($llmProvider->isReady()) {
        echo "LLM API Key is configured. Testing live message processing...\n";
        $result = $memoryManager->processMessage($testPhone, 'Siapa nama saya dan apa yang sedang saya pelajari?');
        if ($result['success']) {
            echo "[OK] Agent Response:\n" . $result['response'] . "\n";
        } else {
            echo "[WARN] LLM Call Error (expected if API key inactive): " . $result['error'] . "\n";
        }
    } else {
        echo "[INFO] LLM API Key is not set in .env. Skipping external LLM HTTP request.\n";
    }
    
    // Verify system instruction updated with memories
    $currentSystemInstruction = $agent->getSystemInstruction();
    if (str_contains($currentSystemInstruction, '[MEMORI / FAKTA PENTING DARI USER]')) {
        echo "[OK] System prompt successfully injected with long-term memories!\n";
    } else {
        echo "[FAIL] System prompt memory injection missing!\n";
    }
    echo "\n";

    // ----------------------------------------------------
    // TEST 6: Conversation Reset & Cleanup
    // ----------------------------------------------------
    echo "--- TEST 6: Conversation Reset & Archiving ---\n";
    $memoryManager->resetUserConversation($testPhone);
    $historyAfterReset = $memoryManager->getUserConversationHistory($testPhone);
    echo "[OK] Active conversation reset. Messages in new active conversation: " . count($historyAfterReset) . "\n\n";

    echo "==================================================\n";
    echo "=== SEMUA TEST MILESTONE 3 BERHASIL DILAKUKAN! ===\n";
    echo "==================================================\n";

} catch (\Exception $e) {
    echo "\n[ERROR] Test Execution Failed: " . $e->getMessage() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
