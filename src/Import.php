<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Checks the numbers of an import (ImportParser) against the collection and the catalog (#28) and
 * hands the new ones to the download queue. Nothing here reads or writes more than set folders'
 * existence and the queue: a set that is already owned is never touched.
 *
 * Rebrickable and Brickset write every set with a variant ("6080-1"). A number whose catalog entry
 * has only one variant is stored the way the add dialog stores it, without the variant ("6080"); a
 * number with several variants keeps the one that was written. A bare number with several variants
 * ("which one?") is not guessed.
 */
final class Import
{
    /** What a row of the preview can be. */
    public const STATUSES = ['new', 'owned', 'choose', 'wanted'];

    /** @var array<string, list<SetCandidate>> the catalog is read once per number */
    private array $variants = [];

    public function __construct(
        private readonly Library $library,
        private readonly VariantCatalog $catalog,
        private readonly Queue $queue,
    ) {
    }

    /**
     * @param list<array{number: string, quantity: int, name: string, wanted: bool}> $items
     * @return list<array{id: string, number: string, name: string, quantity: int, status: string}>
     */
    public function plan(array $items): array
    {
        $rows = [];
        foreach ($items as $item) {
            $typed = SetId::parse($item['number']);
            if ($typed === null) {
                continue;
            }
            $id = $this->target($typed);
            $known = $this->find($typed->variant() !== null ? $typed : $id);
            $rows[] = [
                'id' => $id->id(),
                'number' => $item['number'],
                'name' => $item['name'] !== '' ? $item['name'] : ($known?->name ?? ''),
                'quantity' => $item['quantity'],
                'status' => match (true) {
                    $item['wanted'] => 'wanted',
                    $this->owned($typed, $id) => 'owned',
                    $typed->variant() === null && count($this->variants($typed->baseNumber())) > 1 => 'choose',
                    default => 'new',
                },
            ];
        }
        return $rows;
    }

    /**
     * Puts the chosen sets in the queue. Rows are "<id>" or "<id>:<copies>"; a row that is owned,
     * ambiguous or not a set id is skipped and counted.
     *
     * @param list<string> $rows
     * @return array{queued: int, skipped: int, already_queued: int, error: ?string}
     */
    public function apply(array $rows): array
    {
        $result = ['queued' => 0, 'skipped' => 0, 'already_queued' => 0, 'error' => null];
        foreach (array_slice($rows, 0, ImportParser::MAX_ITEMS) as $row) {
            [$raw, $copies] = array_pad(explode(':', (string) $row, 2), 2, '1');
            $typed = SetId::parse($raw);
            if ($typed === null || $typed->brand !== 'lego') {
                $result['skipped']++;
                continue;
            }
            $status = $this->plan([['number' => $typed->number, 'quantity' => 1, 'name' => '', 'wanted' => false]])[0]['status'];
            if ($status !== 'new') {
                $result['skipped']++;
                continue;
            }
            $job = $this->queue->enqueue($typed->id(), 'import', '', null, ctype_digit($copies) ? (int) $copies : 1);
            if (!$job['ok']) {
                $result['error'] = $job['error'];
                return $result;
            }
            $result[$job['duplicate'] ? 'already_queued' : 'queued']++;
        }
        return $result;
    }

    /** @return list<SetCandidate> */
    private function variants(string $base): array
    {
        return $this->variants[$base] ??= $this->catalog->variants($base);
    }

    private function find(SetId $id): ?SetCandidate
    {
        $all = $this->variants($id->baseNumber());
        if ($id->variant() === null) {
            return count($all) === 1 ? $all[0] : null;
        }
        foreach ($all as $candidate) {
            if ($candidate->id->number === $id->number) {
                return $candidate;
            }
        }
        return null;
    }

    /** The id a set is stored under: "6080-1" becomes "6080" when the catalog knows one variant only. */
    private function target(SetId $typed): SetId
    {
        if ($typed->variant() === '1' && count($this->variants($typed->baseNumber())) <= 1) {
            return SetId::parse($typed->baseNumber()) ?? $typed;
        }
        return $typed;
    }

    /** True when the set is in the collection under its id, or the same set under the other way of writing it. */
    private function owned(SetId $typed, SetId $id): bool
    {
        if ($this->library->dirOf($id) !== null || $this->library->dirOf($typed) !== null) {
            return true;
        }
        $other = $typed->variant() === null ? SetId::parse($typed->number . '-1') : ($typed->variant() === '1' ? SetId::parse($typed->baseNumber()) : null);
        return $other !== null && $this->library->dirOf($other) !== null;
    }
}
