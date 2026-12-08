<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the bins page (src/templates/bins.php): find a part, the suggested scheme and the user's bins (#45). */
final class BinsPage
{
    /** @param array<string, string> $cookie */
    public static function render(PartsLibrary $library, Catalog $catalog, I18n $i18n, array $cookie, string $assetVersion, string $dataDir, ?Mode $mode = null, string $tag = '', ?Labels $labels = null): string
    {
        $available = $catalog->available();
        $all = $available ? $library->totals()['rows'] : [];
        // with a tag (#100) the finder and the pieces per bin count that tag's sets; the suggested scheme stays about the whole house
        $rows = $tag === '' || !$available ? $all : $library->totals($tag)['rows'];
        $colors = $catalog->colors();
        $categories = $catalog->categories();
        $store = new Bins($dataDir);
        $bins = $store->all();
        $binOf = $store->resolver();
        $pieces = array_fill_keys(array_keys($bins), 0);
        foreach ($rows as &$r) {
            $r['bin'] = $binOf($r['part'], $r['color'], $r['cat_id']);
            if ($r['bin'] !== null) {
                $pieces[$r['bin']] += $r['quantity'];
            }
        }
        unset($r);
        $suggestion = $all === [] ? null : SortingSuggestion::suggest($all, $categories, $colors, $i18n->t('bins.other'));
        $ruleParts = [];
        foreach ([...$bins, ...($suggestion['bins'] ?? [])] as $bin) {
            foreach ($bin['rules'] as $rule) {
                if ($rule['type'] === 'part') {
                    $ruleParts[] = explode(' ', $rule['value'])[0];
                }
            }
        }
        $partNames = array_map(fn (array $p): string => $p['name'], $catalog->parts($ruleParts));
        $describe = static function (array $rule) use ($i18n, $colors, $categories, $partNames): string {
            [$what, $color] = array_pad(explode(' ', $rule['value'], 2), 2, null);
            $in = $color !== null ? ', ' . ($colors[$color]['name'] ?? $color) : '';
            return match ($rule['type']) {
                'part' => trim("$what " . ($partNames[$what] ?? '')) . $in,
                'category' => ($categories[$what] ?? $what) . $in,
                'color' => $i18n->t('bins.rule_color', [$colors[$what]['name'] ?? $what]),
                default => $i18n->t('bins.rule_other'),
            };
        };
        // a bin whose only rule just says its own name ("Blue": "Everything in Blue", "Everything else": "Everything else")
        $repeats = static function (array $bin) use ($describe, $i18n): bool {
            if (count($bin['rules']) !== 1) {
                return false;
            }
            $said = mb_strtolower($describe($bin['rules'][0]));
            return in_array($said, [mb_strtolower($bin['name']), mb_strtolower($i18n->t('bins.rule_color', [$bin['name']]))], true);
        };
        $sortedColors = array_map(fn (array $c): string => $c['name'], $colors);
        natcasesort($sortedColors);
        natcasesort($categories);
        return Page::render('bins', [
            'available' => $available,
            'tagOptions' => $library->tagOptions(),
            'tag' => $tag,
            'rows' => $rows,
            'bins' => $bins,
            'pieces' => $pieces,
            'suggestion' => $suggestion,
            'describe' => $describe,
            'repeats' => $repeats,
            'colors' => $colors,
            'colorOptions' => $sortedColors,
            'categoryOptions' => $categories,
            'corrections' => SetPage::correctionStrings($i18n),
            'assetVersion' => $assetVersion,
            'labels' => $labels,
        ], $i18n, $cookie, $assetVersion, 'parts', array_merge(['js/parts.js', 'js/corrections.js', 'js/bins.js'], SetPage::labelScripts($labels, $mode, $cookie)), $i18n->t('bins.title'), $mode);
    }
}
