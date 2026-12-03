<?php

namespace ROBSCORS\WhatsApp\Adapters;

use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;

/**
 * Mock WhatsApp Adapter
 * Adapter pengujian internal tanpa ketergantungan pada gateway WhatsApp eksternal
 */
class MockWhatsAppAdapter implements WhatsAppAdapterInterface
{
    private array $sentMessages = [];
    private string $logFile;

    public function __construct(string $logFile = __DIR__ . '/../../../logs/whatsapp_mock.log')
    {
        $this->logFile = $logFile;
    }

    public function sendMessage(string $to, string $text): array
    {
        $messageId = 'mock_msg_' . uniqid();
        $record = [
            'id' => $messageId,
            'to' => $to,
            'text' => $text,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        $this->sentMessages[] = $record;

        // Log ke file jika folder log ada
        $logDir = dirname($this->logFile);
        if (is_dir($logDir) || @mkdir($logDir, 0777, true)) {
            $logLine = sprintf("[%s] OUTBOUND -> %s: %s\n", $record['timestamp'], $to, $text);
            @file_put_contents($this->logFile, $logLine, FILE_APPEND);
        }

        return [
            'success' => true,
            'message_id' => $messageId,
            'error' => null,
        ];
    }

    public function parseInboundWebhook(array $payload): ?array
    {
        if (empty($payload['phone_number']) || empty($payload['message'])) {
            return null;
        }

        return [
            'phone_number' => $payload['phone_number'],
            'message' => $payload['message'],
            'user_name' => $payload['user_name'] ?? 'Mock User',
            'timestamp' => $payload['timestamp'] ?? date('Y-m-d H:i:s'),
        ];
    }

    public function getGatewayName(): string
    {
        return 'Mock';
    }

    public function isReady(): bool
    {
        return true;
    }

    public function getSentMessages(): array
    {
        return $this->sentMessages;
    }

    public function clearSentMessages(): void
    {
        $this->sentMessages = [];
    }

    public function sendTypingPresence(string $to): void
    {
        // Mock typing presence
    }
}
