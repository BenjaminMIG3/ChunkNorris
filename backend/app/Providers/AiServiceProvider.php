<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ChatRagClient;
use App\Contracts\DocumentIngestClient;
use App\Contracts\DocumentTextExtractor;
use App\Contracts\EmbeddingProvider;
use App\Contracts\LlmClient;
use App\Contracts\TextChunker;
use App\Services\Ai\ChatRagOrchestrator;
use App\Services\Ai\Chunking\OverlappingTextChunker;
use App\Services\Ai\DocumentIngestOrchestrator;
use App\Services\Ai\Extraction\StoredFileTextExtractor;
use App\Services\Ai\Fake\FakeDocumentTextExtractor;
use App\Services\Ai\Fake\FakeEmbeddingProvider;
use App\Services\Ai\Fake\FakeLlmClient;
use App\Services\Ai\Http\OpenAiCompatibleEmbeddingProvider;
use App\Services\Ai\Http\OpenAiCompatibleLlmClient;
use Illuminate\Support\ServiceProvider;

/**
 * Branchements IA : orchestration backend + ports interchangeables (ADR-002).
 *
 * AI_DRIVER=fake → CI / sans clés
 * AI_DRIVER=http → EMBED_* + LLM_* OpenAI-compatible
 *
 * Pôle IA : remplacer DocumentTextExtractor (PDF/DOCX), TextChunker, EmbeddingProvider, LlmClient.
 */
final class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $driver = strtolower((string) config('chunknorris.ai.driver', 'fake'));

        $this->app->singleton(TextChunker::class, OverlappingTextChunker::class);
        $this->app->singleton(DocumentIngestClient::class, DocumentIngestOrchestrator::class);
        $this->app->singleton(ChatRagClient::class, ChatRagOrchestrator::class);

        if ($driver === 'http') {
            $this->app->singleton(EmbeddingProvider::class, OpenAiCompatibleEmbeddingProvider::class);
            $this->app->singleton(LlmClient::class, OpenAiCompatibleLlmClient::class);
            $this->app->singleton(DocumentTextExtractor::class, StoredFileTextExtractor::class);

            return;
        }

        $this->app->singleton(EmbeddingProvider::class, FakeEmbeddingProvider::class);
        $this->app->singleton(LlmClient::class, FakeLlmClient::class);
        $this->app->singleton(DocumentTextExtractor::class, FakeDocumentTextExtractor::class);
    }
}
