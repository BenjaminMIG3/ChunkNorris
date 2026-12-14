<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Models\Document;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class DeleteDocument
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(User $user, Document $document, ?Request $request = null): void
    {
        DB::transaction(function () use ($document) {
            $path = $document->disk_path;
            $document->chunks()->delete();
            $document->delete();

            if ($path !== '' && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        });

        $this->auditLogger->record($user, 'document.delete', $request, [
            'document_id' => $document->id,
        ]);
    }
}
