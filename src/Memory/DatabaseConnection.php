<?php

namespace ROBSCORS\Memory;

use PDO;
use PDOException;

/**
 * Database Connection Class
 * Menangani koneksi ke database MySQL/MariaDB
 */
class DatabaseConnection
{
    private ?PDO $connection = null;
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Get database connection
     */
    public function getConnection(): PDO
    {
        if ($this->connection === null || !$this->ping()) {
            $this->connect();
        }
        
        return $this->connection;
    }

    /**
     * Cek apakah koneksi PDO masih hidup di server
     */
    private function ping(): bool
    {
        return $this->connection !== null;
    }

    /**
     * Buat koneksi ke database
     */
    private function connect(): void
    {
        $dsn = sprintf(
            "mysql:host=%s;port=%d;dbname=%s;charset=%s",
            $this->config['host'],
            $this->config['port'],
            $this->config['database'],
            $this->config['charset']
        );

        try {
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 2, // Timeout cepat cegah web hang jika remote DB lambat
            ];
            if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
                $options[PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = true;
            }

            $this->connection = new PDO(
                $dsn,
                $this->config['username'],
                $this->config['password'],
                $options
            );
            $this->connection->exec("SET time_zone = '+07:00';");
        } catch (PDOException $e) {
            throw new \Exception("Database connection failed: " . $e->getMessage());
        }
    }

    /**
     * Close database connection
     */
    public function close(): void
    {
        $this->connection = null;
    }

    /**
     * Cek apakah koneksi aktif
     */
    public function isConnected(): bool
    {
        return $this->connection !== null;
    }

    /**
     * Get database info
     */
    public function getDatabaseInfo(): array
    {
        try {
            $pdo = $this->getConnection();
            
            return [
                'version' => $pdo->query("SELECT VERSION()")->fetchColumn(),
                'database' => $this->config['database'],
                'host' => $this->config['host'],
                'connected' => true,
            ];
        } catch (\Exception $e) {
            return [
                'connected' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
