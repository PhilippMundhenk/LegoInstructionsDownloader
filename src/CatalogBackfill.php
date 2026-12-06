<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Fills the metadata of existing LEGO sets from the local catalog (#18, #49): name, year, theme,
 * piece count, the catalog picture URL and the parts list parts.tsv (#19). It only fills what is missing; a name is replaced only
 * while it is the "Set <number>" placeholder, so names from lego.com and names a person typed stay.
 * `catalog_checked` records the catalog it saw, so every set is looked at once per catalog
 * (resumable: an interrupted run continues with the sets not yet checked).
 */
final class CatalogBackfill
{
    public function __construct(
        private readonly Library $library,
        private readonly Catalog $catalog,
        private readonly Log $log,
    ) {
    }

    /**
     * Every set not yet checked against the installed catalog, or all with $all.
     *
     * @return array{checked: int, filled: int, current: int, ambiguous: int, unknown: int, error: int}
     */
    public function run(bool $all = false): array
    {
        $counts = ['checked' => 0, 'filled' => 0, 'current' => 0, 'ambiguous' => 0, 'unknown' => 0, 'error' => 0];
        $date = $this->catalog->date();
        if ($date === null) {
            return $counts;
        }
        foreach ($this->library->list() as $set) {
            $id = SetId::parse($set['id']);
            if ($id === null || $id->brand !== 'lego') {
                continue;
            }
            $dir = $this->library->dirOf($id);
            $meta = $dir === null ? null : $this->library->meta($dir, $id);
            $found = preg_match('/^\S+-[0-9]+$/', (string) $meta?->get('catalog')) === 1;
            if (!$all && $meta?->get('catalog_checked') === $date && (!$found || is_file("$dir/parts.tsv"))) {
                continue;
            }
            $result = $this->one($id);
            $counts['checked']++;
            $counts[$result]++;
        }
        // element IDs saved in parts lists before the catalog knew them (#134)
        Elements::run($this->library->dataDir, $this->catalog, $this->log);
        if ($counts['checked'] > 0) {
            $this->log->line('backfill', "catalog: {$counts['checked']} sets checked, {$counts['filled']} filled, "
                . "{$counts['ambiguous']} ambiguous, {$counts['unknown']} not in the catalog");
        }
        return $counts;
    }

    /** Fills one set; returns filled, current, ambiguous, unknown or error. */
    public function one(SetId $id): string
    {
        $date = $this->catalog->date();
        if ($date === null) {
            return 'error';
        }
        $match = $this->catalog->match($id);
        $result = 'unknown';
        $dir = (string) $this->library->dirOf($id);
        $error = $this->library->change($id->id(), function (Meta $meta) use ($match, $date, $id, $dir, &$result): void {
            $meta->set('catalog_checked', $date);
            if ($match['status'] === 'ambiguous') {
                $meta->set('catalog', 'ambiguous ' . implode(' ', $match['variants']));
                $result = 'ambiguous';
                return;
            }
            if ($match['set'] === null) {
                $meta->set('catalog', 'none');
                return;
            }
            $set = $match['set'];
            $result = 'current';
            $meta->set('catalog', $set['set_num']);
            $name = $meta->get('name') ?? '';
            $fill = [
                'name' => $name === '' || $name === "Set {$id->number}" ? $set['name'] : null,
                'year' => $set['year'],
                'theme' => implode(' > ', $this->catalog->themePath($set['theme_id'])),
                'pieces' => $set['num_parts'],
                'image_url' => $set['img_url'],
            ];
            foreach ($fill as $key => $value) {
                if ($value !== null && $value !== '' && ($key === 'name' || ($meta->get($key) ?? '') === '')) {
                    $meta->set($key, $value);
                    $result = 'filled';
                }
            }
            if ($this->parts($dir, $set['set_num'], $meta->get('inventory_version'))) {
                $result = 'filled';
            }
        });
        if ($error !== null) {
            $this->log->line('backfill', "{$id->id()}: ERROR $error");
            return 'error';
        }
        if ($result === 'ambiguous') {
            $this->log->line('backfill', "{$id->id()}: several catalog variants (" . implode(', ', $match['variants']) . '), choose one');
        }
        return $result;
    }

    /**
     * Writes parts.tsv from the catalog unless it came from another source (BrickLink, a PDF parts
     * list); a refresh replaces a catalog copy. True when the file was created or changed.
     */
    private function parts(string $dir, string $setNum, ?string $version): bool
    {
        $file = "$dir/parts.tsv";
        $existing = PartsInventory::read($file);
        if ($existing !== null && ($existing['meta']['source'] ?? '') !== 'rebrickable') {
            return false;
        }
        $wanted = $version !== null && ctype_digit($version) ? (int) $version : null;
        $inventory = PartsInventory::fromCatalog($this->catalog, $setNum, $wanted) ?? PartsInventory::fromCatalog($this->catalog, $setNum);
        if ($inventory === null) {
            return false;
        }
        $before = $existing === null ? null : (string) file_get_contents($file);
        if (!PartsInventory::write($file, $inventory['meta'], $inventory['rows'])) {
            $this->log->line('backfill', "$setNum: ERROR could not write $file");
            return false;
        }
        return $before !== (string) file_get_contents($file);
    }
}
