<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Document;

/**
 * Port extraction texte (pôle IA pour PDF/DOCX ; TXT géré par défaut backend).
 */
interface DocumentTextExtractor
{
    /**
     * @throws \RuntimeException si fichier manquant / format non supporté
     */
    public function extract(Document $document): string;
}
