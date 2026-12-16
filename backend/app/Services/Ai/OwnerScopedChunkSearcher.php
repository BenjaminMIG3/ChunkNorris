<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\DocumentStatus;
use App\Models\Chunk;
use App\Services\Ai\Support\EmbeddingCodec;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retrieval top-K cloisonné owner + docs ready (ADR-001 / ADR-007). Backend-owned.
 */
final class OwnerScopedChunkSearcher
{
    /**
     * @param  list<float>  $queryEmbedding
     * @return list<array{chunk: Chunk, score: float}>
     */
    public function search(int $userId, array $queryEmbedding, int $topK): array
    {
        $topK = max(1, $topK);
        $dim = max(1, (int) config('chunknorris.embed_dim', 1536));
        $queryEmbedding = EmbeddingCodec::assertDimension($queryEmbedding, $dim);
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mariadb', 'mysql'], true)) {
            return $this->searchMariaDb($userId, $queryEmbedding, $topK);
        }

        return $this->searchInPhp($userId, $queryEmbedding, $topK, $dim);
    }

    /**
     * @param  list<float>  $queryEmbedding
     * @return list<array{chunk: Chunk, score: float}>
     */
    private function searchMariaDb(int $userId, array $queryEmbedding, int $topK): array
    {
        $json = EmbeddingCodec::toJson($queryEmbedding);
        $ready = DocumentStatus::Ready->value;

        $rows = DB::select(
            'SELECT c.id,
                    VEC_DISTANCE_COSINE(c.embedding, VEC_FromText(?)) AS distance
               FROM chunks c
               INNER JOIN documents d ON d.id = c.document_id
              WHERE c.user_id = ?
                AND d.status = ?
              ORDER BY distance ASC
              LIMIT ?',
            [$json, $userId, $ready, $topK]
        );

        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn ($row) => (int) $row->id, $rows);
        $chunks = Chunk::query()
            ->whereIn('id', $ids)
            ->with('document:id,title,status')
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($rows as $row) {
            $chunk = $chunks->get((int) $row->id);
            if ($chunk === null) {
                continue;
            }
            $distance = (float) $row->distance;
            $out[] = [
                'chunk' => $chunk,
                'score' => round(max(0.0, 1.0 - $distance), 4),
            ];
        }

        return $out;
    }

    /**
     * @param  list<float>  $queryEmbedding
     * @return list<array{chunk: Chunk, score: float}>
     */
    private function searchInPhp(int $userId, array $queryEmbedding, int $topK, int $dim): array
    {
        $chunks = Chunk::query()
            ->where('user_id', $userId)
            ->whereHas('document', static fn ($q) => $q->where('status', DocumentStatus::Ready))
            ->with('document:id,title,status')
            ->limit(500)
            ->get();

        $scored = [];
        foreach ($chunks as $chunk) {
            try {
                $vector = EmbeddingCodec::fromStored($chunk->embedding, $dim);
            } catch (\Throwable) {
                continue;
            }
            $score = EmbeddingCodec::cosineSimilarity($queryEmbedding, $vector);
            $scored[] = ['chunk' => $chunk, 'score' => round($score, 4)];
        }

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $topK);
    }
}
