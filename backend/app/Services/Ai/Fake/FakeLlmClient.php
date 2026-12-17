<?php

declare(strict_types=1);

namespace App\Services\Ai\Fake;

use App\Contracts\LlmClient;

/**
 * LLM mock : synthétise une réponse à partir des passages, sinon refus ADR-007.
 */
final class FakeLlmClient implements LlmClient
{
    public function generate(string $question, array $passages): array
    {
        if ($passages === []) {
            return [
                'answer' => 'Information introuvable dans vos documents',
                'found' => false,
            ];
        }

        $excerpts = [];
        foreach ($passages as $passage) {
            $excerpts[] = mb_substr((string) ($passage['content'] ?? ''), 0, 240);
        }

        return [
            'answer' => 'D’après vos documents : '.implode(' … ', $excerpts),
            'found' => true,
        ];
    }
}
