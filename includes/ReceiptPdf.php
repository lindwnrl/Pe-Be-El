<?php
declare(strict_types=1);

/**
 * Minimal PDF writer.
 *
 * The project has no Composer dependencies, so receipts are produced by hand
 * with the Type 1 base fonts every PDF reader ships. Layout is absolute: this
 * emits a single A4 page of text and rules, nothing more.
 *
 * Right alignment is measured, not estimated: each string's advance comes from
 * the font's own widths (see REGULAR_WIDTHS), so every right-aligned value ends
 * on the exact same x. Estimating from the character count — the previous
 * approach — left values up to 10 pt apart, which reads as a ragged column.
 */
final class ReceiptPdf
{
    private const PAGE_W = 595.28;   // A4, in points
    private const PAGE_H = 841.89;
    private const MARGIN = 48.0;

/**
 * Advance widths in 1/1000 em for WinAnsi codes 32-255, from the Adobe AFM
 * metrics for Helvetica and Helvetica-Bold — the two base-14 fonts this writer
 * declares. Right alignment is only as straight as these numbers, so they are
 * measured, not averaged.
 */
    private const REGULAR_WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 0,
        556, 0, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 0, 611, 0,
        0, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 0, 500, 667,
        278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 0, 737, 333,
        400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834, 611,
        667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
        722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
        556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500,
    ];

    private const BOLD_WIDTHS = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 0,
        556, 0, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 0, 611, 0,
        0, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 0, 500, 667,
        278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 0, 737, 333,
        400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834, 611,
        722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
        722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
        556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278,
        611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556,
    ];

    /** @var string[] PDF drawing operators for the single content stream */
    private array $ops = [];

    /** Vertical cursor, measured from the top of the page. */
    private float $y;

    public function __construct()
    {
        $this->y = self::MARGIN;
    }

    /**
     * Flatten UTF-8 to the single-byte encoding the PDF declares (WinAnsi), so
     * one PHP character is one PDF byte and the width table indexes line up.
     */
    private function translit(string $value): string
    {
        $value = strtr($value, [
            '—' => '-', '–' => '-', '·' => '-', '×' => 'x', '“' => '"', '”' => '"',
            '‘' => "'", '’' => "'", '…' => '...', '✔' => '', '→' => '->',
        ]);

        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $value);

        return $converted !== false ? $converted : $value;
    }

    /** Escape a transliterated string for a PDF literal `(...)` operand. */
    private function escape(string $latin1): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $latin1);
    }

    /**
     * Advance width of a transliterated string, in points.
     *
     * Sums the real per-glyph advances of the declared font instead of
     * estimating from the character count. An estimate puts every right-aligned
     * value on a slightly different x — which is exactly what makes a receipt's
     * value column look ragged.
     */
    private function width(string $latin1, float $size, bool $bold): float
    {
        $table = $bold ? self::BOLD_WIDTHS : self::REGULAR_WIDTHS;
        $units = 0;

        for ($i = 0, $len = strlen($latin1); $i < $len; $i++) {
            $units += $table[ord($latin1[$i]) - 32] ?? 0;
        }

        return $units * $size / 1000;
    }

    /** Draw a string at an absolute baseline, left or right aligned. */
    private function put(string $value, float $size, bool $bold, float $y, bool $right = false, float $indent = 0): void
    {
        $latin1 = $this->translit($value);

        // Measure the text as it will be drawn, before escaping: the backslashes
        // escape() inserts are syntax, not glyphs.
        $x = $right
            ? self::PAGE_W - self::MARGIN - $this->width($latin1, $size, $bold)
            : self::MARGIN + $indent;

        $this->ops[] = sprintf(
            'BT %s %s Tf 1 0 0 1 %s %s Tm (%s) Tj ET',
            $bold ? '/F2' : '/F1',
            $this->num($size),
            $this->num($x),
            $this->num($y),
            $this->escape($latin1)
        );
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(sprintf('%.3F', $value), '0'), '.');
    }

    /** Baseline for the current cursor, accounting for the font size. */
    private function baseline(float $size): float
    {
        return self::PAGE_H - $this->y - $size;
    }

    public function drawText(string $value, float $size = 10, bool $bold = false, float $leading = 15, float $indent = 0): void
    {
        $this->put($value, $size, $bold, $this->baseline($size), false, $indent);
        $this->y += $leading;
    }

    public function drawHeading(string $value, float $size = 20): void
    {
        $this->put($value, $size, true, $this->baseline($size));
        $this->y += $size + 6;
    }

    /** Label on the left, value flush to the right margin, same baseline. */
    public function drawPair(string $label, string $value, float $size = 10, bool $bold = false): void
    {
        $y = $this->baseline($size);
        $this->put($label, $size, false, $y);
        $this->put($value, $size, $bold, $y, true);
        $this->y += 15;
    }

    public function rule(float $weight = 0.7): void
    {
        $y = self::PAGE_H - $this->y;
        $this->ops[] = sprintf(
            '%s w %s %s m %s %s l S',
            $this->num($weight),
            $this->num(self::MARGIN),
            $this->num($y),
            $this->num(self::PAGE_W - self::MARGIN),
            $this->num($y)
        );
        $this->y += 14;
    }

    public function gap(float $points = 10): void
    {
        $this->y += $points;
    }

    public function output(): string
    {
        $content = implode("\n", $this->ops);
        $length = strlen($content);

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] '
                . '/Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
                $this->num(self::PAGE_W),
                $this->num(self::PAGE_H)
            ),
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            "<< /Length {$length} >>\nstream\n{$content}\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $count = count($objects) + 1;

        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}