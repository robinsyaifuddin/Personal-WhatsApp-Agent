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
                    'description' => 'Filter status reminder (opsional, default: all)',
                ],
                'date' => [
                    'type' => 'string',
                    'description' => 'Filter tanggal spesifik format YYYY-MM-DD (opsional)',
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
        $dateFilter = isset($params['date']) ? trim((string) $params['date']) : '';

        try {
            $reminders = ($dateFilter !== '')
                ? $this->reminderRepository->getRemindersByDate((int) $user['id'], $dateFilter)
                : $this->reminderRepository->getRemindersByUserId((int) $user['id'], $filterStatus);

            return [
                'success' => true,
                'result' => [
                    'status_filter' => $status,
                    'date_filter' => $dateFilter ?: null,
                    'count' => count($reminders),
                    'reminders' => array_map(fn($r) => [
                        'id' => (int) $r['id'],
                        'routine_id' => isset($r['routine_id']) ? (int) $r['routine_id'] : null,
                        'task' => $r['task'],
                        'schedule_mode' => $r['schedule_mode'] ?? 'fixed',
                        'category' => $r['category'] ?? 'personal',
                        'due_time' => $r['due_time'],
                        'status' => $r['status'],
                        'activity_status' => $r['activity_status'] ?? 'pending',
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
