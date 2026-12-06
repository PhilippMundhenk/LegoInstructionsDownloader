<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Sets that are wanted but not owned (#27), in <data>/wishlist.tsv, one tab-separated line per set:
 *
 *     id    added    name    note
 *
 * The file is plain text you can read, edit and grep; a set on the list is not in sets/, so it
 * is never counted, searched or backed up as an owned set (the backup includes the file). "Got it" puts the
 * set in the download queue (origin wishlist); the worker takes it off the list once it has arrived.
 * Only LEGO numbers can be wanted: the others have no online source to download from.
 */
final class Wishlist
{
    public function __construct(public readonly string $dataDir, private readonly ?Log $log = null)
    {
    }

    public function file(): string
    {
        return $this->dataDir . '/wishlist.tsv';
    }

    /** @return list<array{id: string, added: string, name: string, note: string}> in the order they were added */
    public function read(): array
    {
        $rows = [];
        foreach (@file($this->file(), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $cols = explode("\t", $line);
            if (count($cols) >= 2 && SetId::parse($cols[0]) !== null && $cols[0] !== 'id') {
                $rows[] = ['id' => $cols[0], 'added' => $cols[1], 'name' => $cols[2] ?? '', 'note' => $cols[3] ?? ''];
            }
        }
        return $rows;
    }

    /** @return array{ok: bool, duplicate: bool, error: ?string, id: ?string} */
    public function add(SetId $id, string $name, string $note): array
    {
        if ($id->brand !== 'lego') {
            return ['ok' => false, 'duplicate' => false, 'error' => 'Only LEGO set numbers can be put on the wishlist', 'id' => null];
        }
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $rows = $this->read();
            foreach ($rows as $row) {
                if ($row['id'] === $id->id()) {
                    return ['ok' => true, 'duplicate' => true, 'error' => null, 'id' => $id->id()];
                }
            }
            $rows[] = ['id' => $id->id(), 'added' => gmdate('Y-m-d'), 'name' => mb_substr(Meta::clean($name), 0, 200), 'note' => mb_substr(Meta::clean($note), 0, 300)];
            if (!$this->write($rows)) {
                return ['ok' => false, 'duplicate' => false, 'error' => 'Could not write the wishlist, check the permissions of the data folder', 'id' => null];
            }
            $this->log?->line($id->id(), 'wishlist: added');
            return ['ok' => true, 'duplicate' => false, 'error' => null, 'id' => $id->id()];
        } finally {
            $lock?->release();
        }
    }

    /** Takes a set off the list; true when it was on it. */
    public function remove(string $rawId): bool
    {
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $rows = $this->read();
            $keep = array_values(array_filter($rows, fn (array $r): bool => $r['id'] !== $rawId));
            if (count($keep) === count($rows)) {
                return false;
            }
            $this->log?->line($rawId, 'wishlist: removed');
            return $this->write($keep);
        } finally {
            $lock?->release();
        }
    }

    /**
     * The list for the pages: name and facts from the catalog where the entry has none, whether the
     * set is owned already, and what the queue does with it (downloading, failed with its error).
     *
     * @return list<array{id: string, number: string, name: string, note: string, added: string, year: ?int, pieces: ?int, state: string, error: string}>
     */
    public function items(Library $library, VariantCatalog $catalog, Queue $queue): array
    {
        $jobs = [];
        foreach ($queue->all() as $job) {
            if ($job['origin'] === 'wishlist' && ($job['state'] !== 'done')) {
                $jobs[$job['set']] = $job;
            }
        }
        $out = [];
        foreach ($this->read() as $row) {
            $id = SetId::parse($row['id']);
            if ($id === null) {
                continue;
            }
            $known = $catalog->find($id);
            $job = $jobs[$id->id()] ?? null;
            $out[] = [
                'id' => $id->id(),
                'number' => $id->number,
                'name' => $row['name'] !== '' ? $row['name'] : ($known?->name ?? ''),
                'note' => $row['note'],
                'added' => $row['added'],
                'year' => $known?->year,
                'pieces' => $known?->pieces,
                'state' => match (true) {
                    $library->dirOf($id) !== null => 'owned',
                    $job !== null && in_array($job['state'], ['queued', 'running'], true) => 'downloading',
                    $job !== null => 'failed',
                    default => 'wanted',
                },
                'error' => (string) ($job['error'] ?? ''),
            ];
        }
        return $out;
    }

    /** @param list<array{id: string, added: string, name: string, note: string}> $rows */
    private function write(array $rows): bool
    {
        $text = "id\tadded\tname\tnote\n";
        foreach ($rows as $r) {
            $text .= "{$r['id']}\t{$r['added']}\t{$r['name']}\t{$r['note']}\n";
        }
        return AtomicFile::write($this->file(), $text);
    }
}
