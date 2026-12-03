<?php

// Load environment variables if not already loaded
if (!isset($_ENV['GROQ_API_KEY'])) {
    $envFile = __DIR__ . '/../.env';
    if (file_exists($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) {
                continue;
            }
            list($name, $value) = explode('=', $line, 2);
            $_ENV[trim($name)] = trim($value);
            putenv(trim($name) . '=' . trim($value));
        }
    }
}

return [
    'provider' => $_ENV['LLM_PROVIDER'] ?? 'fallback_chain',
    'primary_provider' => $_ENV['PRIMARY_LLM'] ?? 'groq',
    'backup_provider' => $_ENV['BACKUP_LLM'] ?? 'gemini',

    'groq' => [
        'api_key' => $_ENV['GROQ_API_KEY'] ?? '',
        'default_options' => [
            'model' => $_ENV['GROQ_MODEL'] ?? 'openai/gpt-oss-20b',
            'temperature' => 0.6,
            'max_output_tokens' => 800,
        ],
    ],

    'gemini' => [
        'api_key' => $_ENV['GEMINI_API_KEY'] ?? '',
        'default_options' => [
            'model' => $_ENV['GEMINI_MODEL'] ?? 'gemini-2.0-flash',
            'temperature' => 0.6,
            'max_output_tokens' => 800,
        ],
    ],

    'openai' => [
        'api_key' => $_ENV['OPENAI_API_KEY'] ?? '',
        'default_options' => [
            'model' => $_ENV['OPENAI_MODEL'] ?? 'gpt-4o-mini',
            'temperature' => 0.7,
            'max_output_tokens' => 300,
        ],
    ],

    'deepseek' => [
        'api_key' => $_ENV['DEEPSEEK_API_KEY'] ?? '',
        'default_options' => [
            'model' => $_ENV['DEEPSEEK_MODEL'] ?? 'deepseek-chat',
            'temperature' => 0.7,
            'max_output_tokens' => 300,
        ],
    ],

    'tavily' => [
        'api_key' => $_ENV['TAVILY_API_KEY'] ?? '',
    ],
];
