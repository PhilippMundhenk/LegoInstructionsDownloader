<?php

declare(strict_types=1);

namespace Studstash;

/**
 * LEGO element IDs in parts lists (#134). The 7-digit number printed in instruction parts lists
 * and on Pick a Brick names a part in one colour; Rebrickable's elements.csv maps it to the
 * part number and colour. Entered in a form it is resolved at once; lines saved earlier with an
 * element ID are converted by run() (start-up backfill), keeping the element ID as a note.
 */
final class Elements
{
    /**
     * The form input with part and colour replaced when its `part` field holds an element ID instead of a part number.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function resolveInput(Catalog $catalog, array $input): array
    {
        $part = trim((string) ($input['part'] ?? ''));
        if (!self::isElementId($part) || $catalog->part($part) !== null) {
            return $input;
        }
        $element = $catalog->element($part);
        if ($element === null) {
            return $input;
        }
        $note = trim((string) ($input['note'] ?? ''));
        return ['part' => $element['part_num'], 'color' => $element['color_id'], 'note' => trim("element $part $note")] + $input;
    }

    public static function isElementId(string $text): bool
    {
        return preg_match('/^[0-9]{5,9}$/', $text) === 1;
    }

    /**
     * Converts the element IDs in the parts lists a person edits: parts-adjust.tsv of the sets, loose-parts/*.tsv and loose-minifigs/<fig>/parts.tsv. Lines that are no catalog
     * part and no known element ID stay as they are (the pages mark them "unknown part").
     *
     * @return array{files: int, converted: int, unknown: int}
     */
    public static function run(string $dataDir, Catalog $catalog, ?Log $log = null): array
    {
        $result = ['files' => 0, 'converted' => 0, 'unknown' => 0];
        if (!$catalog->available()) {
            return $result;
        }
        $files = array_merge(
            glob($dataDir . '/sets/*/*/' . Corrections::FILE) ?: [],
            glob($dataDir . '/loose-parts/*.tsv') ?: [],
            glob($dataDir . '/loose-minifigs/*/parts.tsv') ?: [],
        );
        foreach ($files as $file) {
            $list = PartsInventory::read($file);
            if ($list === null) {
                continue;
            }
            $changed = 0;
            foreach ($list['rows'] as &$row) {
                if ($row['kind'] !== 'part' || !self::isElementId($row['part']) || $catalog->part($row['part']) !== null) {
                    continue;
                }
                $element = $catalog->element($row['part']);
                if ($element === null) {
                    $result['unknown']++;
                    continue;
                }
                $row['note'] = trim("element {$row['part']} {$row['note']}");
                $row['part'] = $element['part_num'];
                $row['color'] = $element['color_id'];
                $changed++;
            }
            unset($row);
            if ($changed > 0 && PartsInventory::write($file, $list['meta'], $list['rows'], true)) {
                $result['files']++;
                $result['converted'] += $changed;
            }
        }
        if ($result['converted'] > 0) {
            $log?->line('backfill', "element IDs: {$result['converted']} lines in {$result['files']} files converted to part and colour");
        }
        return $result;
    }
}
