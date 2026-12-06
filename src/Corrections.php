<?php

declare(strict_types=1);

namespace Studstash;

/**
 * A person's corrections to one set's parts (#47, docs/adr/0001-storage.md): whether its spare parts
 * count (`spares: no` in set.txt; they count by default) and signed changes in parts-adjust.tsv,
 * which no import or catalog refresh ever touches. Every line records its note and date.
 */
final class Corrections
{
    public const FILE = 'parts-adjust.tsv';

    public function __construct(private readonly Library $library)
    {
    }

    /** @return array{ok: bool, error: ?string} */
    public function setSpares(string $rawId, bool $count): array
    {
        $error = $this->library->change($rawId, fn (Meta $meta) => $meta->set('spares', $count ? null : 'no'));
        return ['ok' => $error === null, 'error' => $error];
    }

    /** @return list<array{part: string, color: string, quantity: int, spare: bool, kind: string, note: string, date: string}> */
    public function list(string $rawId): array
    {
        $dir = $this->dir($rawId);
        return $dir === null ? [] : (PartsInventory::read("$dir/" . self::FILE)['rows'] ?? []);
    }

    /**
     * Adds a line: a part and colour, a signed quantity (not 0), whether it is about spares, a note.
     *
     * @param array<string, mixed> $input part, color, quantity, spare, note
     * @return array{ok: bool, error: ?string}
     */
    public function add(string $rawId, array $input): array
    {
        $row = self::row($input, true);
        if (is_string($row)) {
            return ['ok' => false, 'error' => $row];
        }
        return $this->edit($rawId, function (array $rows) use ($row): array {
            $rows[] = $row;
            return $rows;
        });
    }

    /** Removes the line at $index (0-based, in file order). @return array{ok: bool, error: ?string} */
    public function remove(string $rawId, string $index): array
    {
        if (!ctype_digit($index)) {
            return ['ok' => false, 'error' => 'Invalid line'];
        }
        return $this->edit($rawId, function (array $rows) use ($index): array|string {
            if (!isset($rows[(int) $index])) {
                return 'No such line';
            }
            array_splice($rows, (int) $index, 1);
            return $rows;
        });
    }

    /**
     * A parts list line from a form: part number, colour id, quantity (signed when $signed, else
     * positive), spare flag, note. A string is the reason it was refused.
     *
     * @param array<string, mixed> $input
     * @return array{part: string, color: string, quantity: int, spare: bool, kind: string, note: string, date: string}|string
     */
    public static function row(array $input, bool $signed): array|string
    {
        $part = trim((string) ($input['part'] ?? ''));
        $color = trim((string) ($input['color'] ?? ''));
        $quantity = trim((string) ($input['quantity'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $part)) {
            return 'Invalid part number';
        }
        if (!preg_match('/^-?[0-9]{1,6}$/', $color) && $color !== '-') {
            return 'Invalid colour';
        }
        if (!preg_match($signed ? '/^[+-]?[0-9]{1,5}$/' : '/^[0-9]{1,5}$/', $quantity) || (int) $quantity === 0) {
            return $signed ? 'Quantity must be a whole number other than 0' : 'Quantity must be a whole number above 0';
        }
        return [
            'part' => $part,
            'color' => $color,
            'quantity' => (int) $quantity,
            'spare' => in_array((string) ($input['spare'] ?? ''), ['1', 'on', 'true'], true),
            'kind' => 'part',
            'note' => mb_substr(Meta::clean((string) ($input['note'] ?? '')), 0, 200),
            'date' => gmdate('Y-m-d'),
        ];
    }

    private function dir(string $rawId): ?string
    {
        $id = SetId::parse($rawId);
        return $id === null ? null : $this->library->dirOf($id);
    }

    /**
     * Rewrites parts-adjust.tsv under the set's lock.
     *
     * @param \Closure(list<array<string, mixed>>): (list<array<string, mixed>>|string) $change
     * @return array{ok: bool, error: ?string}
     */
    private function edit(string $rawId, \Closure $change): array
    {
        $id = SetId::parse($rawId);
        if ($id === null) {
            return ['ok' => false, 'error' => 'Invalid set id: ' . trim($rawId)];
        }
        $dir = $this->library->dirOf($id);
        if ($dir === null) {
            return ['ok' => false, 'error' => 'Set not found'];
        }
        $lock = Lock::acquire($this->library->dataDir, $id->path());
        $rows = $change(PartsInventory::read("$dir/" . self::FILE)['rows'] ?? []);
        $ok = is_array($rows) && PartsInventory::write("$dir/" . self::FILE, [], $rows, true);
        $lock?->release();
        if (is_string($rows)) {
            return ['ok' => false, 'error' => $rows];
        }
        return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not write ' . self::FILE];
    }
}
