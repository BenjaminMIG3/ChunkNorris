<?php

declare(strict_types=1);

namespace App\Services\Ai\Chunking;

use App\Contracts\TextChunker;

/**
 * Chunking par défaut (taille / overlap). Le pôle IA peut binder une autre implémentation.
 */
final class OverlappingTextChunker implements TextChunker
{
    public function __construct(
        private readonly ?int $size = null,
        private readonly ?int $overlap = null,
    ) {}

    public function chunk(string $text): array
    {
        $normalized = trim(preg_replace("/\r\n?/", "\n", $text) ?? $text);
        if ($normalized === '') {
            return [];
        }

        $size = max(64, $this->size ?? (int) config('chunknorris.chunking.size', 800));
        $overlap = max(0, min($size - 1, $this->overlap ?? (int) config('chunknorris.chunking.overlap', 100)));

        // Tests unitaires peuvent injecter une taille < 64.
        if ($this->size !== null) {
            $size = max(8, $this->size);
            $overlap = max(0, min($size - 1, $this->overlap ?? 0));
        }

        if (mb_strlen($normalized) <= $size) {
            return [[
                'content' => $normalized,
                'chunk_index' => 0,
                'page_number' => 1,
                'token_count' => str_word_count($normalized),
            ]];
        }

        $chunks = [];
        $index = 0;
        $offset = 0;
        $length = mb_strlen($normalized);

        while ($offset < $length) {
            $piece = trim(mb_substr($normalized, $offset, $size));
            if ($piece !== '') {
                $chunks[] = [
                    'content' => $piece,
                    'chunk_index' => $index,
                    'page_number' => 1,
                    'token_count' => str_word_count($piece),
                ];
                $index++;
            }

            if ($offset + $size >= $length) {
                break;
            }
            $offset += $size - $overlap;
        }

        return $chunks;
    }
}
