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
        return 'Ubah tugas atau waktu pengingat yang sudah ada berdasarkan ID reminder.';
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
                    'description' => 'Status baru (opsional)',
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
        }

        try {
            $updated = $this->reminderRepository->updateReminder($reminderId, $user['id'], $task, $dueTime, $status);

            if ($updated) {
                return [
                    'success' => true,
                    'result' => [
                        'reminder_id' => $reminderId,
                        'message' => "Reminder #{$reminderId} berhasil diperbarui.",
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
