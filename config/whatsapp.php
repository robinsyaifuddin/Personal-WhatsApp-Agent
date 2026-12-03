<?php

// Load environment variables if not already loaded
if (!isset($_ENV['WHATSAPP_PROVIDER'])) {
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
    'provider' => $_ENV['WHATSAPP_PROVIDER'] ?? 'mock', // mock, waha, atau green-api
    'owner_phone' => $_ENV['OWNER_PHONE_NUMBER'] ?? '62887437525303',
    'mock' => [
        'log_file' => __DIR__ . '/../logs/whatsapp_mock.log',
    ],
    'waha' => [
        'base_url' => $_ENV['WAHA_BASE_URL'] ?? 'http://localhost:3000',
        'session' => $_ENV['WAHA_SESSION'] ?? 'default',
        'api_key' => $_ENV['WAHA_API_KEY'] ?? '',
    ],
    'green_api' => [
        'id_instance' => $_ENV['GREEN_API_ID_INSTANCE'] ?? '',
        'api_token' => $_ENV['GREEN_API_TOKEN_INSTANCE'] ?? '',
        'host' => $_ENV['GREEN_API_HOST'] ?? 'https://api.green-api.com',
    ],
];
