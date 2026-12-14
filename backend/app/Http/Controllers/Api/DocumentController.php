<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Documents\DeleteDocument;
use App\Actions\Documents\StoreDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\StoreDocumentRequest;
use App\Http\Requests\Documents\UpdateDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Document::class);

        /** @var User $user */
        $user = $request->user();

        $documents = Document::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return DocumentResource::collection($documents);
    }

    public function store(StoreDocumentRequest $request, StoreDocument $storeDocument): JsonResponse
    {
        $this->authorize('create', Document::class);

        /** @var User $user */
        $user = $request->user();

        $document = $storeDocument->handle(
            $user,
            $request->file('file'),
            $request->input('title'),
            $request->input('description'),
            $request,
        );

        return (new DocumentResource($document))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Document $document): DocumentResource
    {
        $this->authorize('view', $document);

        return new DocumentResource($document);
    }

    public function update(UpdateDocumentRequest $request, Document $document): DocumentResource
    {
        $this->authorize('update', $document);

        $document->fill($request->safe()->only(['title', 'description']));
        $document->save();

        return new DocumentResource($document->refresh());
    }

    public function destroy(Request $request, Document $document, DeleteDocument $deleteDocument): Response
    {
        $this->authorize('delete', $document);

        /** @var User $user */
        $user = $request->user();
        $deleteDocument->handle($user, $document, $request);

        return response()->noContent();
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        $this->authorize('download', $document);

        abort_unless(Storage::disk('local')->exists($document->disk_path), 404);

        return Storage::disk('local')->download(
            $document->disk_path,
            $document->original_filename,
        );
    }
}
