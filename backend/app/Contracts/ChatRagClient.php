<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

interface ChatRagClient
{
    /**
     * @return array{
     *     answer: string,
     *     found: bool,
     *     sources: list<array{document_id: int, chunk_id: int|null, title: string, excerpt: string, score?: float|null}>
     * }
     */
    public function ask(User $user, string $question): array;
}
