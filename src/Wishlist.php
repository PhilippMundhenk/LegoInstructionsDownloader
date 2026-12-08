<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Sets that are wanted but not owned (#27), kept in several named lists (#133). Every list is a plain
 * text file <data>/wishlists/<slug>.tsv, one tab-separated line per set:
 *
 *     id    added    name    note
 *
 * and <data>/wishlists/lists.tsv names the lists (`slug  name  created`; an empty name of the
 * list `default` shows as "Wishlist" in the language of the page). Before #133 there was one file,
 * <data>/wishlist.tsv; the first access moves it into the list `default` (nothing is rewritten, a
 * restored old backup is merged in). A set on a list is not in sets/, so it is never counted, searched
 * or backed up as an owned set (backups include the list files). "Got it" puts the set in the download
 * queue (origin wishlist); the worker takes it off every list once it has arrived. Only LEGO numbers
 * can be wanted: the others have no online source to download from.
 */
final class Wishlist
{
    public const DEFAULT = 'default';
    private const SLUG = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    public function __construct(public readonly string $dataDir, private readonly ?Log $log = null, public readonly string $list = self::DEFAULT)
    {
    }

    /** The same lists, another one of them. */
    public function forList(string $slug): self
    {
        return new self($this->dataDir, $this->log, $slug);
    }

    public static function validSlug(string $slug): bool
    {
        return preg_match(self::SLUG, $slug) === 1;
    }

    public function file(): string
    {
        return "{$this->dataDir}/wishlists/{$this->list}.tsv";
    }

    private function listsFile(): string
    {
        return "{$this->dataDir}/wishlists/lists.tsv";
    }

    /** Moves the single file of earlier versions into the list `default`; never loses a line. */
    private function migrate(): void
    {
        $old = "{$this->dataDir}/wishlist.tsv";
        if (!is_file($old)) {
            return;
        }
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $default = (new self($this->dataDir, $this->log))->file();
            if (!is_file($old) || (!is_dir(dirname($default)) && !@mkdir(dirname($default), 0777, true))) {
                return;
            }
            if (!is_file($default)) {
                $done = @rename($old, $default);
            } else {
                // an old backup was restored next to the new files: add what the list does not have
                $rows = (new self($this->dataDir, $this->log))->parse($default);
                $have = array_column($rows, 'id');
                foreach ($this->parse($old) as $row) {
                    if (!in_array($row['id'], $have, true)) {
                        $rows[] = $row;
                    }
                }
                $done = $this->writeRows($default, $rows) && @unlink($old);
            }
            $this->log?->line('wishlist', $done ? 'wishlist.tsv moved into the list default' : 'wishlist.tsv could not be moved into the list default');
        } finally {
            $lock?->release();
        }
    }

    /**
     * The lists in the order they were made; `default` is always there.
     *
     * @return list<array{slug: string, name: string, created: string, count: int}>
     */
    public function lists(): array
    {
        $this->migrate();
        $out = [];
        foreach (@file($this->listsFile(), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $cols = explode("\t", $line);
            if ($cols[0] !== 'slug' && self::validSlug($cols[0]) && !isset($out[$cols[0]])) {
                $out[$cols[0]] = ['slug' => $cols[0], 'name' => $cols[1] ?? '', 'created' => $cols[2] ?? '', 'count' => count($this->parse("{$this->dataDir}/wishlists/{$cols[0]}.tsv"))];
            }
        }
        if (!isset($out[self::DEFAULT])) {
            $out = [self::DEFAULT => ['slug' => self::DEFAULT, 'name' => '', 'created' => '', 'count' => count($this->parse("{$this->dataDir}/wishlists/default.tsv"))]] + $out;
        }
        return array_values($out);
    }

    public function exists(): bool
    {
        return in_array($this->list, array_column($this->lists(), 'slug'), true);
    }

    /** @return array{ok: bool, error: ?string, slug: ?string} */
    public function create(string $name): array
    {
        $name = mb_substr(Meta::clean($name), 0, 60);
        if ($name === '') {
            return ['ok' => false, 'error' => 'The list needs a name', 'slug' => null];
        }
        $lists = $this->lists();
        foreach ($lists as $l) {
            if (mb_strtolower($l['name'] !== '' ? $l['name'] : 'wishlist') === mb_strtolower($name)) {
                return ['ok' => false, 'error' => "There is a list called $name already", 'slug' => null];
            }
        }
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtr(mb_strtolower($name), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'î' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c'])), '-');
        $base = $base === '' ? 'list' : substr($base, 0, 30);
        $taken = array_column($lists, 'slug');
        $slug = $base;
        for ($n = 2; in_array($slug, $taken, true); $n++) {
            $slug = "$base-$n";
        }
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $lists[] = ['slug' => $slug, 'name' => $name, 'created' => gmdate('Y-m-d'), 'count' => 0];
            if (!$this->writeLists($lists)) {
                return ['ok' => false, 'error' => 'Could not write the wishlist, check the permissions of the data folder', 'slug' => null];
            }
            $this->log?->line('wishlist', "list $slug: created");
            return ['ok' => true, 'error' => null, 'slug' => $slug];
        } finally {
            $lock?->release();
        }
    }

    /** Gives this list another name (an empty name on `default` brings back "Wishlist"); false when it does not exist. */
    public function rename(string $name): bool
    {
        $name = mb_substr(Meta::clean($name), 0, 60);
        if (!$this->exists() || ($name === '' && $this->list !== self::DEFAULT)) {
            return false;
        }
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $lists = array_map(fn (array $l): array => $l['slug'] === $this->list ? ['name' => $name] + $l : $l, $this->lists());
            return $this->writeLists($lists);
        } finally {
            $lock?->release();
        }
    }

    /** Deletes this list with its sets; `default` stays. True when a list was deleted. */
    public function deleteList(): bool
    {
        if ($this->list === self::DEFAULT || !$this->exists()) {
            return false;
        }
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $lists = array_values(array_filter($this->lists(), fn (array $l): bool => $l['slug'] !== $this->list));
            $this->log?->line('wishlist', "list {$this->list}: deleted");
            return $this->writeLists($lists) && (@unlink($this->file()) || !is_file($this->file()));
        } finally {
            $lock?->release();
        }
    }

    /** The set is owned now: off every list. */
    public function removeEverywhere(string $rawId): void
    {
        foreach ($this->lists() as $l) {
            $this->forList($l['slug'])->remove($rawId);
        }
    }

    /** @param list<array{slug: string, name: string, created: string, count: int}> $lists */
    private function writeLists(array $lists): bool
    {
        $text = "slug\tname\tcreated\n";
        foreach ($lists as $l) {
            $text .= "{$l['slug']}\t{$l['name']}\t{$l['created']}\n";
        }
        return (is_dir("{$this->dataDir}/wishlists") || @mkdir("{$this->dataDir}/wishlists", 0777, true)) && AtomicFile::write($this->listsFile(), $text);
    }

    /** @return list<array{id: string, added: string, name: string, note: string}> in the order they were added */
    public function read(): array
    {
        $this->migrate();
        return $this->parse($this->file());
    }

    /** @return list<array{id: string, added: string, name: string, note: string}> */
    private function parse(string $file): array
    {
        $rows = [];
        foreach (@file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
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
        if (!$this->exists()) {
            return ['ok' => false, 'duplicate' => false, 'error' => 'There is no such list', 'id' => null];
        }
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $rows = $this->parse($this->file());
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
        $this->migrate();
        $lock = Lock::acquire($this->dataDir, 'wishlist');
        try {
            $rows = $this->parse($this->file());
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
        return $this->writeRows($this->file(), $rows);
    }

    /** @param list<array{id: string, added: string, name: string, note: string}> $rows */
    private function writeRows(string $file, array $rows): bool
    {
        $text = "id\tadded\tname\tnote\n";
        foreach ($rows as $r) {
            $text .= "{$r['id']}\t{$r['added']}\t{$r['name']}\t{$r['note']}\n";
        }
        return (is_dir(dirname($file)) || @mkdir(dirname($file), 0777, true)) && AtomicFile::write($file, $text);
    }
}
