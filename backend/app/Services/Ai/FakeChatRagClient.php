<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\ChatRagClient;
use App\Enums\DocumentStatus;
use App\Models\Chunk;
use App\Models\User;

/**
 * Retrieval mock : matching lexical simple sur chunks owner + docs ready.
 */
final class FakeChatRagClient implements ChatRagClient
{
    public function ask(User $user, string $question): array
    {
        $needle = mb_strtolower(trim($question));
        $topK = max(1, (int) config('chunknorris.rag_top_k', 5));

        $chunks = Chunk::query()
            ->where('user_id', $user->id)
            ->whereHas('document', static fn ($q) => $q->where('status', DocumentStatus::Ready))
            ->with('document:id,title,status')
            ->limit(100)
            ->get();

        $scored = [];
        foreach ($chunks as $chunk) {
            $hay = mb_strtolower($chunk->content);
            if ($needle === '') {
                continue;
            }
            if (! str_contains($hay, $needle) && ! $this->sharesToken($hay, $needle)) {
                continue;
            }
            $scored[] = [
                'chunk' => $chunk,
                'score' => similar_text($needle, $hay) / max(1, mb_strlen($hay)),
            ];
        }

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, $topK);

        if ($scored === []) {
            return [
                'answer' => 'Information introuvable dans vos documents',
                'found' => false,
                'sources' => [],
            ];
        }

        $sources = [];
        $excerpts = [];
        foreach ($scored as $i => $row) {
            /** @var Chunk $chunk */
            $chunk = $row['chunk'];
            $excerpt = mb_substr($chunk->content, 0, 240);
            $excerpts[] = $excerpt;
            $sources[] = [
                'document_id' => $chunk->document_id,
                'chunk_id' => $chunk->id,
                'title' => $chunk->document?->title ?? 'Document',
                'excerpt' => $excerpt,
                'score' => round((float) $row['score'], 4),
            ];
        }

        return [
            'answer' => 'D’après vos documents : '.implode(' … ', $excerpts),
            'found' => true,
            'sources' => $sources,
        ];
    }

    private function sharesToken(string $hay, string $needle): bool
    {
        foreach (preg_split('/\s+/u', $needle) ?: [] as $token) {
            if (mb_strlen($token) >= 3 && str_contains($hay, $token)) {
                return true;
            }
        }

        return false;
    }
}
