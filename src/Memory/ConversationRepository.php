<?php

namespace ROBSCORS\Memory;

use ROBSCORS\Tenant\TenantContext;
use PDO;

/**
 * Conversation Repository (Multi-Tenant Isolated)
 * Menangani penyimpanan dan retrieval conversation history dari database dengan tenant isolation
 */
class ConversationRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
    }

    /**
     * Buat conversation baru untuk user
     */
    public function createConversation(int $userId, ?int $tenantId = null): int
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            INSERT INTO conversations (tenant_id, user_id, status, created_at, updated_at)
            VALUES (:tenant_id, :user_id, 'active', NOW(), NOW())
        ");
        
        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);
        
        return (int) $pdo->lastInsertId();
    }

    /**
     * Get conversation aktif untuk user
     */
    public function getActiveConversation(int $userId, ?int $tenantId = null): ?array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            SELECT * FROM conversations 
            WHERE user_id = :user_id AND tenant_id = :tenant_id AND status = 'active'
            ORDER BY updated_at DESC
            LIMIT 1
        ");
        
        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
        $conversation = $stmt->fetch();
        
        return $conversation ?: null;
    }

    /**
     * Get conversation by ID
     */
    public function getConversationById(int $conversationId, ?int $tenantId = null): ?array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            SELECT * FROM conversations 
            WHERE id = :conversation_id AND tenant_id = :tenant_id
        ");
        
        $stmt->execute([
            'conversation_id' => $conversationId,
            'tenant_id' => $tenantId,
        ]);
        $conversation = $stmt->fetch();
        
        return $conversation ?: null;
    }

    /**
     * Update conversation timestamp
     */
    public function updateConversation(int $conversationId, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            UPDATE conversations 
            SET updated_at = NOW() 
            WHERE id = :conversation_id AND tenant_id = :tenant_id
        ");
        
        $stmt->execute([
            'conversation_id' => $conversationId,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * Archive conversation
     */
    public function archiveConversation(int $conversationId, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            UPDATE conversations 
            SET status = 'archived', updated_at = NOW() 
            WHERE id = :conversation_id AND tenant_id = :tenant_id
        ");
        
        $stmt->execute([
            'conversation_id' => $conversationId,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * Simpan message ke database (dengan pencatatan response latency)
     */
    public function saveMessage(int $conversationId, string $role, string $content, ?int $tenantId = null, ?int $responseTimeMs = null): int
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            INSERT INTO messages (conversation_id, role, content, response_time_ms, created_at)
            VALUES (:conversation_id, :role, :content, :response_time_ms, NOW())
        ");
        
        $stmt->execute([
            'conversation_id' => $conversationId,
            'role' => $role,
            'content' => $content,
            'response_time_ms' => $responseTimeMs,
        ]);
        
        $this->updateConversation($conversationId, $tenantId);
        
        return (int) $pdo->lastInsertId();
    }

    /**
     * Get messages terbaru untuk conversation (diambil terbaru dulu lalu diurutkan kronologis ASC)
     */
    public function getMessages(int $conversationId, int $limit = 50): array
    {
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            SELECT * FROM (
                SELECT * FROM messages 
                WHERE conversation_id = :conversation_id
                ORDER BY id DESC
                LIMIT :limit
            ) AS recent_messages
            ORDER BY id ASC
        ");
        
        $stmt->bindValue(':conversation_id', $conversationId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    /**
     * Get conversation history dalam format untuk Agent
     */
    public function getConversationHistory(int $conversationId): array
    {
        $messages = $this->getMessages($conversationId);
        
        $history = [];
        $lastRole = '';
        $lastContent = '';
        foreach ($messages as $message) {
            $content = trim($message['content']);

            // Filter out internal tool logs in history
            if (strpos($content, '[Memanggil Tool') === 0 || strpos($content, '[HASIL EKSEKUSI TOOL') === 0) {
                continue;
            }

            // Filter out consecutive duplicate responses/messages to prevent LLM loop
            if ($message['role'] === $lastRole && $content === $lastContent) {
                continue;
            }
            $lastRole = $message['role'];
            $lastContent = $content;

            $history[] = [
                'role' => $message['role'],
                'content' => $content,
                'timestamp' => $message['created_at'],
            ];
        }
        
        return $history;
    }

    /**
     * Hapus messages dari conversation
     */
    public function deleteConversation(int $conversationId, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();
        
        $stmt = $pdo->prepare("
            DELETE FROM messages 
            WHERE conversation_id = :conversation_id
        ");
        $stmt->execute(['conversation_id' => $conversationId]);
        
        $stmt = $pdo->prepare("
            DELETE FROM conversations 
            WHERE id = :conversation_id AND tenant_id = :tenant_id
        ");
        $stmt->execute([
            'conversation_id' => $conversationId,
            'tenant_id' => $tenantId,
        ]);
    }
}
