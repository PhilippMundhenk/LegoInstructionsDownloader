<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the parts library page (src/templates/parts.php) in the shared layout. */
final class PartsPage
{
    /** Keys public/js/parts.js uses; they go into the page's own JSON (#parts-i18n). */
    public const JS_KEYS = ['parts.summary', 'parts.spare'];

    /**
     * @param array<string, string> $cookie
     * @param string $selected a set id from ?set=, preselected in the set filter
     * @param string $tag the tag filter from ?tag= (#100), already checked by Tags::filter()
     */
    public static function render(PartsLibrary $library, Catalog $catalog, I18n $i18n, array $cookie, string $assetVersion, string $selected = '', ?Mode $mode = null, string $tag = ''): string
    {
        $available = $catalog->available();
        $totals = $available ? $library->totals($tag) : ['rows' => [], 'sets' => [], 'missing' => []];
        $colors = $catalog->colors();
        $categories = $catalog->categories();
        $used = static function (array $rows, string $key, array $names): array {
            $out = [];
            foreach ($rows as $r) {
                $out[$r[$key]] = $names[$r[$key]] ?? $r[$key];
            }
            natcasesort($out);
            return $out;
        };
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        return Page::render('parts', [
            'available' => $available,
            'tagOptions' => $library->tags()->options(),
            'tag' => $tag,
            'totals' => $totals,
            'colors' => $colors,
            'colorOptions' => $used($totals['rows'], 'color', array_map(fn (array $c): string => $c['name'], $colors)),
            'categoryOptions' => $used($totals['rows'], 'cat_id', $categories),
            'pieces' => array_sum(array_column($totals['rows'], 'quantity')),
            'selected' => isset($totals['sets'][$selected]) ? $selected : '',
            'strings' => $strings,
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'parts', ['js/parts.js'], $i18n->t('parts.title'), $mode);
    }
}
