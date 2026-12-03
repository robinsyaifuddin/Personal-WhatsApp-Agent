<?php

namespace ROBSCORS\Agent;

/**
 * Simple Logger untuk Agent
 * Menyimpan log aktivitas agent ke file
 */
class Logger
{
    private string $logFile;
    private string $logLevel;
    private array $logLevels = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];

    public function __construct(string $logFile, string $logLevel = 'info')
    {
        $this->logFile = $logFile;
        $this->logLevel = $logLevel;
        
        // Buat log directory jika belum ada
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
    }

    /**
     * Log debug message
     */
    public function debug(string $message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    /**
     * Log info message
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /**
     * Log warning message
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    /**
     * Log error message
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /**
     * Log message dengan level tertentu
     */
    private function log(string $level, string $message, array $context = []): void
    {
        // Cek apakah level ini harus di-log
        if (!$this->shouldLog($level)) {
            return;
        }

        $timestamp = date('Y-m-d H:i:s');
        $contextStr = !empty($context) ? ' ' . json_encode($context) : '';
        $logMessage = "[{$timestamp}] [{$level}] {$message}{$contextStr}\n";

        // Tulis ke file
        file_put_contents($this->logFile, $logMessage, FILE_APPEND);
    }

    /**
     * Cek apakah level ini harus di-log berdasarkan konfigurasi
     */
    private function shouldLog(string $level): bool
    {
        $currentLevel = $this->logLevels[$this->logLevel] ?? 1;
        $messageLevel = $this->logLevels[$level] ?? 1;
        
        return $messageLevel >= $currentLevel;
    }

    /**
     * Clear log file
     */
    public function clear(): void
    {
        if (file_exists($this->logFile)) {
            file_put_contents($this->logFile, '');
        }
    }

    /**
     * Get log file content
     */
    public function getLogs(): string
    {
        if (!file_exists($this->logFile)) {
            return '';
        }
        
        return file_get_contents($this->logFile);
    }
}
