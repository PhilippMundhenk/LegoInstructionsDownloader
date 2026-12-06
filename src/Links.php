<?php

declare(strict_types=1);

namespace Studstash;

/** Catalog pages of a set, for the card menu. */
final class Links
{
    /** @return list<array{label: string, url: string}> */
    public static function for(SetId $id): array
    {
        if ($id->brand !== 'lego') {
            return [];
        }
        $n = rawurlencode($id->baseNumber());
        // BrickLink, Brickset and Rebrickable key sets as <number>-<variant>; -1 is the first release
        $v = $n . '-' . rawurlencode($id->variant() ?? '1');
        return [
            ['label' => 'LEGO.com', 'url' => "https://www.lego.com/en-us/product/$n"],
            ['label' => 'Instructions', 'url' => "https://www.lego.com/en-us/service/building-instructions/$n"],
            ['label' => 'BrickLink', 'url' => "https://www.bricklink.com/v2/catalog/catalogitem.page?S=$v"],
            ['label' => 'Brickset', 'url' => "https://brickset.com/sets/$v"],
            ['label' => 'Rebrickable', 'url' => "https://rebrickable.com/sets/$v/"],
        ];
    }

    /**
     * Where to look for instructions that no source has: archive.org's search and the scan archive
     * brickinstructions.com, plus the catalog pages of for().
     *
     * @return list<array{label: string, url: string}>
     */
    public static function whereToLook(SetId $id): array
    {
        if ($id->brand !== 'lego') {
            return [];
        }
        $n = rawurlencode($id->baseNumber());
        return array_merge(self::for($id), [
            ['label' => 'archive.org', 'url' => "https://archive.org/search?query=lego+$n"],
            ['label' => 'brickinstructions.com', 'url' => "https://lego.brickinstructions.com/lego_instructions/set/$n"],
        ]);
    }
}
