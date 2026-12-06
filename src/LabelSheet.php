<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Labels as a PDF sheet (#35): A4, 3 × 8 labels of 70 × 37 mm (the common sticker sheet; on plain
 * paper the thin frames are the cutting lines). Text only, in the PDF's built-in Helvetica, so the
 * file needs no fonts and no PHP extension; characters outside Windows-1252 print as "?".
 */
final class LabelSheet
{
    private const MM = 72 / 25.4;
    private const COLUMNS = 3;
    private const ROWS = 8;
    private const W = 70 * self::MM;
    private const H = 37 * self::MM;
    private const PAGE_W = 595.28;
    private const PAGE_H = 841.89;
    private const PAD = 4 * self::MM;

    /**
     * @param list<array{title: string, lines: list<string>, image: ?string}> $labels
     */
    public static function pdf(array $labels): string
    {
        $perPage = self::COLUMNS * self::ROWS;
        $pages = array_chunk($labels, $perPage) ?: [[]];
        $left = (self::PAGE_W - self::COLUMNS * self::W) / 2;
        $top = self::PAGE_H - (self::PAGE_H - self::ROWS * self::H) / 2;
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $kids = [];
        foreach ($pages as $p => $page) {
            $content = "0.8 G 0.3 w\n";
            foreach ($page as $i => $label) {
                $x = $left + ($i % self::COLUMNS) * self::W;
                $y = $top - (intdiv($i, self::COLUMNS) + 1) * self::H;
                $content .= sprintf("%.2F %.2F %.2F %.2F re S\n", $x, $y, self::W, self::H);
                $content .= self::text($x + self::PAD, $y + self::H - self::PAD - 13, 'F1', 14, $label['title']);
                foreach (array_values($label['lines']) as $n => $line) {
                    $content .= self::text($x + self::PAD, $y + self::H - self::PAD - 30 - 12 * $n, 'F2', 9, $line);
                }
            }
            $number = 5 + 2 * $p;
            $kids[] = "$number 0 R";
            $objects[$number] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::PAGE_W, self::PAGE_H, $number + 1);
            $objects[$number + 1] = '<< /Length ' . strlen($content) . " >>\nstream\n$content\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "$number 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** One line of black text, cut to the width of a label. */
    private static function text(float $x, float $y, string $font, int $size, string $text): string
    {
        // Helvetica is about half an em wide on average
        $max = (int) floor((self::W - 2 * self::PAD) / ($size * 0.52));
        $text = Meta::clean($text);
        if (mb_strlen($text) > $max) {
            $text = mb_substr($text, 0, $max - 1) . '…';
        }
        return sprintf("BT 0 g /%s %d Tf %.2F %.2F Td (%s) Tj ET\n", $font, $size, $x, $y, self::encode($text));
    }

    /** UTF-8 as a PDF string in WinAnsi, with ( ) and \ escaped. */
    public static function encode(string $text): string
    {
        $out = '';
        foreach (mb_str_split($text) as $char) {
            $byte = mb_convert_encoding($char, 'Windows-1252', 'UTF-8');
            $out .= strlen($byte) === 1 && mb_convert_encoding($byte, 'UTF-8', 'Windows-1252') === $char ? $byte : '?';
        }
        return strtr($out, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }
}
