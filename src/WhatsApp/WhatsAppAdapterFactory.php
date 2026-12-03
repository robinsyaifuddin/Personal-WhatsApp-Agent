<?php

namespace ROBSCORS\WhatsApp;

use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;
use ROBSCORS\WhatsApp\Adapters\MockWhatsAppAdapter;
use ROBSCORS\WhatsApp\Adapters\WAHAAdapter;

/**
 * Factory untuk membuat WhatsApp Adapter instance berdasarkan konfigurasi
 */
class WhatsAppAdapterFactory
{
    /**
     * Buat WhatsApp Adapter instance
     *
     * @param array $config Konfigurasi WhatsApp
     * @return WhatsAppAdapterInterface
     * @throws \Exception Jika provider tidak dikenal
     */
    public static function create(array $config): WhatsAppAdapterInterface
    {
        $provider = strtolower($config['provider'] ?? 'mock');

        switch ($provider) {
            case 'mock':
                return new MockWhatsAppAdapter(
                    $config['mock']['log_file'] ?? __DIR__ . '/../../logs/whatsapp_mock.log'
                );

            case 'waha':
                return new WAHAAdapter(
                    $config['waha']['base_url'] ?? 'http://localhost:3000',
                    $config['waha']['session'] ?? 'default',
                    $config['waha']['api_key'] ?? ''
                );

            case 'green-api':
            case 'greenapi':
                $adapter = new GreenApiAdapter(
                    $config['green_api']['id_instance'] ?? '',
                    $config['green_api']['api_token'] ?? '',
                    $config['green_api']['host'] ?? 'https://api.green-api.com'
                );
                if (!empty($config['strict_quota_guard'])) {
                    $guard = new QuotaGuard(
                        $config['owner_phone'] ?? '62887437525303',
                        $config['test_phone'] ?? '',
                        true
                    );
                    $adapter->setAllowedPhones($guard->getAllowedNumbers(), true);
                }
                return $adapter;

            default:
                throw new \Exception("Unknown WhatsApp provider: {$provider}");
        }
    }

    /**
     * Buat WhatsApp Adapter dari file konfigurasi
     */
    public static function createFromConfig(string $configPath): WhatsAppAdapterInterface
    {
        if (!file_exists($configPath)) {
            throw new \Exception("Config file not found: {$configPath}");
        }

        $config = require $configPath;
        return self::create($config);
    }
}
