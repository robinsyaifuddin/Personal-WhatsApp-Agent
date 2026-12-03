<?php

namespace ROBSCORS\Tools\Persona;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Memory\SettingsRepository;
use ROBSCORS\Tenant\TenantContext;

/**
 * Update Persona Tool
 * Memungkinkan AI Agent memperbarui konfigurasi Persona, Nama Bot, dan System Instruction di database
 * secara realtime langsung melalui percakapan WhatsApp.
 */
class UpdatePersonaTool implements ToolInterface
{
    private SettingsRepository $settingsRepository;

    public function __construct(SettingsRepository $settingsRepository)
    {
        $this->settingsRepository = $settingsRepository;
    }

    public function getName(): string
    {
        return 'update_persona';
    }

    public function getDescription(): string
    {
        return 'Perbarui konfigurasi Persona AI, Nama Bot, Gaya Bicara, dan Instruksi Sistem secara permanen di database dan dashboard admin.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'bot_name' => [
                    'type' => 'string',
                    'description' => 'Nama panggilan / identitas baru untuk AI Agent (misal: "Maya", "Jarvis", "ROBSCORS Asisten Toko")',
                ],
                'system_instruction' => [
                    'type' => 'string',
                    'description' => 'Instruksi sistem / persona prompt lengkap yang baru untuk AI Agent (mengatur kepribadian, gaya bicara, peran, batasan, dll.)',
                ],
                'temperature' => [
                    'type' => 'number',
                    'description' => 'Tingkat kreativitas respon AI (0.0 hingga 1.0, default: 0.6)',
                ],
                'max_tokens' => [
                    'type' => 'integer',
                    'description' => 'Batas maksimal output token (50 hingga 4000, default: 300)',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $params): array
    {
        try {
            $tenantId = TenantContext::getTenantId();
            $currentSettings = $this->settingsRepository->getAll($tenantId);

            $updates = [];

            if (!empty($params['bot_name'])) {
                $updates['bot_name'] = trim($params['bot_name']);
            }

            if (!empty($params['system_instruction'])) {
                $updates['system_instruction'] = trim($params['system_instruction']);
            }

            if (isset($params['temperature'])) {
                $temp = (float) $params['temperature'];
                if ($temp >= 0.0 && $temp <= 1.0) {
                    $updates['temperature'] = (string) $temp;
                }
            }

            if (isset($params['max_tokens'])) {
                $tokens = (int) $params['max_tokens'];
                if ($tokens >= 50 && $tokens <= 4000) {
                    $updates['max_tokens'] = (string) $tokens;
                }
            }

            if (empty($updates)) {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => 'Tidak ada parameter persona yang valid untuk diperbarui.',
                ];
            }

            $this->settingsRepository->setMultiple($updates, $tenantId);

            $newSettings = array_merge($currentSettings, $updates);

            return [
                'success' => true,
                'result' => [
                    'message' => 'Konfigurasi Persona & Identitas AI berhasil diperbarui di database dan Dashboard Admin!',
                    'updated_fields' => array_keys($updates),
                    'current_persona' => [
                        'bot_name' => $newSettings['bot_name'] ?? 'ROBSCORS AI Agent',
                        'system_instruction' => $newSettings['system_instruction'] ?? '',
                        'temperature' => $newSettings['temperature'] ?? '0.6',
                        'max_tokens' => $newSettings['max_tokens'] ?? '300',
                    ],
                ],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal memperbarui persona: ' . $e->getMessage(),
            ];
        }
    }
}
