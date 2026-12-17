<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\ChatRagClient;
use App\Contracts\EmbeddingProvider;
use App\Contracts\LlmClient;
use App\Models\Chunk;
use App\Models\User;

/**
 * Orchestration backend : embed question → top-K owner → LLM (passages seuls).
 */
final class ChatRagOrchestrator implements ChatRagClient
{
    public function __construct(
        private readonly EmbeddingProvider $embeddings,
        private readonly OwnerScopedChunkSearcher $searcher,
        private readonly LlmClient $llm,
    ) {}

    public function ask(User $user, string $question): array
    {
        $topK = max(1, (int) config('chunknorris.rag_top_k', 5));
        $minScore = (float) config('chunknorris.rag_min_score', 0.15);

        [$queryVector] = $this->embeddings->embed([trim($question)]);
        $hits = $this->searcher->search($user->id, $queryVector, $topK);

        $passages = [];
        $sources = [];
        foreach ($hits as $hit) {
            if ($hit['score'] < $minScore) {
                continue;
            }
            /** @var Chunk $chunk */
            $chunk = $hit['chunk'];
            $excerpt = mb_substr($chunk->content, 0, 240);
            $title = $chunk->document?->title ?? 'Document';
            $passages[] = [
                'content' => $chunk->content,
                'title' => $title,
            ];
            $sources[] = [
                'document_id' => $chunk->document_id,
                'chunk_id' => $chunk->id,
                'title' => $title,
                'excerpt' => $excerpt,
                'score' => $hit['score'],
            ];
        }

        $generated = $this->llm->generate($question, $passages);

        if (! $generated['found']) {
            return [
                'answer' => 'Information introuvable dans vos documents',
                'found' => false,
                'sources' => [],
            ];
        }

        return [
            'answer' => $generated['answer'],
            'found' => true,
            'sources' => $sources,
        ];
    }
}
