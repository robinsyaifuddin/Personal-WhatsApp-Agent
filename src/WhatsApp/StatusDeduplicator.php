<?php

namespace ROBSCORS\WhatsApp;

/**
 * StatusDeduplicator
 * Mencegah duplikasi pembuatan/pengiriman WhatsApp Status (1 Perintah = 1 Status).
 */
class StatusDeduplicator
{
    private static string $cacheFile = __DIR__ . '/../../logs/posted_statuses_cache.json';

    /**
     * Cek apakah teks status ini baru saja dipublikasikan dalam kurun waktu $ttlSeconds (default: 300 detik / 5 menit)
     */
    public static function isDuplicate(string $text, int $ttlSeconds = 300): bool
    {
        $hash = md5(trim(mb_strtolower($text)));
        $cache = self::loadCache();
        $now = time();

        if (isset($cache[$hash])) {
            $timestamp = (int)($cache[$hash]['timestamp'] ?? 0);
            if (($now - $timestamp) < $ttlSeconds) {
                return true;
            }
        }

        return false;
    }

    /**
     * Catat postingan status baru ke cache file
     */
    public static function record(string $text, string $statusId = 'ok'): void
    {
        $hash = md5(trim(mb_strtolower($text)));
        $cache = self::loadCache();
        $now = time();

        // Clean cache entry yang lebih tua dari 1 jam (3600 detik)
        $cache = array_filter($cache, function ($item) use ($now) {
            return ($now - ((int)($item['timestamp'] ?? 0))) < 3600;
        });

        $cache[$hash] = [
            'timestamp' => $now,
            'text' => mb_substr($text, 0, 100),
            'status_id' => $statusId
        ];

        self::saveCache($cache);
    }

    private static function loadCache(): array
    {
        if (file_exists(self::$cacheFile)) {
            $raw = @file_get_contents(self::$cacheFile);
            if ($raw) {
                $data = json_decode($raw, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }
        return [];
    }

    private static function saveCache(array $cache): void
    {
        $dir = dirname(self::$cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents(self::$cacheFile, json_encode($cache, JSON_PRETTY_PRINT));
    }
}
