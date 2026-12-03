<?php

namespace ROBSCORS\Tools;

/**
 * Tool Router & Registry
 * Mengelola allowlist tools, validasi parameter, dan eksekusi aman.
 * Menjamin LLM tidak dapat menjalankan arbitrary code/command/SQL.
 */
class ToolRouter
{
    /**
     * @var array<string, ToolInterface>
     */
    private array $tools = [];

    /**
     * Registrasi tool ke dalam allowlist
     */
    public function registerTool(ToolInterface $tool): void
    {
        $this->tools[$tool->getName()] = $tool;
    }

    /**
     * Hapus tool dari allowlist
     */
    public function unregisterTool(string $name): void
    {
        unset($this->tools[$name]);
    }

    /**
     * Cek apakah tool terdaftar di allowlist
     */
    public function hasTool(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * Get registered tool by name
     */
    public function getTool(string $name): ?ToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * Get daftar semua registered tools
     *
     * @return array<string, ToolInterface>
     */
    public function getTools(): array
    {
        return $this->tools;
    }

    /**
     * Validasi dan eksekusi tool dari request Agent
     *
     * @param string $name Nama tool
     * @param array $params Parameter input dari Agent
     * @return array Result ['success' => bool, 'result' => mixed, 'error' => ?string]
     */
    public function validateAndExecute(string $name, array $params = []): array
    {
        // 1. Cek allowlist
        if (!$this->hasTool($name)) {
            return [
                'success' => false,
                'result' => null,
                'error' => "Security Error: Tool '{$name}' tidak terdaftar pada allowlist.",
            ];
        }

        $tool = $this->tools[$name];
        $schema = $tool->getParametersSchema();

        // 2. Validasi required parameters
        $requiredParams = $schema['required'] ?? [];
        foreach ($requiredParams as $required) {
            if (!array_key_exists($required, $params) || $params[$required] === null || $params[$required] === '') {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => "Validation Error: Parameter wajib '{$required}' tidak ditemukan untuk tool '{$name}'.",
                ];
            }
        }

        // 3. Eksekusi tool
        try {
            return $tool->execute($params);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => "Execution Error pada tool '{$name}': " . $e->getMessage(),
            ];
        }
    }

    /**
     * Generate format instruksi daftar tools untuk Agent prompt
     */
    public function getToolDeclarationsPrompt(): string
    {
        if (empty($this->tools)) {
            return '';
        }

        $prompt = "\n\n[AVAILABLE TOOLS / ALAT YANG TERSEDIA]:\n";
        $prompt .= "Anda memiliki akses ke tools berikut. Jika pengguna meminta tindakan (seperti membuat/menghapus pengingat, mencari memori, dsb.), Anda WAJIB memanggil tool tersebut dengan mengeluarkannya sebagai keluaran PERTAMA dalam format JSON berikut:\n";
        $prompt .= "```json\n{\n  \"action\": \"call_tool\",\n  \"tool\": \"<nama_tool>\",\n  \"parameters\": { ... }\n}\n```\n";
        $prompt .= "CONTOH UTAMA (PERINGATAN MANDATORI):\n";
        $prompt .= "1. Jika user meminta kirim pesan/ucapan ke nomor lain (contoh: \"ret, kirim ucapan selamat malam ke 085768192419\"):\n";
        $prompt .= "Anda WAJIB LANGSUNG mengeluarkan block JSON ini sebagai respon pertama tanpa bertanya atau menunda:\n";
        $prompt .= "```json\n{\n  \"action\": \"call_tool\",\n  \"tool\": \"send_whatsapp_message\",\n  \"parameters\": {\n    \"target_phone\": \"085768192419\",\n    \"message\": \"Selamat malam! Semoga malammu tenang dan mimpi indah yaa 🌙\"\n  }\n}\n```\n";
        $prompt .= "DILARANG KERAS bertanya \"mau aku catat dulu\" atau \"mau dikirim sekarang\"! LANGSUNG PANGGUL TOOL send_whatsapp_message!\n\n";
        $prompt .= "2. Jika user berkata: \"Ingatkan saya besok jam 8 pagi rapat project\"\n";
        $prompt .= "Anda WAJIB langsung mengeluarkan block JSON ini sebagai respon pertama:\n";
        $prompt .= "```json\n{\n  \"action\": \"call_tool\",\n  \"tool\": \"create_reminder\",\n  \"parameters\": {\n    \"task\": \"Rapat project\",\n    \"due_time\": \"YYYY-MM-DD 08:00:00\"\n  }\n}\n```\n";
        $prompt .= "DILARANG KERAS mengatakan \"Sudah saya catat/ingatkan\" di teks balasan sebelum Anda memanggil JSON tool 'create_reminder'!\n\n";
        $prompt .= "Daftar Tools:\n";

        foreach ($this->tools as $tool) {
            $prompt .= "- **{$tool->getName()}**: {$tool->getDescription()}\n";
            $prompt .= "  Schema Parameters: " . json_encode($tool->getParametersSchema(), JSON_UNESCAPED_UNICODE) . "\n";
        }

        return $prompt;
    }
}
