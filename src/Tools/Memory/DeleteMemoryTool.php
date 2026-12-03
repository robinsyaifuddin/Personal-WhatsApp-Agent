<?php

namespace ROBSCORS\Tools\Memory;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Memory\MemoryManager;

/**
 * Delete Memory Tool
 * Membatalkan, menghapus, atau melupakan fakta memori jangka panjang user dari database
 */
class DeleteMemoryTool implements ToolInterface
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
        return 'delete_memory';
    }

    public function getDescription(): string
    {
        return 'Hapus atau lupakan fakta memori jangka panjang milik user dari database.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'memory_id' => [
                    'type' => 'integer',
                    'description' => 'ID memori spesifik yang akan dihapus (opsional jika menggunakan pencarian kata kunci)',
                ],
                'keyword' => [
                    'type' => 'string',
                    'description' => 'Kata kunci memori yang ingin dilupakan (misal: "kopi", "alergi", "gitar")',
                ],
                'clear_all' => [
                    'type' => 'boolean',
                    'description' => 'Set true jika user meminta menghapus/melupakan seluruh fakta memori dirinya',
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
        $phone = $params['phone_number'] ?? $this->currentPhoneNumber;
        if (empty($phone)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Nomor telepon user tidak tersedia untuk menghapus memori.',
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

        try {
            if (!empty($params['clear_all'])) {
                $this->memoryManager->clearUserMemories($phone);
                return [
                    'success' => true,
                    'result' => [
                        'message' => 'Seluruh memori pengguna berhasil dibersihkan dari database.',
                    ],
                    'error' => null,
                ];
            }

            $memoryId = $params['memory_id'] ?? null;
            if ($memoryId) {
                $deleted = $this->memoryManager->deleteUserMemory($phone, (int)$memoryId);
                return [
                    'success' => $deleted,
                    'result' => $deleted ? ['message' => "Memori #{$memoryId} berhasil dihapus."] : null,
                    'error' => $deleted ? null : "Memori #{$memoryId} tidak ditemukan.",
                ];
            }

            $keyword = trim($params['keyword'] ?? '');
            if (!empty($keyword)) {
                $memRepo = $this->memoryManager->getMemoryRepository();
                $memories = $memRepo->searchMemories($user['id'], $keyword);

                if (empty($memories)) {
                    return [
                        'success' => false,
                        'result' => null,
                        'error' => "Tidak ditemukan memori dengan kata kunci '{$keyword}'.",
                    ];
                }

                $deletedCount = 0;
                foreach ($memories as $mem) {
                    if ($memRepo->deleteMemory((int)$mem['id'], $user['id'])) {
                        $deletedCount++;
                    }
                }

                return [
                    'success' => true,
                    'result' => [
                        'deleted_count' => $deletedCount,
                        'message' => "Berhasil melupakan {$deletedCount} catatan memori yang cocok dengan kata kunci '{$keyword}'.",
                    ],
                    'error' => null,
                ];
            }

            return [
                'success' => false,
                'result' => null,
                'error' => 'Harap berikan memory_id, keyword, atau clear_all = true.',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal menghapus memori: ' . $e->getMessage(),
            ];
        }
    }
}
