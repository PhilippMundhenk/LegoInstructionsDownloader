<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the loose parts page (src/templates/loose.php): lots and imports (#47); loose minifigures are on the Minifigures tab (#131). */
final class LoosePage
{
    /** @param array<string, string> $cookie */
    public static function render(string $dataDir, string $publicPrefix, Catalog $catalog, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null): string
    {
        $lots = (new LooseParts($dataDir))->all();
        $partNums = [];
        foreach ($lots as $item) {
            array_push($partNums, ...array_column($item['rows'], 'part'));
        }
        $pairs = [];
        foreach ($lots as $item) {
            foreach ($item['rows'] as $r) {
                $pairs[] = [$r['part'], $r['color']];
            }
        }
        return Page::render('loose', [
            'images' => $catalog->partImages($pairs),
            'catalogReady' => $catalog->available(),
            'lots' => $lots,
            'colors' => $catalog->colors(),
            'names' => array_map(fn (array $p): string => $p['name'], $catalog->parts($partNums)),
            'corrections' => SetPage::correctionStrings($i18n),
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'loose', ['js/picker.js', 'js/corrections.js'], $i18n->t('loose.title'), $mode);
    }
}
