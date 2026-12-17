<?php

declare(strict_types=1);

namespace App\Services\Ai\Fake;

use App\Contracts\DocumentTextExtractor;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * CI / fake : lit le fichier comme texte (y compris PDF/DOCX factices des tests).
 */
final class FakeDocumentTextExtractor implements DocumentTextExtractor
{
    public function extract(Document $document): string
    {
        if ($document->error_code === 'force_fail') {
            throw new RuntimeException('ingest_forced_failure');
        }

        $path = $document->disk_path;
        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            throw new RuntimeException('file_missing');
        }

        $raw = Storage::disk('local')->get($path);
        $text = is_string($raw) ? trim($raw) : '';

        return $text !== '' ? $text : (string) $document->title;
    }
}
