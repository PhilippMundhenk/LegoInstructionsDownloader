<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Minifigures not from a set (#47, docs/adr/0001-storage.md): loose-minifigs/<slug>/minifig.txt in
 * the set.txt format (name, catalog, quantity, photo, source, date, note), an optional parts.tsv
 * and an optional photo. A catalog figure counts as the catalog's inventory unless it has its own
 * parts list; a custom one (a LEGOLAND Minifigure Factory figure) counts as the parts listed.
 */
final class LooseMinifigs
{
    public const MAX_PHOTO_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly string $dataDir, private readonly Catalog $catalog)
    {
    }

    public function dir(): string
    {
        return $this->dataDir . '/loose-minifigs';
    }

    /**
     * @return array<string, array{slug: string, name: string, catalog: string, quantity: int, lost: int, photo: ?string, source: string, date: string, note: string, rows: list<array<string, mixed>>}>
     */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/*/minifig.txt') ?: [] as $file) {
            $slug = basename(dirname($file));
            $meta = preg_match(LooseParts::SLUG, $slug) ? Meta::read($file) : null;
            if ($meta === null) {
                continue;
            }
            $photo = $meta->get('photo');
            $quantity = max(1, (int) ($meta->get('quantity') ?? '1'));
            $out[$slug] = [
                'slug' => $slug,
                'name' => ($meta->get('name') ?? '') !== '' ? (string) $meta->get('name') : $slug,
                'catalog' => (string) $meta->get('catalog'),
                'quantity' => $quantity,
                'lost' => min($quantity, max(0, (int) ($meta->get('lost') ?? '0'))),
                'photo' => $photo !== null && $photo !== '' && is_file(dirname($file) . '/' . basename($photo)) ? basename($photo) : null,
                'source' => (string) $meta->get('source'),
                'date' => (string) $meta->get('date'),
                'note' => (string) $meta->get('note'),
                'rows' => PartsInventory::read(dirname($file) . '/parts.tsv')['rows'] ?? [],
            ];
        }
        uasort($out, fn (array $a, array $b): int => [$b['date'], $a['name']] <=> [$a['date'], $b['name']]);
        return $out;
    }

    /**
     * Checks and cleans the fields of a figure (add and edit share it). A string is the reason it was refused.
     *
     * @param array<string, mixed> $input name, catalog, quantity, source, date, note
     * @param ?array{path: string, name: string} $photo
     * @return array{name: string, catalog: string, quantity: string, date: string, source: string, note: string, image: ?string}|string
     */
    private function clean(array $input, ?array $photo): array|string
    {
        $catalog = strtolower(trim((string) ($input['catalog'] ?? '')));
        $name = mb_substr(Meta::clean((string) ($input['name'] ?? '')), 0, 100);
        if ($catalog !== '') {
            $known = preg_match('/^fig-[0-9]{6}$/', $catalog) ? $this->catalog->minifig($catalog) : null;
            if ($known === null) {
                return "The catalog has no minifigure $catalog. Leave the number empty for a figure of your own.";
            }
            $name = $name !== '' ? $name : $known['name'];
        }
        if ($name === '') {
            return 'The minifigure needs a name or a catalog number';
        }
        $quantity = trim((string) ($input['quantity'] ?? '1'));
        if (!preg_match('/^[0-9]{1,2}$/', $quantity) || (int) $quantity < 1) {
            return 'Quantity must be a whole number from 1 to 99';
        }
        $date = trim((string) ($input['date'] ?? ''));
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $date)) {
            return 'Date must look like 2026-08 or 2026-08-14';
        }
        $image = null;
        if ($photo !== null) {
            $bytes = filesize($photo['path']);
            $image = $bytes !== false && $bytes <= self::MAX_PHOTO_BYTES ? (string) file_get_contents($photo['path']) : '';
            if (!in_array(PartImages::type($image), ['image/jpeg', 'image/png'], true)) {
                return Meta::clean($photo['name']) . ' is not a JPEG or PNG picture of at most 10 MB';
            }
        }
        return [
            'name' => $name, 'catalog' => $catalog, 'quantity' => $quantity, 'date' => $date, 'image' => $image,
            'source' => mb_substr(Meta::clean((string) ($input['source'] ?? '')), 0, 100),
            'note' => mb_substr(Meta::clean((string) ($input['note'] ?? '')), 0, 200),
        ];
    }

    /**
     * Adds a figure: a catalog one by its fig-… number, or a custom one by name, with an optional photo.
     *
     * @param array<string, mixed> $input name, catalog, quantity, source, date, note
     * @param ?array{path: string, name: string} $photo an uploaded JPEG or PNG
     * @return array{ok: bool, error: ?string, slug: ?string}
     */
    public function add(array $input, ?array $photo = null): array
    {
        $fail = fn (string $error): array => ['ok' => false, 'error' => $error, 'slug' => null];
        $f = $this->clean($input, $photo);
        if (is_string($f)) {
            return $fail($f);
        }
        $base = ManualSets::numberFor($f['name']);
        $slug = $base;
        for ($n = 2; file_exists($this->dir() . "/$slug"); $n++) {
            $slug = "$base-$n";
        }
        $folder = $this->dir() . "/$slug";
        if (!@mkdir($folder, 0777, true)) {
            return $fail('Could not create loose-minifigs/');
        }
        $meta = Meta::parse('');
        $meta->set('name', $f['name']);
        $meta->set('catalog', $f['catalog']);
        $meta->set('quantity', $f['quantity']);
        if ($f['image'] !== null) {
            $meta->set('photo', $this->writePhoto($folder, $f['image']));
        }
        $meta->set('source', $f['source']);
        $meta->set('date', $f['date']);
        $meta->set('note', $f['note']);
        $meta->set('added', gmdate('Y-m-d'));
        return AtomicFile::write("$folder/minifig.txt", $meta->toString())
            ? ['ok' => true, 'error' => null, 'slug' => $slug]
            : $fail('Could not write minifig.txt');
    }

    /**
     * Changes every field of a loose figure (#131): name, catalog number, quantity, source, date, note
     * and the photo (a new one replaces it; $removePhoto drops it). Its parts list, its lost count
     * (kept within the new quantity) and its folder name stay.
     *
     * @param array<string, mixed> $input name, catalog, quantity, source, date, note
     * @param ?array{path: string, name: string} $photo
     * @return array{ok: bool, error: ?string}
     */
    public function update(string $slug, array $input, ?array $photo = null, bool $removePhoto = false): array
    {
        $folder = $this->folder($slug);
        if ($folder === null) {
            return ['ok' => false, 'error' => 'No such minifigure'];
        }
        $f = $this->clean($input, $photo);
        if (is_string($f)) {
            return ['ok' => false, 'error' => $f];
        }
        $lock = Lock::acquire($this->dataDir, "loose-minifigs/$slug");
        $meta = Meta::read("$folder/minifig.txt") ?? Meta::parse('');
        $old = (string) $meta->get('photo');
        if ($f['image'] !== null) {
            $meta->set('photo', $this->writePhoto($folder, $f['image']));
        } elseif ($removePhoto) {
            $meta->set('photo', null);
        }
        $new = (string) $meta->get('photo');
        if ($old !== '' && $old !== $new && is_file("$folder/" . basename($old))) {
            @unlink("$folder/" . basename($old));
        }
        foreach (['name', 'catalog', 'quantity', 'source', 'date', 'note'] as $key) {
            $meta->set($key, $f[$key]);
        }
        $lost = (int) ($meta->get('lost') ?? '0');
        if ($lost > (int) $f['quantity']) {
            $meta->set('lost', (int) $f['quantity'] > 0 ? $f['quantity'] : null);
        }
        $ok = AtomicFile::write("$folder/minifig.txt", $meta->toString());
        $lock?->release();
        return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not write minifig.txt'];
    }

    /**
     * Figures saved by hand whose catalog number is the old example of the form field, fig-000001
     * (#143): with a name of their own or a photo they are the person's own figures, so the number is
     * cleared. A figure that is really that catalog figure (its name or none) stays.
     *
     * @return int how many were changed
     */
    public function clearPlaceholderNumbers(): int
    {
        $changed = 0;
        $known = $this->catalog->minifig('fig-000001')['name'] ?? '';
        foreach ($this->all() as $slug => $fig) {
            $own = $fig['photo'] !== null || ($fig['name'] !== '' && $fig['name'] !== $slug && mb_strtolower($fig['name']) !== mb_strtolower($known));
            if ($fig['catalog'] !== 'fig-000001' || !$own) {
                continue;
            }
            $meta = Meta::read($this->dir() . "/$slug/minifig.txt");
            if ($meta !== null) {
                $meta->set('catalog', '');
                $changed += AtomicFile::write($this->dir() . "/$slug/minifig.txt", $meta->toString()) ? 1 : 0;
            }
        }
        return $changed;
    }

    private function writePhoto(string $folder, string $image): string
    {
        $file = PartImages::type($image) === 'image/png' ? 'photo.png' : 'photo.jpg';
        AtomicFile::write("$folder/$file", $image);
        return $file;
    }

    /**
     * How many of a loose minifigure are lost (#31): `lost: <n>` in minifig.txt, at most its
     * quantity; 0 removes the key.
     *
     * @return array{ok: bool, error: ?string}
     */
    public function setLost(string $slug, string $lost): array
    {
        $folder = $this->folder($slug);
        if ($folder === null) {
            return ['ok' => false, 'error' => 'No such minifigure'];
        }
        $lock = Lock::acquire($this->dataDir, "loose-minifigs/$slug");
        $meta = Meta::read("$folder/minifig.txt") ?? Meta::parse('');
        $quantity = max(1, (int) ($meta->get('quantity') ?? '1'));
        $error = !preg_match('/^[0-9]{1,2}$/', $lost) ? 'Lost must be a whole number, 0 or more'
            : ((int) $lost > $quantity ? "At most $quantity can be lost" : null);
        if ($error === null) {
            $meta->set('lost', (int) $lost > 0 ? (string) (int) $lost : null);
            $error = AtomicFile::write("$folder/minifig.txt", $meta->toString()) ? null : 'Could not write minifig.txt';
        }
        $lock?->release();
        return ['ok' => $error === null, 'error' => $error];
    }

    /** @return array{ok: bool, error: ?string} */
    public function delete(string $slug): array
    {
        $folder = $this->folder($slug);
        if ($folder === null) {
            return ['ok' => false, 'error' => 'No such minifigure'];
        }
        return Files::removeTree($folder) ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not delete the minifigure'];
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

    private function folder(string $slug): ?string
    {
        $folder = $this->dir() . "/$slug";
        return preg_match(LooseParts::SLUG, $slug) && is_file("$folder/minifig.txt") ? $folder : null;
    }

    /**
     * @param \Closure(list<array<string, mixed>>): (list<array<string, mixed>>|string) $change
     * @return array{ok: bool, error: ?string}
     */
    private function edit(string $slug, \Closure $change): array
    {
        $folder = $this->folder($slug);
        if ($folder === null) {
            return ['ok' => false, 'error' => 'No such minifigure'];
        }
        $lock = Lock::acquire($this->dataDir, "loose-minifigs/$slug");
        $rows = $change(PartsInventory::read("$folder/parts.tsv")['rows'] ?? []);
        $ok = is_array($rows) && PartsInventory::write("$folder/parts.tsv", ['source' => 'manual'], $rows, true);
        $lock?->release();
        if (is_string($rows)) {
            return ['ok' => false, 'error' => $rows];
        }
        return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not write parts.tsv'];
    }
}
