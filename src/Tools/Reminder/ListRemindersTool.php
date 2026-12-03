<?php

namespace ROBSCORS\Tools\Reminder;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Memory\MemoryManager;

/**
 * List Reminders Tool
 * Menampilkan daftar pengingat/reminder milik user
 */
class ListRemindersTool implements ToolInterface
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
        return 'list_reminders';
    }

    public function getDescription(): string
    {
        return 'Dapatkan daftar pengingat/reminder milik user (dapat difilter berdasarkan status: scheduled, sent, atau cancelled).';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'status' => [
                    'type' => 'string',
                    'enum' => ['all', 'scheduled', 'sent', 'cancelled'],
                    'description' => 'Filter status reminder (opsional, default: all untuk melihat semua aktivitas termasuk yang sudah lewat)',
                ],
                'phone_number' => [
                    'type' => 'string',
                    'description' => 'Nomor HP user (opsional jika sudah terset di konteks)',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $params): array
    {
        $phone = $params['phone_number'] ?? $this->currentPhoneNumber;
        if (empty($phone)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Nomor telepon user tidak tersedia untuk mengambil daftar reminder.',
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

        $status = $params['status'] ?? 'all';
        $filterStatus = ($status === 'all') ? null : $status;

        try {
            $reminders = $this->reminderRepository->getRemindersByUserId($user['id'], $filterStatus);

            return [
                'success' => true,
                'result' => [
                    'status_filter' => $status,
                    'count' => count($reminders),
                    'reminders' => array_map(fn($r) => [
                        'id' => (int) $r['id'],
                        'task' => $r['task'],
                        'due_time' => $r['due_time'],
                        'status' => $r['status'],
                        'created_at' => $r['created_at'],
                    ], $reminders),
                ],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal mengambil daftar reminder: ' . $e->getMessage(),
            ];
        }
    }
}
