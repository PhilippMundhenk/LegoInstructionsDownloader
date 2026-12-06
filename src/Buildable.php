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

    public function __construct(private readonly string $dataDir, private readonly Catalog $catalog)
    {
    }

    /**
     * @param array<string, int> $owned "part,color" => pieces owned
     * @param list<string> $exclude catalog set numbers left out (the sets owned)
     * @return array{results: list<array{set_num: string, name: string, year: string, pieces: int, missing: int, rows: list<array{part: string, color: string, quantity: int}>}>,
     *   checked: int, seconds: float, cached: bool, index: bool}
     */
    public function find(array $owned, int $maxMissing, bool $ignoreColor, array $exclude): array
    {
        $file = $this->catalog->dir() . '/' . BuildIndex::FILE;
        if (!BuildIndex::current($this->catalog->dir())) {
            return ['results' => [], 'checked' => 0, 'seconds' => 0.0, 'cached' => false, 'index' => false];
        }
        ksort($owned);
        sort($exclude);
        $key = sha1((string) json_encode([BuildIndex::VERSION, (string) filemtime($file), $owned, $maxMissing, $ignoreColor, $exclude]));
        $cache = $this->dataDir . "/cache/buildable/$key.json";
        $hit = is_file($cache) ? json_decode((string) file_get_contents($cache), true) : null;
        if (is_array($hit)) {
            return ['cached' => true] + $hit;
        }
        $start = microtime(true);
        $have = $ignoreColor ? self::byPart($owned) : $owned;
        $total = array_sum($have);
        $skip = array_flip($exclude);
        $results = [];
        $checked = 0;
        $fh = fopen($file, 'rb');
        while ($fh !== false && ($line = fgets($fh)) !== false) {
            [$num, $name, $year, $pieces, $items, $byPart] = explode("\t", rtrim($line, "\n"), 6) + ['', '', '', '0', '', ''];
            $checked++;
            // all owned pieces together are too few: no need to look at the parts
            if (isset($skip[$num]) || (int) $pieces - $total > $maxMissing) {
                continue;
            }
            $rows = self::missing($ignoreColor ? $byPart : $items, $have, $maxMissing);
            if ($rows !== null) {
                $rows = $ignoreColor ? self::withColors($rows, $items) : $rows;
                $results[] = ['set_num' => $num, 'name' => $name, 'year' => $year, 'pieces' => (int) $pieces, 'missing' => array_sum(array_column($rows, 'quantity')), 'rows' => $rows];
            }
        }
        if ($fh !== false) {
            fclose($fh);
        }
        usort($results, fn (array $a, array $b): int => [$a['missing'], -$a['pieces'], $a['set_num']] <=> [$b['missing'], -$b['pieces'], $b['set_num']]);
        $out = ['results' => array_slice($results, 0, self::LIMIT), 'checked' => $checked, 'seconds' => round(microtime(true) - $start, 3), 'index' => true];
        $this->store($cache, $out);
        return ['cached' => false] + $out;
    }

    /**
     * What one catalog set misses, from its line in the build index; null when it is not there.
     *
     * @param array<string, int> $owned
     * @return ?list<array{part: string, color: string, quantity: int}>
     */
    public function missingFor(string $setNum, array $owned, bool $ignoreColor): ?array
    {
        $fh = BuildIndex::current($this->catalog->dir()) ? fopen($this->catalog->dir() . '/' . BuildIndex::FILE, 'rb') : false;
        $rows = null;
        while ($fh !== false && ($line = fgets($fh)) !== false) {
            if (str_starts_with($line, "$setNum\t")) {
                $f = explode("\t", rtrim($line, "\n"), 6) + ['', '', '', '', '', ''];
                $rows = $ignoreColor ? self::withColors((array) self::missing($f[5], self::byPart($owned), PHP_INT_MAX), $f[4]) : self::missing($f[4], $owned, PHP_INT_MAX);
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
    public function missingOf(array $rows, array $owned, bool $ignoreColor, int $maxMissing = PHP_INT_MAX): ?array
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
        if (!$ignoreColor) {
            return self::missing($list, $owned, $maxMissing);
        }
        $rows = self::missing($byPart, self::byPart($owned), $maxMissing);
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
    private static function missing(string $items, array $have, int $max): ?array
    {
        $rows = [];
        $missing = 0;
        foreach ($items === '' ? [] : explode(';', $items) as $item) {
            $eq = (int) strrpos($item, '=');
            $key = substr($item, 0, $eq);
            $short = (int) substr($item, $eq + 1) - ($have[$key] ?? 0);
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
