<?php

// Konfigurasi Database Hostinger
$host = 'srv483.hstgr.io'; // atau IP/Host dari menu Remote MySQL Hostinger
$port = 3306;
$dbname = 'u287719409_robscors';
$user = 'u287719409_robscors';
$pass = 'Robscors@123';

// Jika file .env sudah ada variabel HOSTINGER_DB_HOST
if (file_exists(__DIR__ . '/.env')) {
    $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            list($k, $v) = explode('=', $line, 2);
            if (trim($k) === 'DB_HOST' && !empty(trim($v))) $host = trim($v);
        }
    }
}

echo "========================================================\n";
echo "=== UJI KONEKSI REMOTE DATABASE HOSTINGER & AUTO MIGRATE ===\n";
echo "========================================================\n\n";

echo "Host     : {$host}:{$port}\n";
echo "Database : {$dbname}\n";
echo "User     : {$user}\n\n";

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 7,
    ]);

    echo "✅ KONEKSI BERHASIL BERHUBUNG KE HOSTINGER MYSQL!\n\n";

    // 1. Ekstrak & Import Skema Tabel otomatis jika belum ada
    $sqlSchema = file_get_contents(__DIR__ . '/database/schema.sql');
    if (!empty($sqlSchema)) {
        echo "Mengimpor skema tabel dari database/schema.sql ke Hostinger...\n";
        $pdo->exec($sqlSchema);
        echo "✅ Skema tabel berhasil diimpor/diverifikasi di Hostinger!\n\n";
    }

    // 2. Tampilkan daftar tabel yang ada di Hostinger
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo "Daftar Tabel di Database Hostinger (" . count($tables) . " tabel):\n";
    foreach ($tables as $t) {
        echo "  - {$t}\n";
    }

    echo "\n========================================================\n";
    echo "🎉 STATUS: DATABASE HOSTINGER SIAP DIGUNAKAN UNTUK LOKAL & PRODUCTION!\n";
    echo "========================================================\n";

} catch (\PDOException $e) {
    echo "❌ KONEKSI GAGAL TERHUBUNG!\n";
    echo "Pesan Error: " . $e->getMessage() . "\n";
    echo "Kode Error: " . $e->getCode() . "\n\n";
    echo "--------------------------------------------------------\n";
    echo "💡 SOLUSI DI HOSTINGER hPanel:\n";
    echo "1. Buka Hostinger hPanel -> Menu Databases -> Remote MySQL.\n";
    echo "2. Masukkan '%' (tanpa kutip) pada kolom IP Address.\n";
    echo "3. Pilih Database 'u287719409_robscors' lalu klik 'Create/Add'.\n";
    echo "4. Jika Hostinger memberikan Hostname/IP khusus untuk Remote MySQL (misal: sqlxxx.main-hosting.eu atau IP), gunakan Hostname tersebut di file .env.\n";
    echo "--------------------------------------------------------\n";
}
