<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Parts lists as text files (docs/adr/0001-storage.md, "parts.tsv"): optional `# key: value` lines,
 * a header line, then one line per part and colour, tab-separated (part, color, quantity, spare,
 * kind, and note in the files a person edits). The same format serves parts.tsv,
 * parts-adjust.tsv and loose parts.
 */
final class PartsInventory
{
    public const COLUMNS = ['part', 'color', 'quantity', 'spare', 'kind'];

    /** Sub-sets (a multipack's sets) are expanded this deep. */
    private const MAX_DEPTH = 3;

    /**
     * @return array{meta: array<string, string>, rows: list<array{part: string, color: string, quantity: int, spare: bool, kind: string, note: string, date: string}>}|null
     *         null when the file does not exist or cannot be read
     */
    public static function read(string $file): ?array
    {
        $text = is_file($file) ? @file_get_contents($file) : false;
        if (!is_string($text)) {
            return null;
        }
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $meta = [];
        $rows = [];
        $columns = null;
        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            if (preg_match('/^#\s*([a-z_]+):\s?(.*)$/', $line, $m)) {
                $meta[$m[1]] = trim($m[2]);
                continue;
            }
            if (trim($line) === '' || $line[0] === '#') {
                continue;
            }
            $fields = explode("\t", $line);
            if ($columns === null) {
                $columns = array_flip(array_map('trim', $fields));
                continue;
            }
            $get = fn (string $name, string $default = ''): string => trim($fields[$columns[$name] ?? -1] ?? $default);
            $part = $get('part');
            $quantity = $get('quantity');
            if ($part === '' || !preg_match('/^-?[0-9]+$/', $quantity)) {
                continue;
            }
            $rows[] = [
                'part' => $part,
                'color' => $get('color') === '' ? '-' : $get('color'),
                'quantity' => (int) $quantity,
                'spare' => in_array(strtolower($get('spare')), ['1', 'true', 'yes'], true),
                'kind' => $get('kind') === 'minifig' ? 'minifig' : 'part',
                'note' => $get('note'),
                'date' => $get('date'),
            ];
        }
        return ['meta' => $meta, 'rows' => $rows];
    }

    /**
     * Writes a parts list atomically.
     *
     * @param array<string, string> $meta written as "# key: value" lines
     * @param list<array{part: string, color: string, quantity: int, spare: bool, kind: string, note?: string, date?: string}> $rows
     * @param bool $withNote the files a person edits also carry a note and the date of the change
     */
    public static function write(string $file, array $meta, array $rows, bool $withNote = false): bool
    {
        $text = '';
        foreach ($meta as $key => $value) {
            $text .= "# $key: " . Meta::clean($value) . "\n";
        }
        $text .= implode("\t", $withNote ? [...self::COLUMNS, 'note', 'date'] : self::COLUMNS) . "\n";
        foreach ($rows as $r) {
            $fields = [$r['part'], $r['color'], (string) $r['quantity'], $r['spare'] ? '1' : '0', $r['kind']];
            if ($withNote) {
                $fields[] = $r['note'] ?? '';
                $fields[] = $r['date'] ?? '';
            }
            $text .= implode("\t", array_map(fn (string $f): string => str_replace(["\t", "\r", "\n"], ' ', $f), $fields)) . "\n";
        }
        return AtomicFile::write($file, $text);
    }

    /**
     * The parts list of a catalog set: its parts and minifigures; the sets inside a multipack are
     * expanded into their parts. The latest inventory version unless $version names another.
     *
     * @return array{meta: array<string, string>, rows: list<array{part: string, color: string, quantity: int, spare: bool, kind: string}>}|null
     */
    public static function fromCatalog(Catalog $catalog, string $setNum, ?int $version = null): ?array
    {
        $inventory = $catalog->inventory($setNum, $version);
        if ($inventory === null) {
            return null;
        }
        $sum = [];
        self::collect($catalog, $inventory['rows'], 1, $sum, 0);
        $meta = [
            'source' => 'rebrickable',
            'set' => $setNum,
            'version' => (string) $inventory['version'],
            'versions' => implode(' ', $inventory['versions']),
            'catalog' => (string) $catalog->date(),
        ];
        return ['meta' => $meta, 'rows' => array_values($sum)];
    }

    /**
     * @param list<array{kind: string, num: string, color: string, quantity: int, spare: bool}> $rows
     * @param array<string, array{part: string, color: string, quantity: int, spare: bool, kind: string}> $sum
     */
    private static function collect(Catalog $catalog, array $rows, int $times, array &$sum, int $depth): void
    {
        foreach ($rows as $r) {
            if ($r['kind'] === 'set') {
                $sub = $depth < self::MAX_DEPTH ? $catalog->inventory($r['num']) : null;
                if ($sub !== null) {
                    self::collect($catalog, $sub['rows'], $times * $r['quantity'], $sum, $depth + 1);
                }
                continue;
            }
            $kind = $r['kind'] === 'minifig' ? 'minifig' : 'part';
            $color = $kind === 'minifig' ? '-' : $r['color'];
            $key = "{$r['num']}\t$color\t" . ($r['spare'] ? 1 : 0) . "\t$kind";
            $sum[$key] ??= ['part' => $r['num'], 'color' => $color, 'quantity' => 0, 'spare' => $r['spare'], 'kind' => $kind];
            $sum[$key]['quantity'] += $r['quantity'] * $times;
        }
    }
}
