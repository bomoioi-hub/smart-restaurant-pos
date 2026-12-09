<?php

namespace App\Services\Ai\Cloud;

use App\Exceptions\AiEngineException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Driver Claude (Anthropic Messages API). */
class AnthropicDriver implements CloudAiDriver
{
    public const API_VERSION = '2023-06-01';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl,
        private readonly int $timeout,
    ) {}

    public function name(): string
    {
        return 'anthropic';
    }

    public function complete(string $system, string $prompt, int $maxTokens): CloudReply
    {
        try {
            $res = Http::timeout($this->timeout)->acceptJson()
                ->withHeaders(['x-api-key' => $this->apiKey, 'anthropic-version' => self::API_VERSION])
                ->post($this->baseUrl.'/v1/messages', [
                    'model' => $this->model,
                    'max_tokens' => $maxTokens,
                    'system' => $system,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ]);
        } catch (ConnectionException) {
            throw new AiEngineException('Penyedia AI cloud tidak dapat dihubungi (periksa koneksi internet).');
        }

        if (in_array($res->status(), [401, 403], true)) {
            throw new AiEngineException('API key AI cloud ditolak penyedia. Periksa AI_CLOUD_API_KEY.');
        }
        if ($res->status() === 429) {
            throw new AiEngineException('Kuota atau batas laju penyedia AI cloud tercapai. Coba lagi nanti.');
        }
        if (! $res->successful()) {
            throw new AiEngineException('Penyedia AI cloud mengembalikan galat (HTTP '.$res->status().').');
        }

        // Respons dapat berisi beberapa blok (mis. blok penalaran); hanya blok teks yang dipakai.
        $text = collect($res->json('content') ?? [])
            ->where('type', 'text')->pluck('text')->filter(fn ($t) => is_string($t))->implode("\n\n");
        if (trim($text) === '') {
            throw new AiEngineException('Penyedia AI cloud tidak mengembalikan teks.');
        }

        return new CloudReply(
            text: trim($text),
            model: (string) ($res->json('model') ?? $this->model),
            inputTokens: $res->json('usage.input_tokens'),
            outputTokens: $res->json('usage.output_tokens'),
        );
    }
}
