<?php

declare(strict_types=1);

namespace App\Services\Billing;

/**
 * PDF texte multi-lignes sans dépendance externe (Helvetica / WinAnsi).
 *
 * @phpstan-type PdfLine array{text: string, x?: float, size?: float, bold?: bool, gap?: float}
 */
final class MinimalPdf
{
    private const PAGE_WIDTH = 595.28;

    private const PAGE_HEIGHT = 841.89;

    private const MARGIN_LEFT = 40.0;

    private const MARGIN_TOP = 800.0;

    /**
     * @param  list<PdfLine|string>  $lines
     */
    public function render(string $title, array $lines): string
    {
        $ops = [];
        $y = self::MARGIN_TOP;
        $ops[] = 'BT';

        foreach ($lines as $line) {
            if (is_string($line)) {
                $line = ['text' => $line];
            }

            $text = $line['text'];
            $size = $line['size'] ?? 10.0;
            $x = $line['x'] ?? self::MARGIN_LEFT;
            $bold = $line['bold'] ?? false;
            $gap = $line['gap'] ?? ($size + 4.0);
            $font = $bold ? '/F2' : '/F1';
            $escaped = $this->escape($this->toWinAnsi($text));

            $ops[] = sprintf('%s %.2f Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj', $font, $size, $x, $y, $escaped);
            $y -= $gap;

            if ($y < 50.0) {
                break;
            }
        }

        $ops[] = 'ET';
        $content = implode("\n", $ops);

        return $this->assemble($title, $content);
    }

    /** Compatibilité : titre + corps mono-ligne. */
    public function renderPlain(string $title, string $body): string
    {
        return $this->render($title, [
            ['text' => $title, 'size' => 14, 'bold' => true, 'gap' => 24],
            ['text' => $body, 'size' => 11],
        ]);
    }

    private function assemble(string $title, string $content): string
    {
        $len = strlen($content);
        $escapedTitle = $this->escape($this->toWinAnsi($title));

        $objects = [];
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Contents 4 0 R /Resources<< /Font<< /F1 5 0 R /F2 6 0 R >> >> >>',
            self::PAGE_WIDTH,
            self::PAGE_HEIGHT,
        );
        $objects[] = "<< /Length {$len} >>\nstream\n{$content}\nendstream";
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[] = "<< /Title ({$escapedTitle}) /Producer (ChunkNorris) >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $n = $i + 1;
            $pdf .= "{$n} 0 obj\n{$body}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer<< /Size {$count} /Root 1 0 R /Info 7 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF\n";

        return $pdf;
    }

    private function toWinAnsi(string $utf8): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
        if ($converted === false) {
            return preg_replace('/[^\x20-\x7E]/', '?', $utf8) ?? '';
        }

        return $converted;
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
    }
}
