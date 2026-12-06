<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the missing parts page (src/templates/missing.php): every incomplete set and the wanted list (#26). */
final class MissingPage
{
    /** @param array<string, string> $cookie */
    public static function render(Library $library, Catalog $catalog, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null, string $tag = ''): string
    {
        $sets = (new MissingParts($library))->incomplete($tag);
        $rows = array_merge([], ...array_column($sets, 'rows'));
        $names = array_map(fn (array $p): string => $p['name'], $catalog->parts(array_column($rows, 'part')));
        foreach ($rows as $r) {
            if ($r['kind'] === 'minifig') {
                $names[$r['part']] = $catalog->minifig($r['part'])['name'] ?? '';
            }
        }
        return Page::render('missing', [
            'tagOptions' => (new Tags($library))->options(),
            'tag' => $tag,
            'sets' => $sets,
            'pieces' => array_sum(array_column($rows, 'quantity')),
            'colors' => $catalog->colors(),
            'names' => $names,
            'images' => $catalog->partImages(array_map(fn (array $r): array => [$r['part'], $r['color']], $rows)),
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'parts', ['js/parts.js'], $i18n->t('missing.title'), $mode);
    }
}
