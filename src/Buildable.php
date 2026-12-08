<?php

declare(strict_types=1);

namespace Studstash;

/**
 * What can be built from the parts in the house (#22, docs/adr/0005-buildable.md): every catalog
 * set in the build index (BuildIndex) and every imported MOC is compared with the parts library.
 * One pass over build/sets.tsv: a set is skipped as soon as its missing pieces pass the limit,
 * and before that when even all owned pieces could not make up its size. Results are cached in
 * cache/buildable/ by the catalog, the owned parts and the options, so the page answers at once
 * until the collection or the catalog changes.
 */
final class Buildable
{
    /** Results kept per search, best first. */
    public const LIMIT = 60;

    /** Cache files kept; the oldest go first. */
    private const CACHE_FILES = 20;

    /**
     * Themes left out unless asked for (#144): not real builds. Matched by Rebrickable's theme ids
     * and, for the sub-themes of the same kind under many parents, by name: books and magazines,
     * gear (key chains, magnets, storage, clocks), bulk bricks, supplementary and service packs, and
     * collectible minifigures.
     */
    public const SKIP_THEMES = ['497', '501', '254', '443', '535'];
    public const SKIP_NAMES = ['books', 'gear', 'bulk bricks', 'supplemental', 'service packs', 'collectible minifigures', 'key chain', 'magnets'];

    /** The default options of find(). */
    public const OPTIONS = ['missing' => 3, 'any' => false, 'exclude' => [], 'min' => 0, 'all' => true, 'sort' => 'match', 'sources' => [], 'file' => '', 'subs' => false];

    /** Sort orders of find(): best match, largest, newest, by name. */
    public const SORTS = ['match', 'size', 'year', 'name'];

    /** Sources shown per result: the owned sets (or lots) that supply most of its parts. */
    private const SOURCES = 3;

    public function __construct(private readonly string $dataDir, private readonly Catalog $catalog)
    {
    }

    /**
     * @param array<string, int> $owned "part,color" => pieces owned
     * @param array{missing?: int, any?: bool, exclude?: list<string>, min?: int, all?: bool, sort?: string, sources?: array<string, array<string, int>>} $options
     *   missing: up to this many pieces missing; any: in any colour; exclude: catalog set numbers left
     *   out (the sets owned); min: fewer pieces are left out; all: false leaves out SKIP_THEMES and
     *   minifigure packs; sort: one of SORTS; sources: "part,color" => owner => pieces, to name the
     *   owned sets that supply most of each result's parts; file: another file in the build index
     *   format to search instead (the MOCs from Rebrickable, RebrickableMocs::index()); subs: a part
     *   counts for its prints, moulds, patterns and alternates (#104, Catalog::substitutes())
     * @return array{results: list<array{set_num: string, name: string, year: string, pieces: int, missing: int, rows: list<array{part: string, color: string, quantity: int}>, sources: list<array{0: string, 1: int}>}>,
     *   checked: int, skipped: int, seconds: float, cached: bool, index: bool}
     */
    public function find(array $owned, array $options = []): array
    {
        $o = $options + self::OPTIONS;
        $maxMissing = (int) $o['missing'];
        $ignoreColor = (bool) $o['any'];
        $exclude = $o['exclude'];
        $file = $o['file'] !== '' ? (string) $o['file'] : $this->catalog->dir() . '/' . BuildIndex::FILE;
        if ($o['file'] !== '' ? !is_file($file) : !BuildIndex::current($this->catalog->dir())) {
            return ['results' => [], 'checked' => 0, 'skipped' => 0, 'seconds' => 0.0, 'cached' => false, 'index' => false];
        }
        ksort($owned);
        sort($exclude);
        $sources = $o['sources'];
        ksort($sources);
        $key = sha1((string) json_encode([BuildIndex::VERSION, $file, (string) filemtime($file), $owned, $maxMissing, $ignoreColor, $exclude, (int) $o['min'], (bool) $o['all'], (string) $o['sort'], (bool) $o['subs'], md5((string) json_encode($sources))]));
        $cache = $this->dataDir . "/cache/buildable/$key.json";
        $hit = is_file($cache) ? json_decode((string) file_get_contents($cache), true) : null;
        if (is_array($hit)) {
            return ['cached' => true] + $hit;
        }
        $start = microtime(true);
        $map = $o['subs'] ? $this->catalog->substitutes() : [];
        $have = self::canonical($ignoreColor ? self::byPart($owned) : $owned, $map);
        $total = array_sum($have);
        $skip = array_flip($exclude);
        $themes = $o['all'] ? [] : $this->skippedThemes();
        $results = [];
        $checked = 0;
        $skipped = 0;
        $fh = fopen($file, 'rb');
        while ($fh !== false && ($line = fgets($fh)) !== false) {
            [$num, $name, $year, $pieces, $items, $byPart, $theme, $figs] = explode("\t", rtrim($line, "\n"), 8) + ['', '', '', '0', '', '', '', '0'];
            $checked++;
            if (!$o['all'] && (isset($themes[$theme]) || $figs === '1')) {
                $skipped++;
                continue;
            }
            // all owned pieces together are too few: no need to look at the parts
            if (isset($skip[$num]) || (int) $pieces < $o['min'] || (int) $pieces - $total > $maxMissing) {
                continue;
            }
            $rows = self::compare($ignoreColor ? $byPart : $items, $have, $maxMissing, $map);
            if ($rows !== null) {
                $rows = $ignoreColor ? self::withColors($rows, $items) : $rows;
                $results[] = ['set_num' => $num, 'name' => $name, 'year' => $year, 'pieces' => (int) $pieces, 'missing' => array_sum(array_column($rows, 'quantity')), 'rows' => $rows, 'items' => $ignoreColor ? $byPart : $items];
            }
        }
        if ($fh !== false) {
            fclose($fh);
        }
        $order = match ($o['sort']) {
            'size' => fn (array $r): array => [-$r['pieces'], $r['missing'], $r['set_num']],
            'year' => fn (array $r): array => [-(int) $r['year'], $r['missing'], $r['set_num']],
            'name' => fn (array $r): array => [mb_strtolower($r['name']), $r['set_num']],
            default => fn (array $r): array => [$r['missing'], -$r['pieces'], $r['set_num']],
        };
        usort($results, fn (array $a, array $b): int => $order($a) <=> $order($b));
        $results = array_slice($results, 0, self::LIMIT);
        $by = self::canonicalSources($ignoreColor ? self::sourcesByPart($sources) : $sources, $map);
        foreach ($results as &$r) {
            $r['sources'] = self::sources($r['items'], $have, $by, $map);
            unset($r['items']);
        }
        unset($r);
        $out = ['results' => $results, 'checked' => $checked, 'skipped' => $skipped, 'seconds' => round(microtime(true) - $start, 3), 'index' => true];
        $this->store($cache, $out);
        return ['cached' => false] + $out;
    }

    /**
     * The theme ids left out by default: SKIP_THEMES, themes named in SKIP_NAMES, and every theme
     * below one of them.
     *
     * @return array<string, true>
     */
    public function skippedThemes(): array
    {
        $themes = $this->catalog->themes();
        $out = [];
        foreach (array_keys($themes) as $id) {
            $at = (string) $id;
            for ($depth = 0; $at !== '' && $depth < 10; $depth++) {
                if (in_array($at, self::SKIP_THEMES, true) || in_array(mb_strtolower($themes[$at][0] ?? ''), self::SKIP_NAMES, true)) {
                    $out[(string) $id] = true;
                    break;
                }
                $at = $themes[$at][1] ?? '';
            }
        }
        return $out;
    }

    /**
     * The owned sets (or lots, figures) that supply most of a result's parts: each item takes what
     * the house has of it, from the owners with the most of that part first.
     *
     * @param array<string, int> $have
     * @param array<string, array<string, int>> $sources
     * @return list<array{0: string, 1: int}> owner, pieces; the largest first
     */
    private static function sources(string $items, array $have, array $sources, array $map = []): array
    {
        $supply = [];
        foreach ($items === '' ? [] : explode(';', $items) as $item) {
            $eq = (int) strrpos($item, '=');
            $key = self::canon(substr($item, 0, $eq), $map);
            $left = min((int) substr($item, $eq + 1), $have[$key] ?? 0);
            $from = $sources[$key] ?? [];
            arsort($from);
            foreach ($from as $owner => $qty) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, $qty);
                $supply[$owner] = ($supply[$owner] ?? 0) + $take;
                $left -= $take;
            }
        }
        uksort($supply, fn (string $a, string $b): int => [$supply[$b], $a] <=> [$supply[$a], $b]);
        $out = [];
        foreach (array_slice($supply, 0, self::SOURCES, true) as $owner => $qty) {
            $out[] = [(string) $owner, $qty];
        }
        return $out;
    }

    /**
     * @param array<string, array<string, int>> $sources "part,color" => owner => pieces
     * @return array<string, array<string, int>> "part" => owner => pieces in any colour
     */
    private static function sourcesByPart(array $sources): array
    {
        $out = [];
        foreach ($sources as $key => $owners) {
            $part = substr((string) $key, 0, (int) strrpos((string) $key, ','));
            foreach ($owners as $owner => $qty) {
                $out[$part][$owner] = ($out[$part][$owner] ?? 0) + $qty;
            }
        }
        return $out;
    }

    /**
     * Who owns how many of each part, from the parts library's rows, for find()'s sources.
     *
     * @param list<array{part: string, color: string, sets?: array<string, int>}> $rows
     * @return array<string, array<string, int>>
     */
    public static function owners(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (($r['sets'] ?? []) !== []) {
                $out["{$r['part']},{$r['color']}"] = $r['sets'];
            }
        }
        return $out;
    }

    /**
     * What one catalog set (or a MOC of $file) misses, from its line in the build index; null when it is not there.
     *
     * @param array<string, int> $owned
     * @return ?list<array{part: string, color: string, quantity: int}>
     */
    public function missingFor(string $setNum, array $owned, bool $ignoreColor, string $file = '', bool $subs = false): ?array
    {
        $fh = $file !== '' ? (is_file($file) ? fopen($file, 'rb') : false) : (BuildIndex::current($this->catalog->dir()) ? fopen($this->catalog->dir() . '/' . BuildIndex::FILE, 'rb') : false);
        $rows = null;
        while ($fh !== false && ($line = fgets($fh)) !== false) {
            if (str_starts_with($line, "$setNum\t")) {
                $f = explode("\t", rtrim($line, "\n"), 8) + ['', '', '', '', '', ''];
                $map = $subs ? $this->catalog->substitutes() : [];
                $rows = $ignoreColor
                    ? self::withColors((array) self::compare($f[5], self::canonical(self::byPart($owned), $map), PHP_INT_MAX, $map), $f[4])
                    : self::compare($f[4], self::canonical($owned, $map), PHP_INT_MAX, $map);
                break;
            }
        }
        if ($fh !== false) {
            fclose($fh);
        }
        return $rows;
    }

    /**
     * What a parts list (an imported MOC) misses, or null when more than $maxMissing.
     *
     * @param list<array{part: string, color: string, quantity: int, kind: string}> $rows
     * @param array<string, int> $owned
     * @return ?list<array{part: string, color: string, quantity: int}>
     */
    public function missingOf(array $rows, array $owned, bool $ignoreColor, int $maxMissing = PHP_INT_MAX, bool $subs = false): ?array
    {
        $items = [];
        foreach ($rows as $r) {
            if ($r['kind'] === 'minifig') {
                foreach ($this->catalog->inventory($r['part'])['rows'] ?? [] as $p) {
                    if ($p['kind'] === 'part' && !$p['spare']) {
                        $items["{$p['num']},{$p['color']}"] = ($items["{$p['num']},{$p['color']}"] ?? 0) + $p['quantity'] * $r['quantity'];
                    }
                }
                continue;
            }
            $items["{$r['part']},{$r['color']}"] = ($items["{$r['part']},{$r['color']}"] ?? 0) + $r['quantity'];
        }
        [$list, $byPart] = BuildIndex::encode($items);
        $map = $subs ? $this->catalog->substitutes() : [];
        if (!$ignoreColor) {
            return self::compare($list, self::canonical($owned, $map), $maxMissing, $map);
        }
        $rows = self::compare($byPart, self::canonical(self::byPart($owned), $map), $maxMissing, $map);
        return $rows === null ? null : self::withColors($rows, $list);
    }

    /**
     * The owned pieces as a map for find(): the parts library's rows.
     *
     * @param list<array{part: string, color: string, quantity: int}> $rows
     * @return array<string, int>
     */
    public static function owned(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out["{$r['part']},{$r['color']}"] = ($out["{$r['part']},{$r['color']}"] ?? 0) + $r['quantity'];
        }
        return $out;
    }

    /**
     * The missing pieces of one item list ("key=qty;...", key "part,color" or just "part"), or null
     * as soon as there are more than $max. Every key is there once, so each item is compared on
     * its own and the loop stops at the first item over the limit.
     *
     * @param array<string, int> $have
     * @return ?list<array{part: string, color: string, quantity: int}>
     */
    private static function missing(string $items, array $have, int $max, array $map = []): ?array
    {
        $rows = [];
        $missing = 0;
        foreach ($items === '' ? [] : explode(';', $items) as $item) {
            $eq = (int) strrpos($item, '=');
            $key = substr($item, 0, $eq);
            $short = (int) substr($item, $eq + 1) - ($have[$map === [] ? $key : self::canon($key, $map)] ?? 0);
            if ($short <= 0) {
                continue;
            }
            $missing += $short;
            if ($missing > $max) {
                return null;
            }
            [$part, $color] = explode(',', $key, 2) + ['', ''];
            $rows[] = ['part' => $part, 'color' => $color, 'quantity' => $short];
        }
        return $rows;
    }

    /**
     * missing() with substitutes (#104): the quick pass with its early stop looks up each item under
     * its group's key; a set with two parts of one group could count the same owned pieces twice
     * there, so the sets that pass are compared once more with the items of a group added up. The
     * missing rows keep the set's own part numbers.
     *
     * @param array<string, int> $have keyed by the group's part (canonical())
     * @param array<string, string> $map Catalog::substitutes(); empty: no substitutes
     * @return ?list<array{part: string, color: string, quantity: int}>
     */
    private static function compare(string $items, array $have, int $max, array $map): ?array
    {
        $rows = self::missing($items, $have, $max, $map);
        if ($map === [] || $rows === null) {
            return $rows;
        }
        $need = [];
        $first = [];
        foreach ($items === '' ? [] : explode(';', $items) as $item) {
            $eq = (int) strrpos($item, '=');
            $key = substr($item, 0, $eq);
            $look = self::canon($key, $map);
            $need[$look] = ($need[$look] ?? 0) + (int) substr($item, $eq + 1);
            $first[$look] ??= $key;
        }
        $rows = [];
        $missing = 0;
        foreach ($need as $look => $qty) {
            $short = $qty - ($have[$look] ?? 0);
            if ($short <= 0) {
                continue;
            }
            $missing += $short;
            if ($missing > $max) {
                return null;
            }
            [$part, $color] = explode(',', $first[$look], 2) + ['', ''];
            $rows[] = ['part' => $part, 'color' => $color, 'quantity' => $short];
        }
        return $rows;
    }

    /** A key ("part,color" or "part") under its substitute group's part. @param array<string, string> $map */
    private static function canon(string $key, array $map): string
    {
        $comma = strrpos($key, ',');
        if ($comma === false) {
            return $map[$key] ?? $key;
        }
        $part = substr($key, 0, $comma);
        return isset($map[$part]) ? $map[$part] . substr($key, $comma) : $key;
    }

    /**
     * Owned pieces added up by substitute group.
     *
     * @param array<string, int> $have @param array<string, string> $map
     * @return array<string, int>
     */
    private static function canonical(array $have, array $map): array
    {
        if ($map === []) {
            return $have;
        }
        $out = [];
        foreach ($have as $key => $qty) {
            $look = self::canon((string) $key, $map);
            $out[$look] = ($out[$look] ?? 0) + $qty;
        }
        return $out;
    }

    /**
     * @param array<string, array<string, int>> $sources @param array<string, string> $map
     * @return array<string, array<string, int>> by substitute group
     */
    private static function canonicalSources(array $sources, array $map): array
    {
        if ($map === []) {
            return $sources;
        }
        $out = [];
        foreach ($sources as $key => $owners) {
            $look = self::canon((string) $key, $map);
            foreach ($owners as $owner => $qty) {
                $out[$look][$owner] = ($out[$look][$owner] ?? 0) + $qty;
            }
        }
        return $out;
    }

    /**
     * Missing parts counted in any colour get the first colour the set uses them in, for the
     * picture and the wanted list.
     *
     * @param list<array{part: string, color: string, quantity: int}> $rows
     * @return list<array{part: string, color: string, quantity: int}>
     */
    private static function withColors(array $rows, string $items): array
    {
        foreach ($rows as &$r) {
            $at = strpos(";$items", ";{$r['part']},");
            $r['color'] = $at === false ? '' : (string) strstr(substr($items, $at + strlen($r['part']) + 1), '=', true);
        }
        unset($r);
        return $rows;
    }

    /** @param array<string, int> $owned @return array<string, int> pieces per part, any colour */
    private static function byPart(array $owned): array
    {
        $out = [];
        foreach ($owned as $key => $qty) {
            $part = substr((string) $key, 0, (int) strrpos((string) $key, ','));
            $out[$part] = ($out[$part] ?? 0) + $qty;
        }
        return $out;
    }

    /** @param array<string, mixed> $result */
    private function store(string $cache, array $result): void
    {
        $dir = dirname($cache);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
            return;
        }
        AtomicFile::write($cache, (string) json_encode($result));
        $files = glob("$dir/*.json") ?: [];
        if (count($files) > self::CACHE_FILES) {
            usort($files, fn (string $a, string $b): int => filemtime($a) <=> filemtime($b));
            foreach (array_slice($files, 0, count($files) - self::CACHE_FILES) as $old) {
                @unlink($old);
            }
        }
    }
}
