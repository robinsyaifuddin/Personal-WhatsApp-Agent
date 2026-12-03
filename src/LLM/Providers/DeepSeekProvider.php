<?php

namespace ROBSCORS\LLM\Providers;

use ROBSCORS\LLM\LLMProviderInterface;

/**
 * DeepSeek API Provider
 * Implementasi LLM Provider untuk DeepSeek (deepseek-chat / deepseek-reasoner)
 * Endpoint: https://api.deepseek.com/chat/completions
 */
class DeepSeekProvider implements LLMProviderInterface
{
    private string $apiKey;
    private array $defaultOptions;

    public function __construct(string $apiKey, array $defaultOptions = [])
    {
        $this->apiKey = trim($apiKey);
        $this->defaultOptions = array_merge([
            'model' => 'deepseek-chat',
            'temperature' => 0.7,
            'max_output_tokens' => 800,
        ], $defaultOptions);
    }

    public function generate(string $prompt, array $options = []): array
    {
        return $this->chat([
            ['role' => 'user', 'content' => $prompt]
        ], $options);
    }

    public function chat(array $messages, array $options = []): array
    {
        if (!$this->isReady()) {
            throw new \Exception("DeepSeek API Key belum dikonfigurasi.");
        }

        $mergedOptions = array_merge($this->defaultOptions, $options);
        $model = $mergedOptions['model'] ?? 'deepseek-chat';

        $dsMessages = [];
        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';
            $dsMessages[] = [
                'role' => $role,
                'content' => $msg['content'] ?? ''
            ];
        }

        $payload = [
            'model' => $model,
            'messages' => $dsMessages,
            'temperature' => (float)($mergedOptions['temperature'] ?? 0.7),
            'max_tokens' => (int)($mergedOptions['max_output_tokens'] ?? 800),
        ];

        $url = 'https://api.deepseek.com/chat/completions';
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("DeepSeek cURL Error ({$model}): " . $error);
        }

        if ($httpCode !== 200) {
            throw new \Exception("DeepSeek HTTP Error {$httpCode} ({$model}): " . $response);
        }

        $data = json_decode($response, true);
        if (!isset($data['choices'][0]['message']['content'])) {
            throw new \Exception("DeepSeek Response Format Error ({$model}): " . $response);
        }

        return [
            'content' => trim($data['choices'][0]['message']['content']),
            'finish_reason' => $data['choices'][0]['finish_reason'] ?? 'stop',
            'usage' => [
                'prompt_tokens' => $data['usage']['prompt_tokens'] ?? 0,
                'completion_tokens' => $data['usage']['completion_tokens'] ?? 0,
                'total_tokens' => $data['usage']['total_tokens'] ?? 0,
            ]
        ];
    }

    public function isReady(): bool
    {
        return !empty($this->apiKey);
    }

    public function getProviderName(): string
    {
        return 'DeepSeek API';
    }
}
