<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\DocumentIngestClient;
use App\Models\Chunk;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Mock d’ingest pour CI / dev sans provider réel.
 */
final class FakeDocumentIngestClient implements DocumentIngestClient
{
    public function ingest(Document $document): void
    {
        if ($document->error_code === 'force_fail') {
            throw new RuntimeException('ingest_forced_failure');
        }

        $path = $document->disk_path;
        if (! Storage::disk('local')->exists($path)) {
            throw new RuntimeException('file_missing');
        }

        $text = Storage::disk('local')->get($path);
        $text = is_string($text) ? trim($text) : '';
        if ($text === '') {
            $text = $document->title;
        }

        Chunk::query()->where('document_id', $document->id)->delete();

        $dim = (int) config('chunknorris.embed_dim', 1536);
        $embedding = json_encode(array_fill(0, min($dim, 8), 0.0), JSON_THROW_ON_ERROR);

        Chunk::query()->create([
            'document_id' => $document->id,
            'user_id' => $document->user_id,
            'chunk_index' => 0,
            'content' => mb_substr($text, 0, 4000),
            'token_count' => str_word_count($text),
            'page_number' => 1,
            'embedding' => $embedding,
        ]);
    }
}
