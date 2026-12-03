<?php

namespace ROBSCORS\Tenant;

/**
 * Tenant Context
 * Menyimpan konteks tenant yang sedang aktif dalam satu sesi/request.
 * Menjamin isolasi data antar pelanggan secara terpusat.
 */
class TenantContext
{
    private static int $activeTenantId = 1; // Default to tenant 1 (Personal)
    private static string $activeTenantKey = 'default';

    public static function setTenant(int $tenantId, string $tenantKey = 'default'): void
    {
        self::$activeTenantId = $tenantId;
        self::$activeTenantKey = $tenantKey;
    }

    public static function getTenantId(): int
    {
        return self::$activeTenantId;
    }

    public static function getTenantKey(): string
    {
        return self::$activeTenantKey;
    }

    public static function resetToDefault(): void
    {
        self::$activeTenantId = 1;
        self::$activeTenantKey = 'default';
    }
}
