<?php

declare(strict_types=1);

namespace App\Services\Ai\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Normalise / sérialise les vecteurs (SQLite JSON vs MariaDB VEC_FromText).
 */
final class EmbeddingCodec
{
    /**
     * @param  list<float|int>  $vector
     * @return list<float>
     */
    public static function assertDimension(array $vector, int $dim): array
    {
        if (count($vector) !== $dim) {
            throw new InvalidArgumentException("embedding_dim_mismatch expected={$dim} got=".count($vector));
        }

        $out = [];
        foreach ($vector as $v) {
            if (! is_numeric($v)) {
                throw new InvalidArgumentException('embedding_non_numeric');
            }
            $out[] = (float) $v;
        }

        return $out;
    }

    /**
     * @param  list<float>  $vector
     */
    public static function toJson(array $vector): string
    {
        try {
            return json_encode(array_values($vector), JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RuntimeException('embedding_json_encode', 0, $e);
        }
    }

    /**
     * @return list<float>
     */
    public static function fromStored(mixed $stored, int $dim): array
    {
        if (is_array($stored)) {
            return self::assertDimension($stored, $dim);
        }

        if (! is_string($stored) || $stored === '') {
            throw new RuntimeException('embedding_empty');
        }

        // MariaDB peut renvoyer du binaire ; en SQLite c’est du JSON.
        if ($stored[0] === '[') {
            try {
                /** @var mixed $decoded */
                $decoded = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new RuntimeException('embedding_json_decode', 0, $e);
            }
            if (! is_array($decoded)) {
                throw new RuntimeException('embedding_invalid');
            }

            return self::assertDimension($decoded, $dim);
        }

        throw new RuntimeException('embedding_binary_unsupported_in_php_search');
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function cosineSimilarity(array $a, array $b): float
    {
        $n = count($a);
        if ($n === 0 || $n !== count($b)) {
            return 0.0;
        }

        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }

        if ($na <= 0.0 || $nb <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($na) * sqrt($nb));
    }
}
