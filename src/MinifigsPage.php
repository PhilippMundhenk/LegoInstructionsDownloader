<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the minifigures page (src/templates/minifigs.php): every minifigure in the house (#31). */
final class MinifigsPage
{
    /** Keys public/js/minifigs.js uses; they go into the page's own JSON (#minifigs-i18n). */
    public const JS_KEYS = ['missing.failed', 'status.network_error'];

    /** Keys public/js/photo-parts.js uses (#142), in #photo-parts-i18n. */
    public const PHOTO_KEYS = [
        'photoparts.region.hair', 'photoparts.region.head', 'photoparts.region.torso', 'photoparts.region.legs', 'photoparts.region.accessory',
        'photoparts.box', 'photoparts.sending', 'photoparts.done', 'photoparts.none_chosen', 'photoparts.add', 'photoparts.added',
        'photoparts.failed', 'photoparts.poor', 'photoparts.nothing', 'photoparts.maybe', 'photoparts.search', 'photoparts.lens',
        'photoparts.save_crop', 'photoparts.score', 'photoparts.show', 'status.network_error',
    ];

    /** @param array<string, string> $cookie */
    public static function render(Library $library, Catalog $catalog, I18n $i18n, array $cookie, string $assetVersion, string $publicPrefix, ?Mode $mode = null, string $tag = '', ?PhotoParts $photoParts = null): string
    {
        $figs = (new Minifigures($library, $catalog))->all($tag);
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        $photo = [];
        foreach (self::PHOTO_KEYS as $key) {
            $photo[$key] = $i18n->t($key);
        }
        $loose = (new LooseMinifigs($library->dataDir, $catalog))->all();
        $partRows = array_merge([], ...array_column($loose, 'rows'));
        return Page::render('minifigs', [
            'loose' => $loose,
            'colors' => $catalog->colors(),
            'names' => array_map(fn (array $p): string => $p['name'], $catalog->parts(array_column($partRows, 'part'))),
            'images' => $catalog->partImages(array_map(fn (array $r): array => [$r['part'], $r['color']], $partRows)),
            'catalogReady' => $catalog->available(),
            'corrections' => SetPage::correctionStrings($i18n),
            'tagOptions' => (new Tags($library))->options(),
            'tag' => $tag,
            'figs' => $figs,
            'total' => array_sum(array_column($figs, 'quantity')),
            'lost' => array_sum(array_column($figs, 'lost')),
            'photoBase' => $publicPrefix . '/loose-minifigs/',
            'strings' => $strings,
            'photoParts' => $photoParts?->enabled() ? $photoParts->host() : '',
            'photoStrings' => $photo,
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'parts', ['js/parts.js', 'js/minifigs.js', 'js/picker.js', 'js/corrections.js', 'js/photo-parts.js'], $i18n->t('minifigs.title'), $mode);
    }
}
