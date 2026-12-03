<?php

namespace ROBSCORS\Reminder;

use ROBSCORS\Agent\Logger;
use ROBSCORS\LLM\LLMProviderInterface;
use ROBSCORS\Memory\ConversationRepository;
use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\MemoryRepository;
use ROBSCORS\Memory\SettingsRepository;
use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;

/**
 * Reminder Engine & Proactive Agent Scheduler
 * Mengambil pengingat jatuh tempo (due) dan mengirimkan pesan WhatsApp proaktif
 * dengan bahasa dinamis, natural, dan sadar konteks.
 */
class ReminderEngine
{
    private ReminderRepository $reminderRepository;
    private ?RoutineRepository $routineRepository = null;
    private ?WhatsAppAdapterInterface $whatsappAdapter;
    private ?Logger $logger;
    private ?LLMProviderInterface $llmProvider;
    private ?DatabaseConnection $db;

    public function __construct(
        ReminderRepository $reminderRepository,
        ?WhatsAppAdapterInterface $whatsappAdapter = null,
        ?Logger $logger = null,
        ?LLMProviderInterface $llmProvider = null,
        ?DatabaseConnection $db = null,
        ?RoutineRepository $routineRepository = null
    ) {
        $this->reminderRepository = $reminderRepository;
        $this->whatsappAdapter = $whatsappAdapter;
        $this->logger = $logger;
        $this->llmProvider = $llmProvider;
        $this->db = $db;
        $this->routineRepository = $routineRepository ?? ($db !== null ? new RoutineRepository($db) : null);
    }

    public function setRoutineRepository(?RoutineRepository $routineRepository): void
    {
        $this->routineRepository = $routineRepository;
    }

    public function setWhatsAppAdapter(WhatsAppAdapterInterface $whatsappAdapter): void
    {
        $this->whatsappAdapter = $whatsappAdapter;
    }

    public function setLLMProvider(?LLMProviderInterface $llmProvider): void
    {
        $this->llmProvider = $llmProvider;
    }

    public function setDatabase(?DatabaseConnection $db): void
    {
        $this->db = $db;
        if ($db !== null && $this->routineRepository === null) {
            $this->routineRepository = new RoutineRepository($db);
        }
    }

    /**
     * Sinkronkan master rutinitas aktif ke jadwal eksekusi harian (idempoten per tanggal).
     */
    public function syncDailyRoutines(?string $dateYmd = null, ?int $tenantId = null): array
    {
        if ($this->routineRepository === null) {
            return ['generated' => 0, 'skipped_past' => 0];
        }

        $today = $dateYmd ?? date('Y-m-d');
        $routines = $this->routineRepository->getActiveRoutinesToGenerate($today, $tenantId);
        $generated = 0;
        $skippedPast = 0;
        $nowTs = time();

        foreach ($routines as $routine) {
            $routineId = (int) $routine['id'];
            $userId = (int) $routine['user_id'];
            $rTenantId = (int) ($routine['tenant_id'] ?? 1);
            $dueTime = $today . ' ' . $routine['trigger_time'];
            $dueTs = strtotime($dueTime);

            // Hindari spam jika rutinitas dibuat atau dicek jauh setelah jam lewat (>30 menit lalu)
            if ($dueTs !== false && $dueTs < ($nowTs - 1800)) {
                $this->routineRepository->markGeneratedForDate($routineId, $today);
                $skippedPast++;
                continue;
            }

            if (!$this->reminderRepository->existsRoutineInstanceForDate($routineId, $today)) {
                $this->reminderRepository->createReminder($userId, $routine['title'], $dueTime, $rTenantId, [
                    'routine_id' => $routineId,
                    'schedule_mode' => 'routine',
                    'category' => $routine['category'] ?? 'personal',
                    'activity_status' => 'pending',
                ]);
                $generated++;
            }

            $this->routineRepository->markGeneratedForDate($routineId, $today);
        }

        return [
            'generated' => $generated,
            'skipped_past' => $skippedPast,
        ];
    }

    /**
     * Cari seluruh reminder due dan eksekusi pengiriman proaktif WhatsApp (idempoten)
     *
     * @param int $batchSize Maksimal jumlah reminder yang diproses sekali jalan
     * @return array Ringkasan hasil pemrosesan
     */
    public function processDueReminders(int $batchSize = 50): array
    {
        $routineSync = $this->syncDailyRoutines();
        $dueReminders = $this->reminderRepository->getDueReminders($batchSize);

        $processed = 0;
        $skipped = 0;
        $failed = 0;
        $details = [];

        foreach ($dueReminders as $reminder) {
            $reminderId = (int) $reminder['id'];

            // Garansi Idempotency: Atomic Update status dari 'scheduled' -> 'sent'
            $claimed = $this->reminderRepository->markAsSentAtomic($reminderId);
            if (!$claimed) {
                $skipped++;
                $this->logger?->info("Skipped due reminder #{$reminderId} (already processed by another thread).");
                continue;
            }

            try {
                $userId = (int) ($reminder['user_id'] ?? 0);
                $userName = !empty($reminder['user_name']) ? $reminder['user_name'] : 'User';
                $task = $reminder['task'];
                $phoneNumber = $reminder['phone_number'];

                $messageText = $this->generateDynamicReminderMessage($reminder);

                $sendResult = null;
                if ($this->whatsappAdapter !== null) {
                    $sendResult = $this->whatsappAdapter->sendMessage($phoneNumber, $messageText);
                }

                // Simpan pengingat yang terkirim ke riwayat percakapan agar bot ingat konteksnya saat user membalas
                if ($this->db !== null && $userId > 0 && ($sendResult === null || !empty($sendResult['success']))) {
                    $this->saveReminderToConversationHistory($userId, $messageText);
                }

                $this->logger?->info("Proactive reminder #{$reminderId} dispatched to {$phoneNumber}", [
                    'task' => $task,
                    'send_result' => $sendResult,
                ]);

                $processed++;
                $details[] = [
                    'status' => 'dispatched',
                    'reminder_id' => $reminderId,
                    'phone_number' => $phoneNumber,
                    'user_name' => $userName,
                    'task' => $task,
                    'message' => $messageText,
                    'whatsapp_send_result' => $sendResult,
                ];

            } catch (\Throwable $e) {
                $failed++;
                $this->logger?->error("Failed dispatching proactive reminder #{$reminderId}: " . $e->getMessage());
                $details[] = [
                    'status' => 'failed',
                    'reminder_id' => $reminderId,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'routine_sync' => $routineSync,
            'total_found' => count($dueReminders),
            'processed' => $processed,
            'skipped' => $skipped,
            'failed' => $failed,
            'details' => $details,
        ];
    }

    /**
     * Buat pesan pengingat yang natural, kontekstual, dan fleksibel sesuai kondisi user & waktu saat ini
     */
    public function generateDynamicReminderMessage(array $reminder): string
    {
        $task = trim((string) ($reminder['task'] ?? ''));
        $dueTime = (string) ($reminder['due_time'] ?? '');
        $userId = (int) ($reminder['user_id'] ?? 0);
        $userName = trim((string) ($reminder['user_name'] ?? ''));

        $personaInstruction = "Kamu adalah Reta, sahabat dekat yang hangat, santai, peka emosi, dan natural seperti chat WhatsApp sehari-hari.";
        $temperature = 0.85;
        $memoriesText = '';
        $recentChatText = '';

        if ($this->db !== null) {
            try {
                $settingsRepo = new SettingsRepository($this->db);
                $dynSettings = $settingsRepo->getAll(1);
                if (!empty($dynSettings['system_instruction'])) {
                    $personaInstruction = $dynSettings['system_instruction'];
                }
                if (!empty($dynSettings['temperature'])) {
                    $temperature = max(0.5, min(1.0, (float) $dynSettings['temperature']));
                }

                if ($userId > 0) {
                    $memRepo = new MemoryRepository($this->db);
                    $memories = array_slice($memRepo->getMemoriesByUserId($userId), 0, 8);
                    if (!empty($memories)) {
                        $memLines = array_map(fn($m) => '- ' . $m['content'], $memories);
                        $memoriesText = implode("\n", $memLines);
                    }

                    $convRepo = new ConversationRepository($this->db);
                    $activeConv = $convRepo->getActiveConversation($userId);
                    if ($activeConv) {
                        $history = $convRepo->getConversationHistory((int) $activeConv['id']);
                        $recent = array_slice($history, -6);
                        if (!empty($recent)) {
                            $chatLines = [];
                            foreach ($recent as $msg) {
                                $who = ($msg['role'] === 'assistant') ? 'Reta' : ($userName ?: 'User');
                                $chatLines[] = "{$who}: " . mb_substr(trim((string) $msg['content']), 0, 140);
                            }
                            $recentChatText = implode("\n", $chatLines);
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Abaikan error konteks opsional agar pengiriman pengingat tetap jalan
            }
        }

        if ($this->llmProvider !== null && $this->llmProvider->isReady()) {
            try {
                $tzWib = new \DateTimeZone('Asia/Jakarta');
                $nowDt = new \DateTimeImmutable('now', $tzWib);
                $nowWib = $nowDt->format('Y-m-d H:i');
                $hour = (int) $nowDt->format('G');
                $timeSlot = $this->getTimeOfDayLabel($hour);
                $dueClock = $dueTime ? (new \DateTimeImmutable($dueTime, $tzWib))->format('H:i') : $nowDt->format('H:i');

                $systemPrompt = $personaInstruction
                    . "\n\n[TUGAS PROAKTIF PENGINGAT WHATSAPP]:"
                    . "\nSekarang waktunya kamu ngechat duluan untuk mengingatkan jadwal/agenda user secara natural, luwes, dan sesuai kondisi."
                    . "\nATURAN WAJIB:"
                    . "\n1. Tulis pakai huruf kecil semua, mengalir pakai koma (tanpa titik/tanda seru kaku, tanpa emoji, tanpa template), pakai singkatan WA santai kayak km, udh, jgn, blm, bgt, trus, ntar."
                    . "\n2. Sesuaikan nada dengan waktu sekarang ({$timeSlot}, jam {$nowWib} WIB) dan konteks obrolan terakhir."
                    . "\n3. Jangan tulis tanggal/detik teknis YYYY-MM-DD HH:MM:SS secara mentah; cukup sebutkan jamnya secara santai kalau perlu (misal 'udh jam {$dueClock}' atau 'bentar lagi')."
                    . "\n4. Pastikan inti pengingat ('{$task}') tersampaikan jelas dalam 1 chat pendek yang hangat & akrab. Tanpa tag <think> atau tanda kutip pembungkus.";

                if ($memoriesText !== '') {
                    $systemPrompt .= "\n\n[FAKTA & KEBIASAAN USER]:\n{$memoriesText}";
                }

                $scheduleMode = (string) ($reminder['schedule_mode'] ?? 'fixed');
                $modeLabel = match ($scheduleMode) {
                    'routine' => 'Rutinitas Harian',
                    'floating' => 'Aktivitas Fleksibel',
                    default => 'Jadwal Permintaan User',
                };

                $userPrompt = "Nama kontak user: " . ($userName ?: 'kamu')
                    . "\nWaktu saat ini: {$nowWib} WIB ({$timeSlot})"
                    . "\nTipe jadwal: {$modeLabel}"
                    . "\nAgenda yang harus diingatkan sekarang: {$task}"
                    . ($dueTime !== '' ? "\nJadwal tersimpan: {$dueTime}" : '');

                if ($recentChatText !== '') {
                    $userPrompt .= "\n\nKonteks obrolan terakhir:\n{$recentChatText}";
                }

                $userPrompt .= "\n\nTulis pesan WhatsApp pengingatnya sekarang secara langsung dan natural:";

                $res = $this->llmProvider->chat([
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ], [
                    'temperature' => $temperature,
                    'max_output_tokens' => 800,
                ]);

                $generated = $this->cleanGeneratedText((string) ($res['content'] ?? ''));
                if ($generated !== '' && mb_strlen($generated) >= 8) {
                    return $generated;
                }
            } catch (\Throwable $e) {
                $this->logger?->warning("Dynamic reminder LLM fallback triggered: " . $e->getMessage());
            }
        }

        return $this->buildNaturalFallbackMessage($task, $userName);
    }

    private function getTimeOfDayLabel(int $hour): string
    {
        if ($hour >= 4 && $hour < 10) {
            return 'pagi';
        }
        if ($hour >= 10 && $hour < 15) {
            return 'siang';
        }
        if ($hour >= 15 && $hour < 18) {
            return 'sore';
        }
        if ($hour >= 18 && $hour < 23) {
            return 'malam';
        }
        return 'tengah malam / dini hari';
    }

    private function cleanGeneratedText(string $text): string
    {
        if (str_contains($text, '</think>')) {
            $parts = explode('</think>', $text);
            $text = end($parts);
        }
        $text = preg_replace('/<think>[\s\S]*?<\/think>/i', '', $text);
        $text = preg_replace('/<\/?think>/i', '', $text);
        $text = trim($text);
        $text = trim($text, "\"'");
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        return trim($text);
    }

    private function buildNaturalFallbackMessage(string $task, string $userName): string
    {
        $hour = (int) (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta')))->format('G');
        $slot = $this->getTimeOfDayLabel($hour);
        $callName = ($userName !== '' && strtolower($userName) !== 'user') ? $userName : 'kamu';

        $templates = [
            "eh {$callName}, udah waktunya {$task} nih, jangan sampe kelewat ya",
            "halo {$callName}, sekadar ngingetin {$slot} ini ada agenda {$task}, semangat ya",
            "{$callName}, waktunya {$task} nih, yuk disiapin pelan-pelan biar lancar",
        ];

        return $templates[array_rand($templates)];
    }

    private function saveReminderToConversationHistory(int $userId, string $messageText): void
    {
        try {
            $convRepo = new ConversationRepository($this->db);
            $conv = $convRepo->getActiveConversation($userId);
            $convId = $conv ? (int) $conv['id'] : $convRepo->createConversation($userId);
            $convRepo->saveMessage($convId, 'assistant', $messageText);
        } catch (\Throwable $e) {
            // Jangan gagalkan pengiriman reminder hanya karena logging riwayat
        }
    }
}
