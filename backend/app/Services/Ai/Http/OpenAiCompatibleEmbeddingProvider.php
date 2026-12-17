<?php

declare(strict_types=1);

namespace App\Services\Ai\Http;

use App\Contracts\EmbeddingProvider;
use App\Services\Ai\Support\EmbeddingCodec;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Client embeddings compatible OpenAI (Scaleway, OpenRouter, OpenAI, LiteLLM…).
 * Config : EMBED_API_URL, EMBED_API_KEY, EMBED_MODEL, EMBED_DIM.
 */
final class OpenAiCompatibleEmbeddingProvider implements EmbeddingProvider
{
    public function embed(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        $url = $this->endpoint();
        $key = (string) config('chunknorris.embed.api_key');
        $model = (string) config('chunknorris.embed.model');
        $dim = max(1, (int) config('chunknorris.embed_dim', 1536));

        if ($key === '' || $this->isPlaceholder($key) || $model === '' || $this->isPlaceholder($model)) {
            throw new RuntimeException('embed_config_incomplete');
        }

        $response = Http::withToken($key)
            ->acceptJson()
            ->timeout(60)
            ->post($url, [
                'model' => $model,
                'input' => count($texts) === 1 ? $texts[0] : array_values($texts),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('embed_http_'.$response->status());
        }

        $data = $response->json('data');
        if (! is_array($data) || $data === []) {
            throw new RuntimeException('embed_response_invalid');
        }

        usort($data, static fn ($a, $b) => ((int) ($a['index'] ?? 0)) <=> ((int) ($b['index'] ?? 0)));

        $vectors = [];
        foreach ($data as $row) {
            $embedding = $row['embedding'] ?? null;
            if (! is_array($embedding)) {
                throw new RuntimeException('embed_row_invalid');
            }
            $vectors[] = EmbeddingCodec::assertDimension($embedding, $dim);
        }

        if (count($vectors) !== count($texts)) {
            throw new RuntimeException('embed_count_mismatch');
        }

        return $vectors;
    }

    private function endpoint(): string
    {
        $base = rtrim((string) config('chunknorris.embed.api_url'), '/');
        if ($base === '' || $this->isPlaceholder($base)) {
            throw new RuntimeException('embed_api_url_missing');
        }

        if (str_ends_with($base, '/embeddings')) {
            return $base;
        }

        return $base.'/embeddings';
    }

    private function isPlaceholder(string $value): bool
    {
        return in_array(strtoupper($value), ['CHANGE_ME', 'NULL', 'TODO'], true);
    }
}
