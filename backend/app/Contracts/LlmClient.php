<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Port génération LLM (pôle IA). Ne reçoit que les passages retenus (ADR-007).
 */
interface LlmClient
{
    /**
     * @param  list<array{content: string, title?: string}>  $passages
     * @return array{answer: string, found: bool}
     */
    public function generate(string $question, array $passages): array;
}
