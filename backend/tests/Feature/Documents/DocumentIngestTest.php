<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Contracts\DocumentIngestClient;
use App\Enums\DocumentStatus;
use App\Jobs\ProcessDocumentIngest;
use App\Models\Chunk;
use App\Models\Document;
use App\Models\User;
use App\Services\Ai\AiUsageRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DocumentIngestTest extends TestCase
{
    use RefreshDatabase;

    public function test_ingest_job_marks_failed_when_file_missing(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'disk_path' => 'documents/missing.txt',
            'status' => DocumentStatus::Pending,
        ]);

        (new ProcessDocumentIngest($document->id))->handle(
            app(DocumentIngestClient::class),
            app(AiUsageRecorder::class),
        );

        $document->refresh();
        $this->assertSame(DocumentStatus::Failed, $document->status);
        $this->assertSame('ingest_failed', $document->error_code);
    }

    public function test_ingest_job_marks_ready_and_records_ai_usage(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $path = 'documents/ok.txt';
        Storage::disk('local')->put($path, 'Texte pour embeddings fake');

        $document = Document::factory()->for($user)->create([
            'disk_path' => $path,
            'byte_size' => 100,
            'status' => DocumentStatus::Pending,
            'mime_type' => 'text/plain',
            'original_filename' => 'ok.txt',
        ]);

        (new ProcessDocumentIngest($document->id))->handle(
            app(DocumentIngestClient::class),
            app(AiUsageRecorder::class),
        );

        $document->refresh();
        $this->assertSame(DocumentStatus::Ready, $document->status);
        $this->assertDatabaseHas('ai_usage', [
            'user_id' => $user->id,
            'document_id' => $document->id,
            'operation' => 'ingest',
        ]);
        $this->assertSame(1, Chunk::query()->where('document_id', $document->id)->where('user_id', $user->id)->count());
    }

    public function test_ingest_creates_multiple_chunks_for_long_text(): void
    {
        config(['chunknorris.chunking.size' => 40, 'chunknorris.chunking.overlap' => 5]);
        Storage::fake('local');
        $user = User::factory()->create();
        $path = 'documents/long.txt';
        Storage::disk('local')->put($path, str_repeat('Bloc de texte pour chunking. ', 20));

        $document = Document::factory()->for($user)->create([
            'disk_path' => $path,
            'byte_size' => 500,
            'status' => DocumentStatus::Pending,
            'mime_type' => 'text/plain',
            'original_filename' => 'long.txt',
        ]);

        (new ProcessDocumentIngest($document->id))->handle(
            app(DocumentIngestClient::class),
            app(AiUsageRecorder::class),
        );

        $document->refresh();
        $this->assertSame(DocumentStatus::Ready, $document->status);
        $this->assertGreaterThan(1, Chunk::query()->where('document_id', $document->id)->count());
    }
}
