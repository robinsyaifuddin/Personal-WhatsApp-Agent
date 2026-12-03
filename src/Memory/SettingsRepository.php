<?php

namespace ROBSCORS\Memory;

use PDO;

/**
 * SettingsRepository
 * Menangani pembacaan dan penyimpanan konfigurasi dinamis (Persona, Prompt, System Instruction, dll)
 */
class SettingsRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
    }

    /**
     * Dapatkan semua settings untuk tenant tertentu sebagai key-value array
     */
    public function getAll(int $tenantId = 1): array
    {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM settings WHERE tenant_id = :tenant_id");
        $stmt->execute(['tenant_id' => $tenantId]);
        
        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        return array_merge([
            'bot_name' => 'ROBSCORS AI Agent',
            'system_instruction' => 'Anda adalah ROBSCORS AI Agent, asisten WhatsApp pribadi yang ramah, responsif, dan cerdas.',
            'temperature' => '0.6',
            'max_tokens' => '300',
            'admin_password' => 'admin123',
        ], $rows ?: []);
    }

    /**
     * Simpan atau update satu setting
     */
    public function set(string $key, ?string $value, int $tenantId = 1): bool
    {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            INSERT INTO settings (tenant_id, setting_key, setting_value)
            VALUES (:tenant_id, :setting_key, :setting_value)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ");

        return $stmt->execute([
            'tenant_id' => $tenantId,
            'setting_key' => $key,
            'setting_value' => $value,
        ]);
    }

    /**
     * Simpan banyak settings sekaligus
     */
    public function setMultiple(array $settings, int $tenantId = 1): void
    {
        foreach ($settings as $key => $value) {
            $this->set($key, (string) $value, $tenantId);
        }
    }
}
