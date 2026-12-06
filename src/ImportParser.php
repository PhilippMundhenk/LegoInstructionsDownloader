<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Reads a set list exported from another service (#28): Rebrickable CSV, Brickset CSV, BrickLink XML
 * or a plain list of numbers. Nothing is written; the result is a list of numbers with a quantity
 * that Import checks against the collection.
 *
 * Rebrickable's list has "Set Number" and "Quantity" columns (the catalog dump "set_num" works too),
 * Brickset's "Number", "NumberVariant", "SetName", "Owned", "Wanted" and "QtyOwned", BrickLink's
 * wanted-list XML <ITEM> elements with <ITEMTYPE>S, <ITEMID> and <MINQTY> or <QTY>. XML is read
 * with a small parser of its own (the image has no XML extension) that refuses a DOCTYPE, so no
 * entities are ever expanded.
 */
final class ImportParser
{
    public const FORMATS = ['rebrickable', 'brickset', 'bricklink', 'list'];
    public const MAX_ITEMS = 2000;
    public const MAX_BYTES = 2097152;

    /**
     * @param string $format auto or one of FORMATS
     * @return array{format: string, items: list<array{number: string, quantity: int, name: string, wanted: bool}>, skipped: int, bad: list<string>, error: ?string}
     */
    public static function parse(string $text, string $format = 'auto'): array
    {
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $format = in_array($format, self::FORMATS, true) ? $format : self::detect($text);
        $result = match ($format) {
            'bricklink' => self::bricklink($text),
            'list' => self::list($text),
            default => self::csv($text, $format),
        };
        if ($result['error'] !== null) {
            return ['format' => $format, 'items' => [], 'skipped' => 0, 'bad' => [], 'error' => $result['error']];
        }
        $items = [];
        foreach ($result['items'] as $item) {
            $key = $item['number'];
            if (isset($items[$key])) {
                $items[$key]['quantity'] = min(Library::MAX_QUANTITY, $items[$key]['quantity'] + $item['quantity']);
                $items[$key]['name'] = $items[$key]['name'] !== '' ? $items[$key]['name'] : $item['name'];
            } else {
                $items[$key] = $item;
            }
        }
        if (count($items) > self::MAX_ITEMS) {
            return ['format' => $format, 'items' => [], 'skipped' => 0, 'bad' => [], 'error' => 'Too many sets in one import, at most ' . self::MAX_ITEMS . '.'];
        }
        return ['format' => $format, 'items' => array_values($items), 'skipped' => $result['skipped'], 'bad' => array_slice($result['bad'], 0, 50), 'error' => null];
    }

    /** The format of a text: bricklink for XML, rebrickable or brickset for a CSV header, else list. */
    public static function detect(string $text): string
    {
        $head = ltrim($text);
        if (str_starts_with($head, '<')) {
            return 'bricklink';
        }
        $first = strtolower(strtok($head, "\r\n") ?: '');
        // a header has words; "6080-1, 2" is a list line
        if (preg_match('/[,;\t]/', $first) !== 1 || preg_match('/[a-z]{2,}/', $first) !== 1) {
            return 'list';
        }
        $columns = self::columns($first);
        return in_array('number', $columns, true) || in_array('setname', $columns, true) ? 'brickset' : 'rebrickable';
    }

    /** @return list<string> header names in lower case without spaces, dashes and underscores */
    private static function columns(string $line): array
    {
        $delimiter = self::delimiter($line);
        return array_map(fn (?string $c): string => (string) preg_replace('/[^a-z0-9]/', '', strtolower((string) $c)), str_getcsv($line, $delimiter, '"', ''));
    }

    private static function delimiter(string $line): string
    {
        $best = ',';
        $most = 0;
        foreach ([',', ';', "\t"] as $d) {
            if (substr_count($line, $d) > $most) {
                $best = $d;
                $most = substr_count($line, $d);
            }
        }
        return $best;
    }

    /** @return array{items: list<array{number: string, quantity: int, name: string, wanted: bool}>, skipped: int, bad: list<string>, error: ?string} */
    private static function csv(string $text, string $format): array
    {
        $out = ['items' => [], 'skipped' => 0, 'bad' => [], 'error' => null];
        $lines = preg_split('/\r\n|\n|\r/', trim($text)) ?: [];
        $first = (string) array_shift($lines);
        $header = self::columns($first);
        $delimiter = self::delimiter($first);
        $number = $format === 'brickset' ? self::col($header, 'number', 'setnumber') : self::col($header, 'setnumber', 'setnum', 'number');
        if ($number === null) {
            $out['error'] = $format === 'brickset' ? 'No "Number" column found: is this a Brickset export?' : 'No "Set Number" column found: is this a Rebrickable export?';
            return $out;
        }
        $variant = $format === 'brickset' ? self::col($header, 'numbervariant', 'variant') : null;
        $quantity = self::col($header, 'quantity', 'qty', 'qtyowned');
        $name = self::col($header, 'setname', 'name');
        $owned = self::col($header, 'owned');
        $wanted = self::col($header, 'wanted');
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = str_getcsv($line, $delimiter, '"', '');
            $cell = fn (?int $i): string => $i === null ? '' : trim((string) ($row[$i] ?? ''));
            $raw = $cell($number);
            if ($variant !== null && $cell($variant) !== '' && !str_contains($raw, '-')) {
                $raw .= '-' . $cell($variant);
            }
            $isOwned = $owned === null ? true : self::truthy($cell($owned));
            $qty = ctype_digit($cell($quantity)) ? (int) $cell($quantity) : 1;
            $isWanted = $wanted !== null && self::truthy($cell($wanted));
            if ($owned !== null && !$isOwned && !$isWanted) {
                $out['skipped']++;
                continue;
            }
            self::add($out, $raw, max(1, $qty), $cell($name), $isWanted && !$isOwned);
        }
        return $out;
    }

    /** @param list<string> $header @return ?int the position of the first of $names in the header */
    private static function col(array $header, string ...$names): ?int
    {
        foreach ($names as $name) {
            $i = array_search($name, $header, true);
            if ($i !== false) {
                return (int) $i;
            }
        }
        return null;
    }

    private static function truthy(string $value): bool
    {
        return in_array(strtolower($value), ['1', 'true', 'yes', 'y', 'x'], true);
    }

    /** @return array{items: list<array{number: string, quantity: int, name: string, wanted: bool}>, skipped: int, bad: list<string>, error: ?string} */
    private static function bricklink(string $text): array
    {
        $out = ['items' => [], 'skipped' => 0, 'bad' => [], 'error' => null];
        if (stripos($text, '<!DOCTYPE') !== false || stripos($text, '<!ENTITY') !== false) {
            $out['error'] = 'This XML has a DOCTYPE, which is not accepted.';
            return $out;
        }
        if (stripos($text, '<ITEM>') === false && stripos($text, '<INVENTORY') === false) {
            $out['error'] = 'No <ITEM> found: is this a BrickLink XML export?';
            return $out;
        }
        $tag = fn (string $block, string $name): string => preg_match('#<' . $name . '>\s*(.*?)\s*</' . $name . '>#is', $block, $m) === 1 ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8')) : '';
        preg_match_all('#<ITEM>(.*?)</ITEM>#is', $text, $blocks);
        foreach ($blocks[1] as $block) {
            $type = strtoupper($tag($block, 'ITEMTYPE'));
            if ($type !== '' && $type !== 'S') {
                $out['skipped']++;
                continue;
            }
            $qty = $tag($block, 'QTY') !== '' ? $tag($block, 'QTY') : $tag($block, 'MINQTY');
            self::add($out, $tag($block, 'ITEMID'), ctype_digit($qty) && (int) $qty > 0 ? (int) $qty : 1, '', false);
        }
        return $out;
    }

    /** @return array{items: list<array{number: string, quantity: int, name: string, wanted: bool}>, skipped: int, bad: list<string>, error: ?string} */
    private static function list(string $text): array
    {
        $out = ['items' => [], 'skipped' => 0, 'bad' => [], 'error' => null];
        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(\d{1,8}(?:-\d{1,3})?)\s*[,;x×*]\s*(\d{1,3})$/u', $line, $m) === 1) {
                self::add($out, $m[1], max(1, (int) $m[2]), '', false);
                continue;
            }
            foreach (preg_split('/[\s,;]+/', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                self::add($out, $token, 1, '', false);
            }
        }
        return $out;
    }

    /** @param array{items: list<array{number: string, quantity: int, name: string, wanted: bool}>, skipped: int, bad: list<string>, error: ?string} $out */
    private static function add(array &$out, string $raw, int $quantity, string $name, bool $wanted): void
    {
        $id = SetId::parse($raw);
        if ($id === null || $id->brand !== 'lego' || str_contains($raw, '/')) {
            $out['bad'][] = mb_substr(Meta::clean($raw), 0, 40);
            return;
        }
        $out['items'][] = ['number' => $id->number, 'quantity' => min(Library::MAX_QUANTITY, $quantity), 'name' => mb_substr(Meta::clean($name), 0, 200), 'wanted' => $wanted];
    }
}
