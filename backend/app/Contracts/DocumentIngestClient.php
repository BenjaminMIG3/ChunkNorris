<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Document;

interface DocumentIngestClient
{
    /**
     * Ingestion extract → chunk → embed → store (owner-scoped).
     *
     * @throws \RuntimeException on failure
     */
    public function ingest(Document $document): void;
}
