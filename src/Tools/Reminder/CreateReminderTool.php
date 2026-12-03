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
        return 'Buat jadwal/pengingat fleksibel baru (fixed dengan jam pasti atau floating to-do tanpa jam fix), sekaligus cek potensi bentrok dengan jadwal lain.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'task' => [
                    'type' => 'string',
                    'description' => 'Tugas atau aktivitas yang ingin dijadwalkan (contoh: "Rapat proyek" atau "Baca buku")',
                ],
                'due_time' => [
                    'type' => 'string',
                    'description' => 'Waktu pengingat dalam format YYYY-MM-DD HH:MM:SS. Jika schedule_mode=floating dan jam belum pasti, isi perkiraan waktu atau kosongkan.',
                ],
                'schedule_mode' => [
                    'type' => 'string',
                    'enum' => ['fixed', 'floating'],
                    'description' => 'fixed = ada jam pasti; floating = aktivitas fleksibel tanpa jam mengikat (opsional, default: fixed)',
                ],
                'category' => [
                    'type' => 'string',
                    'enum' => ['work', 'health', 'personal', 'other'],
                    'description' => 'Kategori aktivitas (opsional, default: personal)',
                ],
                'phone_number' => [
                    'type' => 'string',
                    'description' => 'Nomor HP user (opsional jika sudah terset di konteks)',
                ],
            ],
            'required' => ['task'],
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
        $scheduleMode = in_array($params['schedule_mode'] ?? 'fixed', ['fixed', 'floating'], true)
            ? ($params['schedule_mode'] ?? 'fixed')
            : 'fixed';
        $category = $params['category'] ?? 'personal';

        if ($dueTime === '' && $scheduleMode === 'floating') {
            $dueTime = date('Y-m-d H:i:s', strtotime('+2 hours'));
        }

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
            // Cegah duplikasi jika ada jadwal aktif dengan task & due_time yang sama persis
            $existingOnDate = $this->reminderRepository->getRemindersByDate((int) $user['id'], date('Y-m-d', $timestamp));
            foreach ($existingOnDate as $ex) {
                if (strcasecmp(trim((string) $ex['task']), $task) === 0 && $ex['due_time'] === $formattedDueTime) {
                    return [
                        'success' => true,
                        'result' => [
                            'reminder_id' => (int) $ex['id'],
                            'task' => $ex['task'],
                            'due_time' => $ex['due_time'],
                            'schedule_mode' => $ex['schedule_mode'] ?? $scheduleMode,
                            'category' => $ex['category'] ?? $category,
                            'status' => $ex['status'],
                            'duplicate_prevented' => true,
                            'message' => "Jadwal '{$task}' untuk {$formattedDueTime} sudah tercatat sebelumnya.",
                        ],
                        'error' => null,
                    ];
                }
            }

            $conflicts = ($scheduleMode === 'fixed')
                ? $this->reminderRepository->findConflicts((int) $user['id'], $formattedDueTime, 30)
                : [];

            $reminderId = $this->reminderRepository->createReminder((int) $user['id'], $task, $formattedDueTime, null, [
                'schedule_mode' => $scheduleMode,
                'category' => $category,
                'activity_status' => 'pending',
            ]);

            return [
                'success' => true,
                'result' => [
                    'reminder_id' => $reminderId,
                    'task' => $task,
                    'due_time' => $formattedDueTime,
                    'schedule_mode' => $scheduleMode,
                    'category' => $category,
                    'status' => 'scheduled',
                    'conflicts' => $conflicts,
                    'has_conflict' => !empty($conflicts),
                    'message' => "Jadwal '{$task}' berhasil dibuat untuk {$formattedDueTime}."
                        . (!empty($conflicts) ? " Catatan: ada jadwal lain berdekatan (±30 menit)." : ''),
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
