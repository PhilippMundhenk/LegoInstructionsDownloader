<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The order of the sets (#151): by set number alone, whatever the brand, in natural order. Numbers
 * that are only digits come first, numerically (6080 < 10871 < 60370), a variant after its number
 * (375 < 375-1 < 375-2); numbers with letters (KB0401, MOC-12) follow, naturally among themselves.
 * Advanced mode can choose another order for the collection page.
 */
final class SetOrder
{
    /** the orders of the sort choice, the first one is the default */
    public const SORTS = ['number', 'name', 'brand', 'year', 'theme', 'pieces', 'added'];

    /** Natural order of two set numbers: numbers of digits first, then the others. */
    public static function compareNumbers(string $a, string $b): int
    {
        $x = self::parse($a);
        $y = self::parse($b);
        if ($x !== null && $y !== null) {
            return $x <=> $y;
        }
        if ($x !== null || $y !== null) {
            return $x !== null ? -1 : 1;
        }
        return strnatcasecmp($a, $b) ?: strcmp($a, $b);
    }

    /** @return ?array{int, int} the number and its variant (375-2: 375, 2), null for a number with letters */
    private static function parse(string $number): ?array
    {
        return preg_match('/^(\d+)(?:-(\d+))?$/', $number, $m) ? [(int) $m[1], (int) ($m[2] ?? 0)] : null;
    }

    /**
     * @param list<array<string, mixed>> $sets entries of Library::list()
     * @return list<array<string, mixed>>
     */
    public static function sort(array $sets, string $order = 'number'): array
    {
        // unknown values (no year, no pieces) come last in every order
        $rank = fn (array $a, array $b, string $key, bool $descending): int => match (true) {
            $a[$key] === $b[$key] => 0,
            $a[$key] === null => 1,
            $b[$key] === null => -1,
            default => $descending ? $b[$key] <=> $a[$key] : $a[$key] <=> $b[$key],
        };
        usort($sets, function (array $a, array $b) use ($order, $rank): int {
            $first = match ($order) {
                'name' => strnatcasecmp((string) $a['title'], (string) $b['title']),
                'brand' => strnatcasecmp((string) $a['brand_name'], (string) $b['brand_name']),
                'year' => $rank($a, $b, 'year', true),
                'theme' => $a['theme'] === $b['theme'] ? 0 : ($a['theme'] === null ? 1 : ($b['theme'] === null ? -1 : strnatcasecmp($a['theme'], $b['theme']))),
                'pieces' => $rank($a, $b, 'pieces', true),
                'added' => $a['added'] === $b['added'] ? 0 : ($a['added'] === null ? 1 : ($b['added'] === null ? -1 : strcmp($b['added'], $a['added']))),
                default => 0,
            };
            return $first ?: self::compareNumbers((string) $a['number'], (string) $b['number']) ?: strcmp((string) $a['brand'], (string) $b['brand']);
        });
        return $sets;
    }
}
