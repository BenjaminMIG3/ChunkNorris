<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Services\Ai\Chunking\OverlappingTextChunker;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OverlappingTextChunkerTest extends TestCase
{
    #[Test]
    public function it_returns_single_chunk_for_short_text(): void
    {
        $chunks = (new OverlappingTextChunker(100, 20))->chunk('Bonjour monde');

        $this->assertCount(1, $chunks);
        $this->assertSame(0, $chunks[0]['chunk_index']);
        $this->assertSame('Bonjour monde', $chunks[0]['content']);
    }

    #[Test]
    public function it_splits_long_text_with_overlap(): void
    {
        $text = str_repeat('abcdefghij', 5); // 50 chars
        $chunks = (new OverlappingTextChunker(20, 5))->chunk($text);

        $this->assertGreaterThan(1, count($chunks));
        $this->assertSame(0, $chunks[0]['chunk_index']);
        $this->assertSame(1, $chunks[1]['chunk_index']);
    }
}
