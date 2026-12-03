<?php

namespace ROBSCORS\LLM\Providers;

use ROBSCORS\LLM\LLMProviderInterface;

/**
 * Groq Cloud API Provider
 * Implementasi LLM Provider untuk Groq (Super Cepat, 100% Gratis Tier, Multi-Model Fallback)
 * Endpoint: https://api.groq.com/openai/v1/chat/completions
 */
class GroqProvider implements LLMProviderInterface
{
    private string $apiKey;
    private array $defaultOptions;

    public function __construct(string $apiKey, array $defaultOptions = [])
    {
        $this->apiKey = trim($apiKey);
        $this->defaultOptions = array_merge([
            'model' => 'openai/gpt-oss-120b',
            'temperature' => 0.6,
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
            throw new \Exception("Groq API Key belum dikonfigurasi.");
        }

        $mergedOptions = array_merge($this->defaultOptions, $options);
        $primaryModel = $mergedOptions['model'] ?? 'openai/gpt-oss-120b';

        $groqMessages = [];
        foreach ($messages as $msg) {
            $role = $msg['role'];
            if ($role === 'assistant') {
                $role = 'assistant';
            } elseif ($role === 'system') {
                $role = 'system';
            } else {
                $role = 'user';
            }

            $groqMessages[] = [
                'role' => $role,
                'content' => $msg['content']
            ];
        }

        $modelsToTry = array_unique([
            $primaryModel,
            'openai/gpt-oss-120b',
            'groq/compound',
            'openai/gpt-oss-20b',
            'qwen/qwen3.8-27b',
        ]);

        $lastException = null;

        foreach ($modelsToTry as $modelName) {
            $payload = [
                'model' => $modelName,
                'messages' => $groqMessages,
                'temperature' => (float)($mergedOptions['temperature'] ?? 0.8),
                'max_tokens' => (int)($mergedOptions['max_output_tokens'] ?? 800),
            ];

            if (!str_contains($modelName, 'compound')) {
                $payload['reasoning_format'] = 'hidden';
            }

            $url = 'https://api.groq.com/openai/v1/chat/completions';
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
                $lastException = new \Exception("Groq cURL Error ({$modelName}): " . $error);
                continue;
            }

            if ($httpCode !== 200) {
                $dataErr = json_decode($response, true);
                $failedGen = $dataErr['error']['failed_generation'] ?? null;
                if (!empty($failedGen)) {
                    return [
                        'content' => $failedGen,
                        'finish_reason' => 'stop',
                        'usage' => [
                            'prompt_tokens' => 0,
                            'completion_tokens' => 0,
                            'total_tokens' => 0,
                        ]
                    ];
                }
                $lastException = new \Exception("Groq HTTP Error {$httpCode} ({$modelName}): " . $response);
                continue;
            }

            $data = json_decode($response, true);
            if (!isset($data['choices'][0]['message']['content'])) {
                $lastException = new \Exception("Groq Response Format Error ({$modelName}): " . $response);
                continue;
            }

            return [
                'content' => $data['choices'][0]['message']['content'],
                'finish_reason' => $data['choices'][0]['finish_reason'] ?? 'stop',
                'usage' => [
                    'prompt_tokens' => $data['usage']['prompt_tokens'] ?? 0,
                    'completion_tokens' => $data['usage']['completion_tokens'] ?? 0,
                    'total_tokens' => $data['usage']['total_tokens'] ?? 0,
                ]
            ];
        }

        throw $lastException ?: new \Exception("Gagal menghubungi Groq Cloud API setelah mencoba seluruh model.");
    }

    public function isReady(): bool
    {
        return !empty($this->apiKey);
    }

    public function getProviderName(): string
    {
        return 'Groq Cloud API';
    }
}
