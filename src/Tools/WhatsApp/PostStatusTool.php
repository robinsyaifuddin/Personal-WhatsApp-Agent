<?php

namespace ROBSCORS\Tools\WhatsApp;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;
use ROBSCORS\WhatsApp\StatusDeduplicator;

/**
 * Post WhatsApp Status Tool
 * Memungkinkan Agent (AI) untuk membuat dan mempublikasikan WhatsApp Status / Story secara otomatis dari chat.
 */
class PostStatusTool implements ToolInterface
{
    private ?WhatsAppAdapterInterface $waAdapter;

    public function __construct(?WhatsAppAdapterInterface $waAdapter = null)
    {
        $this->waAdapter = $waAdapter;
    }

    public function getName(): string
    {
        return 'post_whatsapp_status';
    }

    public function getDescription(): string
    {
        return 'Gunakan tool ini ketika pengguna meminta/menginstruksikan bot untuk membuat, mengunggah, atau memposting status / story WhatsApp baru (contoh: "buat status hari ini lagi masak", "posting status tentang olahraga", dll). Tool ini akan mempublikasikan pesan tersebut langsung ke WhatsApp Status / Story.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => [
                    'type' => 'string',
                    'description' => 'Isi teks pesan status WhatsApp yang kreatif, menarik, ramah emoji, dan sesuai dengan permintaan pengguna (maksimal 200 karakter).',
                ],
                'bg_color' => [
                    'type' => 'string',
                    'description' => 'Warna latar belakang hex status WhatsApp (opsional, contoh: "#059669" untuk hijau, "#7c3aed" untuk ungu, "#2563eb" untuk biru, "#0f172a" untuk gelap). Default: "#059669"',
                ],
            ],
            'required' => ['text'],
        ];
    }

    public function execute(array $params): array
    {
        $text = trim($params['text'] ?? '');
        $bgColor = trim($params['bg_color'] ?? '#059669');

        if (empty($text)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Parameter text tidak boleh kosong.',
            ];
        }

        // Anti-Duplikasi Check (Cek apakah status ini sudah dipublikasikan dalam 5 menit terakhir)
        if (StatusDeduplicator::isDuplicate($text)) {
            return [
                'success' => true,
                'result' => [
                    'message' => 'Status serupa telah dipublikasikan beberapa saat yang lalu. Mengabaikan duplikasi status.',
                    'text' => $text,
                    'is_duplicate' => true
                ],
                'error' => null,
            ];
        }

        if (!$this->waAdapter) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'WhatsApp Adapter belum dikonfigurasi.',
            ];
        }

        try {
            if (!method_exists($this->waAdapter, 'sendTextStatus')) {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => 'WhatsApp Adapter tidak mendukung fitur sendTextStatus.',
                ];
            }

            $res = $this->waAdapter->sendTextStatus($text, $bgColor);

            if (!empty($res['success'])) {
                $statusId = $res['data']['idMessage'] ?? 'ok';
                // Catat ke deduplication cache
                StatusDeduplicator::record($text, $statusId);

                return [
                    'success' => true,
                    'result' => [
                        'message' => 'Berhasil mempublikasikan status WhatsApp!',
                        'status_id' => $statusId,
                        'text' => $text,
                        'bg_color' => $bgColor
                    ],
                    'error' => null,
                ];
            } else {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => 'Gagal mempublikasikan status ke WhatsApp: ' . ($res['error'] ?? 'Unknown error'),
                ];
            }
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Terjadi kesalahan saat membuat status: ' . $e->getMessage(),
            ];
        }
    }
}
