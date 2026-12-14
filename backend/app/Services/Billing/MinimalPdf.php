<?php

declare(strict_types=1);

namespace App\Services\Billing;

/** Génère un PDF texte minimal sans dépendance externe. */
final class MinimalPdf
{
    public function render(string $title, string $body): string
    {
        $safeTitle = $this->escape($title);
        $safeBody = $this->escape($body);
        $content = "BT /F1 14 Tf 50 750 Td ({$safeTitle}) Tj 0 -24 Td /F1 11 Tf ({$safeBody}) Tj ET";
        $len = strlen($content);

        return "%PDF-1.4\n".
            "1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n".
            "2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n".
            "3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources<< /Font<< /F1 5 0 R >> >> >>endobj\n".
            "4 0 obj<< /Length {$len} >>stream\n{$content}\nendstream endobj\n".
            "5 0 obj<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>endobj\n".
            "xref\n0 6\n0000000000 65535 f \n".
            "trailer<< /Size 6 /Root 1 0 R >>\nstartxref\n0\n%%EOF\n";
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], preg_replace('/[^\x20-\x7E]/', '?', $value) ?? '');
    }
}
