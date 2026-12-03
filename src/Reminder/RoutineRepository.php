<?php

namespace ROBSCORS\Reminder;

use PDO;
use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Tenant\TenantContext;

/**
 * Routine Repository (Multi-Tenant Isolated)
 * Mengelola master jadwal rutinitas harian/mingguan dan pencocokan hari aktif.
 */
class RoutineRepository
{
    private DatabaseConnection $db;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        ScheduleSchemaManager::ensureInitialized($this->db->getConnection());
    }

    public function createRoutine(
        int $userId,
        string $title,
        string $triggerTime,
        string $scheduleType = 'daily',
        ?string $daysOfWeek = null,
        string $category = 'personal',
        ?int $tenantId = null
    ): int {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $normalizedType = in_array($scheduleType, ['daily', 'weekdays', 'weekends', 'custom'], true)
            ? $scheduleType
            : 'daily';
        $normalizedDays = self::normalizeDaysOfWeek($normalizedType, $daysOfWeek);
        $normalizedCategory = self::normalizeCategory($category);
        $normalizedTime = self::normalizeTime($triggerTime);

        $stmt = $pdo->prepare("
            INSERT INTO routines (tenant_id, user_id, title, category, schedule_type, days_of_week, trigger_time, is_active, created_at, updated_at)
            VALUES (:tenant_id, :user_id, :title, :category, :schedule_type, :days_of_week, :trigger_time, 1, NOW(), NOW())
        ");

        $stmt->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'title' => trim($title),
            'category' => $normalizedCategory,
            'schedule_type' => $normalizedType,
            'days_of_week' => $normalizedDays,
            'trigger_time' => $normalizedTime,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function getRoutinesByUserId(int $userId, bool $activeOnly = false, ?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $sql = "SELECT r.*, u.name AS user_name, u.phone_number
                FROM routines r
                JOIN users u ON r.user_id = u.id
                WHERE r.user_id = :user_id AND r.tenant_id = :tenant_id";
        if ($activeOnly) {
            $sql .= " AND r.is_active = 1";
        }
        $sql .= " ORDER BY r.trigger_time ASC, r.id ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);

        return $stmt->fetchAll();
    }

    public function getAllRoutines(?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            SELECT r.*, u.name AS user_name, u.phone_number
            FROM routines r
            JOIN users u ON r.user_id = u.id
            WHERE r.tenant_id = :tenant_id
            ORDER BY r.is_active DESC, r.trigger_time ASC, r.id DESC
        ");
        $stmt->execute(['tenant_id' => $tenantId]);

        return $stmt->fetchAll();
    }

    public function getRoutineById(int $routineId, int $userId, ?int $tenantId = null): ?array
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            SELECT * FROM routines
            WHERE id = :id AND user_id = :user_id AND tenant_id = :tenant_id
            LIMIT 1
        ");
        $stmt->execute([
            'id' => $routineId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Ambil seluruh rutinitas aktif yang jadwal harinya cocok dengan tanggal target dan belum digenerate hari itu.
     */
    public function getActiveRoutinesToGenerate(string $dateYmd, ?int $tenantId = null): array
    {
        $pdo = $this->db->getConnection();
        $isoDay = (string) date('N', strtotime($dateYmd)); // 1 (Mon) .. 7 (Sun)

        $sql = "SELECT r.*, u.name AS user_name, u.phone_number
                FROM routines r
                JOIN users u ON r.user_id = u.id
                WHERE r.is_active = 1
                  AND (r.last_generated_date IS NULL OR r.last_generated_date < :target_date)";
        $params = ['target_date' => $dateYmd];

        if ($tenantId !== null) {
            $sql .= " AND r.tenant_id = :tenant_id";
            $params['tenant_id'] = $tenantId;
        }

        $sql .= " ORDER BY r.trigger_time ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return array_values(array_filter($rows, static function (array $row) use ($isoDay): bool {
            $days = array_filter(array_map('trim', explode(',', (string) ($row['days_of_week'] ?? ''))));
            return in_array($isoDay, $days, true);
        }));
    }

    public function updateRoutine(int $routineId, int $userId, array $fields, ?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $sets = [];
        $params = [
            'id' => $routineId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ];

        if (isset($fields['title']) && trim((string) $fields['title']) !== '') {
            $sets[] = 'title = :title';
            $params['title'] = trim((string) $fields['title']);
        }
        if (isset($fields['category'])) {
            $sets[] = 'category = :category';
            $params['category'] = self::normalizeCategory((string) $fields['category']);
        }
        if (isset($fields['schedule_type'])) {
            $type = in_array($fields['schedule_type'], ['daily', 'weekdays', 'weekends', 'custom'], true)
                ? $fields['schedule_type']
                : 'daily';
            $sets[] = 'schedule_type = :schedule_type';
            $params['schedule_type'] = $type;

            $sets[] = 'days_of_week = :days_of_week';
            $params['days_of_week'] = self::normalizeDaysOfWeek($type, $fields['days_of_week'] ?? null);
        } elseif (isset($fields['days_of_week'])) {
            $sets[] = 'days_of_week = :days_of_week';
            $params['days_of_week'] = self::normalizeDaysOfWeek('custom', (string) $fields['days_of_week']);
        }
        if (isset($fields['trigger_time'])) {
            $sets[] = 'trigger_time = :trigger_time';
            $params['trigger_time'] = self::normalizeTime((string) $fields['trigger_time']);
        }
        if (array_key_exists('is_active', $fields)) {
            $sets[] = 'is_active = :is_active';
            $params['is_active'] = $fields['is_active'] ? 1 : 0;
        }

        if (empty($sets)) {
            return false;
        }

        $sets[] = 'updated_at = NOW()';
        $sql = "UPDATE routines SET " . implode(', ', $sets) . " WHERE id = :id AND user_id = :user_id AND tenant_id = :tenant_id";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    public function toggleRoutine(int $routineId, int $userId, bool $isActive, ?int $tenantId = null): bool
    {
        return $this->updateRoutine($routineId, $userId, ['is_active' => $isActive ? 1 : 0], $tenantId);
    }

    public function markGeneratedForDate(int $routineId, string $dateYmd): bool
    {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            UPDATE routines
            SET last_generated_date = :gen_date, updated_at = NOW()
            WHERE id = :id AND (last_generated_date IS NULL OR last_generated_date < :gen_date_check)
        ");
        $stmt->execute([
            'gen_date' => $dateYmd,
            'gen_date_check' => $dateYmd,
            'id' => $routineId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function deleteRoutine(int $routineId, int $userId, ?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? TenantContext::getTenantId();
        $pdo = $this->db->getConnection();

        $stmt = $pdo->prepare("
            DELETE FROM routines
            WHERE id = :id AND user_id = :user_id AND tenant_id = :tenant_id
        ");
        $stmt->execute([
            'id' => $routineId,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public static function normalizeDaysOfWeek(string $scheduleType, ?string $daysInput): string
    {
        if ($scheduleType === 'daily') {
            return '1,2,3,4,5,6,7';
        }
        if ($scheduleType === 'weekdays') {
            return '1,2,3,4,5';
        }
        if ($scheduleType === 'weekends') {
            return '6,7';
        }

        $raw = explode(',', (string) $daysInput);
        $valid = [];
        foreach ($raw as $item) {
            $n = (int) trim($item);
            if ($n >= 1 && $n <= 7) {
                $valid[$n] = $n;
            }
        }
        ksort($valid);

        return !empty($valid) ? implode(',', $valid) : '1,2,3,4,5,6,7';
    }

    public static function normalizeCategory(string $category): string
    {
        $cat = strtolower(trim($category));
        return in_array($cat, ['work', 'health', 'personal', 'other'], true) ? $cat : 'personal';
    }

    public static function normalizeTime(string $timeStr): string
    {
        $clean = str_replace('.', ':', trim($timeStr));
        $ts = strtotime($clean);
        if ($ts === false) {
            return '08:00:00';
        }
        return date('H:i:s', $ts);
    }

    public static function formatDaysLabel(string $scheduleType, string $daysOfWeek): string
    {
        if ($scheduleType === 'daily' || $daysOfWeek === '1,2,3,4,5,6,7') {
            return 'Setiap Hari';
        }
        if ($scheduleType === 'weekdays' || $daysOfWeek === '1,2,3,4,5') {
            return 'Senin - Jumat';
        }
        if ($scheduleType === 'weekends' || $daysOfWeek === '6,7') {
            return 'Sabtu - Minggu';
        }

        $map = [
            '1' => 'Sen',
            '2' => 'Sel',
            '3' => 'Rab',
            '4' => 'Kam',
            '5' => 'Jum',
            '6' => 'Sab',
            '7' => 'Min',
        ];
        $parts = [];
        foreach (explode(',', $daysOfWeek) as $d) {
            $d = trim($d);
            if (isset($map[$d])) {
                $parts[] = $map[$d];
            }
        }

        return !empty($parts) ? implode(', ', $parts) : 'Setiap Hari';
    }
}
