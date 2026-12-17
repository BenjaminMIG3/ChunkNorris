<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\DocumentIngestClient;
use App\Contracts\DocumentTextExtractor;
use App\Contracts\EmbeddingProvider;
use App\Contracts\TextChunker;
use App\Models\Document;
use RuntimeException;

/**
 * Orchestration backend : extract → chunk → embed → store (ACL user_id).
 * Le pôle IA fournit les ports (ou HTTP OpenAI-compatible).
 */
final class DocumentIngestOrchestrator implements DocumentIngestClient
{
    public function __construct(
        private readonly DocumentTextExtractor $extractor,
        private readonly TextChunker $chunker,
        private readonly EmbeddingProvider $embeddings,
        private readonly ChunkEmbeddingStore $store,
    ) {}

    public function ingest(Document $document): void
    {
        $text = $this->extractor->extract($document);
        $chunks = $this->chunker->chunk($text);
        if ($chunks === []) {
            throw new RuntimeException('empty_chunks');
        }

        $vectors = $this->embeddings->embed(array_column($chunks, 'content'));
        $this->store->replaceDocumentChunks(
            $document->id,
            $document->user_id,
            $chunks,
            $vectors,
        );
    }
}
