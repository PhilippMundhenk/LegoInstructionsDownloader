<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The parts library as a file for other sites: a Rebrickable CSV parts list (Part, Color,
 * Quantity with Rebrickable numbers) or a BrickLink XML inventory. BrickLink numbers its colours
 * differently; the common colours are mapped by name below, the rest are exported without a colour
 * and with the Rebrickable colour in the remarks. Part numbers are the same for most parts.
 */
final class PartsExport
{
    /** BrickLink colour ids of common colours, by the colour name both sites use. */
    public const BRICKLINK_COLORS = [
        'White' => 1, 'Tan' => 2, 'Yellow' => 3, 'Orange' => 4, 'Red' => 5, 'Green' => 6, 'Blue' => 7,
        'Brown' => 8, 'Light Gray' => 9, 'Dark Gray' => 10, 'Black' => 11, 'Trans-Clear' => 12,
        'Trans-Dark Blue' => 14, 'Trans-Light Blue' => 15, 'Trans-Neon Green' => 16, 'Trans-Red' => 17,
        'Trans-Neon Orange' => 18, 'Trans-Yellow' => 19, 'Trans-Green' => 20, 'Pink' => 23,
        'Purple' => 24, 'Lime' => 34, 'Bright Green' => 36, 'Medium Blue' => 42, 'Sand Green' => 48,
        'Dark Red' => 59, 'Dark Blue' => 63, 'Dark Orange' => 68, 'Dark Tan' => 69, 'Magenta' => 71,
        'Dark Green' => 80, 'Dark Bluish Gray' => 85, 'Light Bluish Gray' => 86, 'Reddish Brown' => 88,
        'Dark Brown' => 120, 'Medium Azure' => 156,
    ];

    /** @param list<array{part: string, color: string, quantity: int}> $rows */
    public static function rebrickableCsv(array $rows): string
    {
        $out = "Part,Color,Quantity\n";
        foreach ($rows as $r) {
            $out .= self::csv($r['part']) . ',' . self::csv($r['color']) . ',' . $r['quantity'] . "\n";
        }
        return $out;
    }

    /**
     * @param list<array{part: string, color: string, quantity: int}> $rows
     * @param array<string, array{name: string}> $colors the catalog's colours by Rebrickable id
     */
    public static function bricklinkXml(array $rows, array $colors): string
    {
        $x = static fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $out = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<INVENTORY>\n";
        foreach ($rows as $r) {
            $name = $colors[$r['color']]['name'] ?? '';
            $bl = self::BRICKLINK_COLORS[$name] ?? null;
            $out .= "  <ITEM>\n    <ITEMTYPE>P</ITEMTYPE>\n    <ITEMID>{$x($r['part'])}</ITEMID>\n";
            $out .= $bl !== null
                ? "    <COLOR>$bl</COLOR>\n"
                : "    <REMARKS>{$x('Rebrickable colour ' . $r['color'] . ($name !== '' ? " ($name)" : ''))}</REMARKS>\n";
            $out .= "    <MINQTY>{$r['quantity']}</MINQTY>\n  </ITEM>\n";
        }
        return $out . "</INVENTORY>\n";
    }

    /**
     * The download: format rebrickable (CSV) or bricklink (XML), of the parts library or, with
     * $missing, the wanted list of the parts missing from all incomplete sets (#26).
     */
    public static function respond(PartsLibrary $library, Catalog $catalog, string $format, ?MissingParts $missing = null, ?array $rows = null, string $tag = ''): Response
    {
        if (!in_array($format, ['rebrickable', 'bricklink', 'json'], true)) {
            return new Response(400, 'format must be rebrickable, bricklink or json', 'text/plain');
        }
        // $rows: a list given by the caller, the parts a set or MOC misses (#22)
        $rows ??= $missing !== null ? $missing->wanted($catalog, $tag) : $library->totals($tag)['rows'];
        if ($format === 'json') {
            return Response::json(200, ['ok' => true, 'tag' => $tag, 'parts' => self::jsonRows($rows)]);
        }
        return $format === 'rebrickable'
            ? new Response(200, self::rebrickableCsv($rows), 'text/csv; charset=utf-8')
            : new Response(200, self::bricklinkXml($rows, $catalog->colors()), 'application/xml; charset=utf-8');
    }

    /**
     * The rows for Studbench (#197): part, colour (Rebrickable numbers), quantity and how many of them are missing.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{part: string, color: string, quantity: int, missing: int}>
     */
    public static function jsonRows(array $rows): array
    {
        return array_map(static fn (array $r): array => ['part' => (string) $r['part'], 'color' => (string) $r['color'], 'quantity' => (int) $r['quantity'], 'missing' => (int) ($r['missing'] ?? 0)], $rows);
    }

    private static function csv(string $value): string
    {
        return preg_match('/[",\r\n]/', $value) ? '"' . str_replace('"', '""', $value) . '"' : $value;
    }
}
