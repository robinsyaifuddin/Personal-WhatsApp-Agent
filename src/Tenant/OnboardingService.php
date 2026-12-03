<?php

namespace ROBSCORS\Tenant;

use ROBSCORS\Memory\DatabaseConnection;

/**
 * Onboarding Service
 * Menangani pendaftaran pelanggan/tenant bisnis baru secara otomatis
 */
class OnboardingService
{
    private TenantRepository $tenantRepository;

    public function __construct(DatabaseConnection $db)
    {
        $this->tenantRepository = new TenantRepository($db);
    }

    /**
     * Daftarkan pelanggan bisnis baru (Tenant Onboarding)
     *
     * @param string $tenantKey Slug/Key unik pelanggan (contoh: "klinik_sehat")
     * @param string $businessName Nama bisnis pelanggan (contoh: "Klinik Sehat Utama")
     * @param string $systemInstruction Prompt instruksi AI khusus untuk bisnis ini
     * @param array $whatsappConfig Konfigurasi WAHA session khusus (opsional)
     * @return array Hasil onboarding ['success' => bool, 'tenant_id' => int, 'tenant_key' => string, 'business_name' => string]
     */
    public function onboardNewCustomer(
        string $tenantKey,
        string $businessName,
        string $systemInstruction,
        array $whatsappConfig = []
    ): array {
        // 1. Cek apakah tenant_key sudah terdaftar
        $existing = $this->tenantRepository->getTenantByKey($tenantKey);
        if ($existing) {
            return [
                'success' => true,
                'tenant_id' => $existing['id'],
                'tenant_key' => $tenantKey,
                'business_name' => $existing['name'],
                'config' => $existing['config'] ?? [],
                'error' => null,
            ];
        }

        // 2. Susun konfigurasi khusus tenant
        $tenantConfig = [
            'business_name' => $businessName,
            'system_instruction' => $systemInstruction,
            'whatsapp' => array_merge([
                'session' => $tenantKey,
                'base_url' => 'http://localhost:3000',
            ], $whatsappConfig),
            'onboarded_at' => date('Y-m-d H:i:s'),
        ];

        // 3. Simpan tenant ke database
        $tenantId = $this->tenantRepository->createTenant($tenantKey, $businessName, $tenantConfig);

        return [
            'success' => true,
            'tenant_id' => $tenantId,
            'tenant_key' => $tenantKey,
            'business_name' => $businessName,
            'config' => $tenantConfig,
            'error' => null,
        ];
    }

    public function getTenantRepository(): TenantRepository
    {
        return $this->tenantRepository;
    }
}
