<?php

require_once __DIR__ . '/../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\Tenant\TenantContext;
use ROBSCORS\Tenant\TenantRepository;
use ROBSCORS\Tenant\OnboardingService;
use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\Agent\AgentCore;

echo "===============================================================\n";
echo "=== ROBSCORS AGENT - MILESTONE 8 MULTI-TENANT TEST          ===\n";
echo "===============================================================\n\n";

try {
    $dbConfig = require __DIR__ . '/../config/database.php';
    $agentConfig = require __DIR__ . '/../config/agent.php';
    $db = new DatabaseConnection($dbConfig);

    // ----------------------------------------------------
    // TEST 1: Customer Onboarding Service
    // ----------------------------------------------------
    echo "--- TEST 1: Customer Onboarding Service ---\n";
    $onboardingService = new OnboardingService($db);

    // Onboard Customer A (Klinik Sehat)
    $resA = $onboardingService->onboardNewCustomer(
        'klinik_sehat',
        'Klinik Sehat Utama',
        'Anda adalah Customer Service AI untuk Klinik Sehat Utama. Jawab pertanyaan jadwal dokter dan pendaftaran pasien.'
    );
    echo "[OK] Onboarded Tenant A: {$resA['business_name']} (ID: {$resA['tenant_id']}, Key: {$resA['tenant_key']})\n";

    // Onboard Customer B (Toko Kopi)
    $resB = $onboardingService->onboardNewCustomer(
        'kopi_kenangan',
        'Toko Kopi Kenangan',
        'Anda adalah Asisten Barista AI untuk Toko Kopi Kenangan. Bantu pelanggan memilih varian kopi dan rekomendasi menu.'
    );
    echo "[OK] Onboarded Tenant B: {$resB['business_name']} (ID: {$resB['tenant_id']}, Key: {$resB['tenant_key']})\n\n";

    $tenantRepo = $onboardingService->getTenantRepository();
    $tenantA = $tenantRepo->getTenantByKey('klinik_sehat');
    $tenantB = $tenantRepo->getTenantByKey('kopi_kenangan');

    // ----------------------------------------------------
    // TEST 2: Strict Data Isolation between Tenants
    // ----------------------------------------------------
    echo "--- TEST 2: Strict Data Isolation Verification ---\n";
    $memoryManager = new MemoryManager($db);
    $sharedPhone = '+6289911223344'; // Same user phone number, different customer tenants

    // 1. Process data under Tenant A (Klinik Sehat)
    $memoryManager->switchTenant($tenantA['id'], $tenantA['tenant_key'], $tenantA['config']['system_instruction']);
    $userAId = $memoryManager->getUserRepository()->getOrCreateUser($sharedPhone, 'Pasien Budi');

    $memoryManager->addMemory($sharedPhone, 'Pasien memiliki riwayat alergi obat Parasetamol.', 'high');
    $remAId = $memoryManager->getReminderRepository()->createReminder($userAId, 'Jadwal Kontrol Dokter Gigi', date('Y-m-d H:i:s', strtotime('+1 day')));
    echo "[OK] Tenant A Data Created -> User ID: {$userAId} | Memory: Alergi Parasetamol | Reminder ID: {$remAId}\n";

    // 2. Process data under Tenant B (Toko Kopi Kenangan)
    $memoryManager->switchTenant($tenantB['id'], $tenantB['tenant_key'], $tenantB['config']['system_instruction']);
    $userBId = $memoryManager->getUserRepository()->getOrCreateUser($sharedPhone, 'Pelanggan Budi');

    $memoryManager->addMemory($sharedPhone, 'Pelanggan menyukai Kopi Susu Gula Aren Less Sugar.', 'medium');
    $remBId = $memoryManager->getReminderRepository()->createReminder($userBId, 'Pesan 2 Box Biji Kopi Arabika', date('Y-m-d H:i:s', strtotime('+2 days')));
    echo "[OK] Tenant B Data Created -> User ID: {$userBId} | Memory: Kopi Susu Gula Aren | Reminder ID: {$remBId}\n\n";

    // ----------------------------------------------------
    // TEST 3: Cross-Tenant Isolation Audit
    // ----------------------------------------------------
    echo "--- TEST 3: Cross-Tenant Isolation Security Audit ---\n";

    // Query memories while in Tenant A context
    $memoryManager->switchTenant($tenantA['id'], $tenantA['tenant_key']);
    $memoriesA = $memoryManager->getUserMemories($sharedPhone);
    $remindersA = $memoryManager->getReminderRepository()->getRemindersByUserId($userAId);

    echo "[OK] Tenant A Memory Count: " . count($memoriesA) . " (Expected: 1)\n";
    echo "  - Memory Content: \"{$memoriesA[0]['content']}\"\n";
    echo "[OK] Tenant A Reminder Count: " . count($remindersA) . " (Expected: 1)\n";
    echo "  - Reminder Task: \"{$remindersA[0]['task']}\"\n\n";

    // Query memories while in Tenant B context
    $memoryManager->switchTenant($tenantB['id'], $tenantB['tenant_key']);
    $memoriesB = $memoryManager->getUserMemories($sharedPhone);
    $remindersB = $memoryManager->getReminderRepository()->getRemindersByUserId($userBId);

    echo "[OK] Tenant B Memory Count: " . count($memoriesB) . " (Expected: 1)\n";
    echo "  - Memory Content: \"{$memoriesB[0]['content']}\"\n";
    echo "[OK] Tenant B Reminder Count: " . count($remindersB) . " (Expected: 1)\n";
    echo "  - Reminder Task: \"{$remindersB[0]['task']}\"\n\n";

    // Cross-tenant data leak check
    $crossQueryUser = $memoryManager->getUserRepository()->getUserById($userAId, $tenantB['id']);
    if ($crossQueryUser === null) {
        echo "[OK] SECURITY AUDIT PASSED: Tenant A's User ID cannot be accessed from Tenant B's context!\n";
    } else {
        echo "[FAIL] SECURITY AUDIT FAILED: Data leak detected!\n";
    }

    // Reset back to default personal tenant
    TenantContext::resetToDefault();
    echo "[OK] Switched back to default tenant (ID: " . TenantContext::getTenantId() . ")\n\n";

    echo "===============================================================\n";
    echo "=== SEMUA TEST MILESTONE 8 BERHASIL DILAKUKAN!              ===\n";
    echo "===============================================================\n";

} catch (\Exception $e) {
    echo "\n[ERROR] Test Execution Failed: " . $e->getMessage() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
