<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The precomputed index of what every catalog set is made of (#22, docs/adr/0005-buildable.md):
 * <catalog>/build/sets.tsv, one line per set with its latest inventory, the minifigures and the
 * sets of a multipack expanded into their parts, spare parts left out:
 *
 *   set_num <TAB> name <TAB> year <TAB> pieces <TAB> part,color=qty;... <TAB> part=qty;... <TAB> theme_id <TAB> figs
 *
 * The part=qty column adds up each part over its colours, for searches in any colour; figs is 1 for
 * a set made of nothing but minifigures (a minifigure pack, #144), so the search can leave it out.
 *
 * It is built from the bucketed index files (ADR 0002), one bucket at a time, so memory stays
 * small: two passes over contents/ (the minifigures and the multipacks' sets first, then the sets).
 * Finding what can be built (Buildable) then reads this one file from top to bottom.
 */
final class BuildIndex
{
    /** Changes when the format above changes; an index of another version is rebuilt. */
    public const VERSION = '2';

    public const FILE = 'build/sets.tsv';

    /** Whether the index of a catalog folder exists in the current version. */
    public static function current(string $dir): bool
    {
        return is_file("$dir/" . self::FILE) && trim((string) @file_get_contents("$dir/build/version.txt")) === self::VERSION;
    }

    /**
     * Builds the index unless it is current; under a lock, so two requests never build it twice.
     *
     * @return ?int sets written, null when it was current or another process is building it
     */
    public static function ensure(Catalog $catalog): ?int
    {
        if (!$catalog->available() || self::current($catalog->dir())) {
            return null;
        }
        $lock = Lock::acquire($catalog->dataDir, 'build-index', false);
        if ($lock === null) {
            return null;
        }
        $count = self::current($catalog->dir()) ? null : self::build($catalog->dir());
        $lock->release();
        return $count;
    }

    /**
     * Builds <dir>/build from <dir>/index.
     *
     * @return int sets written
     * @throws \RuntimeException when the index cannot be written
     */
    public static function build(string $dir): int
    {
        $sets = [];
        $figs = [];
        // the latest inventory of every set and minifigure
        foreach (glob("$dir/index/inventories/*.tsv") ?: [] as $file) {
            foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                [$num, $version, $inv] = explode("\t", $line) + ['', '0', ''];
                $latest = str_starts_with($num, 'fig-') ? $figs[$num] ?? null : $sets[$num] ?? null;
                if ($latest === null || (int) $version > $latest[0]) {
                    if (str_starts_with($num, 'fig-')) {
                        $figs[$num] = [(int) $version, $inv];
                    } else {
                        $sets[$num] = [(int) $version, $inv];
                    }
                }
            }
        }
        $setOf = [];
        foreach ($sets as $num => [, $inv]) {
            $setOf[$inv] = $num;
        }
        $figOf = [];
        foreach ($figs as $num => [, $inv]) {
            $figOf[$inv] = $num;
        }
        unset($sets, $figs);

        // pass 1: the parts of every minifigure and which sets are inside a multipack
        $figParts = [];
        $subsets = [];
        self::eachBucket($dir, function (array $rows) use ($figOf, $setOf, &$figParts, &$subsets): void {
            foreach ($rows as $inv => $lines) {
                foreach ($lines as $f) {
                    if (isset($figOf[$inv]) && $f[1] === 'part' && ($f[5] ?? '0') !== '1') {
                        $figParts[$figOf[$inv]]["{$f[2]},{$f[3]}"] = ($figParts[$figOf[$inv]]["{$f[2]},{$f[3]}"] ?? 0) + (int) $f[4];
                    } elseif (isset($setOf[$inv]) && $f[1] === 'set') {
                        $subsets[$f[2]] = [];
                    }
                }
            }
        });
        // the sets inside multipacks: their own parts, collected in the same pass below
        $info = self::setInfo($dir);
        $out = "$dir/build";
        if (!is_dir($out) && !@mkdir($out, 0777, true)) {
            throw new \RuntimeException("cannot create $out");
        }
        $tmp = "$out/sets.tsv.tmp";
        $fh = @fopen($tmp, 'wb');
        if ($fh === false) {
            throw new \RuntimeException("cannot write $tmp");
        }
        // pass 2: every set's parts; multipacks wait until their sets are known
        $packs = [];
        $count = 0;
        $write = static function (string $num, array $items, bool $figs = false) use ($fh, $info, &$count): void {
            $pieces = array_sum($items);
            if ($pieces <= 0) {
                return;
            }
            [$list, $byPart] = self::encode($items);
            [$name, $year, $theme] = $info[$num] ?? ['', '', ''];
            fwrite($fh, "$num\t" . str_replace("\t", ' ', $name) . "\t$year\t$pieces\t$list\t$byPart\t$theme\t" . ($figs ? '1' : '0') . "\n");
            $count++;
        };
        self::eachBucket($dir, function (array $rows) use ($setOf, $figParts, &$subsets, &$packs, $write): void {
            foreach ($rows as $inv => $lines) {
                $num = $setOf[$inv] ?? null;
                if ($num === null) {
                    continue;
                }
                $items = [];
                $inside = [];
                $own = false;
                foreach ($lines as $f) {
                    $qty = (int) $f[4];
                    if (($f[5] ?? '0') === '1') {
                        continue;
                    }
                    if ($f[1] === 'part') {
                        $items["{$f[2]},{$f[3]}"] = ($items["{$f[2]},{$f[3]}"] ?? 0) + $qty;
                        $own = true;
                    } elseif ($f[1] === 'minifig') {
                        foreach ($figParts[$f[2]] ?? [] as $key => $n) {
                            $items[$key] = ($items[$key] ?? 0) + $n * $qty;
                        }
                    } elseif ($f[1] === 'set') {
                        $inside[$f[2]] = ($inside[$f[2]] ?? 0) + $qty;
                    }
                }
                if (array_key_exists($num, $subsets)) {
                    $subsets[$num] = $items;
                }
                if ($inside !== []) {
                    $packs[$num] = [$items, $inside];
                    continue;
                }
                // nothing but minifigures: a minifigure pack (#144)
                $write($num, $items, !$own);
            }
        });
        foreach ($packs as $num => [$items, $inside]) {
            foreach ($inside as $sub => $qty) {
                foreach ($subsets[$sub] ?? [] as $key => $n) {
                    $items[$key] = ($items[$key] ?? 0) + $n * $qty;
                }
            }
            $write($num, $items);
        }
        fclose($fh);
        if (!@rename($tmp, "$dir/" . self::FILE) || !AtomicFile::write("$out/version.txt", self::VERSION . "\n")) {
            throw new \RuntimeException("cannot write $out");
        }
        return $count;
    }

    /**
     * The two item columns of a parts list: "part,color=qty;..." and "part=qty;...".
     *
     * @param array<string, int> $items "part,color" => pieces
     * @return array{0: string, 1: string}
     */
    public static function encode(array $items): array
    {
        $list = [];
        $parts = [];
        foreach ($items as $key => $qty) {
            $list[] = "$key=$qty";
            $part = substr((string) $key, 0, (int) strrpos((string) $key, ','));
            $parts[$part] = ($parts[$part] ?? 0) + $qty;
        }
        $byPart = [];
        foreach ($parts as $part => $qty) {
            $byPart[] = "$part=$qty";
        }
        return [implode(';', $list), implode(';', $byPart)];
    }

    /**
     * Calls $each with the lines of one contents bucket at a time, grouped by inventory id.
     *
     * @param \Closure(array<string, list<list<string>>>): void $each
     */
    private static function eachBucket(string $dir, \Closure $each): void
    {
        foreach (glob("$dir/index/contents/*.tsv") ?: [] as $file) {
            $rows = [];
            foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                if (count($f) >= 5) {
                    $rows[$f[0]][] = $f;
                }
            }
            $each($rows);
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> set number => name, year, theme id */
    private static function setInfo(string $dir): array
    {
        $out = [];
        foreach (glob("$dir/index/sets/*.tsv") ?: [] as $file) {
            foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $f = explode("\t", $line);
                $out[$f[0]] = [$f[1] ?? '', $f[2] ?? '', $f[3] ?? ''];
            }
        }
        return $out;
    }
}
