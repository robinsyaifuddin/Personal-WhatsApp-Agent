<?php

namespace ROBSCORS\LLM\Providers;

use ROBSCORS\LLM\LLMProviderInterface;

/**
 * Google Gemini API Provider
 * Implementasi LLM Provider untuk Google Gemini dengan Multi-Model Fallback
 * Endpoint: https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent
 */
class GeminiProvider implements LLMProviderInterface
{
    private string $apiKey;
    private array $defaultOptions;

    public function __construct(string $apiKey, array $defaultOptions = [])
    {
        $this->apiKey = trim($apiKey);
        $this->defaultOptions = array_merge([
            'model' => 'gemini-2.0-flash',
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
            throw new \Exception("Gemini API Key belum dikonfigurasi.");
        }

        $mergedOptions = array_merge($this->defaultOptions, $options);
        $requestedModel = $mergedOptions['model'] ?? 'gemini-2.0-flash';

        $modelsToTry = array_unique([
            $requestedModel,
            'gemini-3.6-flash',
            'gemini-flash-latest',
            'gemini-3.5-flash',
        ]);

        $systemInstructionText = '';
        $contents = [];

        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';
            $content = $msg['content'] ?? '';

            if ($role === 'system') {
                $systemInstructionText .= ($systemInstructionText ? "\n" : "") . $content;
            } elseif ($role === 'assistant') {
                $contents[] = [
                    'role' => 'model',
                    'parts' => [['text' => $content]]
                ];
            } else {
                $contents[] = [
                    'role' => 'user',
                    'parts' => [['text' => $content]]
                ];
            }
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => (float)($mergedOptions['temperature'] ?? 0.7),
                'maxOutputTokens' => (int)($mergedOptions['max_output_tokens'] ?? 800),
            ]
        ];

        if (!empty($systemInstructionText)) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstructionText]]
            ];
        }

        $lastException = null;

        foreach ($modelsToTry as $model) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $this->apiKey;

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) {
                $lastException = new \Exception("Gemini cURL Error ({$model}): " . $error);
                continue;
            }

            if ($httpCode !== 200) {
                $lastException = new \Exception("Gemini HTTP Error {$httpCode} ({$model}): " . $response);
                continue;
            }

            $data = json_decode($response, true);
            $responseText = '';
            if (isset($data['candidates'][0]['content']['parts'])) {
                foreach ($data['candidates'][0]['content']['parts'] as $part) {
                    if (isset($part['text'])) {
                        $responseText .= $part['text'];
                    }
                }
            }

            if (empty($responseText)) {
                $lastException = new \Exception("Gemini Response Format Error ({$model}): " . $response);
                continue;
            }

            $promptTokens = $data['usageMetadata']['promptTokenCount'] ?? 0;
            $completionTokens = $data['usageMetadata']['candidatesTokenCount'] ?? 0;

            return [
                'content' => trim($responseText),
                'finish_reason' => $data['candidates'][0]['finishReason'] ?? 'STOP',
                'usage' => [
                    'prompt_tokens' => $promptTokens,
                    'completion_tokens' => $completionTokens,
                    'total_tokens' => $promptTokens + $completionTokens,
                ]
            ];
        }

        throw $lastException ?: new \Exception("Gagal menghubungi Google Gemini API setelah mencoba seluruh model.");
    }

    public function isReady(): bool
    {
        return !empty($this->apiKey);
    }

    public function getProviderName(): string
    {
        return 'Google Gemini API';
    }
}
