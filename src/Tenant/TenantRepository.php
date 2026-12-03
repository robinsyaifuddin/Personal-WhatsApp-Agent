<?php

namespace ROBSCORS\Tenant;

use ROBSCORS\Memory\DatabaseConnection;
use PDO;

/**
 * Tenant Repository
 * Menangani pembuatan, pengambilan, dan pengelolaan data tenant/pelanggan bisnis
 */
class TenantRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        $this->ensureSchemaUpdated();
    }

    /**
     * Memastikan tabel tenants dan kolom tenant_id sudah ada di database (Migration Helper)
     */
    private function ensureSchemaUpdated(): void
    {
        $pdo = $this->db->getConnection();

        // 1. Buat tabel tenants jika belum ada
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS tenants (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tenant_key VARCHAR(50) NOT NULL UNIQUE,
                name VARCHAR(100) NOT NULL,
                status ENUM('active', 'suspended', 'inactive') DEFAULT 'active',
                config JSON NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_tenant_key (tenant_key),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Seed default tenant jika belum ada
        $pdo->exec("
            INSERT IGNORE INTO tenants (id, tenant_key, name, status, created_at, updated_at)
            VALUES (1, 'default', 'ROBSCORS Personal Tenant', 'active', NOW(), NOW());
        ");

        // 2. Tambah kolom tenant_id ke tabel users, conversations, memories, reminders jika belum ada
        $tables = ['users', 'conversations', 'memories', 'reminders'];
        foreach ($tables as $table) {
            $stmt = $pdo->query("SHOW COLUMNS FROM {$table} LIKE 'tenant_id'");
            if ($stmt->rowCount() === 0) {
                $pdo->exec("ALTER TABLE {$table} ADD COLUMN tenant_id INT NOT NULL DEFAULT 1 AFTER id");
                $pdo->exec("ALTER TABLE {$table} ADD INDEX idx_tenant_id (tenant_id)");
            }
        }

        // 3. Modifikasi unique constraint pada tabel users menjadi composite (tenant_id, phone_number)
        try {
            $pdo->exec("ALTER TABLE users DROP INDEX phone_number");
        } catch (\Throwable $e) {
            // Index single phone_number mungkin sudah tidak ada
        }

        try {
            $pdo->exec("ALTER TABLE users ADD UNIQUE KEY uk_tenant_phone (tenant_id, phone_number)");
        } catch (\Throwable $e) {
            // Composite key uk_tenant_phone sudah ada
        }
    }

    /**
     * Buat tenant/pelanggan baru
     */
    public function createTenant(string $tenantKey, string $name, array $config = []): int
    {
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            INSERT INTO tenants (tenant_key, name, status, config, created_at, updated_at)
            VALUES (:tenant_key, :name, 'active', :config, NOW(), NOW())
        ");

        $stmt->execute([
            'tenant_key' => $tenantKey,
            'name' => $name,
            'config' => json_encode($config),
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Dapatkan tenant berdasarkan tenant_key
     */
    public function getTenantByKey(string $tenantKey): ?array
    {
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            SELECT * FROM tenants 
            WHERE tenant_key = :tenant_key
        ");

        $stmt->execute(['tenant_key' => $tenantKey]);
        $tenant = $stmt->fetch();

        if ($tenant && !empty($tenant['config'])) {
            $tenant['config'] = json_decode($tenant['config'], true);
        }

        return $tenant ?: null;
    }

    /**
     * Dapatkan tenant berdasarkan ID
     */
    public function getTenantById(int $tenantId): ?array
    {
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            SELECT * FROM tenants 
            WHERE id = :id
        ");

        $stmt->execute(['id' => $tenantId]);
        $tenant = $stmt->fetch();

        if ($tenant && !empty($tenant['config'])) {
            $tenant['config'] = json_decode($tenant['config'], true);
        }

        return $tenant ?: null;
    }

    /**
     * Update konfigurasi tenant
     */
    public function updateTenantConfig(int $tenantId, array $config): bool
    {
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            UPDATE tenants 
            SET config = :config, updated_at = NOW() 
            WHERE id = :id
        ");

        return $stmt->execute([
            'config' => json_encode($config),
            'id' => $tenantId,
        ]);
    }
}
