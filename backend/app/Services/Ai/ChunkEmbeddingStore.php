<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Chunk;
use App\Services\Ai\Support\EmbeddingCodec;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Persistance chunks + vecteurs (MariaDB VECTOR via VEC_FromText, SQLite JSON).
 */
final class ChunkEmbeddingStore
{
    /**
     * @param  list<array{content: string, chunk_index: int, page_number: int|null, token_count: int|null}>  $chunks
     * @param  list<list<float>>  $embeddings
     */
    public function replaceDocumentChunks(int $documentId, int $userId, array $chunks, array $embeddings): void
    {
        if (count($chunks) !== count($embeddings)) {
            throw new \InvalidArgumentException('chunks_embeddings_count_mismatch');
        }

        $dim = max(1, (int) config('chunknorris.embed_dim', 1536));

        DB::transaction(function () use ($documentId, $userId, $chunks, $embeddings, $dim): void {
            Chunk::query()->where('document_id', $documentId)->delete();

            foreach ($chunks as $i => $chunk) {
                $vector = EmbeddingCodec::assertDimension($embeddings[$i], $dim);
                $this->insertChunk($documentId, $userId, $chunk, $vector);
            }
        });
    }

    /**
     * @param  array{content: string, chunk_index: int, page_number: int|null, token_count: int|null}  $chunk
     * @param  list<float>  $vector
     */
    private function insertChunk(int $documentId, int $userId, array $chunk, array $vector): void
    {
        $json = EmbeddingCodec::toJson($vector);
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mariadb', 'mysql'], true)) {
            DB::insert(
                'INSERT INTO chunks (document_id, user_id, chunk_index, content, token_count, page_number, embedding, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, VEC_FromText(?), ?, ?)',
                [
                    $documentId,
                    $userId,
                    $chunk['chunk_index'],
                    $chunk['content'],
                    $chunk['token_count'],
                    $chunk['page_number'],
                    $json,
                    now(),
                    now(),
                ]
            );

            return;
        }

        Chunk::query()->create([
            'document_id' => $documentId,
            'user_id' => $userId,
            'chunk_index' => $chunk['chunk_index'],
            'content' => $chunk['content'],
            'token_count' => $chunk['token_count'],
            'page_number' => $chunk['page_number'],
            'embedding' => $json,
        ]);
    }
}
