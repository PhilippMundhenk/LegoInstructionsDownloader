<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Missing and lost parts of a set (#26, docs/adr/0001-storage.md): missing.tsv in the set's folder,
 * the columns of parts.tsv plus note and date, one line per missing line of the inventory (part,
 * colour, spare, kind) with how many of it are missing, for all copies together. A set with lines
 * there is incomplete; the parts library subtracts them, and the wanted list of all incomplete
 * sets can be exported. No import or catalog refresh touches the file.
 */
final class MissingParts
{
    public const FILE = 'missing.tsv';

    public function __construct(private readonly Library $library)
    {
    }

    /** @return list<array{part: string, color: string, quantity: int, spare: bool, kind: string, note: string, date: string}> */
    public static function read(string $dir): array
    {
        return array_values(array_filter(
            PartsInventory::read("$dir/" . self::FILE)['rows'] ?? [],
            fn (array $r): bool => $r['quantity'] > 0,
        ));
    }

    /** How many pieces (lines × quantity) of a set are missing. */
    public static function count(string $dir): int
    {
        return array_sum(array_column(self::read($dir), 'quantity'));
    }

    /** The key of an inventory line: part, colour, spare, kind. @param array<string, mixed> $r */
    public static function key(array $r): string
    {
        return "{$r['part']}\t{$r['color']}\t" . ($r['spare'] ? '1' : '0') . "\t{$r['kind']}";
    }

    /**
     * Sets how many of one inventory line are missing; 0 marks it complete again. The line must be in
     * the set's parts.tsv, and at most its quantity times the copies owned can be missing.
     *
     * @param array<string, mixed> $input part, color, spare (0/1), kind (part/minifig), quantity
     * @return array{ok: bool, error: ?string}
     */
    public function set(string $rawId, array $input): array
    {
        $id = SetId::parse($rawId);
        if ($id === null) {
            return ['ok' => false, 'error' => 'Invalid set id: ' . trim($rawId)];
        }
        $dir = $this->library->dirOf($id);
        $meta = $dir === null ? null : $this->library->meta($dir, $id);
        if ($dir === null || $meta === null) {
            return ['ok' => false, 'error' => 'Set not found'];
        }
        $quantity = trim((string) ($input['quantity'] ?? ''));
        if (!preg_match('/^[0-9]{1,6}$/', $quantity)) {
            return ['ok' => false, 'error' => 'Quantity must be a whole number, 0 or more'];
        }
        $wanted = [
            'part' => trim((string) ($input['part'] ?? '')),
            'color' => trim((string) ($input['color'] ?? '')),
            'spare' => (string) ($input['spare'] ?? '') === '1',
            'kind' => (string) ($input['kind'] ?? '') === 'minifig' ? 'minifig' : 'part',
        ];
        $line = null;
        foreach (PartsInventory::read("$dir/parts.tsv")['rows'] ?? [] as $r) {
            if (self::key($r) === self::key($wanted)) {
                $line = $r;
                break;
            }
        }
        if ($line === null) {
            return ['ok' => false, 'error' => 'This part is not in the parts list of the set'];
        }
        $max = $line['quantity'] * max(1, (int) ($meta->get('quantity') ?? '1'));
        if ((int) $quantity > $max) {
            return ['ok' => false, 'error' => "At most $max can be missing"];
        }
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        $rows = [];
        foreach (PartsInventory::read("$dir/" . self::FILE)['rows'] ?? [] as $r) {
            if (self::key($r) !== self::key($wanted)) {
                $rows[] = $r;
            }
        }
        if ((int) $quantity > 0) {
            $rows[] = $wanted + ['quantity' => (int) $quantity, 'note' => mb_substr(Meta::clean((string) ($input['note'] ?? '')), 0, 200), 'date' => gmdate('Y-m-d')];
        }
        $ok = $rows === [] && !is_file("$dir/" . self::FILE) ? true : PartsInventory::write("$dir/" . self::FILE, [], $rows, true);
        $lock?->release();
        return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not write ' . self::FILE];
    }

    /**
     * Every set that is not sold and misses parts, in the library's order.
     *
     * @param string $tag only the sets with this tag ("group=value", #100)
     * @return list<array{id: string, number: string, title: string, rows: list<array<string, mixed>>}>
     */
    public function incomplete(string $tag = ''): array
    {
        $out = [];
        foreach ($this->library->list() as $set) {
            if (!Tags::matches($set, $tag)) {
                continue;
            }
            $id = SetId::parse($set['id']);
            $dir = $id === null ? null : $this->library->dirOf($id);
            $rows = $set['sold'] || $dir === null ? [] : self::read($dir);
            if ($rows !== []) {
                $out[] = ['id' => $set['id'], 'number' => $set['number'], 'title' => $set['title'], 'rows' => $rows];
            }
        }
        return $out;
    }

    /**
     * The wanted list of all incomplete sets, per part and colour; a missing minifigure is wanted as
     * its parts (from the catalog), like the parts library counts it.
     *
     * @return list<array{part: string, color: string, quantity: int}>
     */
    public function wanted(Catalog $catalog, string $tag = ''): array
    {
        $sum = [];
        $add = static function (string $part, string $color, int $quantity) use (&$sum): void {
            $sum["$part\t$color"] ??= ['part' => $part, 'color' => $color, 'quantity' => 0];
            $sum["$part\t$color"]['quantity'] += $quantity;
        };
        foreach ($this->incomplete($tag) as $set) {
            foreach ($set['rows'] as $r) {
                if ($r['kind'] !== 'minifig') {
                    $add($r['part'], $r['color'], $r['quantity']);
                    continue;
                }
                foreach ($catalog->inventory($r['part'])['rows'] ?? [] as $p) {
                    if ($p['kind'] === 'part') {
                        $add($p['num'], $p['color'], $p['quantity'] * $r['quantity']);
                    }
                }
            }
        }
        $rows = array_values($sum);
        usort($rows, fn (array $a, array $b): int => strnatcmp($a['part'], $b['part']) ?: strnatcmp($a['color'], $b['color']));
        return $rows;
    }
}
