<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the loose parts page (src/templates/loose.php): lots, imports and loose minifigures (#47). */
final class LoosePage
{
    /** @param array<string, string> $cookie */
    public static function render(string $dataDir, string $publicPrefix, Catalog $catalog, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null): string
    {
        $lots = (new LooseParts($dataDir))->all();
        $figs = (new LooseMinifigs($dataDir, $catalog))->all();
        $partNums = [];
        foreach ([...$lots, ...$figs] as $item) {
            array_push($partNums, ...array_column($item['rows'], 'part'));
        }
        $pairs = [];
        foreach ([...$lots, ...$figs] as $item) {
            foreach ($item['rows'] as $r) {
                $pairs[] = [$r['part'], $r['color']];
            }
        }
        return Page::render('loose', [
            'images' => $catalog->partImages($pairs),
            'catalogReady' => $catalog->available(),
            'lots' => $lots,
            'figs' => $figs,
            'colors' => $catalog->colors(),
            'names' => array_map(fn (array $p): string => $p['name'], $catalog->parts($partNums)),
            'photoBase' => $publicPrefix . '/loose-minifigs/',
            'corrections' => SetPage::correctionStrings($i18n),
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'loose', ['js/picker.js', 'js/corrections.js'], $i18n->t('loose.title'), $mode);
    }
}
