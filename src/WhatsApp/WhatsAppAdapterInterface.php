<?php

namespace ROBSCORS\WhatsApp;

/**
 * WhatsApp Adapter Interface
 * Kontrak standar untuk seluruh gateway WhatsApp (WAHA, Mock Adapter, dll)
 * Mengisolasi Agent Core dari detail spesifik gateway.
 */
interface WhatsAppAdapterInterface
{
    /**
     * Kirim pesan teks balasan/outbound ke nomor WhatsApp tujuan
     *
     * @param string $to Nomor tujuan (misal: "+6281234567890" atau "6281234567890@c.us")
     * @param string $text Isi pesan teks yang akan dikirim
     * @return array Status pengiriman ['success' => bool, 'message_id' => ?string, 'error' => ?string]
     */
    public function sendMessage(string $to, string $text): array;

    /**
     * Parse webhook payload HTTP POST dari gateway WhatsApp menjadi format standar
     *
     * @param array $payload Raw JSON array dari webhook request
     * @return array|null Data terstruktur ['phone_number' => string, 'message' => string, 'user_name' => ?string, 'timestamp' => ?string] atau null jika event diabaikan
     */
    public function parseInboundWebhook(array $payload): ?array;

    /**
     * Dapatkan nama adapter gateway
     */
    public function getGatewayName(): string;

    /**
     * Kirim indikator "mengetik..." (typing presence) ke nomor WhatsApp tujuan
     */
    public function sendTypingPresence(string $to): void;

    /**
     * Cek apakah gateway siap/tersambung
     */
    public function isReady(): bool;
}
