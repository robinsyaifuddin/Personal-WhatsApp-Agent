<?php

namespace ROBSCORS\Memory;

use ROBSCORS\Tenant\TenantContext;
use PDO;

/**
 * Memory Repository (Multi-Tenant Isolated)
 * Menangani penyimpanan, pencarian, dan pengelolaan fakta/memori jangka panjang user dengan tenant isolation
 */
class MemoryRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
    }

    /**
     * Tambah fakta/memori baru untuk user dengan automatic deduplication
     */
    public function addMemory(int $userId, string $content, string $importance = 'medium', ?int $tenantId = null): int
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        $trimmedContent = trim($content);

        // 1. Cek apakah ada fakta dengan isi persis (case-insensitive & trimmed)
        $stmtCheck = $pdo->prepare("
            SELECT id FROM memories 
            WHERE tenant_id = :tenant_id AND user_id = :user_id AND LOWER(TRIM(content)) = LOWER(:content)
            LIMIT 1
        ");
        $stmtCheck->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'content' => $trimmedContent,
        ]);
        $existingId = $stmtCheck->fetchColumn();

        if ($existingId) {
            // Update timestamp dan importance data yang sudah ada tanpa duplikasi row
            $stmtUpdate = $pdo->prepare("
                UPDATE memories 
                SET importance = :importance, updated_at = NOW()
                WHERE id = :id
            ");
            $stmtUpdate->execute([
                'importance' => $importance,
                'id' => $existingId,
            ]);
            return (int)$existingId;
        }

        // 2. Cek kategori khusus (misal nama panggilan) agar tidak berulang
        if (preg_match('/^(?:Nama panggilan user|Nama user)/i', $trimmedContent)) {
            $stmtName = $pdo->prepare("
                SELECT id FROM memories 
                WHERE tenant_id = :tenant_id AND user_id = :user_id 
                AND (content LIKE 'Nama panggilan user%' OR content LIKE 'Nama user%')
                ORDER BY id DESC LIMIT 1
            ");
            $stmtName->execute([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
            ]);
            $existingNameId = $stmtName->fetchColumn();

            if ($existingNameId) {
                $stmtUpdateName = $pdo->prepare("
                    UPDATE memories 
                    SET content = :content, importance = :importance, updated_at = NOW()
                    WHERE id = :id
                ");
                $stmtUpdateName->execute([
                    'content' => $trimmedContent,
                    'importance' => $importance,
                    'id' => $existingNameId,
                ]);
                return (int)$existingNameId;
            }
        }

        // 3. Tambah memori baru jika belum ada
        $stmt = $pdo->prepare("
            INSERT INTO memories (tenant_id, user_id, content, importance, created_at, updated_at)
            VALUES (:tenant_id, :user_id, :content, :importance, NOW(), NOW())
        ");

        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'content' => $trimmedContent,
            'importance' => $importance,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Bersihkan dan hapus semua memori duplikat di database untuk tenant / user tertentu
     */
    public function deduplicateMemories(?int $userId = null, ?int $tenantId = null): int
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $query = "SELECT * FROM memories WHERE tenant_id = :tenant_id";
        $params = ['tenant_id' => $tenantId];
        if ($userId !== null) {
            $query .= " AND user_id = :user_id";
            $params['user_id'] = $userId;
        }
        $query .= " ORDER BY user_id ASC, id DESC";

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $allMemories = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $toDeleteIds = [];
        $seenExact = [];
        $seenNameCategory = [];

        foreach ($allMemories as $mem) {
            $uId = (int)$mem['user_id'];
            $mId = (int)$mem['id'];
            $rawContent = trim($mem['content']);
            
            // Rapikan format "emg Robin" -> "Robin" pada nama panggilan
            if (preg_match('/^Nama panggilan user (?:yang disukai:|\s*:)\s*emg\s+(.+)$/i', $rawContent, $m)) {
                $cleanName = trim($m[1]);
                $rawContent = "Nama panggilan user: {$cleanName}";
                $pdo->prepare("UPDATE memories SET content = :content WHERE id = :id")->execute([
                    'content' => $rawContent,
                    'id' => $mId,
                ]);
            }

            $normContent = strtolower($rawContent);

            // 1. Cek duplikasi persis
            if (isset($seenExact[$uId][$normContent])) {
                $toDeleteIds[] = $mId;
                continue;
            }

            // 2. Cek kategori "Nama panggilan user"
            if (preg_match('/^(?:Nama panggilan user|Nama user)/i', $rawContent)) {
                if (isset($seenNameCategory[$uId])) {
                    $toDeleteIds[] = $mId;
                    continue;
                }
                $seenNameCategory[$uId] = $mId;
            }

            $seenExact[$uId][$normContent] = $mId;
        }

        if (!empty($toDeleteIds)) {
            $inClause = implode(',', array_map('intval', $toDeleteIds));
            $pdo->exec("DELETE FROM memories WHERE id IN ({$inClause})");
        }

        return count($toDeleteIds);
    }

    /**
     * Dapatkan daftar fakta/memori user untuk tenant aktif
     */
    public function getMemoriesByUserId(int $userId, ?string $importance = null, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        if ($importance !== null) {
            $stmt = $pdo->prepare("
                SELECT * FROM memories 
                WHERE user_id = :user_id AND tenant_id = :tenant_id AND importance = :importance
                ORDER BY created_at DESC
            ");
            $stmt->execute([
                'user_id' => $userId,
                'tenant_id' => $tenantId,
                'importance' => $importance,
            ]);
        } else {
            $stmt = $pdo->prepare("
                SELECT * FROM memories 
                WHERE user_id = :user_id AND tenant_id = :tenant_id
                ORDER BY created_at DESC
            ");
            $stmt->execute([
                'user_id' => $userId,
                'tenant_id' => $tenantId,
            ]);
        }

        return $stmt->fetchAll();
    }

    /**
     * Cari memori berdasarkan query teks untuk tenant aktif
     */
    public function searchMemories(int $userId, string $query, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            SELECT * FROM memories 
            WHERE user_id = :user_id AND tenant_id = :tenant_id AND content LIKE :query
            ORDER BY created_at DESC
        ");

        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'query' => '%' . $query . '%',
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Update memori
     */
    public function updateMemory(int $memoryId, int $userId, string $content, ?string $importance = null, ?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        if ($importance !== null) {
            $stmt = $pdo->prepare("
                UPDATE memories 
                SET content = :content, importance = :importance, updated_at = NOW() 
                WHERE id = :memory_id AND user_id = :user_id AND tenant_id = :tenant_id
            ");
            return $stmt->execute([
                'content' => $content,
                'importance' => $importance,
                'memory_id' => $memoryId,
                'user_id' => $userId,
                'tenant_id' => $tenantId,
            ]);
        }

        $stmt = $pdo->prepare("
            UPDATE memories 
            SET content = :content, updated_at = NOW() 
            WHERE id = :memory_id AND user_id = :user_id AND tenant_id = :tenant_id
        ");

        return $stmt->execute([
            'content' => $content,
            'memory_id' => $memoryId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * Hapus memori berdasarkan ID
     */
    public function deleteMemory(int $memoryId, int $userId, ?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            DELETE FROM memories 
            WHERE id = :memory_id AND user_id = :user_id AND tenant_id = :tenant_id
        ");

        return $stmt->execute([
            'memory_id' => $memoryId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * Hapus seluruh memori user milik tenant aktif
     */
    public function clearMemoriesByUserId(int $userId, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            DELETE FROM memories 
            WHERE user_id = :user_id AND tenant_id = :tenant_id
        ");

        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
    }
}
