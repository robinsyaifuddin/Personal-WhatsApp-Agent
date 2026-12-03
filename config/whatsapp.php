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

$dbOverrides = [];
$dbConfigFile = __DIR__ . '/database.php';
if (file_exists($dbConfigFile) && class_exists(\ROBSCORS\Memory\DatabaseConnection::class)) {
    try {
        $dbCfg = require $dbConfigFile;
        $dbConn = new \ROBSCORS\Memory\DatabaseConnection($dbCfg);
        $pdo = $dbConn->getConnection();
        $stmt = $pdo->query("
            SELECT setting_key, setting_value
            FROM settings
            WHERE tenant_id = 1
              AND setting_key IN ('green_api_id_instance', 'green_api_token_instance', 'green_api_host', 'test_phone_number')
        ");
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            if (!empty(trim((string) $row['setting_value']))) {
                $dbOverrides[$row['setting_key']] = trim((string) $row['setting_value']);
            }
        }
    } catch (\Throwable $e) {
        // Fallback ke .env jika DB belum tersedia
    }
}

return [
    'provider' => $_ENV['WHATSAPP_PROVIDER'] ?? 'mock', // mock, waha, atau green-api
    'owner_phone' => $_ENV['OWNER_PHONE_NUMBER'] ?? '62887437525303',
    'test_phone' => $dbOverrides['test_phone_number'] ?? ($_ENV['TEST_PHONE_NUMBER'] ?? ''),
    'strict_quota_guard' => ($_ENV['STRICT_QUOTA_GUARD'] ?? 'true') !== 'false',
    'mock' => [
        'log_file' => __DIR__ . '/../logs/whatsapp_mock.log',
    ],
    'waha' => [
        'base_url' => $_ENV['WAHA_BASE_URL'] ?? 'http://localhost:3000',
        'session' => $_ENV['WAHA_SESSION'] ?? 'default',
        'api_key' => $_ENV['WAHA_API_KEY'] ?? '',
    ],
    'green_api' => [
        'id_instance' => $dbOverrides['green_api_id_instance'] ?? ($_ENV['GREEN_API_ID_INSTANCE'] ?? ''),
        'api_token' => $dbOverrides['green_api_token_instance'] ?? ($_ENV['GREEN_API_TOKEN_INSTANCE'] ?? ''),
        'host' => $dbOverrides['green_api_host'] ?? ($_ENV['GREEN_API_HOST'] ?? 'https://api.green-api.com'),
    ],
];
