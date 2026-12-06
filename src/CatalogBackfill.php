<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Fills the metadata of existing LEGO sets from the local catalog (#18, #49): name, year, theme,
 * piece count and the catalog picture URL. It only fills what is missing; a name is replaced only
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
            if (!$all && $meta?->get('catalog_checked') === $date) {
                continue;
            }
            $result = $this->one($id);
            $counts['checked']++;
            $counts[$result]++;
        }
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
        $error = $this->library->change($id->id(), function (Meta $meta) use ($match, $date, $id, &$result): void {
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
}
