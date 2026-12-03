<?php

namespace ROBSCORS\Tools\Reminder;

use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\RoutineRepository;
use ROBSCORS\Tools\ToolInterface;

/**
 * Get Schedule Overview Tool
 * Memberikan ringkasan agenda lengkap (rutinitas aktif + jadwal fleksibel + slot kosong) untuk tanggal tertentu.
 */
class GetScheduleOverviewTool implements ToolInterface
{
    private MemoryManager $memoryManager;
    private ReminderRepository $reminderRepository;
    private RoutineRepository $routineRepository;
    private ?string $currentPhoneNumber;

    public function __construct(
        MemoryManager $memoryManager,
        ReminderRepository $reminderRepository,
        RoutineRepository $routineRepository,
        ?string $currentPhoneNumber = null
    ) {
        $this->memoryManager = $memoryManager;
        $this->reminderRepository = $reminderRepository;
        $this->routineRepository = $routineRepository;
        $this->currentPhoneNumber = $currentPhoneNumber;
    }

    public function setCurrentPhoneNumber(?string $phoneNumber): void
    {
        $this->currentPhoneNumber = $phoneNumber;
    }

    public function getName(): string
    {
        return 'get_schedule_overview';
    }

    public function getDescription(): string
    {
        return 'Lihat ringkasan jadwal lengkap (gabungan rutinitas harian + jadwal fleksibel + aktivitas pending) untuk hari ini atau tanggal tertentu.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'date' => [
                    'type' => 'string',
                    'description' => 'Tanggal target format YYYY-MM-DD (opsional, default: hari ini)',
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
        $phone = !empty($this->currentPhoneNumber) ? $this->currentPhoneNumber : ($params['phone_number'] ?? null);
        if (empty($phone)) {
            return ['success' => false, 'result' => null, 'error' => 'Nomor telepon user tidak tersedia.'];
        }

        $user = $this->memoryManager->getUserInfo($phone);
        if (!$user) {
            return ['success' => false, 'result' => null, 'error' => 'User tidak ditemukan di database.'];
        }

        $userId = (int) $user['id'];
        $targetDate = !empty($params['date']) ? date('Y-m-d', strtotime((string) $params['date'])) : date('Y-m-d');
        $isoDay = (string) date('N', strtotime($targetDate));

        try {
            $dayReminders = $this->reminderRepository->getRemindersByDate($userId, $targetDate);
            $activeRoutines = $this->routineRepository->getRoutinesByUserId($userId, true);
            $floatingPending = $this->reminderRepository->getPendingFloatingTasks($userId);

            $agenda = [];
            $existingRoutineIds = [];
            foreach ($dayReminders as $rem) {
                if (!empty($rem['routine_id'])) {
                    $existingRoutineIds[(int) $rem['routine_id']] = true;
                }
                $agenda[] = [
                    'source' => 'reminder',
                    'reminder_id' => (int) $rem['id'],
                    'routine_id' => $rem['routine_id'] ? (int) $rem['routine_id'] : null,
                    'time' => date('H:i', strtotime($rem['due_time'])),
                    'task' => $rem['task'],
                    'schedule_mode' => $rem['schedule_mode'] ?? 'fixed',
                    'category' => $rem['category'] ?? 'personal',
                    'send_status' => $rem['status'],
                    'activity_status' => $rem['activity_status'] ?? 'pending',
                ];
            }

            // Tambahkan rutinitas aktif hari tersebut yang belum di-generate ke tabel reminders
            foreach ($activeRoutines as $routine) {
                $rId = (int) $routine['id'];
                if (isset($existingRoutineIds[$rId])) {
                    continue;
                }
                $days = array_filter(array_map('trim', explode(',', (string) $routine['days_of_week'])));
                if (in_array($isoDay, $days, true)) {
                    $agenda[] = [
                        'source' => 'routine_template',
                        'reminder_id' => null,
                        'routine_id' => $rId,
                        'time' => substr((string) $routine['trigger_time'], 0, 5),
                        'task' => $routine['title'],
                        'schedule_mode' => 'routine',
                        'category' => $routine['category'] ?? 'personal',
                        'send_status' => 'scheduled',
                        'activity_status' => 'pending',
                    ];
                }
            }

            usort($agenda, static fn(array $a, array $b) => strcmp($a['time'], $b['time']));

            return [
                'success' => true,
                'result' => [
                    'date' => $targetDate,
                    'total_agenda' => count($agenda),
                    'agenda' => $agenda,
                    'floating_pending_count' => count($floatingPending),
                    'floating_pending' => array_map(static fn(array $f) => [
                        'reminder_id' => (int) $f['id'],
                        'task' => $f['task'],
                        'category' => $f['category'] ?? 'personal',
                        'due_time' => $f['due_time'],
                    ], $floatingPending),
                ],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'result' => null, 'error' => 'Gagal memuat ringkasan jadwal: ' . $e->getMessage()];
        }
    }
}
