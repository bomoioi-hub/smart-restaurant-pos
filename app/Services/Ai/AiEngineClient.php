<?php

namespace App\Services\Ai;

use App\Exceptions\AiEngineException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Klien HTTP ke layanan AI lokal (ai-engine). */
class AiEngineClient
{
    public function configured(): bool
    {
        return (bool) config('ai.enabled') && filled(config('ai.key')) && filled(config('ai.url'));
    }

    /** Status layanan; null bila tidak dapat dihubungi. */
    public function health(): ?array
    {
        if (! config('ai.enabled')) {
            return null;
        }
        try {
            $res = Http::timeout(3)->acceptJson()->get(config('ai.url').'/health');

            return $res->successful() ? $res->json() : null;
        } catch (ConnectionException) {
            return null;
        }
    }

    public function forecast(array $payload): array
    {
        if (! $this->configured()) {
            throw new AiEngineException('Layanan AI belum dikonfigurasi (AI_ENGINE_KEY kosong atau AI dinonaktifkan).');
        }
        try {
            $res = Http::timeout(config('ai.timeout'))->acceptJson()
                ->withHeaders(['X-API-Key' => config('ai.key')])
                ->post(config('ai.url').'/v1/forecast', $payload);
        } catch (ConnectionException) {
            throw new AiEngineException('Layanan AI tidak dapat dihubungi. Pastikan ai-engine sudah dijalankan.');
        }
        if ($res->status() === 401) {
            throw new AiEngineException('Kunci API layanan AI tidak cocok. Samakan AI_ENGINE_KEY dengan AI_ENGINE_API_KEY.');
        }
        if (! $res->successful() || ! is_array($res->json('results'))) {
            throw new AiEngineException('Layanan AI mengembalikan galat (HTTP '.$res->status().').');
        }

        return $res->json();
    }
}
