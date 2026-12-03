<?php

namespace ROBSCORS\Memory;

use ROBSCORS\Tenant\TenantContext;
use PDO;

/**
 * User Repository (Multi-Tenant Isolated)
 * Menangani user management dan identification dengan tenant isolation
 */
class UserRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
    }

    /**
     * Helper: Normalisasi nomor HP ke format standar tanpa tanda + (contoh: "+628123" -> "628123")
     */
    public static function normalizePhoneNumber(string $phone): string
    {
        if (str_contains($phone, '@lid')) {
            return $phone;
        }
        $digits = preg_replace('/[^\d]/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Get atau buat user berdasarkan phone number untuk tenant aktif
     */
    public function getOrCreateUser(string $phoneNumber, string $name = null, ?int $tenantId = null): int
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $phoneNumber = self::normalizePhoneNumber($phoneNumber);
        $pdo = $this->db->getConnection();
        
        // Cek apakah user sudah ada untuk tenant ini
        $stmt = $pdo->prepare("
            SELECT id FROM users 
            WHERE phone_number = :phone_number AND tenant_id = :tenant_id
        ");
        
        $stmt->execute([
            'phone_number' => $phoneNumber,
            'tenant_id' => $tenantId,
        ]);
        $user = $stmt->fetch();
        
        if ($user) {
            if ($name !== null) {
                $updateStmt = $pdo->prepare("
                    UPDATE users 
                    SET name = :name, updated_at = NOW() 
                    WHERE id = :user_id AND tenant_id = :tenant_id
                ");
                $updateStmt->execute([
                    'name' => $name,
                    'user_id' => $user['id'],
                    'tenant_id' => $tenantId,
                ]);
            }
            
            return (int) $user['id'];
        }
        
        // Buat user baru
        $insertStmt = $pdo->prepare("
            INSERT INTO users (tenant_id, phone_number, name, created_at, updated_at)
            VALUES (:tenant_id, :phone_number, :name, NOW(), NOW())
        ");
        
        $insertStmt->execute([
            'tenant_id' => $tenantId,
            'phone_number' => $phoneNumber,
            'name' => $name,
        ]);
        
        return (int) $pdo->lastInsertId();
    }

    /**
     * Get user by ID untuk tenant aktif
     */
    public function getUserById(int $userId, ?int $tenantId = null): ?array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            SELECT * FROM users 
            WHERE id = :user_id AND tenant_id = :tenant_id
        ");
        
        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
        $user = $stmt->fetch();
        
        return $user ?: null;
    }

    /**
     * Get user by phone number untuk tenant aktif
     */
    public function getUserByPhoneNumber(string $phoneNumber, ?int $tenantId = null): ?array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $phoneNumber = self::normalizePhoneNumber($phoneNumber);
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            SELECT * FROM users 
            WHERE phone_number = :phone_number AND tenant_id = :tenant_id
        ");
        
        $stmt->execute([
            'phone_number' => $phoneNumber,
            'tenant_id' => $tenantId,
        ]);
        $user = $stmt->fetch();
        
        return $user ?: null;
    }

    /**
     * Update user name
     */
    public function updateUserName(int $userId, string $name, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            UPDATE users 
            SET name = :name, updated_at = NOW() 
            WHERE id = :user_id AND tenant_id = :tenant_id
        ");
        
        $stmt->execute([
            'name' => $name,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * Get semua users milik tenant aktif
     */
    public function getAllUsers(int $limit = 100, int $offset = 0, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            SELECT * FROM users 
            WHERE tenant_id = :tenant_id
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        
        $stmt->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
}
