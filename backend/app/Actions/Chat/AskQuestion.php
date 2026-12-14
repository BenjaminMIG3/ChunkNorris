<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Contracts\ChatRagClient;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use App\Services\Ai\AiUsageRecorder;
use App\Services\AuditLogger;
use App\Services\Credits\CreditLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class AskQuestion
{
    public function __construct(
        private readonly ChatRagClient $chatRagClient,
        private readonly CreditLedger $creditLedger,
        private readonly AuditLogger $auditLogger,
        private readonly AiUsageRecorder $aiUsageRecorder,
    ) {}

    /**
     * @return array{user_message: Message, assistant_message: Message}
     */
    public function handle(User $user, Conversation $conversation, string $question, ?Request $request = null): array
    {
        if ($user->credit_balance < 1) {
            throw new HttpException(402, 'Crédits insuffisants.');
        }

        try {
            $result = $this->chatRagClient->ask($user, $question);
        } catch (Throwable $e) {
            throw new HttpException(503, 'Service IA temporairement indisponible.');
        }

        return DB::transaction(function () use ($user, $conversation, $question, $result, $request) {
            $userMessage = Message::query()->create([
                'conversation_id' => $conversation->id,
                'role' => 'user',
                'content' => $question,
                'found' => null,
            ]);

            $assistant = Message::query()->create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $result['answer'],
                'found' => $result['found'],
            ]);

            foreach (array_values($result['sources']) as $i => $source) {
                MessageSource::query()->create([
                    'message_id' => $assistant->id,
                    'chunk_id' => $source['chunk_id'] ?? null,
                    'document_id' => $source['document_id'],
                    'document_title' => $source['title'],
                    'excerpt' => $source['excerpt'],
                    'score' => $source['score'] ?? null,
                    'position' => $i,
                ]);
            }

            try {
                $this->creditLedger->apply($user, -1, 'chat_query', null, $assistant->id);
            } catch (RuntimeException) {
                throw new HttpException(402, 'Crédits insuffisants.');
            }

            $inputTokens = max(1, str_word_count($question));
            $outputTokens = max(1, str_word_count($result['answer']));
            $this->aiUsageRecorder->record(
                $user->id,
                'generate',
                $inputTokens,
                $outputTokens,
                null,
                $assistant->id,
                round(($inputTokens + $outputTokens) * 0.01, 4),
            );

            $conversation->touch();

            $this->auditLogger->record($user, 'chat.query', $request, [
                'conversation_id' => $conversation->id,
                'message_id' => $assistant->id,
                'found' => $result['found'],
            ]);

            return [
                'user_message' => $userMessage,
                'assistant_message' => $assistant->load('sources'),
            ];
        });
    }
}
