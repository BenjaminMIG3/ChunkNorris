<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->id,
            'role' => $this->role,
            'content' => $this->content,
            'found' => $this->found,
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($this->relationLoaded('sources')) {
            $payload['sources'] = $this->sources->map(static fn ($s) => [
                'document_id' => $s->document_id,
                'chunk_id' => $s->chunk_id,
                'title' => $s->document_title,
                'excerpt' => $s->excerpt,
                'score' => $s->score,
            ])->values()->all();
        }

        return $payload;
    }
}
