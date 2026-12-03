<?php

namespace ROBSCORS\Memory;

use ROBSCORS\Agent\AgentCore;
use ROBSCORS\Reminder\ReminderRepository;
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
    private UpdatePersonaTool $updatePersonaTool;
    private ?SendWhatsAppMessageTool $sendWhatsAppMessageTool = null;

    public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        $this->userRepository = new UserRepository($db);
        $this->conversationRepository = new ConversationRepository($db);
        $this->memoryRepository = new MemoryRepository($db);
        $this->reminderRepository = new ReminderRepository($db);
        $this->settingsRepository = new SettingsRepository($db);
        $this->toolRouter = new ToolRouter();

        // Inisialisasi tools memori
        $this->saveMemoryTool = new SaveMemoryTool($this);
        $this->searchMemoryTool = new SearchMemoryTool($this);
        $this->deleteMemoryTool = new DeleteMemoryTool($this);

        // Inisialisasi tools reminder
        $this->createReminderTool = new CreateReminderTool($this, $this->reminderRepository);
        $this->listRemindersTool = new ListRemindersTool($this, $this->reminderRepository);
        $this->updateReminderTool = new UpdateReminderTool($this, $this->reminderRepository);
        $this->deleteReminderTool = new DeleteReminderTool($this, $this->reminderRepository);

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

            // Inject long-term memories & reminders user milik tenant aktif ke system instruction Agent
            if ($this->agent) {
                $memories = $this->memoryRepository->getMemoriesByUserId($userId);
                $reminders = $this->reminderRepository->getRemindersByUserId($userId, null, 20);
                $contextInstruction = $this->buildSystemInstructionWithMemoriesAndReminders($memories, $reminders);
                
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
     * Build system instruction dengan daftar memori dan pengingat (reminders) user
     */
    private function buildSystemInstructionWithMemoriesAndReminders(array $memories, array $reminders): string
    {
        $now = date('Y-m-d H:i:s');
        $dayName = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'
        ][date('l')] ?? date('l');

        $text = "\n\n[INFORMASI WAKTU SAAT INI (WIB)]: {$now} ({$dayName})";
        $text .= "\n[ATURAN PENGINGAT & SARAN CERDAS (SMART REMINDER)]:";
        $text .= "\n1. MANDATORI: Setiap kali user meminta untuk membuat, menambah, mencatat, atau mengingatkan jadwal/tugas baru (contoh: 'ingatkan saya...', 'buatin pengingat...', 'ingetin jam 8...'), Anda WAJIB DAN HARUS MENGELUARKAN BLOCK JSON TOOL CALL 'create_reminder' TERLEBIH DAHULU!";
        $text .= "\n2. DILARANG BERHALUSINASI: DILARANG KERAS mengatakan 'Oke sudah dibuatkan/dicatat' di teks balasan jika Anda belum mengeluarakan block JSON tool call 'create_reminder'!";
        $text .= "\n3. Hitung waktu presisi untuk parameter 'due_time' (format 'YYYY-MM-DD HH:MM:SS') berdasarkan [INFORMASI WAKTU SAAT INI] ({$now}).";
        $text .= "\n4. Setelah tool 'create_reminder' berhasil dieksekusi, berikan konfirmasi ramah khas Reta dan secara cerdas tawarkan saran pengingat awal (pre-reminder) yang LOGIS sesuai sisa waktu:";
        $text .= "\n   - Jika jadwal kurang dari 30 menit lagi: Tawarkan pengingat H-5 menit.";
        $text .= "\n   - Jika jadwal 1 - 5 jam lagi: Tawarkan pengingat H-30 menit atau H-1 jam.";
        $text .= "\n   - Jika jadwal besok atau beberapa hari lagi: Tawarkan pengingat H-1 jam atau H-1 hari.";
        $text .= "\n   - DILARANG HALUSINASI: Jangan pernah menawarkan saran H-1 hari jika sisa waktu kurang dari 24 jam!";

        // Inject daftar pengingat user (Aktif & Histori Lewat)
        if (!empty($reminders)) {
            $text .= "\n\n[DAFTAR PENGINGAT / AKTIVITAS USER DI DATABASE]:";
            foreach ($reminders as $rem) {
                $remId = (int)$rem['id'];
                $task = $rem['task'];
                $due = $rem['due_time'];
                $st = $rem['status']; // scheduled, sent, cancelled
                $stDesc = ($st === 'scheduled') ? 'Akan Datang (Belum Terkirim)' : (($st === 'sent') ? 'Sudah Lewat / Selesai Terkirim' : 'Dibatalkan/Dihapus');
                $text .= "\n- [ID: {$remId}] Tugas: \"{$task}\" | Jadwal: {$due} WIB | Status: {$st} ({$stDesc})";
            }

            $text .= "\n\n[ATURAN HAPUS & LIHAT AKTIVITAS PENGINGAT]:";
            $text .= "\n- Jika user mengatakan 'sudah saya lakukan', 'batalkan pengingat X', 'tidak jadi', atau 'hapuskan saja', COCOKKAN tugas/ID dari daftar di atas lalu panggil tool 'delete_reminder' dengan reminder_id yang sesuai!";
            $text .= "\n- Jika user bertanya 'aktivitas apa saja yang pernah ada?' atau 'apa saja jadwal saya?', sebutkan secara jelas berdasarkan daftar di atas dengan membedakan aktivitas yang sudah lewat (sent) dan yang akan datang (scheduled).";
            $text .= "\n- DILARANG HALUSINASI: Jangan pernah mengatakan 'belum ada pengingat yang dibuat' jika di daftar di atas terdapat data pengingat user!";
        } else {
            $text .= "\n\n[DAFTAR PENGINGAT USER DI DATABASE]: Belum ada pengingat yang tersimpan.";
        }

        $text .= "\n\n[ATURAN PENGATURAN PERSONA & IDENTITAS AI VIA CHAT]:";
        $text .= "\n- Jika user meminta untuk mengubah nama bot, kepribadian, gaya bicara, atau instruksi persona (contoh: 'ganti nama kamu jadi Maya', 'ubah persona kamu jadi asisten toko baju yang ramah', 'konfigurasi AI persona: ...'), COCOKKAN permintaan user lalu panggil tool 'update_persona' dengan parameter 'bot_name' dan/atau 'system_instruction' yang sesuai!";
        $text .= "\n- Setelah memanggil tool 'update_persona', konfirmasikan secara ramah ke user bahwa Persona AI baru telah aktif dan otomatis tersimpan di database serta Dashboard Admin.";

        $text .= "\n\n[ATURAN PEMBUATAN & PUBLIKASI STATUS WHATSAPP (MANDATORI Tool 'post_whatsapp_status')]:";
        $text .= "\n- Jika user meminta atau menginstruksikan Anda untuk membuat, memposting, mengunggah, atau membuatkan status/story WhatsApp (contoh: 'buat status...', 'bikin status...', 'coba buat status wa...', 'upload story...'), KAMU WAJIB SEGERA MEMANGGIL TOOL 'post_whatsapp_status' untuk mempublikasikan status tersebut secara langsung ke WhatsApp Story!";
        $text .= "\n- DILARANG HANYA MEMBALAS DENGAN TEKS CHAT ATAU MEMBERIKAN DRAFT KALIMAT DI CHAT TANPA MEMANGGIL TOOL 'post_whatsapp_status'. Tool 'post_whatsapp_status' WAJIB dieksekusi agar status benar-benar terbit ke WhatsApp!";

        $text .= "\n\n[ATURAN PENGELOLAAN FAKTA & MEMORI CERDAS]:";
        $text .= "\n1. RESPON TERFOKUS PADA PESAN USER TERBARU (SANGAT IMPORTANT):";
        $text .= "\n   - Balasan Anda HARUS 100% relevan HANYA dengan apa yang diucapkan user pada pesan TERBARU saat ini.";
        $text .= "\n   - Jika user mengucapkan terima kasih ('makasih', 'makasih banyak yaa ret', 'thanks'), balasan CUKUP ucapan sama-sama/terima kasih kembali yang singkat, hangat, dan natural (contoh: 'Sama-sama yaa bin! Seneng deh kalo bisa bantuin 😊' atau 'Sama-sama bin, kabar2in lagi yaa kalo butuh sesuatu!').";
        $text .= "\n   - DILARANG KERAS mengarang/menerka-nerka aktivitas user yang TIDAK diucapkan di pesan saat ini (contoh: DILARANG menyuruh 'enjoy nongki', 'nanti kabarin kalo udah balik', 'selamat tidur', dll jika user TIDAK mengatakannya di pesan saat ini!).";
        $text .= "\n2. DILARANG MENGUNGKIT FAKTA/MEMORI TANPA DIPANGGIL:";
        $text .= "\n   - Memori di bawah ([MEMORI / FAKTA PENTING DARI USER]) adalah PENGETAHUAN LATAR BELAKANG SAJA.";
        $text .= "\n   - DILARANG UNGKIT ATAU SPAM FAKTA MEMORI LAMA (seperti 'nongkrong', 'hobi', atau 'catatan lampau') secara tiba-tiba jika user TIDAK SEDANG MEMBAHAS TOPIK TERSEBUT di pesan saat ini!";
        $text .= "\n3. DILARANG MENGULANG-ULANG TOPIK YANG SAMA:";
        $text .= "\n   - DILARANG mengulang topik yang sama (seperti nongkrong/nongki) di setiap balasan pesan percakapan.";
        $text .= "\n4. ID MEMORI SPESIFIK: Setiap memori memiliki tag [ID: X]. Jika user meminta menghapus, memperbarui, atau melupakan fakta spesifik, panggil tool 'delete_memory' dengan parameter 'memory_id' yang sesuai!";
        $text .= "\n5. FAKTA EVENT/AKTIVITAS VS KEBIASAAN RUTIN (TEMPORAL MEMORY):";
        $text .= "\n   - Catatan kegiatan temporer (contoh: 'User pernah mengabarkan nongkrong') HARUS dianggap sebagai kejadian lampau di masa lalu.";
        $text .= "\n   - DILARANG KERAS MENGGENERALISASI kejadian temporer menjadi kebiasaan rutin! (Contoh: Jika fakta mencatat user pernah nongkrong, AI CUKUP TAHU user PERNAH nongkrong. DILARANG menganggap/menyebut bahwa user SELALU ATAU RUTIN NONGKRONG TERUS).";

        // Inject memori jangka panjang
        if (!empty($memories)) {
            $text .= "\n\n[MEMORI / FAKTA PENTING DARI USER]:";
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
