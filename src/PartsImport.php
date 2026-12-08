<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Reads parts lists of other sites for a loose-parts lot (#47): a Rebrickable CSV (Part, Color,
 * Quantity, optional Is Spare; Rebrickable numbers) or a BrickLink XML inventory or order (ITEM
 * with ITEMTYPE P, ITEMID, COLOR, MINQTY or QTY). BrickLink colours become Rebrickable colours
 * through the colour names of PartsExport; one that is not known keeps a note and no colour.
 */
final class PartsImport
{
    public const MAX_ROWS = 10000;

    /**
     * @param array<string, array{name: string}> $colors the catalog's colours by Rebrickable id
     * @return list<array{part: string, color: string, quantity: int, spare: bool, kind: string, note: string, date: string}>|string
     *         the rows, or why the file was refused
     */
    public static function parse(string $content, array $colors): array|string
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $rows = str_starts_with(ltrim($content), '<') ? self::bricklink($content, $colors) : self::rebrickable($content);
        if (is_string($rows)) {
            return $rows;
        }
        if ($rows === []) {
            return 'No parts found in the file';
        }
        return count($rows) > self::MAX_ROWS ? 'Too many lines (at most ' . self::MAX_ROWS . ')' : $rows;
    }

    /** @return list<array<string, mixed>>|string */
    private static function rebrickable(string $content): array|string
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($content)) ?: [];
        $header = array_map(fn ($h): string => strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines), ',', '"', ''));
        $pos = array_flip($header);
        if (!isset($pos['part'], $pos['color'], $pos['quantity'])) {
            return 'Not a Rebrickable CSV parts list (columns Part, Color, Quantity) or a BrickLink XML file';
        }
        $rows = [];
        foreach ($lines as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $f = str_getcsv($line, ',', '"', '');
            $row = Corrections::row([
                'part' => $f[$pos['part']] ?? '',
                'color' => $f[$pos['color']] ?? '',
                'quantity' => $f[$pos['quantity']] ?? '',
                'spare' => in_array(strtolower(trim((string) ($f[$pos['is spare'] ?? -1] ?? ''))), ['true', '1', 'yes'], true) ? '1' : '',
            ], false);
            if (is_string($row)) {
                return 'Line ' . ($n + 2) . ": $row";
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @param array<string, array{name: string}> $colors
     * @return list<array<string, mixed>>|string
     */
    private static function bricklink(string $content, array $colors): array|string
    {
        if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            return 'XML with a DOCTYPE is not accepted';
        }
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return 'The XML file cannot be read';
        }
        $rbByName = [];
        foreach ($colors as $id => $c) {
            $rbByName[$c['name']] = (string) $id;
        }
        $blToName = array_flip(PartsExport::BRICKLINK_COLORS);
        $rows = [];
        foreach ($xml->xpath('//ITEM') ?: [] as $item) {
            if (strtoupper(trim((string) $item->ITEMTYPE)) !== 'P') {
                continue;
            }
            $bl = trim((string) $item->COLOR);
            $color = $rbByName[$blToName[(int) $bl] ?? ''] ?? null;
            $quantity = trim((string) ($item->MINQTY ?? '')) !== '' ? (string) $item->MINQTY : (string) $item->QTY;
            $row = Corrections::row([
                // an item that names both numbers (#162) is the Rebrickable part
                'part' => preg_match('/Rebrickable part ([0-9A-Za-z][0-9A-Za-z._-]{0,31})/', (string) $item->REMARKS, $pn) ? $pn[1] : (string) $item->ITEMID,
                'color' => $color ?? '-',
                'quantity' => $quantity,
                'note' => $color === null && $bl !== '' ? "BrickLink colour $bl" : '',
            ], false);
            if (is_string($row)) {
                return 'Item ' . (count($rows) + 1) . ": $row";
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
