<?php

namespace ROBSCORS\LLM;

/**
 * Interface untuk LLM Provider
 * Memungkinkan switching antara provider berbeda (Gemini, OpenAI, dll)
 */
interface LLMProviderInterface
{
    /**
     * Kirim prompt ke LLM dan dapatkan response
     *
     * @param string $prompt Prompt yang akan dikirim ke LLM
     * @param array $options Opsi tambahan (temperature, max_tokens, dll)
     * @return array Response dari LLM
     * @throws \Exception Jika request gagal
     */
    public function generate(string $prompt, array $options = []): array;

    /**
     * Kirim prompt dengan conversation history
     *
     * @param array $messages Array of messages dengan role dan content
     * @param array $options Opsi tambahan
     * @return array Response dari LLM
     * @throws \Exception Jika request gagal
     */
    public function chat(array $messages, array $options = []): array;

    /**
     * Cek apakah provider siap digunakan
     *
     * @return bool
     */
    public function isReady(): bool;

    /**
     * Dapatkan nama provider
     *
     * @return string
     */
    public function getProviderName(): string;
}
