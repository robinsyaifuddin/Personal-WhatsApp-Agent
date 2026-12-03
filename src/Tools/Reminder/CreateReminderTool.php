<?php

namespace ROBSCORS\Tools\Reminder;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Memory\MemoryManager;

/**
 * Create Reminder Tool
 * Membuat pengingat (reminder) baru untuk user di database
 */
class CreateReminderTool implements ToolInterface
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
        return 'create_reminder';
    }

    public function getDescription(): string
    {
        return 'Buat pengingat/reminder baru untuk tugas atau kegiatan di masa mendatang.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'task' => [
                    'type' => 'string',
                    'description' => 'Tugas atau hal yang ingin diingatkan (contoh: "Belajar Python")',
                ],
                'due_time' => [
                    'type' => 'string',
                    'description' => 'Waktu pengingat dalam format YYYY-MM-DD HH:MM:SS (contoh: "2026-09-05 08:00:00")',
                ],
                'phone_number' => [
                    'type' => 'string',
                    'description' => 'Nomor HP user (opsional jika sudah terset di konteks)',
                ],
            ],
            'required' => ['task', 'due_time'],
        ];
    }

    public function execute(array $params): array
    {
        // Utamakan nomor HP terverifikasi dari konteks sesi percakapan
        $phone = !empty($this->currentPhoneNumber) ? $this->currentPhoneNumber : ($params['phone_number'] ?? null);
        if (empty($phone)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Nomor telepon user tidak tersedia untuk membuat reminder.',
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

        $task = trim($params['task'] ?? '');
        $dueTime = trim($params['due_time'] ?? '');

        // Normalisasi format waktu (contoh: "08.00.00" atau "08.00" -> "08:00:00")
        $cleanDueTime = preg_replace('/(\d{1,2})\.(\d{2})(?:\.(\d{2}))?/', '$1:$2:$3', $dueTime);
        $cleanDueTime = rtrim($cleanDueTime, ':');

        // Format validation check
        $timestamp = strtotime($cleanDueTime);
        if ($timestamp === false) {
            $timestamp = strtotime($dueTime);
        }

        if ($timestamp === false) {
            return [
                'success' => false,
                'result' => null,
                'error' => "Format waktu '{$dueTime}' tidak valid. Gunakan format 'YYYY-MM-DD HH:MM:SS'.",
            ];
        }

        $formattedDueTime = date('Y-m-d H:i:s', $timestamp);

        try {
            $reminderId = $this->reminderRepository->createReminder($user['id'], $task, $formattedDueTime);

            return [
                'success' => true,
                'result' => [
                    'reminder_id' => $reminderId,
                    'task' => $task,
                    'due_time' => $formattedDueTime,
                    'status' => 'scheduled',
                    'message' => "Reminder '{$task}' berhasil dibuat untuk tanggal {$formattedDueTime}.",
                ],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal membuat reminder: ' . $e->getMessage(),
            ];
        }
    }
}
