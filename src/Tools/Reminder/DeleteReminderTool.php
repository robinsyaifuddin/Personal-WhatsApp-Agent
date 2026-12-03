<?php

namespace ROBSCORS\Tools\Reminder;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Memory\MemoryManager;

/**
 * Delete Reminder Tool
 * Membatalkan atau menghapus pengingat yang tersimpan
 */
class DeleteReminderTool implements ToolInterface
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
        return 'delete_reminder';
    }

    public function getDescription(): string
    {
        return 'Hapus atau batalkan pengingat/reminder milik user berdasarkan ID reminder.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'reminder_id' => [
                    'type' => 'integer',
                    'description' => 'ID pengingat yang akan dihapus atau dibatalkan',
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
                'error' => 'Nomor telepon user tidak tersedia untuk menghapus reminder.',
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

        try {
            $deleted = $this->reminderRepository->deleteReminder($reminderId, $user['id']);

            if ($deleted) {
                return [
                    'success' => true,
                    'result' => [
                        'reminder_id' => $reminderId,
                        'message' => "Reminder #{$reminderId} berhasil dihapus.",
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
                'error' => 'Gagal menghapus reminder: ' . $e->getMessage(),
            ];
        }
    }
}
