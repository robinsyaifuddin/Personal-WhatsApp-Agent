<?php

namespace ROBSCORS\Memory;

use ROBSCORS\Agent\AgentCore;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\RoutineRepository;
use ROBSCORS\Tenant\TenantContext;
use ROBSCORS\Tools\ToolRouter;
use ROBSCORS\Tools\Utility\GetTimeTool;
use ROBSCORS\Tools\Memory\SaveMemoryTool;
use ROBSCORS\Tools\Memory\SearchMemoryTool;
use ROBSCORS\Tools\Memory\DeleteMemoryTool;
use ROBSCORS\Tools\Reminder\CreateReminderTool;
use ROBSCORS\Tools\Reminder\ListRemindersTool;
use ROBSCORS\Tools\Reminder\UpdateReminderTool;
use ROBSCORS\Tools\Reminder\DeleteReminderTool;
use ROBSCORS\Tools\Reminder\ManageRoutineTool;
use ROBSCORS\Tools\Reminder\GetScheduleOverviewTool;
use ROBSCORS\Tools\Persona\UpdatePersonaTool;
use ROBSCORS\Tools\WhatsApp\SendWhatsAppMessageTool;

/**
 * Memory Manager (Multi-Tenant Ready)
 * Mengintegrasikan Agent dengan database untuk persistent storage (Users, Conversations, Messages, & Long-term Memories)
 * dan mengkonfigurasi Tool System dengan isolasi tenant terjamin.
 */
class MemoryManager
{
    private DatabaseConnection $db;
    private UserRepository $userRepository;
    private ConversationRepository $conversationRepository;
    private MemoryRepository $memoryRepository;
    private ReminderRepository $reminderRepository;
    private RoutineRepository $routineRepository;
    private SettingsRepository $settingsRepository;
    private ToolRouter $toolRouter;
    private ?AgentCore $agent = null;
    private string $baseSystemInstruction = '';
    private SaveMemoryTool $saveMemoryTool;
    private SearchMemoryTool $searchMemoryTool;
    private DeleteMemoryTool $deleteMemoryTool;
    private CreateReminderTool $createReminderTool;
    private ListRemindersTool $listRemindersTool;
    private UpdateReminderTool $updateReminderTool;
    private DeleteReminderTool $deleteReminderTool;
    private ManageRoutineTool $manageRoutineTool;
    private GetScheduleOverviewTool $getScheduleOverviewTool;
    private UpdatePersonaTool $updatePersonaTool;
    private ?SendWhatsAppMessageTool $sendWhatsAppMessageTool = null;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        $this->userRepository = new UserRepository($db);
        $this->conversationRepository = new ConversationRepository($db);
        $this->memoryRepository = new MemoryRepository($db);
        $this->reminderRepository = new ReminderRepository($db);
        $this->routineRepository = new RoutineRepository($db);
        $this->settingsRepository = new SettingsRepository($db);
        $this->toolRouter = new ToolRouter();

        // Inisialisasi tools memori
        $this->saveMemoryTool = new SaveMemoryTool($this);
        $this->searchMemoryTool = new SearchMemoryTool($this);
        $this->deleteMemoryTool = new DeleteMemoryTool($this);

        // Inisialisasi tools reminder & jadwal asisten
        $this->createReminderTool = new CreateReminderTool($this, $this->reminderRepository);
        $this->listRemindersTool = new ListRemindersTool($this, $this->reminderRepository);
        $this->updateReminderTool = new UpdateReminderTool($this, $this->reminderRepository);
        $this->deleteReminderTool = new DeleteReminderTool($this, $this->reminderRepository);
        $this->manageRoutineTool = new ManageRoutineTool($this, $this->routineRepository, $this->reminderRepository);
        $this->getScheduleOverviewTool = new GetScheduleOverviewTool($this, $this->reminderRepository, $this->routineRepository);

        // Inisialisasi tool persona
        $this->updatePersonaTool = new UpdatePersonaTool($this->settingsRepository);

        // Registrasi seluruh tools ke allowlist ToolRouter
        $this->toolRouter->registerTool(new GetTimeTool());
        $this->toolRouter->registerTool(new \ROBSCORS\Tools\Search\WebSearchTool());
        $this->toolRouter->registerTool($this->saveMemoryTool);
        $this->toolRouter->registerTool($this->searchMemoryTool);
        $this->toolRouter->registerTool($this->deleteMemoryTool);
        $this->toolRouter->registerTool($this->createReminderTool);
        $this->toolRouter->registerTool($this->listRemindersTool);
        $this->toolRouter->registerTool($this->updateReminderTool);
        $this->toolRouter->registerTool($this->deleteReminderTool);
        $this->toolRouter->registerTool($this->manageRoutineTool);
        $this->toolRouter->registerTool($this->getScheduleOverviewTool);
        $this->toolRouter->registerTool($this->updatePersonaTool);

        // Auto-Register PostStatusTool, DeleteStatusTool & SendWhatsAppMessageTool jika whatsapp config tersedia
        try {
            $waConfigFile = __DIR__ . '/../../config/whatsapp.php';
            if (file_exists($waConfigFile)) {
                $waConfig = require $waConfigFile;
                $waAdapter = \ROBSCORS\WhatsApp\WhatsAppAdapterFactory::create($waConfig);
                $this->toolRouter->registerTool(new \ROBSCORS\Tools\WhatsApp\PostStatusTool($waAdapter));
                $this->toolRouter->registerTool(new \ROBSCORS\Tools\WhatsApp\DeleteStatusTool($waAdapter));
                $this->sendWhatsAppMessageTool = new SendWhatsAppMessageTool($waAdapter);
            }
        } catch (\Throwable $e) {
            // Silence if waConfig fails in isolated unit tests
        }
    }

    /**
     * Switch active tenant context untuk multi-customer isolation
     */
    public function switchTenant(int $tenantId, string $tenantKey = 'default', ?string $customSystemInstruction = null): void
    {
        TenantContext::setTenant($tenantId, $tenantKey);

        if ($customSystemInstruction !== null) {
            $this->baseSystemInstruction = $customSystemInstruction;
            if ($this->agent) {
                $this->agent->setSystemInstruction($customSystemInstruction);
            }
        }
    }

    /**
     * Set Agent instance dan hubungkan ToolRouter
     */
    public function setAgent(AgentCore $agent): void
    {
        $this->agent = $agent;
        $this->baseSystemInstruction = $agent->getSystemInstruction();
        $this->agent->setToolRouter($this->toolRouter);
    }

    /**
     * Set WhatsApp Adapter untuk memungkinkan AI menggunakan Tool Status WhatsApp
     */
    public function setWhatsAppAdapter(\ROBSCORS\WhatsApp\WhatsAppAdapterInterface $waAdapter): void
    {
        $this->toolRouter->registerTool(new \ROBSCORS\Tools\WhatsApp\PostStatusTool($waAdapter));
        $this->toolRouter->registerTool(new \ROBSCORS\Tools\WhatsApp\DeleteStatusTool($waAdapter));
        $this->sendWhatsAppMessageTool = new SendWhatsAppMessageTool($waAdapter);
    }

    /**
     * Process message dengan user identification, long-term memory context injection, dan database storage (Isolated per Tenant)
     */
    public function processMessage(string $phoneNumber, string $message, string $userName = null): array
    {
        $startTime = microtime(true);
        try {
            // Check & Register SendWhatsAppMessageTool Khusus untuk Owner Utama
            $ownerPhoneConfig = $_ENV['OWNER_PHONE_NUMBER'] ?? '62887437525303';
            $normalizedOwner = UserRepository::normalizePhoneNumber($ownerPhoneConfig);
            $normalizedSender = UserRepository::normalizePhoneNumber($phoneNumber);
            $isOwner = ($normalizedSender === $normalizedOwner);

            if ($isOwner && $this->sendWhatsAppMessageTool !== null) {
                $this->toolRouter->registerTool($this->sendWhatsAppMessageTool);
            } else {
                $this->toolRouter->unregisterTool('send_whatsapp_message');
            }

            // Get atau buat user untuk tenant aktif
            $userId = $this->userRepository->getOrCreateUser($phoneNumber, $userName);
            
            // Set konteks nomor HP ke seluruh tool kontekstual
            $this->saveMemoryTool->setCurrentPhoneNumber($phoneNumber);
            $this->searchMemoryTool->setCurrentPhoneNumber($phoneNumber);
            $this->deleteMemoryTool->setCurrentPhoneNumber($phoneNumber);
            $this->createReminderTool->setCurrentPhoneNumber($phoneNumber);
            $this->listRemindersTool->setCurrentPhoneNumber($phoneNumber);
            $this->updateReminderTool->setCurrentPhoneNumber($phoneNumber);
            $this->deleteReminderTool->setCurrentPhoneNumber($phoneNumber);
            $this->manageRoutineTool->setCurrentPhoneNumber($phoneNumber);
            $this->getScheduleOverviewTool->setCurrentPhoneNumber($phoneNumber);

            // Get atau buat conversation aktif untuk tenant aktif
            $conversation = $this->conversationRepository->getActiveConversation($userId);
            $isBrandNewUser = false;
            
            if (!$conversation) {
                $conversationId = $this->conversationRepository->createConversation($userId);
                // Cek apakah user benar-benar baru pertama kali menghubungi bot
                $historyCheck = $this->conversationRepository->getMessages($conversationId, 2);
                if (empty($historyCheck)) {
                    $isBrandNewUser = true;
                }
            } else {
                $conversationId = $conversation['id'];
            }
            
            // Simpan user message ke database
            $this->conversationRepository->saveMessage($conversationId, 'user', $message);
            
            // Auto-Learning: Pelajari instruksi, preferensi & nama panggilan user langsung dari chat
            $this->autoLearnFromUserMessage($userId, $message);

            // Inject long-term memories, routines & reminders user milik tenant aktif ke system instruction Agent
            if ($this->agent) {
                $memories = $this->memoryRepository->getMemoriesByUserId($userId);
                $reminders = $this->reminderRepository->getRemindersByUserId($userId, null, 20);
                $routines = $this->routineRepository->getRoutinesByUserId($userId, false);
                $contextInstruction = $this->buildSystemInstructionWithMemoriesAndReminders($memories, $reminders, $routines);
                
                if ($isOwner) {
                    $contextInstruction .= "\n\n[INSTRUKSI KHUSUS PERINTAH TUAN / OWNER UTAMA]:\nPengirim pesan ini adalah Tuan / Master pemilik bot (" . $normalizedOwner . "). Berikan respon paling hormat, ramah, dan patuhi seluruh perintah Tuan seperti membuat status atau mengirimkan pesan WhatsApp ke nomor orang lain menggunakan tool 'send_whatsapp_message'. Jika Tuan meminta kirim pesan ke nomor tertentu (misal: 'ret, kirim ucapan ke 0857...'), Anda WAJIB langsung memanggil tool 'send_whatsapp_message'!";
                }

                $this->agent->setSystemInstruction($contextInstruction);
            }

            // Load conversation history ke agent (tanpa duplikasi user message)
            $history = $this->conversationRepository->getConversationHistory($conversationId);
            if (!empty($history) && end($history)['role'] === 'user' && end($history)['content'] === $message) {
                array_pop($history);
            }
            $this->agent?->setConversationHistory($history);
            
            // Process message dengan agent (termasuk ReAct tool execution loop)
            $response = $this->agent?->process($message);
            $latencyMs = (int) round((microtime(true) - $startTime) * 1000);
            
            if ($response && $response['success']) {
                $finalText = $response['response'];

                // Hanya untuk user yang baru pertama kali chat sama sekali, tambahkan salam hangat
                if ($isBrandNewUser) {
                    $welcomeGreeting = "haii, aku reta..aku di sini yang temenin kamu kalo km butuh, klo ada perlu chat aku apa aja keperluan kamu yaa, makasih udah mau hubungi aku. jangan marahin aku kalo aku salah jawab, krna aku msih dikembangin dan terus belajar..";
                    if (!str_contains(strtolower($finalText), 'aku reta')) {
                        $finalText = $welcomeGreeting . "\n\n" . $finalText;
                    }
                }

                // Simpan assistant response ke database beserta latency waktu tunggu
                $this->conversationRepository->saveMessage($conversationId, 'assistant', $finalText, null, $latencyMs);
                
                return [
                    'success' => true,
                    'response' => $finalText,
                    'latency_ms' => $latencyMs,
                    'tenant_id' => TenantContext::getTenantId(),
                    'user_id' => $userId,
                    'conversation_id' => $conversationId,
                    'usage' => $response['usage'] ?? [],
                ];
            }
            
            return [
                'success' => false,
                'error' => $response['error'] ?? 'Unknown error',
                'tenant_id' => TenantContext::getTenantId(),
                'user_id' => $userId,
                'conversation_id' => $conversationId,
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Tambah fakta/memori jangka panjang untuk user pada tenant aktif
     */
    public function addMemory(string $phoneNumber, string $content, string $importance = 'medium'): ?int
    {
        $user = $this->userRepository->getUserByPhoneNumber($phoneNumber);
        if (!$user) {
            return null;
        }

        return $this->memoryRepository->addMemory($user['id'], $content, $importance);
    }

    /**
     * Dapatkan semua memori jangka panjang user pada tenant aktif
     */
    public function getUserMemories(string $phoneNumber): array
    {
        $user = $this->userRepository->getUserByPhoneNumber($phoneNumber);
        if (!$user) {
            return [];
        }

        return $this->memoryRepository->getMemoriesByUserId($user['id']);
    }

    /**
     * Hapus memori spesifik user
     */
    public function deleteUserMemory(string $phoneNumber, int $memoryId): bool
    {
        $user = $this->userRepository->getUserByPhoneNumber($phoneNumber);
        if (!$user) {
            return false;
        }

        return $this->memoryRepository->deleteMemory($memoryId, $user['id']);
    }

    /**
     * Hapus semua memori user pada tenant aktif
     */
    public function clearUserMemories(string $phoneNumber): void
    {
        $user = $this->userRepository->getUserByPhoneNumber($phoneNumber);
        if ($user) {
            $this->memoryRepository->clearMemoriesByUserId($user['id']);
        }
    }

    /**
     * Build system instruction dengan daftar memori, rutinitas, dan pengingat (reminders) user
     */
    private function buildSystemInstructionWithMemoriesAndReminders(array $memories, array $reminders, array $routines = []): string
    {
        $now = date('Y-m-d H:i:s');
        $dayName = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
        ][date('l')] ?? date('l');

        $text = "\n\n[KONTEKS WAKTU (WIB)]: {$now} ({$dayName})";
        $text .= "\n[ATURAN BALAS WA REALISTIS]:";
        $text .= "\n- Balas pendek mengalir pakai koma (2-4 klausa, huruf kecil semua, tanpa titik kaku/tanda seru/list/bold, tanpa emoji spam), nyambung 100% ke pesan terakhir, dan pakai singkatan WA alami (km, hri, bgt, trus, bsok, blm, ydh, tp, udh, jgn, klo, yg, gmn, msh, ntar, wkwk).";
        $text .= "\n- Boleh playful, godain dikit, ngambek lucu, atau nyeletuk random yg nyambung biar kerasa kayak chat manusia beneran.";
        $text .= "\n- Memori di bawah cuma latar belakang: jangan diungkit tiba-tiba kalau tidak nyambung dengan topik sekarang.";
        $text .= "\n- Peran Asisten Jadwal: kamu mengelola 2 mekanisme jadwal: (1) Rutinitas berulang -> pakai 'manage_routine' (create/list/update/pause/resume/delete), (2) Jadwal fleksibel by request (fixed atau floating) -> pakai 'create_reminder' (task, due_time YYYY-MM-DD HH:MM:SS berbasis {$now}, schedule_mode, category).";
        $text .= "\n- Jika user tanya jadwal hari ini/besok/kapan kosong -> panggil 'get_schedule_overview'. Jika user bilang sudah selesai/skip/tunda -> panggil 'update_reminder' (activity_status: done/skipped/snoozed + snooze_minutes).";
        $text .= "\n- Jika 'create_reminder' mengembalikan has_conflict=true, kabari user soal jadwal yang berdekatan dan tawarkan jam alternatif.";
        $text .= "\n- Tools lain: batalin jadwal -> 'delete_reminder'; ubah persona -> 'update_persona'; posting status WA -> wajib panggil 'post_whatsapp_status'; hapus memori -> 'delete_memory'.";
        $text .= "\n- Setelah 'create_reminder' atau 'manage_routine' sukses, konfirmasi singkat sesuai vibe ketikan di atas.";

        if (!empty($routines)) {
            $text .= "\n\n[JADWAL RUTINITAS USER]:";
            foreach ($routines as $rt) {
                $rtId = (int) $rt['id'];
                $state = !empty($rt['is_active']) ? 'AKTIF' : 'JEDA';
                $daysLbl = RoutineRepository::formatDaysLabel($rt['schedule_type'], $rt['days_of_week']);
                $clock = substr((string) $rt['trigger_time'], 0, 5);
                $text .= "\n- [Routine ID: {$rtId}] \"{$rt['title']}\" | {$clock} WIB | {$daysLbl} | {$state} ({$rt['category']})";
            }
        }

        if (!empty($reminders)) {
            $text .= "\n\n[DAFTAR PENGINGAT & AGENDA USER]:";
            foreach ($reminders as $rem) {
                $remId = (int)$rem['id'];
                $task = $rem['task'];
                $due = $rem['due_time'];
                $st = $rem['status'];
                $actSt = $rem['activity_status'] ?? 'pending';
                $mode = $rem['schedule_mode'] ?? 'fixed';
                $stDesc = ($st === 'scheduled') ? 'Akan Datang' : (($st === 'sent') ? 'Sudah Terkirim' : 'Dibatalkan');
                $text .= "\n- [ID: {$remId}][{$mode}] \"{$task}\" | {$due} WIB | kirim:{$st} ({$stDesc}) | progres:{$actSt}";
            }
        }

        // Inject memori jangka panjang
        if (!empty($memories)) {
            $text .= "\n\n[MEMORI USER]:";
            foreach ($memories as $mem) {
                $importanceTag = strtoupper($mem['importance']);
                $memId = (int)$mem['id'];
                $text .= "\n- [ID: {$memId}][{$importanceTag}] {$mem['content']}";
            }
        }

        return $this->baseSystemInstruction . $text;
    }

    /**
     * Get conversation history untuk user
     */
    public function getUserConversationHistory(string $phoneNumber): array
    {
        $user = $this->userRepository->getUserByPhoneNumber($phoneNumber);
        
        if (!$user) {
            return [];
        }
        
        $conversation = $this->conversationRepository->getActiveConversation($user['id']);
        
        if (!$conversation) {
            return [];
        }
        
        return $this->conversationRepository->getConversationHistory($conversation['id']);
    }

    /**
     * Reset conversation untuk user
     */
    public function resetUserConversation(string $phoneNumber): void
    {
        $user = $this->userRepository->getUserByPhoneNumber($phoneNumber);
        
        if ($user) {
            $conversation = $this->conversationRepository->getActiveConversation($user['id']);
            
            if ($conversation) {
                $this->conversationRepository->archiveConversation($conversation['id']);
            }
        }
    }

    /**
     * Get user info
     */
    public function getUserInfo(string $phoneNumber): ?array
    {
        return $this->userRepository->getUserByPhoneNumber($phoneNumber);
    }

    /**
     * Get UserRepository instance
     */
    public function getUserRepository(): UserRepository
    {
        return $this->userRepository;
    }

    /**
     * Get database info
     */
    public function getDatabaseInfo(): array
    {
        return $this->db->getDatabaseInfo();
    }

    /**
     * Get MemoryRepository instance
     */
    public function getMemoryRepository(): MemoryRepository
    {
        return $this->memoryRepository;
    }

    /**
     * Get ReminderRepository instance
     */
    public function getReminderRepository(): ReminderRepository
    {
        return $this->reminderRepository;
    }

    /**
     * Get RoutineRepository instance
     */
    public function getRoutineRepository(): RoutineRepository
    {
        return $this->routineRepository;
    }

    /**
     * Get ToolRouter instance
     */
    public function getToolRouter(): ToolRouter
    {
        return $this->toolRouter;
    }

    /**
     * Auto-Learning Machine Learning & Preference Extractor dari Chat User
     */
    private function autoLearnFromUserMessage(int $userId, string $message): void
    {
        $msgLower = strtolower(trim($message));

        // 1. Deteksi permintaan panggilan nama (contoh: "panggil aku Robin", "nama aku Robin", "robin")
        if (preg_match('/(?:panggil|nama|panggilkan)\s+(?:aku|saya|gue|gweh)?\s+(?:dengan|aja|ya)?\s*([a-zA-Z0-9\s_]{2,20})/i', $message, $matches)) {
            $name = trim($matches[1]);
            // Filter kata imbuhan depan/belakang yang sering ikut
            $name = preg_replace('/^(?:emg|emang|adalah|panggil|nama|dong|ya|yaa|nih)\s+/i', '', $name);
            $name = preg_replace('/\s+(?:dong|ya|yaa|nih|saja|aja|ret|reta)$/i', '', $name);
            $name = trim($name);
            $forbidden = ['dong', 'ya', 'yaa', 'nih', 'ret', 'reta', 'saja', 'aja', 'bot', 'admin', 'user', 'kamu', 'aku'];
            if (!empty($name) && strlen($name) >= 2 && !in_array(strtolower($name), $forbidden)) {
                $this->memoryRepository->addMemory($userId, "Nama panggilan user: " . ucfirst($name), 'high');
            }
        } elseif (in_array($msgLower, ['robin', 'mas robin', 'pak robin'])) {
            $cleanName = ucfirst(str_replace(['mas ', 'pak '], '', $msgLower));
            $this->memoryRepository->addMemory($userId, "Nama panggilan user: {$cleanName}", 'high');
        }

        // 2. Deteksi instruksi larangan/koreksi ketikan (contoh: "jangan suka bilang Okeeii", "jangan sebut Reta")
        if ((str_contains($msgLower, 'jangan') || str_contains($msgLower, 'gak boleh')) && (str_contains($msgLower, 'bilang') || str_contains($msgLower, 'bales') || str_contains($msgLower, 'pake') || str_contains($msgLower, 'panggil') || str_contains($msgLower, 'sebut') || str_contains($msgLower, 'kaku'))) {
            if (strlen($message) >= 10 && strlen($message) <= 250) {
                $this->memoryRepository->addMemory($userId, "Koreksi/Instruksi khusus dari user: \"{$message}\". Wajib ditaati saat merespon!", 'high');
            }
        }

        // 3. Deteksi preferensi kesukaan (contoh: "aku suka kopi", "hobi aku main gitar")
        if (preg_match('/(?:aku|saya|gue)\s+(?:suka|hobi|demen)\s+(.+)/i', $message, $matches)) {
            $pref = trim($matches[1]);
            if (strlen($pref) >= 3 && strlen($pref) <= 100 && !str_contains(strtolower($pref), 'nongkrong')) {
                $this->memoryRepository->addMemory($userId, "Preferensi/Kesukaan user: {$pref}", 'medium');
            }
        }

        // 4. Deteksi kegiatan/event temporer (contoh: "hari ini aku nongkrong", "tadi habis nongkrong")
        if (preg_match('/(?:hari ini|tadi|lagi|habis)\s+.*?(nongkrong|pergi|jalan-jalan|di cafe|sakit)/i', $message, $matches)) {
            $activity = trim($matches[1]);
            $dateStr = date('d M Y');
            $this->memoryRepository->addMemory($userId, "User pernah mengabarkan/cerita aktivitas '{$activity}' pada tanggal {$dateStr}", 'medium');
        }
    }
}
