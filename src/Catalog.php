<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Lookups in the local catalog, <data>/catalog/rebrickable (docs/adr/0002-catalog-index.md). Every
 * lookup reads one small index file; nothing loads the dumps themselves.
 */
final class Catalog
{
    public const DIR = 'catalog/rebrickable';

    /** @var array<string, array<string, list<string>>> small tables, read once */
    private array $tables = [];

    /** @var ?array<string, string> */
    private ?array $substitutes = null;

    public function __construct(public readonly string $dataDir)
    {
    }

    public function dir(): string
    {
        return $this->dataDir . '/' . self::DIR;
    }

    /** meta.txt of the installed catalog, null when there is none. */
    public function meta(): ?Meta
    {
        return Meta::read($this->dir() . '/meta.txt');
    }

    /** True when a catalog with an index of the current version is installed. */
    public function available(): bool
    {
        return $this->meta()?->get('index_version') === CatalogIndex::VERSION;
    }

    /** When the installed catalog was downloaded (ISO time), null without one. */
    public function date(): ?string
    {
        return $this->available() ? $this->meta()?->get('downloaded') : null;
    }

    /** @return array{set_num: string, name: string, year: string, theme_id: string, num_parts: string, img_url: string}|null */
    public function set(string $setNum): ?array
    {
        foreach ($this->variants(CatalogIndex::base($setNum)) as $set) {
            if ($set['set_num'] === $setNum) {
                return $set;
            }
        }
        return null;
    }

    /**
     * Every variant of a set number ("375" gives 375-1 and 375-2), sorted.
     *
     * @return list<array{set_num: string, name: string, year: string, theme_id: string, num_parts: string, img_url: string}>
     */
    public function variants(string $base): array
    {
        $out = [];
        foreach ($this->lookup('sets', $base, fn (string $num): bool => CatalogIndex::base($num) === $base) as $f) {
            $out[] = ['set_num' => $f[0], 'name' => $f[1], 'year' => $f[2], 'theme_id' => $f[3], 'num_parts' => $f[4], 'img_url' => $f[5] ?? ''];
        }
        usort($out, fn (array $a, array $b): int => strnatcmp($a['set_num'], $b['set_num']));
        return $out;
    }

    /**
     * The catalog set for a LEGO set id. A number without variant matches when the catalog has
     * exactly one variant of it; with several it is ambiguous (#16 lets the user choose).
     *
     * @return array{status: 'found'|'ambiguous'|'none', set: ?array<string, string>, variants: list<string>}
     */
    public function match(SetId $id): array
    {
        if ($id->brand !== 'lego') {
            return ['status' => 'none', 'set' => null, 'variants' => []];
        }
        $variants = $this->variants($id->baseNumber());
        $nums = array_column($variants, 'set_num');
        if ($id->variant() !== null) {
            $set = $this->set($id->number);
            return ['status' => $set === null ? 'none' : 'found', 'set' => $set, 'variants' => $nums];
        }
        if (count($variants) === 1) {
            return ['status' => 'found', 'set' => $variants[0], 'variants' => $nums];
        }
        return ['status' => $variants === [] ? 'none' : 'ambiguous', 'set' => null, 'variants' => $nums];
    }

    /** @return array{id: string, name: string, parent_id: string}|null */
    public function theme(string $id): ?array
    {
        $f = $this->table('themes')[$id] ?? null;
        return $f === null ? null : ['id' => $f[0], 'name' => $f[1], 'parent_id' => $f[2] ?? ''];
    }

    /**
     * Parts that can stand in for each other (#104), from Rebrickable's part_relationships: prints
     * (P), moulds (M), patterns (T) and alternates (A) form groups; pairs (R) and sub-parts (B) do not.
     * Every part of a group maps to one of them (the first by name), so a set's part and an owned
     * substitute meet at the same key. Empty for a catalog downloaded before #104.
     *
     * @return array<string, string> part => the group's part, only for parts in a group
     */
    public function substitutes(): array
    {
        if ($this->substitutes !== null) {
            return $this->substitutes;
        }
        $parent = [];
        $find = function (string $p) use (&$parent): string {
            while (($parent[$p] ?? $p) !== $p) {
                $parent[$p] = $parent[$parent[$p]] ?? $parent[$p];
                $p = $parent[$p];
            }
            return $p;
        };
        foreach (@file($this->dir() . '/index/part_relationships.tsv', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            [$type, $child, $of] = explode("\t", $line) + ['', '', ''];
            if (in_array($type, ['P', 'M', 'T', 'A'], true) && $child !== '' && $of !== '') {
                [$a, $b] = [$find($child), $find($of)];
                if ($a !== $b) {
                    // the root is the smaller name, so the result does not depend on the order of the lines
                    [$keep, $drop] = strcmp($a, $b) < 0 ? [$a, $b] : [$b, $a];
                    $parent[$drop] = $keep;
                    $parent[$keep] ??= $keep;
                }
            }
        }
        $out = [];
        foreach (array_keys($parent) as $p) {
            $out[(string) $p] = $find((string) $p);
        }
        return $this->substitutes = $out;
    }

    /** @return array<string, array{0: string, 1: string}> every theme: id => name, parent id */
    public function themes(): array
    {
        return array_map(fn (array $f): array => [$f[1] ?? '', $f[2] ?? ''], $this->table('themes'));
    }

    /** @return list<string> theme names from the top ("Sample Classics", "Sample Castle") */
    public function themePath(string $id): array
    {
        $path = [];
        while (($theme = $this->theme($id)) !== null && count($path) < 10) {
            array_unshift($path, $theme['name']);
            $id = $theme['parent_id'];
        }
        return $path;
    }

    /** @return array<string, array{id: string, name: string, rgb: string, is_trans: bool}> by id */
    public function colors(): array
    {
        $out = [];
        foreach ($this->table('colors') as $id => $f) {
            $out[$id] = ['id' => $f[0], 'name' => $f[1], 'rgb' => $f[2] ?? '', 'is_trans' => ($f[3] ?? '0') === '1'];
        }
        return $out;
    }

    /** @return array<string, string> category id => name */
    public function categories(): array
    {
        return array_map(fn (array $f): string => $f[1] ?? '', $this->table('part_categories'));
    }

    /** @return array{part_num: string, name: string, cat_id: string, material: string}|null */
    public function part(string $partNum): ?array
    {
        $f = $this->lookup('parts', $partNum)[0] ?? null;
        return $f === null ? null : ['part_num' => $f[0], 'name' => $f[1], 'cat_id' => $f[2], 'material' => $f[3] ?? ''];
    }

    /**
     * Several parts at once, each bucket file read once.
     *
     * @param list<string> $partNums
     * @return array<string, array{part_num: string, name: string, cat_id: string, material: string}>
     */
    public function parts(array $partNums): array
    {
        $out = [];
        foreach ($this->lookupMany('parts', $partNums) as $num => $lines) {
            $f = $lines[0];
            $out[$num] = ['part_num' => $f[0], 'name' => $f[1], 'cat_id' => $f[2], 'material' => $f[3] ?? ''];
        }
        return $out;
    }

    /**
     * The part picker's search (#134): one query for a part number, an element ID, or words. Words
     * (TextMatch: all of them, any order, case and accents ignored) are looked for in the number,
     * the name and the category; a word that is no part of the text may name a colour the part
     * exists in ("3626 yellow"). An element ID comes first, with its colour. Scans the parts index
     * (a few MB), so it is meant for a search box, not a loop.
     *
     * @return list<array{part_num: string, name: string, cat_id: string, material: string, category: string, color_id: ?string, element: ?string}>
     */
    public function searchParts(string $query, int $limit = 20): array
    {
        $words = TextMatch::words($query);
        if ($words === []) {
            return [];
        }
        $q = implode(' ', $words);
        $categories = $this->categories();
        $make = fn (array $f, ?string $color = null, ?string $element = null): array => [
            'part_num' => $f[0], 'name' => $f[1] ?? '', 'cat_id' => $f[2] ?? '', 'material' => $f[3] ?? '',
            'category' => $categories[$f[2] ?? ''] ?? '', 'color_id' => $color, 'element' => $element,
        ];
        $found = [];
        $pending = [];
        $elementId = preg_match('/^[0-9]{5,9}$/', $q) ? $this->element($q) : null;
        $element = $elementId === null ? null : $this->part($elementId['part_num']);
        if ($element !== null) {
            $found[] = [-1, $make([$element['part_num'], $element['name'], $element['cat_id'], $element['material']], $elementId['color_id'], $q)];
        }
        foreach (glob($this->dir() . '/index/parts/*.tsv') ?: [] as $file) {
            foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                if ($element !== null && $f[0] === $element['part_num']) {
                    continue;
                }
                $num = TextMatch::normalize($f[0]);
                $text = $num . ' ' . TextMatch::normalize(($f[1] ?? '') . ' ' . ($categories[$f[2] ?? ''] ?? ''));
                $rank = $num === $q ? 0 : (str_starts_with($num, $q) ? 1 : (TextMatch::matchesWords($text, $words) ? 2 : null));
                if ($rank !== null) {
                    $found[] = [$rank, $make($f)];
                } elseif (count($words) > 1 && count($pending) < 400) {
                    $left = array_values(array_filter($words, fn (string $w): bool => !str_contains($text, $w)));
                    if (count($left) < count($words)) {
                        $pending[] = [$f, $left];
                    }
                }
            }
        }
        $colors = null;
        foreach ($pending as [$f, $left]) {
            $colors ??= array_map(fn (array $c): string => TextMatch::normalize($c['name']), $this->colors());
            $ids = array_keys(array_filter($colors, fn (string $name): bool => TextMatch::matchesWords($name, $left)));
            $have = array_values(array_intersect($ids, $this->partColors($f[0])));
            if ($have !== []) {
                $found[] = [3, $make($f, (string) $have[0])];
            }
        }
        usort($found, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: strnatcmp($a[1]['part_num'], $b[1]['part_num']));
        return array_column(array_slice($found, 0, $limit), 1);
    }

    /** @return list<string> the ids of the colours a part exists in (from the inventories' pictures) */
    public function partColors(string $partNum): array
    {
        $out = [];
        foreach ($this->lookup('images', $partNum) as $f) {
            $out[$f[1]] = true;
        }
        return array_map('strval', array_keys($out));
    }

    /**
     * The categories that hold minifigure parts, in the figure's own order (heads, upper body,
     * lower body, headwear and hair, hip, accessories, then the rest), each with a part to show as
     * its picture.
     *
     * @return list<array{id: string, name: string, sample: string}>
     */
    public function minifigCategories(): array
    {
        $order = ['head' => 0, 'upper' => 1, 'torso' => 1, 'lower' => 2, 'leg' => 2, 'headwear' => 3, 'hair' => 3, 'hip' => 4, 'accessor' => 5];
        $chosen = [];
        foreach ($this->categories() as $id => $name) {
            $text = TextMatch::normalize($name);
            if (!str_contains($text, 'minifig')) {
                continue;
            }
            $rank = 9;
            foreach ($order as $word => $r) {
                if (str_contains($text, $word)) {
                    $rank = min($rank, $r);
                }
            }
            $chosen[(string) $id] = [$rank, ['id' => (string) $id, 'name' => $name, 'sample' => '']];
        }
        // one pass over the parts: the first part of each category is its picture
        foreach (glob($this->dir() . '/index/parts/*.tsv') ?: [] as $file) {
            foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                $cat = $f[2] ?? '';
                if (isset($chosen[$cat]) && ($chosen[$cat][1]['sample'] === '' || strnatcmp($f[0], $chosen[$cat][1]['sample']) < 0)) {
                    $chosen[$cat][1]['sample'] = $f[0];
                }
            }
        }
        $out = array_values($chosen);
        usort($out, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: strnatcasecmp($a[1]['name'], $b[1]['name']));
        return array_column($out, 1);
    }

    /**
     * The parts of a category, by number.
     *
     * @return list<array{part_num: string, name: string, cat_id: string, material: string, category: string, color_id: ?string, element: ?string}>
     */
    public function partsInCategory(string $catId, int $limit = 60): array
    {
        $category = $this->categories()[$catId] ?? '';
        $out = [];
        foreach (glob($this->dir() . '/index/parts/*.tsv') ?: [] as $file) {
            foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                if (($f[2] ?? '') === $catId) {
                    $out[] = ['part_num' => $f[0], 'name' => $f[1] ?? '', 'cat_id' => $catId, 'material' => $f[3] ?? '', 'category' => $category, 'color_id' => null, 'element' => null];
                }
            }
        }
        usort($out, fn (array $a, array $b): int => strnatcmp($a['part_num'], $b['part_num']));
        return array_slice($out, 0, $limit);
    }

    /**
     * Sets by name or number (#24, "fire station"): every word of the query (TextMatch) in the
     * number and name, or the number itself; the number first, then newest first. Reads the set
     * index buckets of the catalog.
     *
     * @return list<array{set_num: string, name: string, year: string, num_parts: string, img_url: string}>
     */
    public function searchSets(string $query, int $limit = 24): array
    {
        $words = TextMatch::words($query);
        if ($words === []) {
            return [];
        }
        $q = implode(' ', $words);
        $found = [];
        foreach (glob($this->dir() . '/index/sets/*.tsv') ?: [] as $file) {
            foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                $num = strtolower($f[0]);
                $rank = $num === $q || CatalogIndex::base($num) === $q ? 0 : (TextMatch::matchesWords(TextMatch::normalize($num . ' ' . ($f[1] ?? '')), $words) ? 1 : null);
                if ($rank !== null) {
                    $found[] = [$rank, ['set_num' => $f[0], 'name' => $f[1] ?? '', 'year' => $f[2] ?? '', 'num_parts' => $f[4] ?? '', 'img_url' => $f[5] ?? '']];
                }
            }
        }
        usort($found, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: strcmp($b[1]['year'], $a[1]['year']) ?: strnatcmp($a[1]['set_num'], $b[1]['set_num']));
        return array_column(array_slice($found, 0, $limit), 1);
    }

    /**
     * Picture URLs of several parts in their colours, each bucket file read once.
     *
     * @param list<array{0: string, 1: string}> $pairs part and colour
     * @return array<string, string> "part<TAB>color" => URL (the part in another colour when that one has none)
     */
    public function partImages(array $pairs): array
    {
        $lines = $this->lookupMany('images', array_column($pairs, 0));
        $out = [];
        foreach ($pairs as [$part, $color]) {
            $any = null;
            foreach ($lines[$part] ?? [] as $f) {
                if ($f[1] === $color) {
                    $any = $f[2];
                    break;
                }
                $any ??= $f[2];
            }
            if ($any !== null) {
                $out["$part\t$color"] = $any;
            }
        }
        return $out;
    }

    /** @return array{fig_num: string, name: string, num_parts: string, img_url: string}|null */
    public function minifig(string $figNum): ?array
    {
        $f = $this->lookup('minifigs', $figNum)[0] ?? null;
        return $f === null ? null : ['fig_num' => $f[0], 'name' => $f[1], 'num_parts' => $f[2], 'img_url' => $f[3] ?? ''];
    }

    /** @return array{part_num: string, color_id: string}|null the part and colour of a LEGO element id */
    public function element(string $elementId): ?array
    {
        $f = $this->lookup('elements', $elementId)[0] ?? null;
        return $f === null ? null : ['part_num' => $f[1], 'color_id' => $f[2]];
    }

    /** A picture URL of a part in a colour, else of the part in any colour. */
    public function partImage(string $partNum, string $colorId): ?string
    {
        $any = null;
        foreach ($this->lookup('images', $partNum) as $f) {
            if ($f[1] === $colorId) {
                return $f[2];
            }
            $any ??= $f[2];
        }
        return $any;
    }

    /** @return list<array{version: int, id: string}> the inventories of a set or minifigure, by version */
    public function inventories(string $setNum): array
    {
        $out = [];
        foreach ($this->lookup('inventories', $setNum) as $f) {
            $out[] = ['version' => (int) $f[1], 'id' => $f[2]];
        }
        usort($out, fn (array $a, array $b): int => $a['version'] <=> $b['version']);
        return $out;
    }

    /**
     * The contents of one inventory of a set: the latest version unless one is asked for.
     *
     * @return array{version: int, versions: list<int>, rows: list<array{kind: string, num: string, color: string, quantity: int, spare: bool}>}|null
     */
    public function inventory(string $setNum, ?int $version = null): ?array
    {
        $inventories = $this->inventories($setNum);
        $chosen = null;
        foreach ($inventories as $inv) {
            if ($version === null || $inv['version'] === $version) {
                $chosen = $inv;
            }
        }
        if ($chosen === null) {
            return null;
        }
        $rows = [];
        foreach ($this->lookup('contents', $chosen['id']) as $f) {
            $rows[] = ['kind' => $f[1], 'num' => $f[2], 'color' => $f[3], 'quantity' => (int) $f[4], 'spare' => ($f[5] ?? '0') === '1'];
        }
        return ['version' => $chosen['version'], 'versions' => array_column($inventories, 'version'), 'rows' => $rows];
    }

    /**
     * The lines of a bucketed index whose first field is $key (or passes $match).
     *
     * @param ?\Closure(string): bool $match decides on the first field instead of equality
     * @return list<list<string>>
     */
    private function lookup(string $index, string $key, ?\Closure $match = null): array
    {
        $file = $this->dir() . "/index/$index/" . CatalogIndex::bucket($key, CatalogIndex::BUCKETS[$index]) . '.tsv';
        $fh = is_file($file) ? @fopen($file, 'rb') : false;
        if ($fh === false) {
            return [];
        }
        $out = [];
        $prefix = $key . "\t";
        while (($line = fgets($fh)) !== false) {
            if ($match === null ? str_starts_with($line, $prefix) : $match(strstr($line, "\t", true) ?: '')) {
                $out[] = explode("\t", rtrim($line, "\n"));
            }
        }
        fclose($fh);
        return $out;
    }

    /**
     * The lines of a bucketed index for several keys, grouped by key; each bucket file is read once.
     *
     * @param list<string> $keys
     * @return array<string, list<list<string>>>
     */
    private function lookupMany(string $index, array $keys): array
    {
        $byBucket = [];
        foreach (array_unique($keys) as $key) {
            $byBucket[CatalogIndex::bucket($key, CatalogIndex::BUCKETS[$index])][$key] = true;
        }
        $out = [];
        foreach ($byBucket as $bucket => $wanted) {
            foreach (@file($this->dir() . "/index/$index/$bucket.tsv", FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                if (isset($wanted[$f[0]])) {
                    $out[$f[0]][] = $f;
                }
            }
        }
        return $out;
    }

    /** @return array<string, list<string>> a small index table by its first field */
    private function table(string $name): array
    {
        if (!isset($this->tables[$name])) {
            $this->tables[$name] = [];
            foreach (@file($this->dir() . "/index/$name.tsv", FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                $this->tables[$name][$f[0]] = $f;
            }
        }
        return $this->tables[$name];
    }
}
