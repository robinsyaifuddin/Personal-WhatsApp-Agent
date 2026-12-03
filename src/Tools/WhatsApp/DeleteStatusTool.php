<?php

namespace ROBSCORS\Tools\WhatsApp;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;

/**
 * Delete WhatsApp Status Tool
 * Memungkinkan Agent (AI) untuk menghapus WhatsApp Status / Story yang sedang terpasang via perintah chat.
 */
class DeleteStatusTool implements ToolInterface
{
    private ?WhatsAppAdapterInterface $waAdapter;
    private string $cacheFile = __DIR__ . '/../../../logs/posted_statuses_cache.json';

    public function __construct(?WhatsAppAdapterInterface $waAdapter = null)
    {
        $this->waAdapter = $waAdapter;
    }

    public function getName(): string
    {
        return 'delete_whatsapp_status';
    }

    public function getDescription(): string
    {
        return 'Gunakan tool ini ketika pengguna meminta/menginstruksikan untuk menghapus, membatalkan, atau men-take-down status/story WhatsApp yang sedang terpasang (contoh: "hapus status kamu yang tentang begadang", "batalin status tadi", "hapus status WA"). Tool ini akan menghapus status tersebut dari WhatsApp.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'status_id' => [
                    'type' => 'string',
                    'description' => 'ID spesifik status WhatsApp yang akan dihapus (jika diketahui).',
                ],
                'query' => [
                    'type' => 'string',
                    'description' => 'Kata kunci atau topik dari teks status yang ingin dihapus (contoh: "begadang", "olahraga", "masak").',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $params): array
    {
        $statusId = trim($params['status_id'] ?? '');
        $query = trim($params['query'] ?? '');

        if (!$this->waAdapter) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'WhatsApp Adapter belum dikonfigurasi.',
            ];
        }

        // Jika status_id belum ada tapi query ada, cari dari cache atau outgoing log
        if (empty($statusId) && !empty($query)) {
            $statusId = $this->findStatusIdByQuery($query);
        }

        // Jika masih kosong, ambil status ID teranyar dari cache/outgoing
        if (empty($statusId)) {
            $statusId = $this->getLatestStatusId();
        }

        if (empty($statusId)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Tidak dapat menemukan status WhatsApp yang cocok untuk dihapus.',
            ];
        }

        try {
            if (!method_exists($this->waAdapter, 'deleteStatus')) {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => 'WhatsApp Adapter tidak mendukung fitur deleteStatus.',
                ];
            }

            $res = $this->waAdapter->deleteStatus($statusId);

            if (!empty($res['success'])) {
                return [
                    'success' => true,
                    'result' => [
                        'message' => 'Berhasil menghapus status WhatsApp!',
                        'status_id' => $statusId,
                        'query' => $query
                    ],
                    'error' => null,
                ];
            } else {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => 'Gagal menghapus status dari WhatsApp: ' . ($res['error'] ?? 'Unknown error'),
                ];
            }
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Terjadi kesalahan saat menghapus status: ' . $e->getMessage(),
            ];
        }
    }

    private function findStatusIdByQuery(string $query): ?string
    {
        $queryLower = mb_strtolower($query);

        // 1. Cari dari cache file
        if (file_exists($this->cacheFile)) {
            $raw = @file_get_contents($this->cacheFile);
            if ($raw) {
                $cache = json_decode($raw, true);
                if (is_array($cache)) {
                    // Sort descending by timestamp
                    uasort($cache, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));
                    foreach ($cache as $item) {
                        $text = mb_strtolower($item['text'] ?? '');
                        if (empty($queryLower) || str_contains($text, $queryLower)) {
                            if (!empty($item['status_id'])) {
                                return $item['status_id'];
                            }
                        }
                    }
                }
            }
        }

        // 2. Fallback: Cari dari outgoing statuses API jika adapter punya
        if (method_exists($this->waAdapter, 'getOutgoingStatuses')) {
            $outgoing = $this->waAdapter->getOutgoingStatuses();
            $data = $outgoing['data'] ?? [];
            if (is_array($data)) {
                // Sort descending by timestamp
                usort($data, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));
                foreach ($data as $st) {
                    $text = mb_strtolower($st['textMessageData']['textMessage'] ?? $st['messageData']['textMessageData']['textMessage'] ?? '');
                    $sid = $st['idMessage'] ?? '';
                    if (!empty($sid) && (empty($queryLower) || str_contains($text, $queryLower))) {
                        return $sid;
                    }
                }
            }
        }

        return null;
    }

    private function getLatestStatusId(): ?string
    {
        return $this->findStatusIdByQuery('');
    }
}
