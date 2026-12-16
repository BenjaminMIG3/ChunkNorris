<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Port découpage (pôle IA peut remplacer l’implémentation par défaut).
 */
interface TextChunker
{
    /**
     * @return list<array{content: string, chunk_index: int, page_number: int|null, token_count: int|null}>
     */
    public function chunk(string $text): array;
}
