<?php

declare(strict_types=1);

namespace Studstash;

/**
 * A sorting scheme for the parts library (#45), from how many pieces and different parts there are:
 *
 * - small (under SMALL pieces): by colour; children find a red brick fastest in the red box;
 * - medium (under LARGE pieces): by category (bricks, plates, tiles, slopes, technic, minifigure parts);
 * - large: by category, and the big categories split by colour.
 *
 * The number of bins follows the pieces (about PER_BIN of them per bin, within the limits of each
 * scheme); the biggest groups get their own bin, the rest share an "everything else" bin. Each
 * suggested bin says what goes in and how many pieces that is today.
 */
final class SortingSuggestion
{
    public const SMALL = 1500;
    public const LARGE = 15000;

    /** Pieces per bin to aim for, and the least and most bins, per scheme. */
    private const SIZING = [
        'color' => [150, 3, 12],
        'category' => [400, 6, 30],
        'category_color' => [600, 10, 60],
    ];

    /**
     * @param list<array{part: string, color: string, quantity: int, cat_id: string}> $rows the parts library
     * @param array<string, string> $categories id => name
     * @param array<string, array{name: string}> $colors id => colour
     * @param string $otherName the name of the bin for everything else, in the user's language
     * @return array{scheme: string, pieces: int, parts: int, bins: list<array{name: string, pieces: int, rules: list<array{type: string, value: string}>}>}
     */
    public static function suggest(array $rows, array $categories, array $colors, string $otherName = 'Everything else'): array
    {
        $pieces = array_sum(array_column($rows, 'quantity'));
        $parts = count(array_unique(array_column($rows, 'part')));
        $scheme = $pieces < self::SMALL ? 'color' : ($pieces < self::LARGE ? 'category' : 'category_color');
        [$per, $min, $max] = self::SIZING[$scheme];
        $target = max($min, min($max, (int) round($pieces / $per)));
        $colorName = fn (string $id): string => $colors[$id]['name'] ?? "Colour $id";
        $catName = fn (string $id): string => $categories[$id] ?? "Category $id";

        $groups = [];
        foreach ($rows as $r) {
            $key = $scheme === 'color' ? $r['color'] : $r['cat_id'];
            $groups[$key] = ($groups[$key] ?? 0) + $r['quantity'];
        }
        arsort($groups);
        $bins = [];
        $rest = 0;
        foreach ($groups as $key => $count) {
            $key = (string) $key;
            if (count($bins) >= $target - 1) {
                $rest += $count;
                continue;
            }
            if ($scheme === 'color') {
                $bins[] = ['name' => $colorName($key), 'pieces' => $count, 'rules' => [['type' => 'color', 'value' => $key]]];
                continue;
            }
            // large collections: a category of more than two bins' worth is split by its colours
            if ($scheme === 'category_color' && $count > 2 * $pieces / $target) {
                $bins = [...$bins, ...self::byColor($rows, $key, $catName($key), $colorName, (int) ($pieces / $target))];
                continue;
            }
            $bins[] = ['name' => $catName($key), 'pieces' => $count, 'rules' => [['type' => 'category', 'value' => $key]]];
        }
        if ($rest > 0 || $bins === []) {
            $bins[] = ['name' => $otherName, 'pieces' => $rest, 'rules' => [['type' => 'other', 'value' => 'yes']]];
        }
        return ['scheme' => $scheme, 'pieces' => $pieces, 'parts' => $parts, 'bins' => $bins];
    }

    /**
     * The bins of one big category: its colours with at least a bin's worth each, then the category
     * in its other colours.
     *
     * @param list<array{part: string, color: string, quantity: int, cat_id: string}> $rows
     * @param \Closure(string): string $colorName
     * @return list<array{name: string, pieces: int, rules: list<array{type: string, value: string}>}>
     */
    private static function byColor(array $rows, string $cat, string $name, \Closure $colorName, int $perBin): array
    {
        $byColor = [];
        foreach ($rows as $r) {
            if ($r['cat_id'] === $cat) {
                $byColor[$r['color']] = ($byColor[$r['color']] ?? 0) + $r['quantity'];
            }
        }
        arsort($byColor);
        $out = [];
        $rest = 0;
        foreach ($byColor as $color => $count) {
            if ($count >= $perBin && count($out) < 8) {
                $out[] = ['name' => "$name, " . $colorName((string) $color), 'pieces' => $count, 'rules' => [['type' => 'category', 'value' => "$cat $color"]]];
            } else {
                $rest += $count;
            }
        }
        if ($rest > 0) {
            $out[] = ['name' => $name, 'pieces' => $rest, 'rules' => [['type' => 'category', 'value' => $cat]]];
        }
        return $out;
    }
}
