<?php

namespace App\Services\Ai\Cloud;

use App\Exceptions\AiEngineException;

/**
 * Kontrak penyedia AI cloud. Menambah penyedia baru cukup dengan membuat kelas
 * yang mengimplementasikan antarmuka ini lalu mendaftarkannya di CloudInsightService.
 */
interface CloudAiDriver
{
    public function name(): string;

    /** @throws AiEngineException bila gagal (jaringan, kunci, kuota, format). */
    public function complete(string $system, string $prompt, int $maxTokens): CloudReply;
}
