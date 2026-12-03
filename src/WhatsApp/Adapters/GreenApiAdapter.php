<?php

namespace ROBSCORS\WhatsApp\Adapters;

use ROBSCORS\WhatsApp\QuotaGuard;
use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;

/**
 * Green-API WhatsApp Adapter
 * Mengontrol koneksi REST API dan parsing webhook dari Green-API (https://green-api.com)
 */
class GreenApiAdapter implements WhatsAppAdapterInterface
{
    private string $idInstance;
    private string $apiTokenInstance;
    private string $host;
    private array $allowedPhones = [];
    private bool $strictQuotaGuard = false;

    public function __construct(string $idInstance = '', string $apiTokenInstance = '', string $host = 'https://api.green-api.com')
    {
        $this->idInstance = trim($idInstance);
        $this->apiTokenInstance = trim($apiTokenInstance);
        $host = rtrim($host, '/');
        if (!empty($this->idInstance) && preg_match('/^(\d{4})/', $this->idInstance, $m)) {
            if ($host === 'https://api.green-api.com' || str_contains($host, 'api.green-api.com')) {
                $host = "https://{$m[1]}.api.greenapi.com";
            }
        }
        $this->host = $host;
    }

    /**
     * Atur daftar nomor yang diizinkan menerima pesan keluar (Quota Guard)
     */
    public function setAllowedPhones(array $phones, bool $strict = true): void
    {
        $normalized = [];
        foreach ($phones as $p) {
            $n = QuotaGuard::normalize((string) $p);
            if ($n !== '' && !str_contains($n, '@g.us') && !str_contains($n, '@broadcast')) {
                $normalized[] = $n;
            }
        }
        $this->allowedPhones = array_values(array_unique($normalized));
        $this->strictQuotaGuard = $strict;
    }

    /**
     * Validasi penerima sebelum mengirim request ke Green-API agar kuota tidak bocor ke nomor asing/grup
     */
    private function checkOutboundAllowed(string $to): ?array
    {
        if (!$this->strictQuotaGuard) {
            return null;
        }

        $normalized = QuotaGuard::normalize($to);
        if ($normalized === '' || str_contains($normalized, '@g.us') || str_contains($normalized, '@broadcast')) {
            return [
                'success' => false,
                'message_id' => null,
                'error' => "Diblokir QuotaGuard: chat grup/broadcast ({$to}) tidak diizinkan.",
            ];
        }

        if (str_contains($normalized, '@lid') && $this->isReady()) {
            $contactInfo = $this->getContactInfo($normalized);
            $rawPhone = $contactInfo['data']['phoneNumber'] ?? '';
            if (!empty($rawPhone)) {
                $normalized = QuotaGuard::normalize($rawPhone);
            }
        }

        if (!in_array($normalized, $this->allowedPhones, true)) {
            return [
                'success' => false,
                'message_id' => null,
                'error' => "Diblokir QuotaGuard: nomor {$to} tidak masuk daftar izin (hanya nomor owner + 1 nomor test).",
            ];
        }

        return null;
    }

    /**
     * Kirim pesan WhatsApp melalui Green-API endpoint POST /waInstance{idInstance}/sendMessage/{apiTokenInstance}
     */
    public function sendMessage(string $to, string $text): array
    {
        if (!$this->isReady()) {
            return [
                'success' => false,
                'message_id' => null,
                'error' => 'Green-API belum dikonfigurasi. Harap isi GREEN_API_ID_INSTANCE dan GREEN_API_TOKEN_INSTANCE di file .env',
            ];
        }

        if ($blocked = $this->checkOutboundAllowed($to)) {
            return $blocked;
        }

        $chatId = $this->formatChatId($to);
        $url = "{$this->host}/waInstance{$this->idInstance}/sendMessage/{$this->apiTokenInstance}";

        $payload = [
            'chatId' => $chatId,
            'message' => $text,
        ];

        $headers = [
            'Content-Type: application/json',
        ];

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
                    'error' => "cURL Error ke Green-API: {$error}",
                ];
            }

            if ($httpCode !== 200) {
                return [
                    'success' => false,
                    'message_id' => null,
                    'error' => "Green-API HTTP Error {$httpCode}: {$response}",
                ];
            }

            $data = json_decode($response, true);
            $messageId = $data['idMessage'] ?? 'greenapi_' . uniqid();

            return [
                'success' => true,
                'message_id' => (string) $messageId,
                'error' => null,
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message_id' => null,
                'error' => "Exception saat menghubungi Green-API: " . $e->getMessage(),
            ];
        }
    }

    /**
     * Parse webhook JSON payload dari Green-API (typeWebhook = incomingMessageReceived)
     */
    public function parseInboundWebhook(array $payload): ?array
    {
        $typeWebhook = $payload['typeWebhook'] ?? '';
        
        // Terima event pesan masuk dari nomor lain maupun pesan dari HP sendiri (Self-chat test)
        if ($typeWebhook !== 'incomingMessageReceived' && $typeWebhook !== 'outgoingMessageReceived' && $typeWebhook !== 'incomingReaction') {
            return null;
        }

        // Abaikan pesan yang dibuat oleh balasan API bot itu sendiri untuk mencegah looping
        if ($typeWebhook === 'outgoingAPIMessageReceived') {
            return null;
        }

        // Jika event outgoingMessageReceived dari HP sendiri, hanya proses Self-Chat (chatId === wid instance)
        if ($typeWebhook === 'outgoingMessageReceived') {
            $instanceWid = $payload['instanceData']['wid'] ?? '';
            $chatIdOut = $payload['senderData']['chatId'] ?? '';
            if (empty($chatIdOut) || empty($instanceWid) || $chatIdOut !== $instanceWid) {
                return null;
            }
        }

        $senderData = $payload['senderData'] ?? [];
        $messageData = $payload['messageData'] ?? [];
        $instanceData = $payload['instanceData'] ?? [];

        // Ambil isi teks pesan, reaction emoji, atau caption
        $textMessage = $messageData['reactionMessageData']['emoji']
            ?? $messageData['textMessageData']['textMessage'] 
            ?? $messageData['extendedTextMessageData']['text']
            ?? $messageData['caption']
            ?? '';

        $textMessage = trim($textMessage);

        // Deteksi lampiran gambar / media dari fileMessageData atau downloadUrl
        $fileMessageData = $messageData['fileMessageData'] ?? [];
        $imageUrl = $fileMessageData['downloadUrl'] ?? $fileMessageData['urlFile'] ?? null;
        $typeMessage = $messageData['typeMessage'] ?? '';

        if (($typeMessage === 'imageMessage' || !empty($imageUrl)) && empty($textMessage)) {
            $textMessage = "[User mengirimkan sebuah gambar/foto]";
        }

        if (!empty($imageUrl)) {
            $textMessage .= "\n[LAMPIRAN GAMBAR USER: {$imageUrl}]";
        }

        if (empty($textMessage)) {
            return null; // Mengabaikan pesan non-teks / media tanpa isi
        }

        $rawChatId = $senderData['chatId'] ?? $senderData['sender'] ?? '';
        if (empty($rawChatId) || str_contains($rawChatId, '@g.us') || str_contains($rawChatId, '@broadcast')) {
            return null;
        }

        // Jika chatId memakai format @lid (WhatsApp Privacy LID Mode), coba resolve ke nomor HP asli
        $resolvedPhone = null;
        if (str_contains($rawChatId, '@lid')) {
            $senderAlt = $senderData['sender'] ?? '';
            if (!empty($senderAlt) && str_contains($senderAlt, '@c.us')) {
                $resolvedPhone = $this->formatPhoneNumberFromChatId($senderAlt);
            } elseif ($this->isReady()) {
                $contactInfo = $this->getContactInfo($rawChatId);
                $rawPhone = $contactInfo['data']['phoneNumber'] ?? '';
                if (!empty($rawPhone)) {
                    $resolvedPhone = $this->formatPhoneNumberFromChatId($rawPhone);
                }
            }
        }

        $phoneNumber = $resolvedPhone ?: $this->formatPhoneNumberFromChatId($rawChatId);
        $userName = $senderData['senderName'] ?? null;
        $timestamp = isset($payload['timestamp']) ? date('Y-m-d H:i:s', $payload['timestamp']) : date('Y-m-d H:i:s');
        $idMessage = $payload['idMessage'] ?? null;

        return [
            'message_id' => $idMessage,
            'phone_number' => $phoneNumber,
            'chat_id' => $rawChatId,
            'message' => $textMessage,
            'user_name' => $userName,
            'image_url' => $imageUrl,
            'timestamp' => $timestamp,
        ];
    }

    public function getGatewayName(): string
    {
        return 'Green-API';
    }

    private static bool $presenceSupported = true;

    /**
     * Kirim indikator "mengetik..." (typing presence) ke nomor WhatsApp tujuan
     */
    public function sendTypingPresence(string $to): void
    {
        if (!$this->isReady() || !self::$presenceSupported || $this->checkOutboundAllowed($to) !== null) {
            return;
        }

        $chatId = $this->formatChatId($to);
        $url = "{$this->host}/waInstance{$this->idInstance}/sendPresence/{$this->apiTokenInstance}";

        $payload = [
            'chatId' => $chatId,
            'presence' => 'composing',
        ];

        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_TIMEOUT_MS, 800); // 800ms max timeout
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 400);
            $res = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode === 403 || $httpCode === 404) {
                self::$presenceSupported = false; // Turn off for remaining execution if forbidden
            }
        } catch (\Throwable $e) {
            // Ignore presence errors silently
        }
    }

    public function isReady(): bool
    {
        return !empty($this->idInstance) && !empty($this->apiTokenInstance);
    }

    /**
     * Account API Methods (Green-API)
     */

    /**
     * 1. Get State Instance (authorized, notAuthorized, blocked, sleepMode, starting)
     */
    public function getStateInstance(): array
    {
        return $this->request('GET', 'getStateInstance');
    }

    /**
     * 2. Get Settings (webhookUrl, delay, incomingWebhook, outgoingWebhook, dll)
     */
    public function getSettings(): array
    {
        return $this->request('GET', 'getSettings');
    }

    /**
     * 3. Set Settings
     */
    public function setSettings(array $settings): array
    {
        return $this->request('POST', 'setSettings', $settings);
    }

    /**
     * 4. Get WhatsApp Account Info & Profile
     */
    public function getWaSettings(): array
    {
        return $this->request('GET', 'getWaSettings');
    }

    /**
     * 5. Get QR Code for authorization
     */
    public function getQrCode(): array
    {
        return $this->request('GET', 'qr');
    }

    /**
     * 6. Reboot Instance
     */
    public function rebootInstance(): array
    {
        return $this->request('GET', 'reboot');
    }

    /**
     * 7. Logout Instance
     */
    public function logoutInstance(): array
    {
        return $this->request('GET', 'logout');
    }

    /**
     * 8. Link with Phone Number (Get Authorization Code)
     */
    public function getAuthorizationCode(string $phoneNumber): array
    {
        $digits = preg_replace('/[^\d]/', '', $phoneNumber);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $this->request('POST', 'getAuthorizationCode', ['phoneNumber' => (int)$digits]);
    }

    // ==========================================
    // --- 2. SENDING METHODS ---
    // ==========================================

    public function sendPoll(string $to, string $message, array $options, bool $multipleAnswers = false): array
    {
        if ($blocked = $this->checkOutboundAllowed($to)) {
            return $blocked;
        }
        $formattedOptions = [];
        foreach ($options as $opt) {
            if (!empty(trim($opt))) {
                $formattedOptions[] = ['optionName' => trim($opt)];
            }
        }
        $payload = [
            'chatId' => $this->formatChatId($to),
            'message' => $message,
            'options' => $formattedOptions,
            'multipleAnswers' => $multipleAnswers,
        ];
        return $this->request('POST', 'sendPoll', $payload);
    }

    public function sendFileByUrl(string $to, string $urlFile, string $fileName = 'file', string $caption = ''): array
    {
        if ($blocked = $this->checkOutboundAllowed($to)) {
            return $blocked;
        }
        $payload = [
            'chatId' => $this->formatChatId($to),
            'urlFile' => $urlFile,
            'fileName' => $fileName,
            'caption' => $caption,
        ];
        return $this->request('POST', 'sendFileByUrl', $payload);
    }

    public function sendLocation(string $to, float $latitude, float $longitude, string $name = '', string $address = ''): array
    {
        if ($blocked = $this->checkOutboundAllowed($to)) {
            return $blocked;
        }
        $payload = [
            'chatId' => $this->formatChatId($to),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'nameLocation' => $name,
            'address' => $address,
        ];
        return $this->request('POST', 'sendLocation', $payload);
    }

    public function sendContact(string $to, array $contact): array
    {
        if ($blocked = $this->checkOutboundAllowed($to)) {
            return $blocked;
        }
        $payload = [
            'chatId' => $this->formatChatId($to),
            'contact' => $contact,
        ];
        return $this->request('POST', 'sendContact', $payload);
    }

    public function forwardMessages(string $to, string $fromChatId, array $messageIds): array
    {
        if ($blocked = $this->checkOutboundAllowed($to)) {
            return $blocked;
        }
        $payload = [
            'chatId' => $this->formatChatId($to),
            'chatIdFrom' => $this->formatChatId($fromChatId),
            'messages' => $messageIds,
        ];
        return $this->request('POST', 'forwardMessages', $payload);
    }

    // ==========================================
    // --- 3. RECEIVING & WEBHOOKS METHODS ---
    // ==========================================

    public function receiveNotification(): array
    {
        return $this->request('GET', 'receiveNotification');
    }

    public function deleteNotification(int $receiptId): array
    {
        return $this->request('DELETE', "deleteNotification/{$receiptId}");
    }

    public function downloadFile(string $downloadUrl): array
    {
        return $this->request('POST', 'downloadFile', ['urlFile' => $downloadUrl]);
    }

    // ==========================================
    // --- 4. JOURNALS METHODS ---
    // ==========================================

    public function getChatHistory(string $chatId, int $count = 50): array
    {
        return $this->request('POST', 'getChatHistory', ['chatId' => $this->formatChatId($chatId), 'count' => $count]);
    }

    public function getMessage(string $chatId, string $idMessage): array
    {
        return $this->request('POST', 'getMessage', ['chatId' => $this->formatChatId($chatId), 'idMessage' => $idMessage]);
    }

    public function lastIncomingMessages(int $minutes = 1440): array
    {
        return $this->request('GET', "lastIncomingMessages?minutes={$minutes}");
    }

    public function lastOutgoingMessages(int $minutes = 1440): array
    {
        return $this->request('GET', "lastOutgoingMessages?minutes={$minutes}");
    }

    public function lastIncomingCalls(int $minutes = 1440): array
    {
        return $this->request('GET', "lastIncomingCalls?minutes={$minutes}");
    }

    public function lastOutgoingCalls(int $minutes = 1440): array
    {
        return $this->request('GET', "lastOutgoingCalls?minutes={$minutes}");
    }

    // ==========================================
    // --- 5. QUEUES METHODS ---
    // ==========================================

    public function showMessagesQueue(): array
    {
        return $this->request('GET', 'showMessagesQueue');
    }

    public function clearMessagesQueue(): array
    {
        return $this->request('GET', 'clearMessagesQueue');
    }

    public function getWebhooksCount(): array
    {
        return $this->request('GET', 'getWebhooksCount');
    }

    public function clearWebhooksQueue(): array
    {
        return $this->request('GET', 'clearWebhooksQueue');
    }

    // ==========================================
    // --- 6. GROUPS METHODS ---
    // ==========================================

    public function createGroup(string $groupName, array $chatIds): array
    {
        $formattedChatIds = array_map(fn($id) => $this->formatChatId($id), $chatIds);
        return $this->request('POST', 'createGroup', ['groupName' => $groupName, 'chatIds' => $formattedChatIds]);
    }

    public function updateGroupName(string $groupId, string $groupName): array
    {
        return $this->request('POST', 'updateGroupName', ['groupId' => $this->formatChatId($groupId), 'groupName' => $groupName]);
    }

    public function getGroupData(string $groupId): array
    {
        return $this->request('POST', 'getGroupData', ['groupId' => $this->formatChatId($groupId)]);
    }

    public function updateGroupSettings(string $groupId, string $announcement = 'off', string $restrict = 'off'): array
    {
        return $this->request('POST', 'updateGroupSettings', ['groupId' => $this->formatChatId($groupId), 'announcement' => $announcement, 'restrict' => $restrict]);
    }

    public function addGroupParticipant(string $groupId, string $participantPhone): array
    {
        return $this->request('POST', 'addGroupParticipant', ['groupId' => $this->formatChatId($groupId), 'participantPhone' => (int)preg_replace('/[^\d]/', '', $participantPhone)]);
    }

    public function removeGroupParticipant(string $groupId, string $participantPhone): array
    {
        return $this->request('POST', 'removeGroupParticipant', ['groupId' => $this->formatChatId($groupId), 'participantPhone' => (int)preg_replace('/[^\d]/', '', $participantPhone)]);
    }

    public function setGroupAdmin(string $groupId, string $participantPhone): array
    {
        return $this->request('POST', 'setGroupAdmin', ['groupId' => $this->formatChatId($groupId), 'participantPhone' => (int)preg_replace('/[^\d]/', '', $participantPhone)]);
    }

    public function removeAdmin(string $groupId, string $participantPhone): array
    {
        return $this->request('POST', 'removeAdmin', ['groupId' => $this->formatChatId($groupId), 'participantPhone' => (int)preg_replace('/[^\d]/', '', $participantPhone)]);
    }

    public function setGroupPicture(string $groupId, string $urlFile): array
    {
        return $this->request('POST', 'setGroupPicture', ['groupId' => $this->formatChatId($groupId), 'urlFile' => $urlFile]);
    }

    public function leaveGroup(string $groupId): array
    {
        return $this->request('POST', 'leaveGroup', ['groupId' => $this->formatChatId($groupId)]);
    }

    // ==========================================
    // --- 7. STATUSES METHODS ---
    // ==========================================

    public function sendTextStatus(string $text, string $backgroundColor = '#000000'): array
    {
        return $this->request('POST', 'sendTextStatus', ['message' => $text, 'backgroundColor' => $backgroundColor]);
    }

    public function sendMediaStatus(string $urlFile, string $caption = ''): array
    {
        return $this->request('POST', 'sendMediaStatus', ['urlFile' => $urlFile, 'caption' => $caption]);
    }

    public function deleteStatus(string $statusId): array
    {
        return $this->request('POST', 'deleteStatus', ['idMessage' => $statusId]);
    }

    public function getStatusStatistic(string $statusId): array
    {
        return $this->request('POST', 'getStatusStatistic', ['idMessage' => $statusId]);
    }

    public function getIncomingStatuses(): array
    {
        return $this->request('GET', 'getIncomingStatuses');
    }

    public function getOutgoingStatuses(): array
    {
        return $this->request('GET', 'getOutgoingStatuses');
    }

    // ==========================================
    // --- 8. READ MARK METHODS ---
    // ==========================================

    public function readChat(string $chatId): array
    {
        return $this->request('POST', 'readChat', ['chatId' => $this->formatChatId($chatId)]);
    }

    // ==========================================
    // --- 9. SERVICE METHODS ---
    // ==========================================

    public function checkWhatsapp(string $phoneNumber): array
    {
        $digits = preg_replace('/[^\d]/', '', $phoneNumber);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $this->request('POST', 'checkWhatsapp', ['phoneNumber' => (int)$digits]);
    }

    public function getAvatar(string $chatId): array
    {
        return $this->request('POST', 'getAvatar', ['chatId' => $this->formatChatId($chatId)]);
    }

    public function getContacts(): array
    {
        return $this->request('GET', 'getContacts');
    }

    public function getContactInfo(string $chatId): array
    {
        return $this->request('POST', 'getContactInfo', ['chatId' => $this->formatChatId($chatId)]);
    }

    public function deleteMessage(string $chatId, string $idMessage): array
    {
        return $this->request('POST', 'deleteMessage', ['chatId' => $this->formatChatId($chatId), 'idMessage' => $idMessage]);
    }

    public function archiveChat(string $chatId): array
    {
        return $this->request('POST', 'archiveChat', ['chatId' => $this->formatChatId($chatId)]);
    }

    public function unarchiveChat(string $chatId): array
    {
        return $this->request('POST', 'unarchiveChat', ['chatId' => $this->formatChatId($chatId)]);
    }

    public function getChats(): array
    {
        return $this->request('GET', 'getChats');
    }

    // ==========================================
    // --- 10. CONTACTS METHODS ---
    // ==========================================

    public function addContact(string $phone, string $name = ''): array
    {
        return $this->request('POST', 'addContact', ['phone' => (int)preg_replace('/[^\d]/', '', $phone), 'name' => $name]);
    }

    public function editContact(string $phone, string $name = ''): array
    {
        return $this->request('POST', 'editContact', ['phone' => (int)preg_replace('/[^\d]/', '', $phone), 'name' => $name]);
    }

    public function deleteContact(string $phone): array
    {
        return $this->request('POST', 'deleteContact', ['phone' => (int)preg_replace('/[^\d]/', '', $phone)]);
    }

    // ==========================================
    // --- 11. CATALOGS METHODS ---
    // ==========================================

    public function createProduct(array $productData): array
    {
        return $this->request('POST', 'createProduct', $productData);
    }

    public function getProducts(): array
    {
        return $this->request('GET', 'getProducts');
    }

    public function deleteProduct(string $productId): array
    {
        return $this->request('POST', 'deleteProduct', ['productId' => $productId]);
    }

    public function sendProduct(string $to, string $productId, string $caption = ''): array
    {
        return $this->request('POST', 'sendProduct', ['chatId' => $this->formatChatId($to), 'productId' => $productId, 'caption' => $caption]);
    }

    public function getOrderDetails(string $orderId): array
    {
        return $this->request('POST', 'getOrderDetails', ['orderId' => $orderId]);
    }

    // ==========================================
    // --- 12. PARTNERS API METHODS ---
    // ==========================================

    public function getPartnerInstances(string $partnerToken): array
    {
        return $this->requestPartner('GET', 'getInstances', $partnerToken);
    }

    private function requestPartner(string $method, string $endpoint, string $partnerToken, array $payload = []): array
    {
        $url = "{$this->host}/partner/{$endpoint}/{$partnerToken}";
        $headers = ['Content-Type: application/json'];

        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $data = json_decode($response, true) ?? [];
            return ['success' => ($httpCode === 200), 'http_code' => $httpCode, 'data' => $data];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Helper eksekusi cURL HTTP request ke Green-API Endpoints
     */
    private function request(string $method, string $endpoint, array $payload = []): array
    {
        if (!$this->isReady()) {
            return [
                'success' => false,
                'error' => 'Green-API credentials (ID Instance & Token) belum dikonfigurasi.',
            ];
        }

        $url = "{$this->host}/waInstance{$this->idInstance}/{$endpoint}/{$this->apiTokenInstance}";
        $headers = ['Content-Type: application/json'];

        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);

            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) {
                return [
                    'success' => false,
                    'error' => "cURL Error: {$error}",
                ];
            }

            $data = json_decode($response, true) ?? [];
            if ($httpCode !== 200) {
                return [
                    'success' => false,
                    'http_code' => $httpCode,
                    'error' => $data['message'] ?? "HTTP Error {$httpCode}: {$response}",
                    'data' => $data
                ];
            }

            return [
                'success' => true,
                'http_code' => 200,
                'data' => $data
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => "Exception: " . $e->getMessage(),
            ];
        }
    }

    /**
     * Helper: Format nomor HP ke chatId Green-API (misal: "+628123" -> "628123@c.us")
     */
    private function formatChatId(string $phone): string
    {
        if (str_contains($phone, '@c.us') || str_contains($phone, '@g.us') || str_contains($phone, '@lid')) {
            return $phone;
        }

        $digits = preg_replace('/[^\d]/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }

        return $digits . '@c.us';
    }

    /**
     * Helper: Format chatId Green-API ke phone number
     */
    private function formatPhoneNumberFromChatId(string $chatId): string
    {
        if (str_contains($chatId, '@lid')) {
            return $chatId; // Pertahankan LID format asli
        }

        $clean = explode('@', $chatId)[0];
        $digits = preg_replace('/[^\d]/', '', $clean);

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }

        return $digits;
    }
}
