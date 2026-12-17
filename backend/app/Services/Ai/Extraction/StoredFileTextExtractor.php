<?php

declare(strict_types=1);

namespace App\Services\Ai\Extraction;

use App\Contracts\DocumentTextExtractor;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Extraction TXT/plain côté backend. PDF/DOCX → délégué au pôle IA (binder DocumentTextExtractor).
 */
final class StoredFileTextExtractor implements DocumentTextExtractor
{
    private const TEXT_MIMES = [
        'text/plain',
        'text/markdown',
        'text/csv',
        'application/json',
    ];

    public function extract(Document $document): string
    {
        $path = $document->disk_path;
        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            throw new RuntimeException('file_missing');
        }

        $mime = strtolower((string) $document->mime_type);
        $ext = strtolower(pathinfo((string) $document->original_filename, PATHINFO_EXTENSION));

        if ($this->isPlainText($mime, $ext)) {
            $raw = Storage::disk('local')->get($path);
            $text = is_string($raw) ? trim($raw) : '';
            if ($text === '') {
                throw new RuntimeException('empty_document');
            }

            return $text;
        }

        throw new RuntimeException('rich_extract_not_implemented');
    }

    private function isPlainText(string $mime, string $ext): bool
    {
        if (in_array($mime, self::TEXT_MIMES, true) || str_starts_with($mime, 'text/')) {
            return true;
        }

        return in_array($ext, ['txt', 'md', 'csv', 'json'], true);
    }
}
