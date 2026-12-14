<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\DocumentIngestClient;
use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Services\Ai\AiUsageRecorder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessDocumentIngest implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $documentId) {}

    public function handle(DocumentIngestClient $ingestClient, AiUsageRecorder $aiUsageRecorder): void
    {
        $document = Document::query()->find($this->documentId);
        if ($document === null) {
            return;
        }

        $document->forceFill([
            'status' => DocumentStatus::Processing,
            'error_code' => null,
        ])->save();

        try {
            $ingestClient->ingest($document);

            $document->forceFill([
                'status' => DocumentStatus::Ready,
                'processed_at' => now(),
                'error_code' => null,
            ])->save();

            $tokens = max(1, (int) ceil($document->byte_size / 4));
            $aiUsageRecorder->record(
                $document->user_id,
                'ingest',
                $tokens,
                0,
                $document->id,
                null,
                round($tokens * 0.005, 4),
            );
        } catch (Throwable $e) {
            Log::error('document_ingest_failed', [
                'document_id' => $document->id,
                'user_id' => $document->user_id,
                'error' => $e->getMessage(),
            ]);

            $document->forceFill([
                'status' => DocumentStatus::Failed,
                'error_code' => 'ingest_failed',
                'processed_at' => null,
            ])->save();
        }
    }
}
