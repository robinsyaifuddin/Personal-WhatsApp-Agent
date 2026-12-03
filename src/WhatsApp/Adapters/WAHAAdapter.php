<?php

namespace ROBSCORS\WhatsApp\Adapters;

use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;

/**
 * WAHA WhatsApp Adapter (WhatsApp HTTP API - devlikeapro/waha)
 * Mengontrol koneksi REST API dan parsing webhook dari server WAHA (lokal atau cloud)
 */
class WAHAAdapter implements WhatsAppAdapterInterface
{
    private string $baseUrl;
    private string $session;
    private string $apiKey;

    public function __construct(string $baseUrl = 'http://localhost:3000', string $session = 'default', string $apiKey = '')
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->session = $session;
        $this->apiKey = $apiKey;
    }

    /**
     * Kirim pesan WhatsApp melalui WAHA REST API endpoint POST /api/sendText
     */
    public function sendMessage(string $to, string $text): array
    {
        $chatId = $this->formatChatId($to);
        $url = $this->baseUrl . '/api/sendText';

        $payload = [
            'chatId' => $chatId,
            'text' => $text,
            'session' => $this->session,
        ];

        $headers = [
            'Content-Type: application/json',
        ];

        if (!empty($this->apiKey)) {
            $headers[] = 'X-Api-Key: ' . $this->apiKey;
        }

        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) {
                return [
                    'success' => false,
                    'message_id' => null,
                    'error' => "cURL Error ke WAHA: {$error}",
                ];
            }

            if ($httpCode !== 200 && $httpCode !== 201) {
                return [
                    'success' => false,
                    'message_id' => null,
                    'error' => "WAHA HTTP Error {$httpCode}: {$response}",
                ];
            }

            $data = json_decode($response, true);
            $messageId = $data['id']['id'] ?? $data['id'] ?? 'waha_' . uniqid();

            return [
                'success' => true,
                'message_id' => (string) $messageId,
                'error' => null,
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message_id' => null,
                'error' => "Exception saat menghubungi WAHA: " . $e->getMessage(),
            ];
        }
    }

    /**
     * Parse webhook JSON payload dari WAHA
     */
    public function parseInboundWebhook(array $payload): ?array
    {
        // Cek event type WAHA (message, message.any, message.reaction, atau reaction)
        $event = $payload['event'] ?? '';
        $validEvents = ['message', 'message.any', 'message.reaction', 'reaction'];
        if (!in_array($event, $validEvents) && !isset($payload['payload']['body']) && !isset($payload['payload']['reaction'])) {
            return null;
        }

        $data = $payload['payload'] ?? $payload;

        // Jangan proses pesan dari akun sendiri (fromMe === true)
        if (!empty($data['fromMe'])) {
            return null;
        }

        $rawFrom = $data['from'] ?? $data['participant'] ?? $data['author'] ?? '';
        
        // Ambil isi teks pesan atau emoji reaksi
        $body = '';
        if (isset($data['reaction']) && is_array($data['reaction'])) {
            $body = trim($data['reaction']['text'] ?? $data['reaction']['emoji'] ?? '');
        } elseif (isset($data['reaction']) && is_string($data['reaction'])) {
            $body = trim($data['reaction']);
        } else {
            $body = trim($data['body'] ?? '');
        }

        if (empty($rawFrom) || empty($body)) {
            return null;
        }

        // Format nomor HP pengirim
        $phoneNumber = $this->formatPhoneNumberFromChatId($rawFrom);
        $userName = $data['_data']['notifyName'] ?? $data['pushname'] ?? null;
        $idMessage = $data['id']['id'] ?? $data['id'] ?? ('react_' . uniqid());

        return [
            'message_id' => $idMessage,
            'phone_number' => $phoneNumber,
            'message' => $body,
            'user_name' => $userName,
            'timestamp' => isset($data['timestamp']) ? date('Y-m-d H:i:s', $data['timestamp']) : date('Y-m-d H:i:s'),
        ];
    }

    public function getGatewayName(): string
    {
        return 'WAHA';
    }

    public function isReady(): bool
    {
        return !empty($this->baseUrl);
    }

    /**
     * Helper: Format nomor HP ke chatId WAHA (misal: "+628123" -> "628123@c.us")
     */
    private function formatChatId(string $phone): string
    {
        if (str_contains($phone, '@c.us') || str_contains($phone, '@g.us')) {
            return $phone;
        }

        $digits = preg_replace('/[^\d]/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }

        return $digits . '@c.us';
    }

    /**
     * Helper: Format chatId WAHA ke E.164 phone number (misal: "628123@c.us" -> "+628123")
     */
    private function formatPhoneNumberFromChatId(string $chatId): string
    {
        $clean = explode('@', $chatId)[0];
        $digits = preg_replace('/[^\d]/', '', $clean);

        if (!str_starts_with($digits, '+')) {
            return '+' . $digits;
        }

        return $digits;
    }
}
