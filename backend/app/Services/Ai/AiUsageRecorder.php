<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiUsage;

final class AiUsageRecorder
{
    public function record(
        ?int $userId,
        string $operation,
        int $inputTokens,
        int $outputTokens = 0,
        ?int $documentId = null,
        ?int $messageId = null,
        float $estimatedCostCents = 0.0,
    ): AiUsage {
        $provider = $operation === 'ingest'
            ? (string) env('EMBED_PROVIDER', 'fake')
            : (string) env('LLM_PROVIDER', 'fake');
        $model = $operation === 'ingest'
            ? (string) env('EMBED_MODEL', 'fake-embed')
            : (string) env('LLM_MODEL', 'fake-llm');

        return AiUsage::query()->create([
            'user_id' => $userId,
            'operation' => $operation,
            'provider' => $provider !== '' ? $provider : 'fake',
            'model' => $model !== '' ? $model : 'fake',
            'input_tokens' => max(0, $inputTokens),
            'output_tokens' => max(0, $outputTokens),
            'estimated_cost_cents' => $estimatedCostCents,
            'document_id' => $documentId,
            'message_id' => $messageId,
            'created_at' => now(),
        ]);
    }
}
