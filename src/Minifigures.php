<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Every minifigure in the house (#31): the minifigures in the parts lists of the sets that are not
 * sold (times the copies owned) and the loose minifigures (#47). Lost ones come from the set's
 * missing.tsv (#26) and from `lost:` in a loose figure's minifig.txt.
 */
final class Minifigures
{
    public function __construct(private readonly Library $library, private readonly Catalog $catalog)
    {
    }

    /**
     * @return list<array{
     *   fig: string, name: string, quantity: int, lost: int, image: bool, loose: bool,
     *   set_id: string, set_number: string, set_title: string, slug: string, photo: ?string, origin: string, note: string, spare: bool
     * }> sorted by name; an entry per figure and where it came from
     * @param string $tag only the figures of sets with this tag ("group=value", #100)
     */
    public function all(string $tag = ''): array
    {
        $out = [];
        foreach ($this->library->list() as $set) {
            $id = SetId::parse($set['id']);
            $dir = $id === null || $set['sold'] || !Tags::matches($set, $tag) ? null : $this->library->dirOf($id);
            if ($dir === null) {
                continue;
            }
            $lost = [];
            foreach (MissingParts::read($dir) as $r) {
                $lost[MissingParts::key($r)] = $r['quantity'];
            }
            foreach (PartsInventory::read("$dir/parts.tsv")['rows'] ?? [] as $r) {
                if ($r['kind'] !== 'minifig') {
                    continue;
                }
                $quantity = $r['quantity'] * max(1, (int) $set['quantity']);
                $out[] = $this->entry($r['part'], '') + [
                    'quantity' => $quantity, 'lost' => min($quantity, $lost[MissingParts::key($r)] ?? 0), 'loose' => false,
                    'set_id' => $set['id'], 'set_number' => $set['number'], 'set_title' => $set['title'],
                    'slug' => '', 'photo' => null, 'origin' => '', 'note' => '', 'spare' => $r['spare'],
                ];
            }
        }
        // loose figures carry no tags: a tag filter leaves them out (#100)
        foreach ($tag !== '' ? [] : (new LooseMinifigs($this->library->dataDir, $this->catalog))->all() as $fig) {
            $out[] = $this->entry($fig['catalog'], $fig['name']) + [
                'quantity' => $fig['quantity'], 'lost' => $fig['lost'], 'loose' => true,
                'set_id' => '', 'set_number' => '', 'set_title' => '',
                'slug' => $fig['slug'], 'photo' => $fig['photo'], 'origin' => implode(' · ', array_filter([$fig['source'], $fig['date']])), 'note' => $fig['note'], 'spare' => false,
            ];
        }
        usort($out, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']) ?: strnatcmp($a['set_number'], $b['set_number']));
        return $out;
    }

    /** @return array{fig: string, name: string, image: bool} a figure's number, name and whether the catalog has a picture */
    private function entry(string $fig, string $name): array
    {
        $known = $fig !== '' ? $this->catalog->minifig($fig) : null;
        return [
            'fig' => $fig,
            'name' => $name !== '' ? $name : ($known['name'] ?? $fig),
            'image' => ($known['img_url'] ?? '') !== '',
        ];
    }
}
