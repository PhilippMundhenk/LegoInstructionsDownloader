<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Parts not tied to a set (#47, docs/adr/0001-storage.md): one parts list per lot in
 * loose-parts/<lot>.tsv with `# name/source/date` lines (Pick a Brick, a BrickLink order, a bulk
 * lot). A lot's file name is a slug of its name and never comes from free text unchecked.
 */
final class LooseParts
{
    public const SLUG = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/';

    public function __construct(private readonly string $dataDir)
    {
    }

    public function dir(): string
    {
        return $this->dataDir . '/loose-parts';
    }

    /**
     * @return array<string, array{slug: string, name: string, source: string, date: string, note: string, rows: list<array<string, mixed>>}>
     *         by slug, sorted by date, newest first
     */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/*.tsv') ?: [] as $file) {
            $slug = basename($file, '.tsv');
            $list = preg_match(self::SLUG, $slug) ? PartsInventory::read($file) : null;
            if ($list !== null) {
                $out[$slug] = [
                    'slug' => $slug,
                    'name' => ($list['meta']['name'] ?? '') !== '' ? $list['meta']['name'] : $slug,
                    'source' => $list['meta']['source'] ?? '',
                    'date' => $list['meta']['date'] ?? '',
                    'note' => $list['meta']['note'] ?? '',
                    'rows' => $list['rows'],
                ];
            }
        }
        uasort($out, fn (array $a, array $b): int => [$b['date'], $a['name']] <=> [$a['date'], $b['name']]);
        return $out;
    }

    /**
     * A new, empty lot (or one holding $rows, for an import).
     *
     * @param list<array<string, mixed>> $rows
     * @return array{ok: bool, error: ?string, slug: ?string}
     */
    public function create(string $name, string $source, string $date, array $rows = []): array
    {
        $name = mb_substr(Meta::clean($name), 0, 100);
        if ($name === '') {
            return ['ok' => false, 'error' => 'The lot needs a name', 'slug' => null];
        }
        $date = trim($date) === '' ? gmdate('Y-m-d') : trim($date);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['ok' => false, 'error' => 'Date must look like 2026-12-31', 'slug' => null];
        }
        if (!is_dir($this->dir()) && !@mkdir($this->dir(), 0777, true)) {
            return ['ok' => false, 'error' => 'Could not create loose-parts/', 'slug' => null];
        }
        $base = substr($date, 0, 7) . '-' . ManualSets::numberFor($name);
        $slug = $base;
        for ($n = 2; file_exists($this->file($slug)); $n++) {
            $slug = "$base-$n";
        }
        $meta = ['name' => $name, 'source' => mb_substr(Meta::clean($source), 0, 100), 'date' => $date];
        return PartsInventory::write($this->file($slug), $meta, $rows, true)
            ? ['ok' => true, 'error' => null, 'slug' => $slug]
            : ['ok' => false, 'error' => 'Could not write the lot', 'slug' => null];
    }

    /**
     * Changes the name, source, date and note of a lot (#131); its parts and its file name stay.
     *
     * @return array{ok: bool, error: ?string}
     */
    public function update(string $slug, string $name, string $source, string $date, string $note): array
    {
        $name = mb_substr(Meta::clean($name), 0, 100);
        $date = trim($date);
        if ($name === '') {
            return ['ok' => false, 'error' => 'The lot needs a name'];
        }
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['ok' => false, 'error' => 'Date must look like 2026-12-31'];
        }
        $meta = ['name' => $name, 'source' => mb_substr(Meta::clean($source), 0, 100), 'date' => $date, 'note' => mb_substr(Meta::clean($note), 0, 200)];
        return $this->edit($slug, fn (array $rows): array => $rows, $meta);
    }

    /** @return array{ok: bool, error: ?string} */
    public function delete(string $slug): array
    {
        if (!preg_match(self::SLUG, $slug) || !is_file($this->file($slug))) {
            return ['ok' => false, 'error' => 'No such lot'];
        }
        return @unlink($this->file($slug)) ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not delete the lot'];
    }

    /** @param array<string, mixed> $input part, color, quantity, note @return array{ok: bool, error: ?string} */
    public function addPart(string $slug, array $input): array
    {
        $row = Corrections::row($input, false);
        if (is_string($row)) {
            return ['ok' => false, 'error' => $row];
        }
        return $this->edit($slug, function (array $rows) use ($row): array {
            $rows[] = $row;
            return $rows;
        });
    }

    /** @return array{ok: bool, error: ?string} */
    public function removePart(string $slug, string $index): array
    {
        return $this->edit($slug, function (array $rows) use ($index): array|string {
            if (!ctype_digit($index) || !isset($rows[(int) $index])) {
                return 'No such line';
            }
            array_splice($rows, (int) $index, 1);
            return $rows;
        });
    }

    private function file(string $slug): string
    {
        return $this->dir() . "/$slug.tsv";
    }

    /**
     * @param \Closure(list<array<string, mixed>>): (list<array<string, mixed>>|string) $change
     * @param ?array<string, string> $meta replaces the lot's `# key: value` lines
     * @return array{ok: bool, error: ?string}
     */
    private function edit(string $slug, \Closure $change, ?array $meta = null): array
    {
        $list = preg_match(self::SLUG, $slug) ? PartsInventory::read($this->file($slug)) : null;
        if ($list === null) {
            return ['ok' => false, 'error' => 'No such lot'];
        }
        $lock = Lock::acquire($this->dataDir, "loose-parts/$slug");
        $list = PartsInventory::read($this->file($slug)) ?? $list;
        $rows = $change($list['rows']);
        $ok = is_array($rows) && PartsInventory::write($this->file($slug), $meta ?? $list['meta'], $rows, true);
        $lock?->release();
        if (is_string($rows)) {
            return ['ok' => false, 'error' => $rows];
        }
        return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not write the lot'];
    }
}
