<?php

namespace ROBSCORS\Tools\Memory;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\Memory\MemoryManager;

/**
 * Search Memory Tool
 * Mencari fakta/memori user di database berdasarkan kata kunci
 */
class SearchMemoryTool implements ToolInterface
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
        return 'search_memory';
    }

    public function getDescription(): string
    {
        return 'Cari memori/fakta tersimpan milik user di database berdasarkan kata kunci pencarian.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Kata kunci pencarian (contoh: "hobi", "pekerjaan", "kopi")',
                ],
                'phone_number' => [
                    'type' => 'string',
                    'description' => 'Nomor HP user (opsional jika sudah terset di konteks)',
                ],
            ],
            'required' => ['query'],
        ];
    }

    public function execute(array $params): array
    {
        $phone = $params['phone_number'] ?? $this->currentPhoneNumber;
        if (empty($phone)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Nomor telepon user tidak tersedia untuk mencari memori.',
            ];
        }

        $query = trim($params['query']);
        $user = $this->memoryManager->getUserInfo($phone);

        if (!$user) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'User tidak ditemukan.',
            ];
        }

        try {
            $memRepo = $this->memoryManager->getMemoryRepository();
            $results = $memRepo->searchMemories($user['id'], $query);

            return [
                'success' => true,
                'result' => [
                    'count' => count($results),
                    'memories' => array_map(fn($m) => [
                        'id' => $m['id'],
                        'content' => $m['content'],
                        'importance' => $m['importance'],
                        'created_at' => $m['created_at'],
                    ], $results),
                ],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal mencari memori: ' . $e->getMessage(),
            ];
        }
    }
}
