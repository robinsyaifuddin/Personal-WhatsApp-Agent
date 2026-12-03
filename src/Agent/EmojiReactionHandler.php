<?php

namespace ROBSCORS\Agent;

use ROBSCORS\Memory\MemoryManager;

/**
 * Emoji Reaction & Interactivity Handler (ROBSCORS AI / Reta)
 * Menangani reaksi emoji (👍, ❤️, 😂, 😮, 😢, 🙏, 🤝) dan instruksi feedback/memori dari pengguna.
 */
class EmojiReactionHandler
{
    public const EMOJI_THUMBS_UP = '👍';
    public const EMOJI_LOVE      = '❤️';
    public const EMOJI_LAUGH     = '😂';
    public const EMOJI_WOW       = '😮';
    public const EMOJI_SAD       = '😢';
    public const EMOJI_THANKS    = '🙏';
    public const EMOJI_HANDSHAKE = '🤝';

    /**
     * Deteksi apakah pesan pengguna mengandung/didominasi salah satu dari 7 Emoji khusus
     */
    public function detectEmoji(string $text): ?string
    {
        $clean = trim($text);

        if (preg_match('/^(👍|👍🏻|👍🏼|👍🏽|👍🏾|👍🏿)$/u', $clean) || $clean === ':thumbsup:') {
            return self::EMOJI_THUMBS_UP;
        }
        if (preg_match('/^(❤️|💖|💕|💗|💓|♥️)$/u', $clean) || $clean === ':heart:') {
            return self::EMOJI_LOVE;
        }
        if (preg_match('/^(😂|🤣|😄|😆)$/u', $clean) || $clean === ':joy:') {
            return self::EMOJI_LAUGH;
        }
        if (preg_match('/^(😮|😲|😱|😯)$/u', $clean) || $clean === ':wow:') {
            return self::EMOJI_WOW;
        }
        if (preg_match('/^(😢|😭|🥺|😿)$/u', $clean) || $clean === ':sad:') {
            return self::EMOJI_SAD;
        }
        if (preg_match('/^(🙏|🙏🏻|🙏🏼|🙏🏽|🙏🏾|🙏🏿)$/u', $clean) || $clean === ':pray:') {
            return self::EMOJI_THANKS;
        }
        if (preg_match('/^(🤝|🤝🏻|🤝🏼|🤝🏽|🤝🏾|🤝🏿)$/u', $clean) || $clean === ':handshake:') {
            return self::EMOJI_HANDSHAKE;
        }

        // Cek jika mengandung emoji di dalam kalimat
        if (str_contains($clean, '👍')) return self::EMOJI_THUMBS_UP;
        if (str_contains($clean, '❤️') || str_contains($clean, '💖')) return self::EMOJI_LOVE;
        if (str_contains($clean, '😂') || str_contains($clean, '🤣')) return self::EMOJI_LAUGH;
        if (str_contains($clean, '😮') || str_contains($clean, '😲')) return self::EMOJI_WOW;
        if (str_contains($clean, '😢') || str_contains($clean, '🥺')) return self::EMOJI_SAD;
        if (str_contains($clean, '🙏')) return self::EMOJI_THANKS;
        if (str_contains($clean, '🤝')) return self::EMOJI_HANDSHAKE;

        return null;
    }

    /**
     * Proses balasan cepat & penyimpanan memori berdasarkan Emoji yang terdeteksi
     */
    public function handleEmojiResponse(string $emoji, string $phoneNumber, MemoryManager $memoryManager, array $recentHistory = []): array
    {
        switch ($emoji) {
            case self::EMOJI_THUMBS_UP:
                return [
                    'handled' => true,
                    'response' => "Makasih yaa! 👍 Seneng banget kalo saran/jawaban Reta cocok dan ngebantu kamu!",
                ];

            case self::EMOJI_LOVE:
                return [
                    'handled' => true,
                    'response' => "Aawww makasih sayang! ❤️ Reta juga seneng banget bisa selalu menemani dan ada buat kamu!",
                ];

            case self::EMOJI_LAUGH:
                return [
                    'handled' => true,
                    'response' => "Wkwkwk kocak kan! 🤣 Seneng deh Reta bisa bikin kamu ketawa dan terhibur hari ini!",
                ];

            case self::EMOJI_WOW:
                return [
                    'handled' => true,
                    'response' => "Hihiik keren kan! 😮✨ Reta emang selalu berusaha yang terbaik buat kamu. Ada lagi yang mau kamu tanyain?",
                ];

            case self::EMOJI_SAD:
                return [
                    'handled' => true,
                    'response' => "Aduh maafin Reta yaa kalau tadi Reta ada salah atau jawabannya kurang pas 🥺.. Boleh kasih tahu Reta harus seperti apa jawabannya atau apa yang perlu Reta perbaiki? Nanti Reta catat dan pelajari baik-baik!",
                ];

            case self::EMOJI_THANKS:
                return [
                    'handled' => true,
                    'response' => "Sama-sama yaa! 🙏 Seneng banget Reta bisa ngebantu kamu. Kalau ada yang butuh bantuan lagi, langsung chat Reta aja yaa!",
                ];

            case self::EMOJI_HANDSHAKE:
                // Tangan Kerjasama -> Komitmen & Penguat Memori Utama!
                $lastUserContent = '';
                if (!empty($recentHistory)) {
                    for ($i = count($recentHistory) - 1; $i >= 0; $i--) {
                        $msg = $recentHistory[$i];
                        if (($msg['role'] ?? '') === 'user' && !empty($msg['content'])) {
                            $cleanContent = trim($msg['content']);
                            if (!$this->isPureEmoji($cleanContent)) {
                                $lastUserContent = $cleanContent;
                                break;
                            }
                        }
                    }
                }

                if (!empty($lastUserContent)) {
                    $memoryContent = "Komitmen & Instruksi Pengguna: " . $lastUserContent;
                    $memoryManager->addMemory($phoneNumber, $memoryContent, 'high');

                    return [
                        'handled' => true,
                        'response' => "Deal! Reta udah komit dan kunci ingatan ini rapat-rapat di memori Reta 🤝✨. Ingatan Reta jadi makin kuat sekarang! Makasih banyak yaa udah ngajarin dan ingatin Reta!",
                    ];
                }

                return [
                    'handled' => true,
                    'response' => "Deal 🤝✨! Reta komit untuk selalu mengingat instruksi kamu dan berusaha memberikan jawaban terbaik!",
                ];

            default:
                return ['handled' => false, 'response' => null];
        }
    }

    /**
     * Cek apakah isi pesan hanya berupa emoji tanpa kata-kata lain
     */
    public function isPureEmoji(string $text): bool
    {
        $clean = trim($text);
        return (bool) preg_match('/^[\x{1F300}-\x{1F9FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\s]+$/u', $clean);
    }
}
