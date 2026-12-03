<?php

namespace ROBSCORS\Reminder;

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Tenant\TenantContext;
use PDO;

/**
 * Reminder Repository (Multi-Tenant Isolated)
 * Menangani operasi CRUD dan query reminder di database MySQL dengan tenant isolation
 */
class ReminderRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
    }

    /**
     * Buat reminder baru untuk tenant aktif
     */
    public function createReminder(int $userId, string $task, string $dueTime, ?int $tenantId = null): int
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            INSERT INTO reminders (tenant_id, user_id, task, due_time, status, created_at, updated_at)
            VALUES (:tenant_id, :user_id, :task, :due_time, 'scheduled', NOW(), NOW())
        ");

        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'task' => $task,
            'due_time' => $dueTime,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Dapatkan daftar reminder milik user pada tenant aktif
     */
    public function getRemindersByUserId(int $userId, ?string $status = null, int $limit = 50, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        if ($status !== null) {
            $stmt = $pdo->prepare("
                SELECT * FROM reminders 
                WHERE user_id = :user_id AND tenant_id = :tenant_id AND status = :status
                ORDER BY due_time ASC
                LIMIT :limit
            ");
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        } else {
            $stmt = $pdo->prepare("
                SELECT * FROM reminders 
                WHERE user_id = :user_id AND tenant_id = :tenant_id
                ORDER BY due_time ASC
                LIMIT :limit
            ");
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Dapatkan reminder yang sudah jatuh tempo (due) dan berstatus 'scheduled'
     */
    public function getDueReminders(int $limit = 50, ?int $tenantId = null): array
    {
        $pdo = $this->db->getConnection();

        if ($tenantId !== null) {
            $stmt = $pdo->prepare("
                SELECT r.*, u.phone_number, u.name as user_name 
                FROM reminders r
                JOIN users u ON r.user_id = u.id
                WHERE r.status = 'scheduled' AND r.due_time <= NOW() AND r.tenant_id = :tenant_id
                ORDER BY r.due_time ASC
                LIMIT :limit
            ");
            $stmt->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        } else {
            $stmt = $pdo->prepare("
                SELECT r.*, u.phone_number, u.name as user_name 
                FROM reminders r
                JOIN users u ON r.user_id = u.id
                WHERE r.status = 'scheduled' AND r.due_time <= NOW()
                ORDER BY r.due_time ASC
                LIMIT :limit
            ");
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Update status reminder ke 'sent' secara atomik (Idempotency Guarantee)
     */
    public function markAsSentAtomic(int $reminderId): bool
    {
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            UPDATE reminders 
            SET status = 'sent', sent_at = NOW(), updated_at = NOW() 
            WHERE id = :id AND status = 'scheduled'
        ");

        $stmt->execute(['id' => $reminderId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Update data reminder
     */
    public function updateReminder(int $reminderId, int $userId, ?string $task = null, ?string $dueTime = null, ?string $status = null, ?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $fields = [];
        $params = [
            'id' => $reminderId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ];

        if ($task !== null) {
            $fields[] = 'task = :task';
            $params['task'] = $task;
        }

        if ($dueTime !== null) {
            $fields[] = 'due_time = :due_time';
            $params['due_time'] = $dueTime;
        }

        if ($status !== null) {
            $fields[] = 'status = :status';
            $params['status'] = $status;
        }

        if (empty($fields)) {
            return false;
        }

        $fields[] = 'updated_at = NOW()';
        $sql = "UPDATE reminders SET " . implode(', ', $fields) . " WHERE id = :id AND user_id = :user_id AND tenant_id = :tenant_id";

        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Batalkan reminder
     */
    public function cancelReminder(int $reminderId, int $userId, ?int $tenantId = null): bool
    {
        return $this->updateReminder($reminderId, $userId, null, null, 'cancelled', $tenantId);
    }

    /**
     * Hapus reminder dari database
     */
    public function deleteReminder(int $reminderId, int $userId, ?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            DELETE FROM reminders 
            WHERE id = :id AND user_id = :user_id AND tenant_id = :tenant_id
        ");

        return $stmt->execute([
            'id' => $reminderId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
    }
}
