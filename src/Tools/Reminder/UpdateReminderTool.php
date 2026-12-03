<?php

namespace ROBSCORS\Tools\Reminder;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Memory\MemoryManager;

/**
 * Update Reminder Tool
 * Mengubah tugas atau waktu pengingat yang tersimpan
 */
class UpdateReminderTool implements ToolInterface
{
    private MemoryManager $memoryManager;
    private ReminderRepository $reminderRepository;
    private ?string $currentPhoneNumber;

    public function __construct(MemoryManager $memoryManager, ReminderRepository $reminderRepository, ?string $currentPhoneNumber = null)
    {
        $this->memoryManager = $memoryManager;
        $this->reminderRepository = $reminderRepository;
        $this->currentPhoneNumber = $currentPhoneNumber;
    }

    public function setCurrentPhoneNumber(?string $phoneNumber): void
    {
        $this->currentPhoneNumber = $phoneNumber;
    }

    public function getName(): string
    {
        return 'update_reminder';
    }

    public function getDescription(): string
    {
        return 'Ubah tugas, jam jadwal, status kirim, atau progres aktivitas (done/skipped/snoozed) berdasarkan ID reminder.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'reminder_id' => [
                    'type' => 'integer',
                    'description' => 'ID pengingat yang akan diubah',
                ],
                'task' => [
                    'type' => 'string',
                    'description' => 'Tugas baru (opsional)',
                ],
                'due_time' => [
                    'type' => 'string',
                    'description' => 'Waktu pengingat baru dalam format YYYY-MM-DD HH:MM:SS (opsional)',
                ],
                'status' => [
                    'type' => 'string',
                    'enum' => ['scheduled', 'sent', 'cancelled'],
                    'description' => 'Status pengiriman baru (opsional)',
                ],
                'activity_status' => [
                    'type' => 'string',
                    'enum' => ['pending', 'done', 'skipped', 'snoozed'],
                    'description' => 'Progres aktivitas user: done (selesai), skipped (dilewati), snoozed (tunda), pending (opsional)',
                ],
                'snooze_minutes' => [
                    'type' => 'integer',
                    'description' => 'Jika activity_status=snoozed dan due_time tidak diisi, tunda berapa menit dari sekarang (opsional, misal 30)',
                ],
                'category' => [
                    'type' => 'string',
                    'enum' => ['work', 'health', 'personal', 'other'],
                    'description' => 'Kategori aktivitas baru (opsional)',
                ],
                'phone_number' => [
                    'type' => 'string',
                    'description' => 'Nomor HP user (opsional jika sudah terset di konteks)',
                ],
            ],
            'required' => ['reminder_id'],
        ];
    }

    public function execute(array $params): array
    {
        $phone = $params['phone_number'] ?? $this->currentPhoneNumber;
        if (empty($phone)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Nomor telepon user tidak tersedia untuk merubah reminder.',
            ];
        }

        $user = $this->memoryManager->getUserInfo($phone);
        if (!$user) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'User tidak ditemukan di database.',
            ];
        }

        $reminderId = (int) $params['reminder_id'];
        $task = isset($params['task']) ? trim($params['task']) : null;
        $dueTime = isset($params['due_time']) ? trim($params['due_time']) : null;
        $status = isset($params['status']) ? trim($params['status']) : null;
        $activityStatus = isset($params['activity_status']) ? trim($params['activity_status']) : null;
        $snoozeMinutes = isset($params['snooze_minutes']) ? (int) $params['snooze_minutes'] : null;
        $category = isset($params['category']) ? trim($params['category']) : null;

        if ($dueTime !== null) {
            $ts = strtotime($dueTime);
            if ($ts === false) {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => "Format waktu '{$dueTime}' tidak valid.",
                ];
            }
            $dueTime = date('Y-m-d H:i:s', $ts);
        } elseif ($activityStatus === 'snoozed' && $snoozeMinutes !== null && $snoozeMinutes > 0) {
            $dueTime = date('Y-m-d H:i:s', strtotime("+{$snoozeMinutes} minutes"));
            $status = 'scheduled';
        }

        try {
            if ($activityStatus !== null && $task === null && $category === null && ($activityStatus !== 'snoozed' || $dueTime !== null)) {
                $updated = $this->reminderRepository->updateActivityStatus(
                    $reminderId,
                    (int) $user['id'],
                    $activityStatus,
                    $activityStatus === 'snoozed' ? $dueTime : null
                );
            } else {
                $updated = $this->reminderRepository->updateReminder(
                    $reminderId,
                    (int) $user['id'],
                    $task,
                    $dueTime,
                    $status,
                    null,
                    $category,
                    null,
                    $activityStatus
                );
            }

            if ($updated) {
                return [
                    'success' => true,
                    'result' => [
                        'reminder_id' => $reminderId,
                        'activity_status' => $activityStatus,
                        'due_time' => $dueTime,
                        'message' => "Jadwal #{$reminderId} berhasil diperbarui.",
                    ],
                    'error' => null,
                ];
            }

            return [
                'success' => false,
                'result' => null,
                'error' => "Reminder #{$reminderId} tidak ditemukan atau bukan milik user ini.",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal mengubah reminder: ' . $e->getMessage(),
            ];
        }
    }
}
