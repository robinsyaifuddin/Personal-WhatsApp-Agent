<?php

namespace ROBSCORS\LLM\Providers;

use ROBSCORS\LLM\LLMProviderInterface;

/**
 * Fallback Chain Provider
 * Mengombinasikan 2 atau lebih LLM Provider (Primary -> Backup 1 -> Backup 2)
 * Jika provider utama habis limit (429 Rate Limit), timeout, atau error,
 * sistem secara otomatis beralih ke provider cadangan tanpa menghentikan percakapan.
 */
class FallbackChainProvider implements LLMProviderInterface
{
    /** @var LLMProviderInterface[] */
    private array $providers;

    /**
     * @param LLMProviderInterface[] $providers Array of providers ordered by priority
     */
    public function __construct(array $providers = [])
    {
        $this->providers = array_values(array_filter($providers, function ($p) {
            return $p instanceof LLMProviderInterface;
        }));
    }

    public function addProvider(LLMProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    public function generate(string $prompt, array $options = []): array
    {
        return $this->chat([
            ['role' => 'user', 'content' => $prompt]
        ], $options);
    }

    public function chat(array $messages, array $options = []): array
    {
        if (empty($this->providers)) {
            throw new \Exception("Tidak ada LLM Provider yang terkonfigurasi pada FallbackChain.");
        }

        $lastException = null;

        foreach ($this->providers as $index => $provider) {
            if (!$provider->isReady()) {
                continue;
            }

            try {
                $response = $provider->chat($messages, $options);
                $response['provider_used'] = $provider->getProviderName();
                return $response;
            } catch (\Throwable $e) {
                $lastException = $e;
                error_log(sprintf(
                    "[FallbackChainProvider] Provider #%d (%s) Gagal: %s. Mencoba provider berikutnya...",
                    $index + 1,
                    $provider->getProviderName(),
                    $e->getMessage()
                ));
            }
        }

        throw $lastException ?: new \Exception("Semua LLM Provider dalam Fallback Chain gagal merespon.");
    }

    public function isReady(): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider->isReady()) {
                return true;
            }
        }
        return false;
    }

    public function getProviderName(): string
    {
        $names = array_map(fn($p) => $p->getProviderName(), $this->providers);
        return 'Fallback Chain (' . implode(' -> ', $names) . ')';
    }
}
