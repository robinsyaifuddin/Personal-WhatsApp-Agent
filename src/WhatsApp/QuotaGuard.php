<?php

namespace ROBSCORS\WhatsApp;

/**
 * QuotaGuard - Pembatasan ketat nomor WhatsApp (Inbound & Outbound)
 * Menjaga kuota Green-API Developer agar bot hanya melayani:
 * - 1 Nomor Owner utama (misal: 62887437525303)
 * - Maksimal 1 Nomor Test opsional
 */
class QuotaGuard
{
    private string $ownerPhone;
    private string $testPhone;
    private bool $strictMode;

    public function __construct(string $ownerPhone, string $testPhone = '', bool $strictMode = true)
    {
        $normalizedOwner = self::normalize($ownerPhone);
        $this->ownerPhone = !empty($normalizedOwner) ? $normalizedOwner : '62887437525303';

        $normalizedTest = self::normalize($testPhone);
        if (
            !empty($normalizedTest)
            && !str_contains($normalizedTest, '@g.us')
            && !str_contains($normalizedTest, '@broadcast')
            && $normalizedTest !== $this->ownerPhone
        ) {
            $this->testPhone = $normalizedTest;
        } else {
            $this->testPhone = '';
        }

        $this->strictMode = $strictMode;
    }

    public static function fromConfigAndSettings(array $waConfig, array $dynamicSettings = []): self
    {
        $owner = $waConfig['owner_phone'] ?? '62887437525303';
        $test = trim((string)($dynamicSettings['test_phone_number'] ?? ($waConfig['test_phone'] ?? '')));
        $strict = (bool)($waConfig['strict_quota_guard'] ?? true);

        return new self($owner, $test, $strict);
    }

    /**
     * Normalisasi nomor HP atau chatId ke format digit standar (628...)
     * Chat grup/broadcast dipertahankan prefix-nya agar langsung tertolak.
     */
    public static function normalize(string $phoneOrChatId): string
    {
        $val = strtolower(trim($phoneOrChatId));
        if ($val === '') {
            return '';
        }

        if (str_contains($val, '@g.us') || str_contains($val, '@broadcast')) {
            return $val;
        }

        if (str_contains($val, '@lid')) {
            return $val;
        }

        $base = explode('@', $val)[0];
        $digits = preg_replace('/[^\d]/', '', $base);
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }

        return $digits;
    }

    public function isAllowed(string $phoneOrChatId): bool
    {
        if (!$this->strictMode) {
            return true;
        }

        $normalized = self::normalize($phoneOrChatId);
        if (
            $normalized === ''
            || str_contains($normalized, '@g.us')
            || str_contains($normalized, '@broadcast')
        ) {
            return false;
        }

        return in_array($normalized, $this->getAllowedNumbers(), true);
    }

    public function getAllowedNumbers(): array
    {
        $list = [$this->ownerPhone];
        if ($this->testPhone !== '') {
            $list[] = $this->testPhone;
        }
        return $list;
    }

    public function getOwnerPhone(): string
    {
        return $this->ownerPhone;
    }

    public function getTestPhone(): string
    {
        return $this->testPhone;
    }

    public function isStrict(): bool
    {
        return $this->strictMode;
    }
}
