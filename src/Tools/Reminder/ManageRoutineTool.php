<?php

namespace ROBSCORS\Tools\Reminder;

use ROBSCORS\Memory\MemoryManager;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\RoutineRepository;
use ROBSCORS\Tools\ToolInterface;

/**
 * Manage Routine Tool
 * Membuat, melihat, mengubah, menjeda (pause), mengaktifkan kembali, atau menghapus jadwal rutinitas harian/mingguan.
 */
class ManageRoutineTool implements ToolInterface
{
    private MemoryManager $memoryManager;
    private RoutineRepository $routineRepository;
    private ReminderRepository $reminderRepository;
    private ?string $currentPhoneNumber;

    public function __construct(
        MemoryManager $memoryManager,
        RoutineRepository $routineRepository,
        ReminderRepository $reminderRepository,
        ?string $currentPhoneNumber = null
    ) {
        $this->memoryManager = $memoryManager;
        $this->routineRepository = $routineRepository;
        $this->reminderRepository = $reminderRepository;
        $this->currentPhoneNumber = $currentPhoneNumber;
    }

    public function setCurrentPhoneNumber(?string $phoneNumber): void
    {
        $this->currentPhoneNumber = $phoneNumber;
    }

    public function getName(): string
    {
        return 'manage_routine';
    }

    public function getDescription(): string
    {
        return 'Kelola jadwal rutinitas harian/mingguan (create, list, update, pause, resume, delete) agar otomatis berjalan berulang.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'operation' => [
                    'type' => 'string',
                    'enum' => ['create', 'list', 'update', 'pause', 'resume', 'delete'],
                    'description' => 'Aksi pada jadwal rutinitas',
                ],
                'routine_id' => [
                    'type' => 'integer',
                    'description' => 'ID rutinitas (wajib untuk update, pause, resume, delete)',
                ],
                'title' => [
                    'type' => 'string',
                    'description' => 'Nama rutinitas, misal "Olahraga pagi" (wajib untuk create)',
                ],
                'trigger_time' => [
                    'type' => 'string',
                    'description' => 'Jam rutin format HH:MM atau HH:MM:SS, misal "06:00" (wajib untuk create)',
                ],
                'schedule_type' => [
                    'type' => 'string',
                    'enum' => ['daily', 'weekdays', 'weekends', 'custom'],
                    'description' => 'Pola hari: daily (tiap hari), weekdays (Sen-Jum), weekends (Sab-Min), custom (pakai days_of_week)',
                ],
                'days_of_week' => [
                    'type' => 'string',
                    'description' => 'Daftar angka hari ISO jika schedule_type=custom (1=Senin..7=Minggu), misal "1,3,5"',
                ],
                'category' => [
                    'type' => 'string',
                    'enum' => ['work', 'health', 'personal', 'other'],
                    'description' => 'Kategori rutinitas (opsional, default: personal)',
                ],
                'phone_number' => [
                    'type' => 'string',
                    'description' => 'Nomor HP user (opsional jika sudah terset di konteks)',
                ],
            ],
            'required' => ['operation'],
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
        $op = strtolower(trim((string) ($params['operation'] ?? 'list')));
        $routineId = (int) ($params['routine_id'] ?? 0);

        try {
            if ($op === 'list') {
                $routines = $this->routineRepository->getRoutinesByUserId($userId);
                return [
                    'success' => true,
                    'result' => [
                        'count' => count($routines),
                        'routines' => array_map(static fn(array $r) => [
                            'id' => (int) $r['id'],
                            'title' => $r['title'],
                            'trigger_time' => substr((string) $r['trigger_time'], 0, 5),
                            'schedule_type' => $r['schedule_type'],
                            'days_label' => RoutineRepository::formatDaysLabel($r['schedule_type'], $r['days_of_week']),
                            'category' => $r['category'],
                            'is_active' => (bool) $r['is_active'],
                        ], $routines),
                    ],
                    'error' => null,
                ];
            }

            if ($op === 'create') {
                $title = trim((string) ($params['title'] ?? ''));
                $triggerTime = trim((string) ($params['trigger_time'] ?? ''));
                if ($title === '' || $triggerTime === '') {
                    return ['success' => false, 'result' => null, 'error' => 'Judul rutinitas dan jam trigger wajib diisi.'];
                }

                $scheduleType = $params['schedule_type'] ?? 'daily';
                $daysOfWeek = $params['days_of_week'] ?? null;
                $category = $params['category'] ?? 'personal';

                $newId = $this->routineRepository->createRoutine(
                    $userId,
                    $title,
                    $triggerTime,
                    $scheduleType,
                    $daysOfWeek,
                    $category
                );

                // Jika jadwal hari ini cocok dan jamnya masih di depan, langsung generate instance hari ini
                $today = date('Y-m-d');
                $normTime = RoutineRepository::normalizeTime($triggerTime);
                $normDays = explode(',', RoutineRepository::normalizeDaysOfWeek($scheduleType, $daysOfWeek));
                $isoToday = (string) date('N');
                if (in_array($isoToday, $normDays, true) && strtotime("{$today} {$normTime}") >= time() - 300) {
                    $this->reminderRepository->createReminder($userId, $title, "{$today} {$normTime}", null, [
                        'routine_id' => $newId,
                        'schedule_mode' => 'routine',
                        'category' => $category,
                    ]);
                    $this->routineRepository->markGeneratedForDate($newId, $today);
                }

                return [
                    'success' => true,
                    'result' => [
                        'routine_id' => $newId,
                        'title' => $title,
                        'trigger_time' => substr($normTime, 0, 5),
                        'schedule_type' => $scheduleType,
                        'message' => "Rutinitas '{$title}' jam " . substr($normTime, 0, 5) . " berhasil dibuat.",
                    ],
                    'error' => null,
                ];
            }

            if ($routineId <= 0) {
                return ['success' => false, 'result' => null, 'error' => "routine_id wajib diisi untuk operasi '{$op}'."];
            }

            if ($op === 'pause') {
                $ok = $this->routineRepository->toggleRoutine($routineId, $userId, false);
                return $ok
                    ? ['success' => true, 'result' => ['routine_id' => $routineId, 'is_active' => false, 'message' => "Rutinitas #{$routineId} dijeda."], 'error' => null]
                    : ['success' => false, 'result' => null, 'error' => "Rutinitas #{$routineId} tidak ditemukan."];
            }

            if ($op === 'resume') {
                $ok = $this->routineRepository->toggleRoutine($routineId, $userId, true);
                return $ok
                    ? ['success' => true, 'result' => ['routine_id' => $routineId, 'is_active' => true, 'message' => "Rutinitas #{$routineId} diaktifkan kembali."], 'error' => null]
                    : ['success' => false, 'result' => null, 'error' => "Rutinitas #{$routineId} tidak ditemukan."];
            }

            if ($op === 'update') {
                $ok = $this->routineRepository->updateRoutine($routineId, $userId, $params);
                return $ok
                    ? ['success' => true, 'result' => ['routine_id' => $routineId, 'message' => "Rutinitas #{$routineId} diperbarui."], 'error' => null]
                    : ['success' => false, 'result' => null, 'error' => "Tidak ada perubahan atau rutinitas #{$routineId} tidak ditemukan."];
            }

            if ($op === 'delete') {
                $ok = $this->routineRepository->deleteRoutine($routineId, $userId);
                return $ok
                    ? ['success' => true, 'result' => ['routine_id' => $routineId, 'message' => "Rutinitas #{$routineId} dihapus."], 'error' => null]
                    : ['success' => false, 'result' => null, 'error' => "Rutinitas #{$routineId} tidak ditemukan."];
            }

            return ['success' => false, 'result' => null, 'error' => "Operasi '{$op}' tidak dikenal."];
        } catch (\Throwable $e) {
            return ['success' => false, 'result' => null, 'error' => 'Gagal mengelola rutinitas: ' . $e->getMessage()];
        }
    }
}
