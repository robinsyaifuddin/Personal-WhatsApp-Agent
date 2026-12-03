<?php

namespace ROBSCORS\Reminder;

use PDO;
use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Tenant\TenantContext;

/**
 * Reminder Repository (Multi-Tenant Isolated)
 * Menangani operasi CRUD, activity tracking, dan deteksi bentrok jadwal pada MySQL.
 */
class ReminderRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        ScheduleSchemaManager::ensureInitialized($this->db->getConnection());
    }

    /**
     * Buat reminder baru untuk tenant aktif (mendukung mode routine, fixed, dan floating).
     */
    public function createReminder(
        int $userId,
        string $task,
        string $dueTime,
        ?int $tenantId = null,
        array $options = []
    ): int {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $routineId = isset($options['routine_id']) ? (int) $options['routine_id'] : null;
        $scheduleMode = $options['schedule_mode'] ?? ($routineId ? 'routine' : 'fixed');
        if (!in_array($scheduleMode, ['routine', 'fixed', 'floating'], true)) {
            $scheduleMode = 'fixed';
        }

        $category = RoutineRepository::normalizeCategory((string) ($options['category'] ?? 'personal'));
        $activityStatus = $options['activity_status'] ?? 'pending';
        if (!in_array($activityStatus, ['pending', 'done', 'skipped', 'snoozed'], true)) {
            $activityStatus = 'pending';
        }

        $stmt = $pdo->prepare("
            INSERT INTO reminders (
                tenant_id, user_id, routine_id, task, schedule_mode, category,
                due_time, status, activity_status, created_at, updated_at
            )
            VALUES (
                :tenant_id, :user_id, :routine_id, :task, :schedule_mode, :category,
                :due_time, 'scheduled', :activity_status, NOW(), NOW()
            )
        ");

        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'routine_id' => $routineId,
            'task' => $task,
            'schedule_mode' => $scheduleMode,
            'category' => $category,
            'due_time' => $dueTime,
            'activity_status' => $activityStatus,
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
            $stmt->prepare("SELECT 1");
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
     * Ambil seluruh agenda user pada tanggal tertentu (YYYY-MM-DD), diurutkan berdasarkan jam.
     */
    public function getRemindersByDate(int $userId, string $dateYmd, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            SELECT * FROM reminders
            WHERE user_id = :user_id
              AND tenant_id = :tenant_id
              AND DATE(due_time) = :target_date
              AND status != 'cancelled'
            ORDER BY due_time ASC, id ASC
        ");
        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'target_date' => $dateYmd,
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Ambil aktivitas floating (fleksibel tanpa jam pasti) yang masih pending.
     */
    public function getPendingFloatingTasks(int $userId, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            SELECT * FROM reminders
            WHERE user_id = :user_id
              AND tenant_id = :tenant_id
              AND schedule_mode = 'floating'
              AND activity_status = 'pending'
              AND status != 'cancelled'
            ORDER BY due_time ASC
        ");
        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Cek apakah instance rutinitas untuk tanggal tertentu sudah dibuat.
     */
    public function existsRoutineInstanceForDate(int $routineId, string $dateYmd): bool
    {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            SELECT 1 FROM reminders
            WHERE routine_id = :routine_id AND DATE(due_time) = :target_date
            LIMIT 1
        ");
        $stmt->execute([
            'routine_id' => $routineId,
            'target_date' => $dateYmd,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Deteksi jadwal bentrok di sekitar waktu target (± $windowMinutes menit).
     * Mengecek baik tabel reminders maupun master routines aktif pada hari tersebut.
     */
    public function findConflicts(int $userId, string $dueTime, int $windowMinutes = 30, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $targetTs = strtotime($dueTime);
        if ($targetTs === false) {
            return [];
        }

        $startWindow = date('Y-m-d H:i:s', $targetTs - ($windowMinutes * 60));
        $endWindow = date('Y-m-d H:i:s', $targetTs + ($windowMinutes * 60));

        $stmt = $pdo->prepare("
            SELECT id, task, due_time, schedule_mode, category
            FROM reminders
            WHERE user_id = :user_id
              AND tenant_id = :tenant_id
              AND status = 'scheduled'
              AND activity_status IN ('pending', 'snoozed')
              AND due_time BETWEEN :start_win AND :end_win
            ORDER BY due_time ASC
        ");
        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'start_win' => $startWindow,
            'end_win' => $endWindow,
        ]);
        $conflicts = $stmt->fetchAll();

        // Cek juga rutinitas aktif di hari yang sama yang mungkin belum ter-generate
        $targetDate = date('Y-m-d', $targetTs);
        $isoDay = (string) date('N', $targetTs);
        $stmtR = $pdo->prepare("
            SELECT id, title, trigger_time, days_of_week, category
            FROM routines
            WHERE user_id = :user_id AND tenant_id = :tenant_id AND is_active = 1
        ");
        $stmtR->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);

        foreach ($stmtR->fetchAll() as $routine) {
            $days = array_filter(array_map('trim', explode(',', (string) $routine['days_of_week'])));
            if (!in_array($isoDay, $days, true)) {
                continue;
            }
            $routineDue = $targetDate . ' ' . $routine['trigger_time'];
            $routineTs = strtotime($routineDue);
            if ($routineTs !== false && abs($routineTs - $targetTs) <= ($windowMinutes * 60)) {
                $alreadyListed = false;
                foreach ($conflicts as $c) {
                    if ($c['task'] === $routine['title'] && $c['due_time'] === $routineDue) {
                        $alreadyListed = true;
                        break;
                    }
                }
                if (!$alreadyListed) {
                    $conflicts[] = [
                        'id' => null,
                        'routine_id' => (int) $routine['id'],
                        'task' => $routine['title'],
                        'due_time' => $routineDue,
                        'schedule_mode' => 'routine',
                        'category' => $routine['category'],
                    ];
                }
            }
        }

        return $conflicts;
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
     * Update progres aktivitas: pending | done | skipped | snoozed.
     * Jika snoozed dan $snoozeTo disediakan, reset status ke 'scheduled' pada waktu baru.
     */
    public function updateActivityStatus(
        int $reminderId,
        int $userId,
        string $activityStatus,
        ?string $snoozeTo = null,
        ?int $tenantId = null
    ): bool {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        if (!in_array($activityStatus, ['pending', 'done', 'skipped', 'snoozed'], true)) {
            return false;
        }

        $pdo = $this->db->getConnection();

        if ($activityStatus === 'snoozed' && $snoozeTo !== null) {
            $stmt = $pdo->prepare("
                UPDATE reminders
                SET activity_status = 'snoozed',
                    status = 'scheduled',
                    due_time = :due_time,
                    sent_at = NULL,
                    updated_at = NOW()
                WHERE id = :id AND user_id = :user_id AND tenant_id = :tenant_id
            ");
            $stmt->execute([
                'due_time' => $snoozeTo,
                'id' => $reminderId,
                'user_id' => $userId,
                'tenant_id' => $tenantId,
            ]);
            return $stmt->rowCount() > 0;
        }

        $completedExpr = ($activityStatus === 'done') ? 'NOW()' : 'NULL';
        $stmt = $pdo->prepare("
            UPDATE reminders
            SET activity_status = :activity_status,
                completed_at = {$completedExpr},
                updated_at = NOW()
            WHERE id = :id AND user_id = :user_id AND tenant_id = :tenant_id
        ");
        $stmt->execute([
            'activity_status' => $activityStatus,
            'id' => $reminderId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Update data reminder
     */
    public function updateReminder(
        int $reminderId,
        int $userId,
        ?string $task = null,
        ?string $dueTime = null,
        ?string $status = null,
        ?int $tenantId = null,
        ?string $category = null,
        ?string $scheduleMode = null,
        ?string $activityStatus = null
    ): bool {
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
        if ($category !== null) {
            $fields[] = 'category = :category';
            $params['category'] = RoutineRepository::normalizeCategory($category);
        }
        if ($scheduleMode !== null && in_array($scheduleMode, ['routine', 'fixed', 'floating'], true)) {
            $fields[] = 'schedule_mode = :schedule_mode';
            $params['schedule_mode'] = $scheduleMode;
        }
        if ($activityStatus !== null && in_array($activityStatus, ['pending', 'done', 'skipped', 'snoozed'], true)) {
            $fields[] = 'activity_status = :activity_status';
            $params['activity_status'] = $activityStatus;
            $fields[] = ($activityStatus === 'done') ? 'completed_at = NOW()' : 'completed_at = NULL';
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
        return $this->updateReminder($reminderId, $userId, null, null, 'cancelled', $tenantId, null, null, 'skipped');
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
