<?php

declare(strict_types=1);

namespace App\Services\Ai\Http;

use App\Contracts\LlmClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Client chat completions compatible OpenAI. Config : LLM_API_URL, LLM_API_KEY, LLM_MODEL.
 * Prompt strict ADR-007 : passages fournis uniquement ; refus si hors contexte.
 */
final class OpenAiCompatibleLlmClient implements LlmClient
{
    public function generate(string $question, array $passages): array
    {
        if ($passages === []) {
            return [
                'answer' => 'Information introuvable dans vos documents',
                'found' => false,
            ];
        }

        $url = $this->endpoint();
        $key = (string) config('chunknorris.llm.api_key');
        $model = (string) config('chunknorris.llm.model');

        if ($key === '' || $this->isPlaceholder($key) || $model === '' || $this->isPlaceholder($model)) {
            throw new RuntimeException('llm_config_incomplete');
        }

        $context = '';
        foreach ($passages as $i => $passage) {
            $title = (string) ($passage['title'] ?? 'Document');
            $content = (string) ($passage['content'] ?? '');
            $context .= '['.($i + 1)."] {$title}\n{$content}\n\n";
        }

        $system = 'Tu es l’assistant ChunkNorris. Tu réponds uniquement à partir des passages fournis. '
            .'Si l’information n’y figure pas, réponds exactement : Information introuvable dans vos documents. '
            .'N’invente rien. Cite brièvement les faits des passages.';

        $response = Http::withToken($key)
            ->acceptJson()
            ->timeout(90)
            ->post($url, [
                'model' => $model,
                'temperature' => 0.1,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => "Passages :\n{$context}\nQuestion : {$question}"],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('llm_http_'.$response->status());
        }

        $answer = trim((string) $response->json('choices.0.message.content'));
        if ($answer === '') {
            throw new RuntimeException('llm_empty_answer');
        }

        $notFound = mb_stripos($answer, 'Information introuvable dans vos documents') !== false;

        return [
            'answer' => $answer,
            'found' => ! $notFound,
        ];
    }

    private function endpoint(): string
    {
        $base = rtrim((string) config('chunknorris.llm.api_url'), '/');
        if ($base === '' || $this->isPlaceholder($base)) {
            throw new RuntimeException('llm_api_url_missing');
        }

        if (str_ends_with($base, '/chat/completions')) {
            return $base;
        }

        return $base.'/chat/completions';
    }

    private function isPlaceholder(string $value): bool
    {
        return in_array(strtoupper($value), ['CHANGE_ME', 'NULL', 'TODO'], true);
    }
}
