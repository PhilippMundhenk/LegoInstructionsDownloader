<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The numbers of the statistics page (#30), counted from the sets that are in the house (sold sets
 * do not count): sets per theme, year, brand and tag value, the pieces (times the copies owned),
 * the minifigures and the oldest and largest sets. Read-only; a set without a year, theme or piece
 * count is counted as unknown, never guessed.
 */
final class Stats
{
    /** Themes shown before the rest is folded into "other". */
    public const TOP_THEMES = 10;
    /** More years than this are shown by decade. */
    public const MAX_YEARS = 20;

    public function __construct(private readonly Library $library, private readonly Catalog $catalog)
    {
    }

    /**
     * @return array{
     *   sets: int, copies: int, pieces: int, minifigs: int, sold: int,
     *   by_theme: list<array{label: string, count: int}>, by_year: list<array{label: string, count: int}>, by_brand: list<array{label: string, count: int}>,
     *   by_tag: list<array{slug: string, name: string, values: list<array{label: string, count: int}>}>,
     *   oldest: list<array{id: string, title: string, value: int}>, largest: list<array{id: string, title: string, value: int}>,
     *   unknown: array{theme: int, year: int, pieces: int}, decades: bool
     * }
     */
    public function compute(): array
    {
        $out = ['sets' => 0, 'copies' => 0, 'pieces' => 0, 'minifigs' => 0, 'sold' => 0];
        $themes = [];
        $years = [];
        $brands = [];
        $tags = [];
        $withYear = [];
        $withPieces = [];
        $unknown = ['theme' => 0, 'year' => 0, 'pieces' => 0];
        $groups = (new Tags($this->library))->groups();
        foreach ($this->library->list() as $set) {
            if ($set['sold']) {
                $out['sold']++;
                continue;
            }
            $id = SetId::parse($set['id']);
            $dir = $id === null ? null : $this->library->dirOf($id);
            $meta = $dir === null ? null : $this->library->meta($dir, $id);
            $copies = max(1, (int) $set['quantity']);
            $out['sets']++;
            $out['copies'] += $copies;
            $brands[$set['brand_name']] = ($brands[$set['brand_name']] ?? 0) + 1;
            $theme = trim(explode(' > ', (string) $meta?->get('theme'))[0]);
            if ($theme === '') {
                $unknown['theme']++;
            } else {
                $themes[$theme] = ($themes[$theme] ?? 0) + 1;
            }
            $year = (string) $meta?->get('year');
            if (preg_match('/^[0-9]{4}$/', $year) === 1) {
                $years[(int) $year] = ($years[(int) $year] ?? 0) + 1;
                $withYear[] = ['id' => $set['id'], 'title' => $set['title'], 'value' => (int) $year];
            } else {
                $unknown['year']++;
            }
            $pieces = (string) $meta?->get('pieces');
            if (ctype_digit($pieces) && (int) $pieces > 0) {
                $out['pieces'] += (int) $pieces * $copies;
                $withPieces[] = ['id' => $set['id'], 'title' => $set['title'], 'value' => (int) $pieces];
            } else {
                $unknown['pieces']++;
            }
            foreach (array_keys($groups) as $slug) {
                $value = $set['tags'][$slug] ?? '';
                $tags[$slug][$value] = ($tags[$slug][$value] ?? 0) + 1;
            }
        }
        foreach ((new Minifigures($this->library, $this->catalog))->all() as $fig) {
            $out['minifigs'] += max(0, $fig['quantity'] - $fig['lost']);
        }
        usort($withYear, fn (array $a, array $b): int => [$a['value'], $a['id']] <=> [$b['value'], $b['id']]);
        usort($withPieces, fn (array $a, array $b): int => [$b['value'], $a['id']] <=> [$a['value'], $b['id']]);
        ksort($years);
        $decades = count($years) > self::MAX_YEARS;
        $byYear = [];
        foreach ($years as $year => $n) {
            $label = $decades ? intdiv($year, 10) * 10 . 's' : (string) $year;
            $byYear[$label] = ($byYear[$label] ?? 0) + $n;
        }
        $byTag = [];
        foreach ($groups as $slug => $group) {
            $counts = $tags[$slug] ?? [];
            if ($counts === [] || array_sum($counts) === ($counts[''] ?? 0)) {
                continue;
            }
            $values = [];
            foreach ($group['values'] as $value) {
                $values[$value] = $counts[$value] ?? 0;
            }
            foreach ($counts as $value => $n) {
                $values[(string) $value] = $n;
            }
            $byTag[] = ['slug' => $slug, 'name' => $group['name'], 'values' => self::rows($values, false)];
        }
        return $out + [
            'by_theme' => self::fold(self::rows($themes), self::TOP_THEMES),
            'by_year' => self::rows($byYear, false),
            'by_brand' => self::rows($brands),
            'by_tag' => $byTag,
            'oldest' => array_slice($withYear, 0, 3),
            'largest' => array_slice($withPieces, 0, 3),
            'unknown' => $unknown,
            'decades' => $decades,
        ];
    }

    /**
     * @param array<int|string, int> $counts
     * @return list<array{label: string, count: int}> biggest first, or in the order given
     */
    private static function rows(array $counts, bool $sort = true): array
    {
        $rows = [];
        foreach ($counts as $label => $count) {
            $rows[] = ['label' => (string) $label, 'count' => $count];
        }
        if ($sort) {
            usort($rows, fn (array $a, array $b): int => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);
        }
        return $rows;
    }

    /**
     * Keeps the first $keep rows and sums the rest into one row with the label "" (the page says "other").
     *
     * @param list<array{label: string, count: int}> $rows
     * @return list<array{label: string, count: int}>
     */
    private static function fold(array $rows, int $keep): array
    {
        if (count($rows) <= $keep) {
            return $rows;
        }
        $rest = array_slice($rows, $keep);
        return [...array_slice($rows, 0, $keep), ['label' => '', 'count' => array_sum(array_column($rest, 'count'))]];
    }
}
