<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Renders the parts library page (src/templates/parts.php) in the shared layout. With thousands of
 * parts (#121) the page shows the first PAGE rows that match the filters; the filters and *Show
 * more* ask the server again (fragment(), parts.php?fragment=1), which answers from the cached totals.
 */
final class PartsPage
{
    /** Keys public/js/parts.js uses; they go into the page's own JSON (#parts-i18n). */
    public const JS_KEYS = ['parts.summary', 'status.network_error'];

    /** Rows per page. */
    public const PAGE = 200;

    /**
     * @param array<string, string> $cookie
     * @param string $selected a set id from ?set=, preselected in the set filter
     * @param string $tag the tag filter from ?tag= (#100), already checked by Tags::filter()
     * @param array<string, mixed> $query the other filters from the address: q, color, cat
     */
    public static function render(PartsLibrary $library, Catalog $catalog, I18n $i18n, array $cookie, string $assetVersion, string $selected = '', ?Mode $mode = null, string $tag = '', array $query = []): string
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
        $filters = self::filters($query + ['set' => $selected], $totals['sets']);
        $matching = self::matching($totals['rows'], $filters, array_map(fn (array $c): string => $c['name'], $colors), $categories);
        return Page::render('parts', [
            'available' => $available,
            'tagOptions' => $library->tagOptions(),
            'tag' => $tag,
            'totals' => $totals,
            'colors' => $colors,
            'colorOptions' => $used($totals['rows'], 'color', array_map(fn (array $c): string => $c['name'], $colors)),
            'categoryOptions' => $used($totals['rows'], 'cat_id', $categories),
            'rows' => array_slice($matching, 0, self::PAGE),
            'shown' => count($matching),
            'pieces' => array_sum(array_column($matching, 'shown')),
            'next' => count($matching) > self::PAGE ? self::PAGE : null,
            'filters' => $filters,
            'selected' => $filters['set'],
            'strings' => $strings,
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'parts', ['js/parts.js'], $i18n->t('parts.title'), $mode);
    }

    /**
     * The rows from ?offset= on that match the filters, as HTML, for the filters and *Show more*.
     *
     * @param array<string, mixed> $query q, color, cat, set, offset
     */
    public static function fragment(PartsLibrary $library, Catalog $catalog, I18n $i18n, string $tag, array $query): Response
    {
        $totals = $catalog->available() ? $library->totals($tag) : ['rows' => [], 'sets' => [], 'missing' => []];
        $filters = self::filters($query, $totals['sets']);
        $matching = self::matching($totals['rows'], $filters, array_map(fn (array $c): string => $c['name'], $catalog->colors()), $catalog->categories());
        $offset = max(0, min(count($matching), (int) ($query['offset'] ?? 0)));
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $t = static fn (string $key, array $args = []): string => $e($i18n->t($key, $args));
        ob_start();
        (static function (array $rows, array $colors, array $totals, array $filters, \Closure $e, \Closure $t): void {
            include __DIR__ . '/templates/parts-rows.php';
        })(array_slice($matching, $offset, self::PAGE), $catalog->colors(), $totals, $filters, $e, $t);
        $html = (string) ob_get_clean();
        $next = $offset + self::PAGE < count($matching) ? $offset + self::PAGE : null;
        return Response::json(200, ['ok' => true, 'html' => $html, 'shown' => count($matching), 'pieces' => array_sum(array_column($matching, 'shown')), 'next' => $next]);
    }

    /**
     * The filters of a query, checked: unknown sets are dropped.
     *
     * @param array<string, mixed> $query
     * @param array<string, string> $sets
     * @return array{q: string, color: string, cat: string, set: string}
     */
    public static function filters(array $query, array $sets): array
    {
        $value = static fn (string $key): string => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        return [
            'q' => mb_substr($value('q'), 0, 100),
            'color' => preg_match('/^-?[0-9]{1,6}$/', $value('color')) ? $value('color') : '',
            'cat' => preg_match('/^[0-9]{1,6}$/', $value('cat')) ? $value('cat') : '',
            'set' => isset($sets[$value('set')]) ? $value('set') : '',
        ];
    }

    /**
     * The rows that match, each with `shown`: its quantity, or the chosen set's quantity.
     *
     * @param list<array<string, mixed>> $rows
     * @param array{q: string, color: string, cat: string, set: string} $filters
     * @param array<string, string> $colorNames colour id => name, searched too (#134)
     * @param array<string, string> $categoryNames category id => name, searched too
     * @return list<array<string, mixed>>
     */
    public static function matching(array $rows, array $filters, array $colorNames = [], array $categoryNames = []): array
    {
        $q = TextMatch::words($filters['q']);
        $out = [];
        foreach ($rows as $r) {
            $r['shown'] = $filters['set'] === '' ? (int) $r['quantity'] : (int) ($r['sets'][$filters['set']] ?? 0);
            if ($r['shown'] > 0
                && ($q === [] || TextMatch::matchesWords(TextMatch::normalize($r['part'] . ' ' . $r['name'] . ' ' . ($colorNames[$r['color']] ?? '') . ' ' . ($categoryNames[$r['cat_id']] ?? '')), $q))
                && ($filters['color'] === '' || $r['color'] === $filters['color'])
                && ($filters['cat'] === '' || $r['cat_id'] === $filters['cat'])) {
                $out[] = $r;
            }
        }
        return $out;
    }
}
