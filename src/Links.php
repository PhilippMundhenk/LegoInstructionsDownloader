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
}
