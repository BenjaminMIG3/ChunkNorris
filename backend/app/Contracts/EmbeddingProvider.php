<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Port embeddings (pôle IA). Dimensione = config('chunknorris.embed_dim').
 */
interface EmbeddingProvider
{
    /**
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function embed(array $texts): array;
}
