<?php

namespace ROBSCORS\Reminder;

use PDO;

/**
 * Idempotent runtime schema migrator for routines & extended reminders columns.
 * Ensures existing databases upgrade cleanly without manual SQL execution.
 */
class ScheduleSchemaManager
{
    private static bool $initialized = false;

    public static function ensureInitialized(PDO $pdo): void
    {
        if (self::$initialized) {
            return;
        }

        self::$initialized = true;

        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS routines (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    tenant_id INT NOT NULL DEFAULT 1,
                    user_id INT NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    category ENUM('work', 'health', 'personal', 'other') DEFAULT 'personal',
                    schedule_type ENUM('daily', 'weekdays', 'weekends', 'custom') DEFAULT 'daily',
                    days_of_week VARCHAR(32) NOT NULL DEFAULT '1,2,3,4,5,6,7',
                    trigger_time TIME NOT NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    last_generated_date DATE NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                    INDEX idx_routines_tenant_user (tenant_id, user_id),
                    INDEX idx_routines_active (is_active)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            $existingCols = $pdo->query("SHOW COLUMNS FROM reminders")->fetchAll(PDO::FETCH_COLUMN);
            $alterClauses = [];

            if (!in_array('routine_id', $existingCols, true)) {
                $alterClauses[] = "ADD COLUMN routine_id INT NULL AFTER user_id";
                $alterClauses[] = "ADD INDEX idx_routine_id (routine_id)";
            }
            if (!in_array('schedule_mode', $existingCols, true)) {
                $alterClauses[] = "ADD COLUMN schedule_mode ENUM('routine', 'fixed', 'floating') DEFAULT 'fixed' AFTER task";
            }
            if (!in_array('category', $existingCols, true)) {
                $alterClauses[] = "ADD COLUMN category ENUM('work', 'health', 'personal', 'other') DEFAULT 'personal' AFTER schedule_mode";
            }
            if (!in_array('activity_status', $existingCols, true)) {
                $alterClauses[] = "ADD COLUMN activity_status ENUM('pending', 'done', 'skipped', 'snoozed') DEFAULT 'pending' AFTER status";
            }
            if (!in_array('completed_at', $existingCols, true)) {
                $alterClauses[] = "ADD COLUMN completed_at TIMESTAMP NULL AFTER sent_at";
            }

            if (!empty($alterClauses)) {
                $pdo->exec("ALTER TABLE reminders " . implode(', ', $alterClauses));
            }
        } catch (\Throwable $e) {
            // Allow graceful degradation if user lacks DDL privilege or table doesn't exist yet
        }
    }

    public static function resetCache(): void
    {
        self::$initialized = false;
    }
}
