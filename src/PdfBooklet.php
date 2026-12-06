<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Makes one PDF from page scans (JPEG files), one page per scan, so a booklet scanned page by page
 * opens like any other instruction PDF. The JPEG data is embedded as it is (DCTDecode); only the
 * size and the colour model are read from its header.
 */
final class PdfBooklet
{
    /** The longer side of a page in points (A4 height). */
    private const PAGE = 842;

    /**
     * @param list<string> $files JPEG files in page order; files that are not JPEGs are skipped
     * @return ?string the PDF, or null when no file is a usable JPEG
     */
    public static function fromJpegs(array $files): ?string
    {
        $pages = [];
        foreach ($files as $file) {
            $data = @file_get_contents($file);
            $info = is_string($data) ? self::header($data) : null;
            if ($info !== null) {
                $pages[] = [$data, ...$info];
            }
        }
        if ($pages === []) {
            return null;
        }
        $kids = [];
        $objects = [];
        foreach ($pages as $i => [$data, $w, $h, $components]) {
            $page = 3 + 3 * $i;
            $kids[] = "$page 0 R";
            $scale = self::PAGE / max($w, $h);
            [$pw, $ph] = [round($w * $scale, 2), round($h * $scale, 2)];
            $content = "q $pw 0 0 $ph 0 0 cm /Im0 Do Q";
            $space = [1 => '/DeviceGray', 3 => '/DeviceRGB', 4 => '/DeviceCMYK'][$components];
            $decode = $components === 4 ? ' /Decode [1 0 1 0 1 0 1 0]' : '';
            $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pw $ph] /Resources << /XObject << /Im0 " . ($page + 2) . " 0 R >> >> /Contents " . ($page + 1) . ' 0 R >>';
            $objects[$page + 1] = "<< /Length " . strlen($content) . " >>\nstream\n$content\nendstream";
            $objects[$page + 2] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace $space$decode /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($data) . " >>\nstream\n$data\nendstream";
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "$number 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** @return ?array{0: int, 1: int, 2: int} width, height and number of colour components */
    public static function header(string $data): ?array
    {
        $length = strlen($data);
        if (!str_starts_with($data, "\xFF\xD8")) {
            return null;
        }
        $pos = 2;
        while ($pos + 4 <= $length) {
            if ($data[$pos] !== "\xFF") {
                $pos++;
                continue;
            }
            $marker = ord($data[$pos + 1]);
            if ($marker === 0xFF) {
                $pos++;
                continue;
            }
            $size = (ord($data[$pos + 2]) << 8) | ord($data[$pos + 3]);
            // SOF0..SOF15 except DHT (C4), JPG (C8) and DAC (CC) carry the frame header
            if ($marker >= 0xC0 && $marker <= 0xCF && !in_array($marker, [0xC4, 0xC8, 0xCC], true)) {
                if ($pos + 10 > $length) {
                    return null;
                }
                $h = (ord($data[$pos + 5]) << 8) | ord($data[$pos + 6]);
                $w = (ord($data[$pos + 7]) << 8) | ord($data[$pos + 8]);
                $components = ord($data[$pos + 9]);
                return $w > 0 && $h > 0 && in_array($components, [1, 3, 4], true) ? [$w, $h, $components] : null;
            }
            if ($marker === 0xDA || $size < 2) {
                return null;
            }
            $pos += 2 + $size;
        }
        return null;
    }
}
