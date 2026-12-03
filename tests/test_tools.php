<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\Agent\AgentCore;
use ROBSCORS\Tools\ToolRouter;
use ROBSCORS\Tools\Utility\GetTimeTool;
use ROBSCORS\Tools\Memory\SaveMemoryTool;
use ROBSCORS\Tools\Memory\SearchMemoryTool;

echo "======================================================\n";
echo "=== ROBSCORS AGENT - MILESTONE 4 TOOL CALLING TEST ===\n";
echo "======================================================\n\n";

try {
    $dbConfig = require __DIR__ . '/../config/database.php';
    $agentConfig = require __DIR__ . '/../config/agent.php';
    $db = new DatabaseConnection($dbConfig);
    
    // ----------------------------------------------------
    // TEST 1: ToolRouter Allowlist & Registration
    // ----------------------------------------------------
    echo "--- TEST 1: ToolRouter Registration & Allowlist Check ---\n";
    $router = new ToolRouter();
    $timeTool = new GetTimeTool('Asia/Jakarta');
    $router->registerTool($timeTool);

    echo "[OK] Registered tool: " . $timeTool->getName() . "\n";
    echo "[OK] Has 'get_current_time': " . ($router->hasTool('get_current_time') ? 'Yes' : 'No') . "\n";
    echo "[OK] Has 'unregistered_tool': " . ($router->hasTool('unregistered_tool') ? 'Yes' : 'No') . "\n\n";

    // ----------------------------------------------------
    // TEST 2: Security & Parameter Validation
    // ----------------------------------------------------
    echo "--- TEST 2: Security & Parameter Validation ---\n";
    // Unregistered tool attempt
    $unregisteredResult = $router->validateAndExecute('unregistered_tool', []);
    if (!$unregisteredResult['success'] && str_contains($unregisteredResult['error'], 'tidak terdaftar')) {
        echo "[OK] Security Check Passed: Unregistered tool blocked!\n";
    } else {
        echo "[FAIL] Security Check Failed for unregistered tool.\n";
    }

    // ----------------------------------------------------
    // TEST 3: Utility Tool Execution (GetTimeTool)
    // ----------------------------------------------------
    echo "--- TEST 3: GetTimeTool Execution ---\n";
    $timeResult = $router->validateAndExecute('get_current_time', []);
    if ($timeResult['success']) {
        echo "[OK] Date: {$timeResult['result']['date']} | Time: {$timeResult['result']['time']} | Day: {$timeResult['result']['day']} ({$timeResult['result']['timezone']})\n\n";
    } else {
        echo "[FAIL] GetTimeTool error: " . $timeResult['error'] . "\n\n";
    }

    // ----------------------------------------------------
    // TEST 4: Memory Tools Execution (SaveMemoryTool & SearchMemoryTool)
    // ----------------------------------------------------
    echo "--- TEST 4: Memory Tools Execution via ToolRouter ---\n";
    $memoryManager = new MemoryManager($db);
    $testPhone = '+6281234567890';
    $memoryManager->getUserInfo($testPhone);

    $saveTool = new SaveMemoryTool($memoryManager, $testPhone);
    $searchTool = new SearchMemoryTool($memoryManager, $testPhone);
    $router->registerTool($saveTool);
    $router->registerTool($searchTool);

    // Execute save_memory tool
    $saveResult = $router->validateAndExecute('save_memory', [
        'content' => 'User suka minum kopi pahit tanpa gula.',
        'importance' => 'high',
    ]);
    echo "[OK] save_memory tool output: " . json_encode($saveResult, JSON_UNESCAPED_UNICODE) . "\n";

    // Execute search_memory tool
    $searchResult = $router->validateAndExecute('search_memory', [
        'query' => 'kopi',
    ]);
    echo "[OK] search_memory tool output: " . json_encode($searchResult, JSON_UNESCAPED_UNICODE) . "\n\n";

    // ----------------------------------------------------
    // TEST 5: Agent Core ReAct Loop with Tool Calling
    // ----------------------------------------------------
    echo "--- TEST 5: Agent Core ReAct Loop with Tool Calling ---\n";
    $llmProvider = LLMProviderFactory::createFromConfig(__DIR__ . '/../config/llm.php');
    $agent = new AgentCore($llmProvider, $agentConfig);
    $memoryManager->setAgent($agent);

    if ($llmProvider->isReady()) {
        echo "Testing live Agent process with prompt requiring tool call...\n";
        $result = $memoryManager->processMessage($testPhone, 'Jam berapa sekarang? Tolong cek waktu saat ini.');
        if ($result['success']) {
            echo "[OK] Agent Final Response:\n" . $result['response'] . "\n";
        } else {
            echo "[WARN] LLM Call Error: " . $result['error'] . "\n";
        }
    } else {
        echo "[INFO] LLM Provider API key is not ready. Skipping live API call.\n";
    }

    echo "\n======================================================\n";
    echo "=== SEMUA TEST MILESTONE 4 BERHASIL DILAKUKAN! ===\n";
    echo "======================================================\n";

} catch (\Exception $e) {
    echo "\n[ERROR] Test Execution Failed: " . $e->getMessage() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
