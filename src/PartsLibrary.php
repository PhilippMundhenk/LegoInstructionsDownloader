<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The house-wide parts library (#19, docs/adr/0001-storage.md): the parts.tsv of every set that is
 * not sold, times the set's quantity (without its spares when the set says `spares: no`), plus its
 * corrections in parts-adjust.tsv once, minus its missing parts in missing.tsv (#26) once, plus the loose parts lots and loose minifigures (#47),
 * summed per part and colour; negative totals count as zero. Sources are keyed by set id,
 * "@lot/<slug>" and "@fig/<slug>". A minifigure counts as its parts
 * (from the catalog's inventory of the figure). Names, colours, categories and pictures come from
 * the catalog.
 */
final class PartsLibrary
{
    /** Changes when the shape of the cached totals changes. */
    public const CACHE_VERSION = '1';

    /** @var array<string, string> fingerprints by tag, and the file list under "\0" */
    private array $fingerprints = [];

    /** @var array<string, ?array<string, mixed>> minifigure inventories already looked up */
    private array $figs = [];

    public function __construct(private readonly Library $library, private readonly Catalog $catalog)
    {
    }

    /**
     * The tag filter's choices (Tags::options(), which reads every set), kept in cache/ like the
     * totals while nothing changed (#121).
     *
     * @return array<string, string>
     */
    public function tagOptions(): array
    {
        $fingerprint = $this->fingerprint();
        $cache = $this->library->dataDir . '/cache/tag-options.json';
        $cached = json_decode((string) @file_get_contents($cache), true);
        if (is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint && is_array($cached['options'] ?? null)) {
            return $cached['options'];
        }
        $options = $this->tags()->options();
        if (is_dir(dirname($cache)) || @mkdir(dirname($cache), 0777, true)) {
            AtomicFile::write($cache, (string) json_encode(['fingerprint' => $fingerprint, 'options' => $options], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        return $options;
    }

    /** The tags of the sets, for the filter of the parts pages (#100). */
    public function tags(): Tags
    {
        return new Tags($this->library);
    }

    /**
     * @param string $tag only the sets with this tag ("group=value", #100); loose parts and figures are left out
     * @return array{
     *   rows: list<array{part: string, color: string, quantity: int, spare: int, sets: array<string, int>, corrected: bool, missing: int, name: string, cat_id: string, image: bool}>,
     *   sets: array<string, string>,
     *   missing: list<string>
     * } rows sorted by part and colour; sets that count (id => title); counted sets without parts.tsv
     */
    public function totals(string $tag = ''): array
    {
        // #121: summing every parts list and looking up thousands of parts takes seconds on a real
        // collection; the result is kept in cache/ and used while nothing it depends on changed
        $fingerprint = $this->fingerprint($tag);
        $cache = $this->library->dataDir . '/cache/parts-totals-' . md5($tag) . '.json';
        $cached = json_decode((string) @file_get_contents($cache), true);
        if (is_array($cached) && ($cached['fingerprint'] ?? null) === $fingerprint && is_array($cached['totals'] ?? null)) {
            return $cached['totals'];
        }
        $totals = $this->compute($tag);
        if (is_dir(dirname($cache)) || @mkdir(dirname($cache), 0777, true)) {
            AtomicFile::write($cache, (string) json_encode(['fingerprint' => $fingerprint, 'totals' => $totals], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        return $totals;
    }

    /**
     * What the totals depend on, as one string: size, inode and change time of every text file of
     * the sets (set.txt, parts.tsv, corrections, missing parts, the files of earlier versions), of the
     * loose parts and figures, the tag groups and the catalog's meta.txt. Every change the app makes
     * writes a new file (AtomicFile), so it shows here; a stat per file is far cheaper than reading.
     */
    public function fingerprint(string $tag = ''): string
    {
        // one request asks for it more than once (totals, tag options): the files are read once
        return $this->fingerprints[$tag] ??= md5($tag . "\t" . ($this->fingerprints["\0"] ??= $this->stats()));
    }

    /** The size, inode and change time of every file the totals depend on, one line each. */
    private function stats(): string
    {
        $data = $this->library->dataDir;
        $dirs = [];
        foreach (glob("$data/sets/*/*", GLOB_ONLYDIR) ?: [] as $dir) {
            $dirs[] = $dir;
        }
        foreach (glob("$data/*", GLOB_ONLYDIR) ?: [] as $dir) {
            if (preg_match('/^[0-9]{1,8}$/', basename($dir))) {
                $dirs[] = $dir;
            }
        }
        foreach (['loose-parts', 'loose-minifigs', 'tags'] as $extra) {
            $dirs[] = "$data/$extra";
            foreach (glob("$data/$extra/*", GLOB_ONLYDIR) ?: [] as $dir) {
                $dirs[] = $dir;
            }
        }
        $out = self::CACHE_VERSION . "\n";
        clearstatcache();
        foreach ([...$dirs, $data . '/' . Catalog::DIR] as $dir) {
            foreach (@scandir($dir) ?: [] as $file) {
                if (preg_match('/\.(txt|tsv|json)$/', $file) || preg_match('/^[0-9]{1,8}$/', $file)) {
                    $st = @stat("$dir/$file");
                    if ($st !== false) {
                        $out .= "$dir/$file\t{$st['size']}\t{$st['ino']}\t{$st['mtime']}\n";
                    }
                }
            }
        }
        return $out;
    }

    /** @return array{rows: list<array<string, mixed>>, sets: array<string, string>, missing: list<string>} */
    private function compute(string $tag): array
    {
        $sum = [];
        $sets = [];
        $missing = [];
        foreach ($this->library->list() as $set) {
            if ($set['sold'] || !Tags::matches($set, $tag)) {
                continue;
            }
            $id = SetId::parse($set['id']);
            $dir = $id === null ? null : $this->library->dirOf($id);
            $list = $dir === null ? null : PartsInventory::read("$dir/parts.tsv");
            $adjust = $dir === null ? [] : (PartsInventory::read("$dir/" . Corrections::FILE)['rows'] ?? []);
            if ($list === null) {
                $missing[] = $set['id'];
                if ($adjust === []) {
                    continue;
                }
            }
            $sets[$set['id']] = $set['title'];
            $spares = $this->library->meta((string) $dir, $id)?->get('spares') !== 'no';
            $this->addList($sum, $list['rows'] ?? [], max(1, (int) $set['quantity']), $set['id'], $spares);
            // corrections count once, for all copies together
            $this->addList($sum, $adjust, 1, $set['id'], true, true);
            // missing and lost parts (#26) are subtracted, also once for all copies
            $lost = array_map(fn (array $r): array => ['quantity' => -$r['quantity']] + $r, $dir === null ? [] : MissingParts::read($dir));
            $this->addList($sum, $lost, 1, $set['id'], $spares, false, true);
        }
        // loose parts lots and minifigures carry no tags: a tag filter leaves them out (#100)
        foreach ($tag !== '' ? [] : (new LooseParts($this->library->dataDir))->all() as $lot) {
            $sets["@lot/{$lot['slug']}"] = $lot['name'];
            $this->addList($sum, $lot['rows'], 1, "@lot/{$lot['slug']}", true);
        }
        foreach ($tag !== '' ? [] : (new LooseMinifigs($this->library->dataDir, $this->catalog))->all() as $fig) {
            $key = "@fig/{$fig['slug']}";
            $sets[$key] = $fig['name'];
            $rows = $fig['rows'];
            if ($rows === [] && $fig['catalog'] !== '') {
                $rows = [['part' => $fig['catalog'], 'color' => '-', 'quantity' => 1, 'spare' => false, 'kind' => 'minifig']];
            }
            // lost figures (#31) no longer count
            $this->addList($sum, $rows, $fig['quantity'] - $fig['lost'], $key, true);
        }
        $rows = array_values(array_filter($sum, fn (array $r): bool => $r['quantity'] > 0));
        usort($rows, fn (array $a, array $b): int => strnatcmp($a['part'], $b['part']) ?: strnatcmp($a['color'], $b['color']));
        $parts = $this->catalog->parts(array_column($rows, 'part'));
        $images = $this->catalog->partImages(array_map(fn (array $r): array => [$r['part'], $r['color']], $rows));
        foreach ($rows as &$r) {
            $r['name'] = $parts[$r['part']]['name'] ?? '';
            $r['cat_id'] = $parts[$r['part']]['cat_id'] ?? '';
            $r['image'] = isset($images["{$r['part']}\t{$r['color']}"]);
            $r['sets'] = array_filter($r['sets'], fn (int $q): bool => $q > 0);
        }
        unset($r);
        return ['rows' => $rows, 'sets' => $sets, 'missing' => $missing];
    }

    /**
     * Adds a parts list $times over; minifigures count as their parts.
     *
     * @param array<string, array<string, mixed>> $sum
     * @param list<array<string, mixed>> $rows
     */
    private function addList(array &$sum, array $rows, int $times, string $source, bool $spares, bool $corrected = false, bool $missing = false): void
    {
        foreach ($rows as $r) {
            if ($r['spare'] && !$spares) {
                continue;
            }
            if ($r['kind'] === 'minifig') {
                foreach ($this->figParts($r['part']) as $p) {
                    $this->add($sum, $p['num'], $p['color'], $p['quantity'] * $r['quantity'] * $times, $p['spare'], $source, $corrected, $missing);
                }
                continue;
            }
            $this->add($sum, $r['part'], $r['color'], $r['quantity'] * $times, $r['spare'], $source, $corrected, $missing);
        }
    }

    /** @param array<string, array<string, mixed>> $sum */
    private function add(array &$sum, string $part, string $color, int $quantity, bool $spare, string $setId, bool $corrected = false, bool $missing = false): void
    {
        $key = "$part\t$color";
        $sum[$key] ??= ['part' => $part, 'color' => $color, 'quantity' => 0, 'spare' => 0, 'sets' => [], 'corrected' => false, 'missing' => 0];
        $sum[$key]['missing'] -= $missing ? $quantity : 0;
        $sum[$key]['corrected'] = $sum[$key]['corrected'] || $corrected;
        $sum[$key]['quantity'] += $quantity;
        $sum[$key]['spare'] += $spare ? $quantity : 0;
        $sum[$key]['sets'][$setId] = ($sum[$key]['sets'][$setId] ?? 0) + $quantity;
    }

    /** @return list<array{kind: string, num: string, color: string, quantity: int, spare: bool}> */
    private function figParts(string $fig): array
    {
        if (!array_key_exists($fig, $this->figs)) {
            $this->figs[$fig] = $this->catalog->inventory($fig);
        }
        return array_values(array_filter($this->figs[$fig]['rows'] ?? [], fn (array $r): bool => $r['kind'] === 'part'));
    }
}
