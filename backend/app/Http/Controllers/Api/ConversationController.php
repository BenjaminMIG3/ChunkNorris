<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Chat\AskQuestion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreConversationRequest;
use App\Http\Requests\Chat\StoreMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ConversationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Conversation::class);

        /** @var User $user */
        $user = $request->user();

        $conversations = Conversation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at')
            ->paginate(20);

        return ConversationResource::collection($conversations);
    }

    public function store(StoreConversationRequest $request): JsonResponse
    {
        $this->authorize('create', Conversation::class);

        /** @var User $user */
        $user = $request->user();

        $conversation = Conversation::query()->create([
            'user_id' => $user->id,
            'title' => $request->input('title'),
        ]);

        return (new ConversationResource($conversation))
            ->response()
            ->setStatusCode(201);
    }

    public function messages(Request $request, Conversation $conversation): AnonymousResourceCollection
    {
        $this->authorize('view', $conversation);

        $messages = $conversation->messages()
            ->with('sources')
            ->orderBy('created_at')
            ->paginate(50);

        return MessageResource::collection($messages);
    }

    public function storeMessage(
        StoreMessageRequest $request,
        Conversation $conversation,
        AskQuestion $askQuestion,
    ): JsonResponse {
        $this->authorize('postMessage', $conversation);

        /** @var User $user */
        $user = $request->user();

        $result = $askQuestion->handle(
            $user,
            $conversation,
            $request->string('content')->toString(),
            $request,
        );

        $assistant = $result['assistant_message'];

        return response()->json([
            'answer' => $assistant->content,
            'found' => (bool) $assistant->found,
            'sources' => $assistant->sources->map(static fn ($s) => [
                'document_id' => $s->document_id,
                'chunk_id' => $s->chunk_id,
                'title' => $s->document_title,
                'excerpt' => $s->excerpt,
            ])->values()->all(),
            'message' => new MessageResource($assistant),
        ], 201);
    }
}
