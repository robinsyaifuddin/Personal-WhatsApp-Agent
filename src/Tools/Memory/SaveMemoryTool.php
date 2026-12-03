<?php

namespace ROBSCORS\Tools\Memory;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Memory\MemoryManager;

/**
 * Save Memory Tool
 * Menyimpan fakta/memori jangka panjang user baru ke database MySQL
 */
class SaveMemoryTool implements ToolInterface
{
    private MemoryManager $memoryManager;
    private ?string $currentPhoneNumber;

    public function __construct(MemoryManager $memoryManager, ?string $currentPhoneNumber = null)
    {
        $this->memoryManager = $memoryManager;
        $this->currentPhoneNumber = $currentPhoneNumber;
    }

    public function setCurrentPhoneNumber(?string $phoneNumber): void
    {
        $this->currentPhoneNumber = $phoneNumber;
    }

    public function getName(): string
    {
        return 'save_memory';
    }

    public function getDescription(): string
    {
        return 'Simpan fakta/memori penting baru tentang user ke database. Sistem otomatis mencegah duplikasi fakta yang sama.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'content' => [
                    'type' => 'string',
                    'description' => 'Fakta/informasi penting yang ingin disimpan (contoh: "User menyukai kopi tanpa gula"). PENTING: Untuk kegiatan temporer (contoh: nongkrong, pergi ke tempat X), catat sebagai kejadian lampau (contoh: "User pernah nongkrong") dan DILARANG gunakan kata "selalu" atau "rutin" jika user tidak menyatakannya secara eksplisit.',
                ],
                'importance' => [
                    'type' => 'string',
                    'enum' => ['low', 'medium', 'high'],
                    'description' => 'Tingkat kepentingan memori (low, medium, high)',
                ],
                'phone_number' => [
                    'type' => 'string',
                    'description' => 'Nomor HP user (opsional jika sudah terset di konteks)',
                ],
            ],
            'required' => ['content'],
        ];
    }

    public function execute(array $params): array
    {
        $phone = $params['phone_number'] ?? $this->currentPhoneNumber;
        if (empty($phone)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Nomor telepon user tidak tersedia untuk menyimpan memori.',
            ];
        }

        $content = trim($params['content']);
        $importance = $params['importance'] ?? 'medium';

        try {
            $memoryId = $this->memoryManager->addMemory($phone, $content, $importance);
            if ($memoryId) {
                return [
                    'success' => true,
                    'result' => [
                        'memory_id' => $memoryId,
                        'message' => 'Fakta/memori berhasil disimpan ke database.',
                        'content' => $content,
                        'importance' => $importance,
                    ],
                    'error' => null,
                ];
            }

            return [
                'success' => false,
                'result' => null,
                'error' => 'User tidak ditemukan di database.',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal menyimpan memori: ' . $e->getMessage(),
            ];
        }
    }
}
