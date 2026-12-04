<?php

namespace ROBSCORS\Agent;

use ROBSCORS\LLM\LLMProviderInterface;
use ROBSCORS\Tools\ToolRouter;

/**
 * Agent Core - Otak utama dari AI Agent
 * Menangani conversation, reasoning, tool execution loop, dan koordinasi dengan LLM
 */
class AgentCore
{
    private LLMProviderInterface $llmProvider;
    private string $systemInstruction;
    private array $conversationHistory;
    private array $config;
    private ?Logger $logger;
    private ?ToolRouter $toolRouter;

    public function __construct(LLMProviderInterface $llmProvider, array $config = [])
    {
        $this->llmProvider = $llmProvider;
        $this->conversationHistory = [];
        $this->logger = null;
        $this->toolRouter = null;
        $this->config = array_merge([
            'max_history_length' => 16,
            'temperature' => 0.85,
            'max_tokens' => 1024,
            'max_tool_iterations' => 3,
        ], $config);
        
        // Default system instruction
        $this->systemInstruction = $config['system_instruction'] ?? $this->getDefaultSystemInstruction();
        
        // Initialize logger jika dikonfigurasi
        if (isset($config['logging']) && ($config['logging']['enabled'] ?? false)) {
            $this->logger = new Logger(
                $config['logging']['log_file'] ?? __DIR__ . '/../../logs/agent.log',
                $config['logging']['log_level'] ?? 'info'
            );
            $this->logger->info('Agent initialized', [
                'provider' => $llmProvider->getProviderName(),
                'config' => $this->config,
            ]);
        }
    }

    /**
     * Set ToolRouter instance
     */
    public function setToolRouter(ToolRouter $toolRouter): void
    {
        $this->toolRouter = $toolRouter;
    }

    /**
     * Get ToolRouter instance
     */
    public function getToolRouter(): ?ToolRouter
    {
        return $this->toolRouter;
    }

    /**
     * Set system instruction untuk agent
     */
    public function setSystemInstruction(string $instruction): void
    {
        $this->systemInstruction = $instruction;
    }

    /**
     * Get system instruction saat ini
     */
    public function getSystemInstruction(): string
    {
        return $this->systemInstruction;
    }

    /**
     * Process user input, handle tool calls if requested by LLM, dan generate final response
     */
    public function process(string $userInput): array
    {
        $this->logger?->debug('Processing user input', ['input_length' => strlen($userInput)]);
        
        // Tambahkan user input ke history lalu trim sebelum masuk LLM agar fokus pada konteks terbaru
        $this->addToHistory('user', $userInput);
        $this->trimHistory();

        $maxIterations = $this->config['max_tool_iterations'];
        $iteration = 0;
        $totalUsage = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0];
        $lastExecutedTool = null;
        $lastToolResult = null;

        try {
            while ($iteration < $maxIterations) {
                $iteration++;
                $messages = $this->prepareMessages();
                
                $llmResponse = $this->llmProvider->chat($messages, [
                    'temperature' => $this->config['temperature'],
                    'max_output_tokens' => $this->config['max_tokens'],
                ]);

                // Aggregate usage stats
                if (isset($llmResponse['usage'])) {
                    $totalUsage['prompt_tokens'] += $llmResponse['usage']['prompt_tokens'] ?? 0;
                    $totalUsage['completion_tokens'] += $llmResponse['usage']['completion_tokens'] ?? 0;
                    $totalUsage['total_tokens'] += $llmResponse['usage']['total_tokens'] ?? 0;
                }

                $content = trim($llmResponse['content'] ?? '');
                $logDebug = "[" . date('Y-m-d H:i:s') . "] Iteration {$iteration} - LLM Raw Content: {$content}" . PHP_EOL;

                // Cek apakah LLM meminta eksekusi tool
                $toolCall = $this->extractToolCall($content);
                $logDebug .= "Extracted Tool: " . json_encode($toolCall) . PHP_EOL;
                @file_put_contents(__DIR__ . '/../../logs/agent_debug.log', $logDebug, FILE_APPEND);
                if ($toolCall !== null && $this->toolRouter !== null) {
                    $lastExecutedTool = $toolCall['tool'];
                    $this->logger?->info('Tool call detected from LLM', [
                        'iteration' => $iteration,
                        'tool' => $toolCall['tool'],
                        'parameters' => $toolCall['parameters'],
                    ]);

                    // Catat respon tool call dari assistant ke conversation history (bersihkan JSON block agar history tetap rapi)
                    $cleanAssistantCall = "[Memanggil Tool '{$toolCall['tool']}']";
                    $this->addToHistory('assistant', $cleanAssistantCall);

                    // Eksekusi tool melalui ToolRouter allowlist & validator
                    $toolResult = $this->toolRouter->validateAndExecute(
                        $toolCall['tool'],
                        $toolCall['parameters'] ?? []
                    );
                    $lastToolResult = $toolResult;

                    $this->logger?->info('Tool execution result', [
                        'tool' => $toolCall['tool'],
                        'success' => $toolResult['success'],
                    ]);

                    // Catat hasil eksekusi tool sebagai input pesan user (sistem) untuk iterasi berikutnya
                    $toolResultText = "[HASIL EKSEKUSI TOOL '{$toolCall['tool']}']:\n" . json_encode($toolResult, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                    $toolResultText .= "\n\nSETELAH TOOL SUKSES DIMALAKSANAKAN, BERIKAN BALASAN SANGAT NATURAL KEPADA USER DALAM BAHASA INDONESIA SESUAI PERSONA. DILARANG MENGELUARKAN BLOCK KODINGAN JSON SAMA SEKALI!";
                    $this->addToHistory('user', $toolResultText);

                    // Lanjutkan loop ReAct ke LLM dengan hasil tool
                    continue;
                }

                // Safety Net: Jika tidak ada tool call terdeteksi padahal user meminta reminder/rutinitas & belum eksekusi tool
                if ($toolCall === null && $lastExecutedTool === null && $iteration === 1 && $this->toolRouter !== null && $this->toolRouter->hasTool('create_reminder')) {
                    if ($this->hasReminderIntent($userInput)) {
                        $this->logger?->info('Schedule intent detected but LLM missed tool call. Re-prompting LLM.');
                        $nowStr = date('Y-m-d H:i:s');
                        $reminderDirective = "[SISTEM MANDATORI]: Pengguna meminta untuk membuat/mengatur jadwal atau pengingat ('{$userInput}'). Anda BELUM mengeluarkan tool call. Jika ini rutinitas berulang (tiap hari/mingguan), panggil 'manage_routine' (operation='create'). Jika ini jadwal fleksibel/sekali jalan, panggil 'create_reminder' dengan 'task' dan 'due_time' (format YYYY-MM-DD HH:MM:SS berbasis {$nowStr}). KELUARKAN BLOCK JSON TOOL CALL SEKARANG JUGA! DILARANG MERESPON TEKS SEBELUM MEMANGGIL TOOL JSON!";
                        $this->addToHistory('user', $reminderDirective);
                        continue;
                    }
                }

                // Safety Net: Jika tidak ada tool call terdeteksi padahal user meminta status WhatsApp & belum eksekusi tool
                if ($toolCall === null && $lastExecutedTool === null && $iteration === 1 && $this->toolRouter !== null && $this->toolRouter->hasTool('post_whatsapp_status')) {
                    if ($this->hasStatusIntent($userInput)) {
                        $this->logger?->info('Status intent detected but LLM missed tool call. Re-prompting LLM for post_whatsapp_status.');
                        $statusDirective = "[SISTEM MANDATORI]: Pengguna meminta/menginstruksikan Anda untuk membuat dan mempublikasikan status/story WhatsApp baru ('{$userInput}'). Anda BELUM mengeluarkan tool call 'post_whatsapp_status'. ANDA WAJIB MENGELUARKAN BLOCK JSON TOOL CALL 'post_whatsapp_status' SEKARANG JUGA dengan parameter 'text' (teks status WhatsApp yang kreatif, menarik, ramah emoji, maksimal 200 karakter) dan 'bg_color' (misal '#059669')! DILARANG MERESPON DENGAN TEKS KALIMAT BIASA SEBELUM MEMANGGIL TOOL JSON 'post_whatsapp_status'!";
                        $this->addToHistory('user', $statusDirective);
                        continue;
                    }
                }

                // Safety Net: Jika tidak ada tool call terdeteksi padahal user meminta HAPUS status WhatsApp & belum eksekusi tool
                if ($toolCall === null && $lastExecutedTool === null && $iteration === 1 && $this->toolRouter !== null && $this->toolRouter->hasTool('delete_whatsapp_status')) {
                    if ($this->hasDeleteStatusIntent($userInput)) {
                        $this->logger?->info('Delete status intent detected but LLM missed tool call. Re-prompting LLM for delete_whatsapp_status.');
                        $deleteStatusDirective = "[SISTEM MANDATORI]: Pengguna meminta/menginstruksikan Anda untuk MENGHAPUS status/story WhatsApp ('{$userInput}'). Anda BELUM mengeluarkan tool call 'delete_whatsapp_status'. ANDA WAJIB MENGELUARKAN BLOCK JSON TOOL CALL 'delete_whatsapp_status' SEKARANG JUGA dengan parameter 'query' (kata kunci topik status yang ingin dihapus, contoh: 'begadang') atau 'status_id'! DILARANG HANYA MEMBALAS TEKS SEBELUM MEMANGGIL TOOL JSON 'delete_whatsapp_status'!";
                        $this->addToHistory('user', $deleteStatusDirective);
                        continue;
                    }
                }

                // Sanitasi respon akhir: Hapus semua sisa block JSON jika ada
                $finalContent = $this->sanitizeFinalResponse($content, $lastExecutedTool, $lastToolResult);

                // Tidak ada permintaan tool call, ini response akhir
                $this->addToHistory('assistant', $finalContent);
                $this->trimHistory();

                $this->logger?->info('Final response generated', [
                    'iterations' => $iteration,
                    'total_tokens' => $totalUsage['total_tokens'],
                ]);

                return [
                    'success' => true,
                    'response' => $finalContent,
                    'usage' => $totalUsage,
                    'finish_reason' => $llmResponse['finish_reason'] ?? 'stop',
                ];
            }

            // Jika melebihi batas iterasi tool
            $fallbackResponse = "Maaf, eksekusi tool melebihi batas maksimal iterasi.";
            $this->addToHistory('assistant', $fallbackResponse);
            $this->trimHistory();

            return [
                'success' => false,
                'error' => 'Max tool iterations reached',
                'response' => $fallbackResponse,
                'usage' => $totalUsage,
            ];

        } catch (\Exception $e) {
            $this->logger?->error('Error processing input', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'response' => 'Maaf, terjadi kesalahan dalam memproses permintaan Anda.',
            ];
        }
    }

    /**
     * Parse structured JSON tool call request dari output LLM
     */
    private function extractToolCall(string $content): ?array
    {
        $content = trim($content);
        if (empty($content)) {
            return null;
        }

        // 1. Direct JSON decode (jika seluruh string adalah JSON valid)
        $decoded = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $this->parseToolArray($decoded);
        }

        // 2. Coba ekstrak dari markdown code block ```json ... ``` atau ``` ... ```
        if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $content, $matches)) {
            $decoded = json_decode(trim($matches[1]), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $this->parseToolArray($decoded);
            }
        }

        // 3. Substring range dari kurawal pertama '{' sampai kurawal terakhir '}' (presisi untuk nested JSON)
        $firstBrace = strpos($content, '{');
        $lastBrace = strrpos($content, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $jsonCandidate = substr($content, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($jsonCandidate, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $this->parseToolArray($decoded);
            }
        }

        return null;
    }

    /**
     * Helper: Parse array JSON terektrak menjadi struktur [tool => ..., parameters => ...]
     */
    private function parseToolArray(array $decoded): ?array
    {
        $toolName = $decoded['tool'] ?? $decoded['name'] ?? $decoded['action_name'] ?? '';
        if (empty($toolName) && isset($decoded['action']) && $decoded['action'] === 'call_tool') {
            $toolName = $decoded['tool'] ?? '';
        }
        $toolName = str_replace(['tool:', 'tool.'], '', $toolName);

        $params = [];
        if (isset($decoded['parameters']) && is_array($decoded['parameters'])) {
            $params = $decoded['parameters'];
        } elseif (isset($decoded['arguments']) && is_array($decoded['arguments'])) {
            $params = $decoded['arguments']['parameters'] ?? $decoded['arguments'];
        } else {
            $params = $decoded;
            unset($params['action'], $params['tool'], $params['name'], $params['action_name']);
        }

        if (!empty($toolName)) {
            return [
                'tool' => trim($toolName),
                'parameters' => $params,
            ];
        }

        return null;
    }

    /**
     * Helper: Deteksi niat pengguna untuk membuat/mengatur pengingat (reminder)
     */
    private function hasReminderIntent(string $input): bool
    {
        $lower = strtolower(trim($input));

        // Abaikan ucapan terima kasih / konfirmasi atas pengingat yang baru saja dikirim
        if (preg_match('/\b(makasih|terima\s*kasih|thanks|thx|tq|udh\s+inget|sudah\s+inget)\b/i', $lower)) {
            return false;
        }

        $keywords = ['ingatkan', 'ingetin', 'pengingat', 'reminder', 'remind me', 'jadwalkan', 'buatin pengingat', 'buat pengingat', 'set pengingat'];
        foreach ($keywords as $kw) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $lower)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Helper: Deteksi niat pengguna untuk membuat/memposting status atau story WhatsApp
     */
    private function hasStatusIntent(string $input): bool
    {
        $lower = strtolower($input);
        $keywords = [
            'buat status', 'buatkan status', 'bikin status', 'bikinin status', 'posting status', 'post status', 'upload status', 'pasang status',
            'buat story', 'buatkan story', 'bikin story', 'bikinin story', 'posting story', 'post story', 'upload story', 'pasang story'
        ];
        foreach ($keywords as $kw) {
            if (str_contains($lower, $kw)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Helper: Deteksi niat pengguna untuk menghapus status atau story WhatsApp
     */
    private function hasDeleteStatusIntent(string $input): bool
    {
        $lower = strtolower($input);
        $keywords = [
            'hapus status', 'hapuskan status', 'batalin status', 'batalkan status', 'take down status', 'takedown status',
            'hapus story', 'hapuskan story', 'batalin story', 'batalkan story', 'take down story', 'takedown story',
            'delete status', 'delete story'
        ];
        foreach ($keywords as $kw) {
            if (str_contains($lower, $kw)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Reset conversation history
     */
    public function resetConversation(): void
    {
        $this->logger?->info('Conversation reset');
        $this->conversationHistory = [];
    }

    /**
     * Get conversation history
     */
    public function getConversationHistory(): array
    {
        return $this->conversationHistory;
    }

    /**
     * Set conversation history (untuk loading dari database)
     */
    public function setConversationHistory(array $history): void
    {
        $this->logger?->debug('Conversation history loaded', ['message_count' => count($history)]);
        $this->conversationHistory = $history;
    }

    /**
     * Tambahkan message ke history
     */
    private function addToHistory(string $role, string $content): void
    {
        $this->conversationHistory[] = [
            'role' => $role,
            'content' => $content,
            'timestamp' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Siapkan messages untuk LLM (termasuk system instruction dan tool declarations)
     */
    private function prepareMessages(): array
    {
        $messages = [];

        // Gabungkan system instruction dengan deskripsi tool jika ToolRouter aktif
        $fullSystemInstruction = $this->systemInstruction;
        if ($this->toolRouter !== null) {
            $fullSystemInstruction .= $this->toolRouter->getToolDeclarationsPrompt();
        }

        if (!empty($fullSystemInstruction)) {
            $messages[] = [
                'role' => 'system',
                'content' => $fullSystemInstruction,
            ];
        }

        // Tambahkan conversation history
        foreach ($this->conversationHistory as $message) {
            $messages[] = [
                'role' => $message['role'],
                'content' => $message['content'],
            ];
        }

        return $messages;
    }

    /**
     * Trim history jika melebihi max length
     */
    private function trimHistory(): void
    {
        $maxLength = $this->config['max_history_length'];
        
        if (count($this->conversationHistory) > $maxLength) {
            $oldCount = count($this->conversationHistory);
            $keep = array_slice($this->conversationHistory, -$maxLength);
            $this->conversationHistory = $keep;
            
            $this->logger?->debug('Conversation history trimmed', [
                'old_count' => $oldCount,
                'new_count' => count($this->conversationHistory),
            ]);
        }
    }

    /**
     * Sanitasi respon akhir: Hapus sisa block JSON, emoji, dan sediakan balasan natural jika kosong
     */
    private function sanitizeFinalResponse(string $content, ?string $lastExecutedTool, ?array $lastToolResult): string
    {
        // 0. Pembersihan tag reasoning <think>...</think> tanpa menghapus teks balasan utama
        if (str_contains($content, '<think>')) {
            if (str_contains($content, '</think>')) {
                $parts = explode('</think>', $content);
                $cleanText = end($parts);
            } else {
                // Hapus blok <think> dan baris-baris proses berpikir bahasa Inggris
                $cleanText = preg_replace('/<think>[\s\S]*?(?:Here\'s a thinking process|\n\n|$)/i', '', $content);
                $cleanText = preg_replace('/^\s*(?:\d+\.|\*|-)\s*.*$/m', '', $cleanText);
            }
        } else {
            $cleanText = $content;
        }

        // Hapus sisa-sisa tag <think> dan </think>
        $clean = preg_replace('/<\/?think>/i', '', $cleanText);

        // 1. Hapus block ```json ... ``` atau raw JSON tool call
        $clean = preg_replace('/```json\s*\{[\s\S]*?\}\s*```/i', '', $clean);
        $clean = preg_replace('/```[\s\S]*?```/i', '', $clean);
        $clean = preg_replace('/\{[\s\S]*?"action"\s*:\s*"call_tool"[\s\S]*?\}/i', '', $clean);
        $clean = preg_replace('/\{[\s\S]*?"tool"\s*:\s*"[a-z_]+"[\s\S]*?\}/i', '', $clean);

        // Hapus penafian AI jika model keluar dari karakter & bocoran catatan kurung prompt
        $clean = str_replace('Aku cuma AI tanpa gender', 'Aku Reta, cewek 23 tahun sahabat kamu', $clean);
        $clean = str_replace('Aku cuma AI', 'Aku Reta', $clean);
        $clean = str_replace('Aku AI', 'Aku Reta', $clean);

        // Hapus bocoran catatan kurung seperti (nah, tanpa emoji) atau (catatan: ...)
        $clean = preg_replace('/\((?:nah,?\s*)?tanpa emoji.*?\)/i', '', $clean);
        $clean = preg_replace('/\([^\)]*?emoji[^\)]*?\)/i', '', $clean);

        // Jaga konsistensi kata ganti aku-km (cegah kebocoran 'lo'/'lu' sebagai kata ganti)
        $clean = preg_replace('/\blo\b/i', 'km', $clean);
        $clean = preg_replace('/\boke km\b/i', 'oke bin', $clean);
        
        // Rapikan spasi dan baris baru berlebih tanpa merusak jeda chat WA yang natural
        $clean = str_replace("\r\n", "\n", $clean);
        $clean = preg_replace("/\n{3,}/", "\n\n", $clean);
        $clean = preg_replace('/[ \t]+/', ' ', $clean);
        $clean = trim($clean);

        // Jika isi pesan setelah pembersihan masih ada dan valid, kembalikan
        if (!empty($clean) && strlen($clean) > 2) {
            return $clean;
        }

        // Fallback dinamis jika LLM hanya menghasilkan JSON tool call tanpa teks balasan
        if ($lastExecutedTool !== null) {
            if ($lastExecutedTool === 'post_whatsapp_status') {
                $statusText = $lastToolResult['result']['text'] ?? 'Status kamu';
                return "Siipp, status WhatsApp kamu: “{$statusText}” udh berhasil Reta posting ke Story yaa! 🎉";
            }

            if ($lastExecutedTool === 'create_reminder') {
                $taskName = $lastToolResult['result']['task'] ?? 'jadwal kamu';
                $dueTime = $lastToolResult['result']['due_time'] ?? '';
                return "siipp, jadwal {$taskName} buat {$dueTime} wib udh reta catet ya, nanti reta ingetin";
            }

            if ($lastExecutedTool === 'manage_routine') {
                return (string) ($lastToolResult['result']['message'] ?? "siipp, jadwal rutinitas km udh reta atur ya");
            }

            if ($lastExecutedTool === 'update_reminder') {
                return "okeee, status jadwalnya udh reta perbarui ya";
            }

            if ($lastExecutedTool === 'get_schedule_overview') {
                $total = (int) ($lastToolResult['result']['total_agenda'] ?? 0);
                return $total > 0 ? "ada {$total} agenda tercatat nih buat tanggal itu" : "jadwalnya masih kosong nih, santai dulu";
            }

            if ($lastExecutedTool === 'save_memory') {
                return "Siipp, udh Reta inget yaa! Ada hal menarik lainnya?";
            }

            if ($lastExecutedTool === 'delete_memory') {
                return "Okee, ingatan itu udh Reta hapus yaa.";
            }

            if ($lastExecutedTool === 'delete_reminder') {
                return "Okee, pengingatnya udh dibatalin yaa.";
            }

            if ($lastExecutedTool === 'update_persona') {
                return "Siipp, persona aku udh diperbarui yaa.";
            }

            if ($lastExecutedTool === 'web_search') {
                return "Ini dia informasi yang Reta temukan!";
            }
        }

        // Fallback santai jika respon LLM benar-benar kosong
        return "Iyaa, Reta dengerin nih. Mau ngobrolin apa lagi?";
    }

    /**
     * Get default system instruction
     */
    private function getDefaultSystemInstruction(): string
    {
        return "Anda adalah asisten AI yang membantu dan ramah. 
        Jawab pertanyaan dengan jelas dan ringkas. 
        Jika tidak tahu jawabannya, akui dengan jujur.";
    }

    /**
     * Get agent configuration
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Update agent configuration
     */
    public function updateConfig(array $config): void
    {
        $this->config = array_merge($this->config, $config);
    }
}
