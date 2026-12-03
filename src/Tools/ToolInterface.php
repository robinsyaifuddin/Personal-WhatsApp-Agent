<?php

namespace ROBSCORS\Tools;

/**
 * Interface Tool
 * Kontrak standar untuk semua tools yang dapat dipanggil oleh Agent
 */
interface ToolInterface
{
    /**
     * Nama unik tool (misal: get_current_time, save_memory)
     */
    public function getName(): string;

    /**
     * Deskripsi fungsi dan kegunaan tool untuk dipahami oleh Agent
     */
    public function getDescription(): string;

    /**
     * Schema parameter tool dalam format array/JSON-schema
     */
    public function getParametersSchema(): array;

    /**
     * Eksekusi tool dengan parameter yang divalidasi
     *
     * @param array $params Parameter input dari Agent
     * @return array Hasil eksekusi ['success' => bool, 'result' => mixed, 'error' => ?string]
     */
    public function execute(array $params): array;
}
