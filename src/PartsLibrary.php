<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The house-wide parts library (#19, docs/adr/0001-storage.md): the parts.tsv of every set that is
 * not sold, times the set's quantity, summed per part and colour. A minifigure counts as its parts
 * (from the catalog's inventory of the figure). Names, colours, categories and pictures come from
 * the catalog.
 */
final class PartsLibrary
{
    /** @var array<string, ?array<string, mixed>> minifigure inventories already looked up */
    private array $figs = [];

    public function __construct(private readonly Library $library, private readonly Catalog $catalog)
    {
    }

    /**
     * @return array{
     *   rows: list<array{part: string, color: string, quantity: int, spare: int, sets: array<string, int>, name: string, cat_id: string, image: bool}>,
     *   sets: array<string, string>,
     *   missing: list<string>
     * } rows sorted by part and colour; sets that count (id => title); counted sets without parts.tsv
     */
    public function totals(): array
    {
        $sum = [];
        $sets = [];
        $missing = [];
        foreach ($this->library->list() as $set) {
            if ($set['sold']) {
                continue;
            }
            $id = SetId::parse($set['id']);
            $dir = $id === null ? null : $this->library->dirOf($id);
            $list = $dir === null ? null : PartsInventory::read("$dir/parts.tsv");
            if ($list === null) {
                $missing[] = $set['id'];
                continue;
            }
            $sets[$set['id']] = $set['title'];
            $times = max(1, (int) $set['quantity']);
            foreach ($list['rows'] as $r) {
                if ($r['kind'] === 'minifig') {
                    foreach ($this->figParts($r['part']) as $p) {
                        $this->add($sum, $p['num'], $p['color'], $p['quantity'] * $r['quantity'] * $times, $p['spare'], $set['id']);
                    }
                    continue;
                }
                $this->add($sum, $r['part'], $r['color'], $r['quantity'] * $times, $r['spare'], $set['id']);
            }
        }
        $rows = array_values(array_filter($sum, fn (array $r): bool => $r['quantity'] > 0));
        usort($rows, fn (array $a, array $b): int => strnatcmp($a['part'], $b['part']) ?: strnatcmp($a['color'], $b['color']));
        $parts = $this->catalog->parts(array_column($rows, 'part'));
        $images = $this->catalog->partImages(array_map(fn (array $r): array => [$r['part'], $r['color']], $rows));
        foreach ($rows as &$r) {
            $r['name'] = $parts[$r['part']]['name'] ?? '';
            $r['cat_id'] = $parts[$r['part']]['cat_id'] ?? '';
            $r['image'] = isset($images["{$r['part']}\t{$r['color']}"]);
        }
        unset($r);
        return ['rows' => $rows, 'sets' => $sets, 'missing' => $missing];
    }

    /** @param array<string, array<string, mixed>> $sum */
    private function add(array &$sum, string $part, string $color, int $quantity, bool $spare, string $setId): void
    {
        $key = "$part\t$color";
        $sum[$key] ??= ['part' => $part, 'color' => $color, 'quantity' => 0, 'spare' => 0, 'sets' => []];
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
