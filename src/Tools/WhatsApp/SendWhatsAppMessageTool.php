<?php

namespace ROBSCORS\Tools\WhatsApp;

use ROBSCORS\Tools\ToolInterface;
use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;
use ROBSCORS\Memory\UserRepository;

/**
 * Send WhatsApp Message Tool (Perintah Master / Owner Only)
 * Memungkinkan AI Agent untuk mengirimkan pesan WhatsApp ke nomor pihak ketiga
 * ketika diperintahkan oleh Tuan / Owner utama.
 */
class SendWhatsAppMessageTool implements ToolInterface
{
    private ?WhatsAppAdapterInterface $waAdapter;

    public function __construct(?WhatsAppAdapterInterface $waAdapter = null)
    {
        $this->waAdapter = $waAdapter;
    }

    public function setWhatsAppAdapter(WhatsAppAdapterInterface $waAdapter): void
    {
        $this->waAdapter = $waAdapter;
    }

    public function getName(): string
    {
        return 'send_whatsapp_message';
    }

    public function getDescription(): string
    {
        return 'Gunakan tool ini khusus ketika Tuan / Master menginstruksikan bot untuk mengirimkan pesan WhatsApp atau pesan ucapan ke nomor HP orang lain / pihak ketiga (contoh: "ret, kirim ucapan selamat malam ke 085768192419").';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'target_phone' => [
                    'type' => 'string',
                    'description' => 'Nomor WhatsApp tujuan yang akan dikirimkan pesan (contoh: "085768192419" atau "6285768192419"). Format akan dinormalisasi secara otomatis.',
                ],
                'message' => [
                    'type' => 'string',
                    'description' => 'Isi pesan WhatsApp yang akan dikirimkan ke nomor tujuan secara ramah dan sopan.',
                ],
            ],
            'required' => ['target_phone', 'message'],
        ];
    }

    public function execute(array $params): array
    {
        $targetPhone = trim($params['target_phone'] ?? '');
        $message = trim($params['message'] ?? '');

        if (empty($targetPhone)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Parameter target_phone wajib diisi.',
            ];
        }

        if (empty($message)) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Parameter message tidak boleh kosong.',
            ];
        }

        if (!$this->waAdapter) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'WhatsApp Adapter belum dikonfigurasi.',
            ];
        }

        // Normalisasi nomor telepon tujuan (misal 0857... menjadi 62857...)
        $normalizedPhone = UserRepository::normalizePhoneNumber($targetPhone);

        try {
            $sendResult = $this->waAdapter->sendMessage($normalizedPhone, $message);

            if (!empty($sendResult['success'])) {
                $messageId = $sendResult['message_id'] ?? 'ok';
                return [
                    'success' => true,
                    'result' => [
                        'message' => "Pesan berhasil dikirimkan ke WhatsApp nomor {$normalizedPhone}!",
                        'message_id' => $messageId,
                        'target_phone' => $normalizedPhone,
                        'sent_text' => $message,
                    ],
                    'error' => null,
                ];
            } else {
                return [
                    'success' => false,
                    'result' => null,
                    'error' => 'Gagal mengirim pesan via Green-API: ' . ($sendResult['error'] ?? 'Unknown gateway error'),
                ];
            }
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Terjadi kesalahan eksekusi saat mengirim pesan: ' . $e->getMessage(),
            ];
        }
    }
}
