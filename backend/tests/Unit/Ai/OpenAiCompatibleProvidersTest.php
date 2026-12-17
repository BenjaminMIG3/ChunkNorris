<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Services\Ai\Http\OpenAiCompatibleEmbeddingProvider;
use App\Services\Ai\Http\OpenAiCompatibleLlmClient;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OpenAiCompatibleProvidersTest extends TestCase
{
    #[Test]
    public function embedding_provider_maps_openai_response(): void
    {
        config([
            'chunknorris.embed_dim' => 3,
            'chunknorris.embed.api_url' => 'https://example.test/v1',
            'chunknorris.embed.api_key' => 'sk-test',
            'chunknorris.embed.model' => 'text-embedding-3-small',
        ]);

        Http::fake([
            'https://example.test/v1/embeddings' => Http::response([
                'data' => [
                    ['index' => 0, 'embedding' => [0.1, 0.2, 0.3]],
                ],
            ], 200),
        ]);

        $vectors = (new OpenAiCompatibleEmbeddingProvider)->embed(['hello']);

        $this->assertSame([[0.1, 0.2, 0.3]], $vectors);
    }

    #[Test]
    public function llm_client_returns_not_found_without_passages(): void
    {
        $result = (new OpenAiCompatibleLlmClient)->generate('q', []);

        $this->assertFalse($result['found']);
        $this->assertSame('Information introuvable dans vos documents', $result['answer']);
    }

    #[Test]
    public function llm_client_parses_chat_completion(): void
    {
        config([
            'chunknorris.llm.api_url' => 'https://example.test/v1',
            'chunknorris.llm.api_key' => 'sk-test',
            'chunknorris.llm.model' => 'gpt-4o-mini',
        ]);

        Http::fake([
            'https://example.test/v1/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Réponse sourcée.']],
                ],
            ], 200),
        ]);

        $result = (new OpenAiCompatibleLlmClient)->generate('q', [
            ['title' => 'Doc', 'content' => 'Passage'],
        ]);

        $this->assertTrue($result['found']);
        $this->assertSame('Réponse sourcée.', $result['answer']);
    }
}
