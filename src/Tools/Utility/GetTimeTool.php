<?php

namespace ROBSCORS\Tools\Utility;

use ROBSCORS\Tools\ToolInterface;

/**
 * Get Time Tool
 * Mengembalikan tanggal, waktu, hari, dan timezone saat ini
 */
class GetTimeTool implements ToolInterface
{
    private string $timezone;

    public function __construct(string $timezone = 'Asia/Jakarta')
    {
        $this->timezone = $timezone;
    }

    public function getName(): string
    {
        return 'get_current_time';
    }

    public function getDescription(): string
    {
        return 'Dapatkan tanggal, jam, hari, dan zona waktu saat ini.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'timezone' => [
                    'type' => 'string',
                    'description' => 'Zona waktu (default: Asia/Jakarta)',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $params): array
    {
        $tzName = $params['timezone'] ?? $this->timezone;

        try {
            $tz = new \DateTimeZone($tzName);
            $now = new \DateTime('now', $tz);

            $days = [
                'Sunday' => 'Minggu',
                'Monday' => 'Senin',
                'Tuesday' => 'Selasa',
                'Wednesday' => 'Rabu',
                'Thursday' => 'Kamis',
                'Friday' => 'Jumat',
                'Saturday' => 'Sabtu',
            ];

            $dayEnglish = $now->format('l');
            $dayIndo = $days[$dayEnglish] ?? $dayEnglish;

            return [
                'success' => true,
                'result' => [
                    'datetime' => $now->format('Y-m-d H:i:s'),
                    'date' => $now->format('Y-m-d'),
                    'time' => $now->format('H:i:s'),
                    'day' => $dayIndo,
                    'timezone' => $tzName,
                ],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'result' => null,
                'error' => 'Gagal mendapatkan waktu: ' . $e->getMessage(),
            ];
        }
    }
}
