<?php

declare(strict_types=1);

namespace App\Services\Ai\Fake;

use App\Contracts\EmbeddingProvider;

/**
 * Embeddings déterministes sans réseau (CI). Tokens partagés → vecteurs proches.
 */
final class FakeEmbeddingProvider implements EmbeddingProvider
{
    public function embed(array $texts): array
    {
        $dim = max(1, (int) config('chunknorris.embed_dim', 1536));

        return array_map(fn (string $text): array => $this->vectorize($text, $dim), array_values($texts));
    }

    /**
     * @return list<float>
     */
    private function vectorize(string $text, int $dim): array
    {
        $vector = array_fill(0, $dim, 0.0);
        $tokens = preg_split('/\s+/u', mb_strtolower(trim($text))) ?: [];

        $stop = ['des', 'les', 'une', 'des', 'sur', 'pour', 'dans', 'avec', 'est', 'que', 'qui', 'aux', 'par'];
        foreach ($tokens as $token) {
            if ($token === '' || mb_strlen($token) < 4 || in_array($token, $stop, true)) {
                continue;
            }
            // Plusieurs buckets / token pour limiter les collisions crc32.
            $h1 = crc32('a'.$token) % $dim;
            $h2 = crc32('b'.$token) % $dim;
            $h3 = crc32('c'.$token) % $dim;
            $vector[$h1] += 1.0;
            $vector[$h2] += 0.7;
            $vector[$h3] += 0.4;
        }

        $norm = 0.0;
        foreach ($vector as $v) {
            $norm += $v * $v;
        }
        if ($norm > 0.0) {
            $norm = sqrt($norm);
            for ($i = 0; $i < $dim; $i++) {
                $vector[$i] /= $norm;
            }
        }

        return $vector;
    }
}
