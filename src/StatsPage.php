<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the statistics page (src/templates/stats.php): numbers and bar charts of the collection (#30). Read-only, every mode. */
final class StatsPage
{
    /** @param array<string, string> $cookie */
    public static function render(Stats $stats, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null): string
    {
        return Page::render('stats', [
            'stats' => $stats->compute(),
            'assetVersion' => $assetVersion,
            'n' => static fn (int $v): string => number_format($v, 0, '', "\u{202F}"),
        ], $i18n, $cookie, $assetVersion, 'stats', [], $i18n->t('stats.title'), $mode);
    }

    /**
     * One bar chart as markup: a table (the chart is its own table view) whose rows have the label,
     * a bar in an inline SVG (width relative to the largest value; one hue, the value in the text
     * next to it and in the tooltip) and the count.
     *
     * @param list<array{label: string, count: int}> $rows
     * @param \Closure(string): string $e
     * @param \Closure(int): string $n
     * @param \Closure(string, int): string $title the tooltip and accessible name of a bar: label and count
     * @param string $blank the label of a row whose label is empty
     */
    public static function chart(array $rows, \Closure $e, \Closure $n, \Closure $title, string $blank, string $caption): string
    {
        $max = max(1, ...array_column($rows, 'count'));
        $html = '<table class="chart"><caption class="visually-hidden">' . $e($caption) . "</caption>\n<tbody>\n";
        foreach ($rows as $row) {
            $label = $row['label'] !== '' ? $row['label'] : $blank;
            $width = $row['count'] === 0 ? 0 : max(1.5, round($row['count'] / $max * 100, 1));
            $text = $title($label, $row['count']);
            $html .= '<tr><th scope="row" class="chart-label">' . $e($label) . '</th><td class="chart-bar">'
                . '<svg viewBox="0 0 100 12" preserveAspectRatio="none" role="img" aria-label="' . $e($text) . '" focusable="false">'
                . '<title>' . $e($text) . '</title>'
                . ($width > 0 ? '<rect x="0" y="1" width="' . $width . '" height="10" rx="2" ry="2"/>' : '')
                . '</svg></td><td class="chart-value">' . $n($row['count']) . "</td></tr>\n";
        }
        return $html . "</tbody></table>\n";
    }
}
