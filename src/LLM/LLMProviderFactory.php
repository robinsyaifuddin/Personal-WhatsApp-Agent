<?php

namespace ROBSCORS\LLM;

use ROBSCORS\LLM\Providers\GroqProvider;
use ROBSCORS\LLM\Providers\GeminiProvider;
use ROBSCORS\LLM\Providers\OpenAIProvider;
use ROBSCORS\LLM\Providers\DeepSeekProvider;
use ROBSCORS\LLM\Providers\FallbackChainProvider;

/**
 * Factory untuk membuat LLM Provider instance (Single / Automatic Fallback Chain)
 */
class LLMProviderFactory
{
    /**
     * Buat LLM Provider instance berdasarkan konfigurasi
     */
    public static function create(array $config): LLMProviderInterface
    {
        $providerType = strtolower($config['provider'] ?? 'fallback_chain');

        // Jika mode fallback_chain diaktifkan atau dikonfigurasi 2 provider (Primary & Backup)
        if ($providerType === 'fallback_chain' || isset($config['backup_provider'])) {
            $chain = new FallbackChainProvider();

            // 1. Inisialisasi Primary Provider
            $primaryName = $config['primary_provider'] ?? $config['provider'] ?? 'groq';
            $primaryInstance = self::createSingleProvider($primaryName, $config);
            if ($primaryInstance->isReady()) {
                $chain->addProvider($primaryInstance);
            }

            // 2. Inisialisasi Backup Provider
            $backupName = $config['backup_provider'] ?? 'gemini';
            if (!empty($backupName) && $backupName !== $primaryName) {
                $backupInstance = self::createSingleProvider($backupName, $config);
                if ($backupInstance->isReady()) {
                    $chain->addProvider($backupInstance);
                }
            }

            // 3. Tambahkan provider Groq bawaan sebagai safety net jika belum ada
            if ($primaryName !== 'groq' && $backupName !== 'groq') {
                $groqFallback = new GroqProvider(
                    $config['groq']['api_key'] ?? getenv('GROQ_API_KEY') ?: '',
                    $config['groq']['default_options'] ?? []
                );
                if ($groqFallback->isReady()) {
                    $chain->addProvider($groqFallback);
                }
            }

            if ($chain->isReady()) {
                return $chain;
            }
        }

        // Single Provider
        return self::createSingleProvider($providerType, $config);
    }

    /**
     * Helper untuk membuat 1 instance Provider tertentu
     */
    public static function createSingleProvider(string $name, array $config): LLMProviderInterface
    {
        $name = strtolower($name);

        switch ($name) {
            case 'gemini':
            case 'google':
                return new GeminiProvider(
                    $config['gemini']['api_key'] ?? getenv('GEMINI_API_KEY') ?: '',
                    $config['gemini']['default_options'] ?? []
                );

            case 'openai':
            case 'gpt':
                return new OpenAIProvider(
                    $config['openai']['api_key'] ?? getenv('OPENAI_API_KEY') ?: '',
                    $config['openai']['default_options'] ?? []
                );

            case 'deepseek':
                return new DeepSeekProvider(
                    $config['deepseek']['api_key'] ?? getenv('DEEPSEEK_API_KEY') ?: '',
                    $config['deepseek']['default_options'] ?? []
                );

            case 'groq':
            default:
                return new GroqProvider(
                    $config['groq']['api_key'] ?? getenv('GROQ_API_KEY') ?: '',
                    $config['groq']['default_options'] ?? []
                );
        }
    }

    /**
     * Buat LLM Provider instance dari file konfigurasi
     */
    public static function createFromConfig(string $configPath): LLMProviderInterface
    {
        if (!file_exists($configPath)) {
            throw new \Exception("Config file not found: {$configPath}");
        }

        $config = require $configPath;
        return self::create($config);
    }
}
