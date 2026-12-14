<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Enums\DocumentStatus;
use App\Jobs\ProcessDocumentIngest;
use App\Models\Document;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StoreDocument
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(User $user, UploadedFile $file, ?string $title, ?string $description, ?Request $request = null): Document
    {
        $resolvedTitle = $title !== null && $title !== ''
            ? $title
            : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        $document = DB::transaction(function () use ($user, $file, $resolvedTitle, $description) {
            $safeName = Str::uuid()->toString().'_'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
            $ext = $file->getClientOriginalExtension() ?: 'bin';
            $relative = 'documents/'.$user->id.'/'.$safeName.'.'.$ext;

            $stored = $file->storeAs(
                'documents/'.$user->id,
                $safeName.'.'.$ext,
                'local',
            );

            if ($stored === false) {
                throw new \RuntimeException('storage_failed');
            }

            return Document::query()->create([
                'user_id' => $user->id,
                'title' => $resolvedTitle,
                'description' => $description,
                'original_filename' => $file->getClientOriginalName(),
                'disk_path' => $stored,
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'byte_size' => $file->getSize() ?: 0,
                'status' => DocumentStatus::Pending,
            ]);
        });

        ProcessDocumentIngest::dispatch($document->id);

        $this->auditLogger->record($user, 'document.upload', $request, [
            'document_id' => $document->id,
        ]);

        return $document->refresh();
    }
}
