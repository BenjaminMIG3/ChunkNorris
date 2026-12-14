<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Models\Chunk;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ChatRagTest extends TestCase
{
    use RefreshDatabase;

    public function test_question_with_matching_chunk_returns_sources(): void
    {
        $user = User::factory()->create(['credit_balance' => 10]);
        $doc = Document::factory()->for($user)->ready()->create(['title' => 'Politique RH']);
        Chunk::query()->create([
            'document_id' => $doc->id,
            'user_id' => $user->id,
            'chunk_index' => 0,
            'content' => 'Le congé parental est de 12 semaines.',
            'embedding' => '[0,0,0]',
        ]);

        Sanctum::actingAs($user);

        $conversation = $this->postJson('/api/conversations', ['title' => 'RH'])
            ->assertCreated()
            ->json('id');

        $this->postJson('/api/conversations/'.$conversation.'/messages', [
            'content' => 'congé parental',
        ])->assertCreated()
            ->assertJsonPath('found', true)
            ->assertJsonStructure(['answer', 'sources' => [['document_id', 'chunk_id', 'title', 'excerpt']]]);
    }

    public function test_question_without_info_returns_found_false(): void
    {
        $user = User::factory()->create(['credit_balance' => 10]);
        $doc = Document::factory()->for($user)->ready()->create();
        Chunk::query()->create([
            'document_id' => $doc->id,
            'user_id' => $user->id,
            'chunk_index' => 0,
            'content' => 'Uniquement des informations sur les tickets restaurant.',
            'embedding' => '[0,0,0]',
        ]);

        Sanctum::actingAs($user);
        $conversationId = Conversation::query()->create(['user_id' => $user->id, 'title' => 'Q'])->id;

        $this->postJson('/api/conversations/'.$conversationId.'/messages', [
            'content' => 'politique spatiale martienne',
        ])->assertCreated()
            ->assertJsonPath('found', false)
            ->assertJsonPath('answer', 'Information introuvable dans vos documents')
            ->assertJsonPath('sources', []);
    }

    public function test_cannot_read_other_user_conversation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $conversation = Conversation::query()->create(['user_id' => $owner->id]);

        Sanctum::actingAs($other);
        $this->getJson('/api/conversations/'.$conversation->id.'/messages')->assertForbidden();
    }

    public function test_question_refused_when_credits_insufficient(): void
    {
        $user = User::factory()->create(['credit_balance' => 0]);
        $conversation = Conversation::query()->create(['user_id' => $user->id, 'title' => 'Q']);

        Sanctum::actingAs($user);
        $this->postJson('/api/conversations/'.$conversation->id.'/messages', [
            'content' => 'une question',
        ])->assertStatus(402)
            ->assertJsonPath('message', 'Crédits insuffisants.');

        $this->assertSame(0, $user->fresh()->credit_balance);
    }

    public function test_question_debits_one_credit(): void
    {
        $user = User::factory()->create(['credit_balance' => 3]);
        $doc = Document::factory()->for($user)->ready()->create(['title' => 'Doc']);
        Chunk::query()->create([
            'document_id' => $doc->id,
            'user_id' => $user->id,
            'chunk_index' => 0,
            'content' => 'Texte utile pour la question.',
            'embedding' => '[0,0,0]',
        ]);

        Sanctum::actingAs($user);
        $conversationId = Conversation::query()->create(['user_id' => $user->id, 'title' => 'Q'])->id;

        $this->postJson('/api/conversations/'.$conversationId.'/messages', [
            'content' => 'question',
        ])->assertCreated();

        $this->assertSame(2, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('credit_ledger', [
            'user_id' => $user->id,
            'delta' => -1,
            'reason' => 'chat_query',
            'balance_after' => 2,
        ]);
    }
}
