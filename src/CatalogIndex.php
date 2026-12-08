<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Builds the lookup files of the local catalog (docs/adr/0002-catalog-index.md) from Rebrickable's
 * unpacked CSV dumps. Small tables become one TSV file each; large ones are spread over bucket
 * files by a hash of their key, so a lookup reads one file of a few hundred KB and nothing is
 * ever sorted or held in memory as a whole. Every CSV is streamed line by line.
 */
final class CatalogIndex
{
    /** Changes when the layout below changes; an index of another version is rebuilt. */
    public const VERSION = '1';

    /** The dump tables and the columns the index needs (found by header name, extra columns are fine). */
    public const TABLES = [
        'themes' => ['id', 'name', 'parent_id'],
        'colors' => ['id', 'name', 'rgb', 'is_trans'],
        'part_categories' => ['id', 'name'],
        'parts' => ['part_num', 'name', 'part_cat_id', 'part_material'],
        'sets' => ['set_num', 'name', 'year', 'theme_id', 'num_parts', 'img_url'],
        'minifigs' => ['fig_num', 'name', 'num_parts', 'img_url'],
        'inventories' => ['id', 'version', 'set_num'],
        'inventory_parts' => ['inventory_id', 'part_num', 'color_id', 'quantity', 'is_spare', 'img_url'],
        'inventory_minifigs' => ['inventory_id', 'fig_num', 'quantity'],
        'inventory_sets' => ['inventory_id', 'set_num', 'quantity'],
        'elements' => ['element_id', 'part_num', 'color_id'],
        // substitutes for "what can I build" (#104): prints, moulds, patterns and alternates of a part
        'part_relationships' => ['rel_type', 'child_part_num', 'parent_part_num'],
    ];

    /** Bucket files per bucketed index; a lookup reads one of them. */
    public const BUCKETS = [
        'sets' => 64,
        'minifigs' => 16,
        'parts' => 32,
        'inventories' => 64,
        'contents' => 256,
        'images' => 64,
        'elements' => 32,
    ];

    private const FLUSH_BYTES = 65536;

    /** @var array<string, string> bucket file => text not yet written */
    private array $buffers = [];

    private function __construct(private readonly string $index)
    {
    }

    /** The bucket file name (without .tsv) of a key: two hex digits of its CRC32. */
    public static function bucket(string $key, int $buckets): string
    {
        return sprintf('%02x', crc32($key) % $buckets);
    }

    /** A set number without its variant ("6080-1" gives "6080"); sets are bucketed by it. */
    public static function base(string $setNum): string
    {
        return (string) preg_replace('/-[0-9]+$/', '', $setNum);
    }

    /**
     * Builds <dir>/index from the CSV files in <dir>.
     *
     * @return array<string, int> rows read per table
     * @throws \RuntimeException when a file is missing, unreadable or has an unexpected header
     */
    public static function build(string $dir): array
    {
        $index = "$dir/index";
        if (file_exists($index)) {
            Files::removeTree($index);
        }
        if (!@mkdir($index, 0777, true)) {
            throw new \RuntimeException("cannot create $index");
        }
        foreach (array_keys(self::BUCKETS) as $name) {
            @mkdir("$index/$name");
        }
        $b = new self($index);
        $rows = [];
        $rows['themes'] = $b->whole($dir, 'themes', fn (array $r): array => [$r['id'], $r['name'], $r['parent_id']]);
        $rows['colors'] = $b->whole($dir, 'colors', fn (array $r): array => [$r['id'], $r['name'], $r['rgb'], self::bool($r['is_trans'])]);
        $rows['part_categories'] = $b->whole($dir, 'part_categories', fn (array $r): array => [$r['id'], $r['name']]);
        $rows['part_relationships'] = $b->whole($dir, 'part_relationships', fn (array $r): array => [$r['rel_type'], $r['child_part_num'], $r['parent_part_num']]);
        $rows['parts'] = $b->bucketed($dir, 'parts', 'parts', fn (array $r): array => [$r['part_num'], [$r['part_num'], $r['name'], $r['part_cat_id'], $r['part_material']]]);
        $rows['sets'] = $b->bucketed($dir, 'sets', 'sets', fn (array $r): array => [self::base($r['set_num']), [$r['set_num'], $r['name'], $r['year'], $r['theme_id'], $r['num_parts'], $r['img_url']]]);
        $rows['minifigs'] = $b->bucketed($dir, 'minifigs', 'minifigs', fn (array $r): array => [$r['fig_num'], [$r['fig_num'], $r['name'], $r['num_parts'], $r['img_url']]]);
        $rows['inventories'] = $b->bucketed($dir, 'inventories', 'inventories', fn (array $r): array => [$r['set_num'], [$r['set_num'], $r['version'], $r['id']]]);
        $rows['elements'] = $b->bucketed($dir, 'elements', 'elements', fn (array $r): array => [$r['element_id'], [$r['element_id'], $r['part_num'], $r['color_id']]]);
        // one picture per part and colour is enough; the set of seen pairs is the only thing kept in memory
        $seen = [];
        $rows['inventory_parts'] = $b->bucketed($dir, 'inventory_parts', 'contents', function (array $r) use ($b, &$seen): array {
            $pair = $r['part_num'] . "\t" . $r['color_id'];
            if ($r['img_url'] !== '' && !isset($seen[$pair])) {
                $seen[$pair] = true;
                $b->add('images', $r['part_num'], [$r['part_num'], $r['color_id'], $r['img_url']]);
            }
            return [$r['inventory_id'], [$r['inventory_id'], 'part', $r['part_num'], $r['color_id'], $r['quantity'], self::bool($r['is_spare'])]];
        });
        unset($seen);
        $rows['inventory_minifigs'] = $b->bucketed($dir, 'inventory_minifigs', 'contents', fn (array $r): array => [$r['inventory_id'], [$r['inventory_id'], 'minifig', $r['fig_num'], '-', $r['quantity'], '0']]);
        $rows['inventory_sets'] = $b->bucketed($dir, 'inventory_sets', 'contents', fn (array $r): array => [$r['inventory_id'], [$r['inventory_id'], 'set', $r['set_num'], '-', $r['quantity'], '0']]);
        $b->flush(0);
        AtomicFile::write("$index/README.txt", self::README);
        return $rows;
    }

    /** @param \Closure(array<string, string>): list<string> $line */
    private function whole(string $dir, string $table, \Closure $line): int
    {
        $out = '';
        $n = 0;
        foreach (self::rows("$dir/$table.csv", self::TABLES[$table]) as $r) {
            $out .= implode("\t", $line($r)) . "\n";
            $n++;
        }
        if (@file_put_contents("{$this->index}/$table.tsv", $out) === false) {
            throw new \RuntimeException("cannot write {$this->index}/$table.tsv");
        }
        return $n;
    }

    /** @param \Closure(array<string, string>): array{0: string, 1: list<string>} $keyAndLine */
    private function bucketed(string $dir, string $table, string $index, \Closure $keyAndLine): int
    {
        $n = 0;
        foreach (self::rows("$dir/$table.csv", self::TABLES[$table]) as $r) {
            [$key, $fields] = $keyAndLine($r);
            $this->add($index, $key, $fields);
            $n++;
        }
        return $n;
    }

    /** @param list<string> $fields */
    private function add(string $index, string $key, array $fields): void
    {
        $file = "{$this->index}/$index/" . self::bucket($key, self::BUCKETS[$index]) . '.tsv';
        $this->buffers[$file] = ($this->buffers[$file] ?? '') . implode("\t", $fields) . "\n";
        if (strlen($this->buffers[$file]) >= self::FLUSH_BYTES) {
            $this->write($file);
        }
    }

    /** Writes every buffer of at least $min bytes. */
    private function flush(int $min): void
    {
        foreach ($this->buffers as $file => $text) {
            if (strlen($text) >= $min) {
                $this->write($file);
            }
        }
    }

    private function write(string $file): void
    {
        if (@file_put_contents($file, $this->buffers[$file], FILE_APPEND) === false) {
            throw new \RuntimeException("cannot write $file");
        }
        unset($this->buffers[$file]);
    }

    /**
     * The rows of a CSV file as column => value for $columns, streamed.
     *
     * @param list<string> $columns
     * @return \Generator<int, array<string, string>>
     */
    public static function rows(string $file, array $columns): \Generator
    {
        $fh = is_file($file) ? @fopen($file, 'rb') : false;
        if ($fh === false) {
            throw new \RuntimeException('cannot read ' . basename($file));
        }
        try {
            $header = fgetcsv($fh, null, ',', '"', '');
            $header = is_array($header) ? array_map(fn ($h): string => trim((string) $h, " \u{FEFF}"), $header) : [];
            $pos = [];
            foreach ($columns as $column) {
                $i = array_search($column, $header, true);
                if ($i === false) {
                    throw new \RuntimeException(basename($file) . ": column '$column' missing, the dump format changed");
                }
                $pos[$column] = $i;
            }
            while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }
                $out = [];
                foreach ($pos as $column => $i) {
                    $out[$column] = str_replace(["\t", "\r", "\n"], ' ', trim((string) ($row[$i] ?? '')));
                }
                yield $out;
            }
        } finally {
            fclose($fh);
        }
    }

    private static function bool(string $value): string
    {
        return in_array(strtolower($value), ['true', 't', '1', 'yes'], true) ? '1' : '0';
    }

    private const README = <<<'TXT'
        Studstash catalog index, built from the CSV files in the folder above (docs/adr/0002-catalog-index.md).
        Tab-separated, no header line. Bucketed folders hold <crc32(key) % n as 2 hex digits>.tsv.

        themes.tsv            id, name, parent_id
        colors.tsv            id, name, rgb, is_trans (0/1)
        part_categories.tsv   id, name
        part_relationships.tsv rel_type (P print, R pair, B sub-part, M mould, T pattern, A alternate), child, parent
        sets/                 set_num, name, year, theme_id, num_parts, img_url   (key: set number without variant)
        minifigs/             fig_num, name, num_parts, img_url                   (key: fig_num)
        parts/                part_num, name, part_cat_id, part_material         (key: part_num)
        inventories/          set_num, version, inventory_id                      (key: set_num or fig_num)
        contents/             inventory_id, kind (part/minifig/set), number, color_id or -, quantity, spare (0/1)
                                                                                  (key: inventory_id)
        images/               part_num, color_id, img_url                         (key: part_num)
        elements/             element_id, part_num, color_id                      (key: element_id)

        grep works: grep -h "^6080	" index/sets/*.tsv

        TXT;
}
