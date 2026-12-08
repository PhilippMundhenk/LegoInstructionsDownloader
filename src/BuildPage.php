<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Renders the page of what can be built (src/templates/build.php, #22): catalog sets complete or
 * within N missing pieces, and the imported MOCs, against the parts library.
 */
final class BuildPage
{
    /** Choices of "up to N missing pieces". */
    public const MISSING = [0, 1, 2, 3, 5, 10, 20];

    /** Choices of "at least N pieces" (#144): smaller sets are rarely a real build. */
    public const MIN = [0, 10, 30, 50, 100, 200, 500];

    /**
     * The search options from the query: missing (one of MISSING, default 3), color=any to ignore
     * colours, owned=1 to include the sets already owned, min (one of MIN, default 30), all=1 to
     * include books, gear, packs and minifigure packs, sort (one of Buildable::SORTS); #104: tag
     * ("group=value", checked against the tags in render()) and subs=1 for substitute parts.
     *
     * @param array<string, mixed> $get
     * @return array{missing: int, any: bool, owned: bool, min: int, all: bool, sort: string, tag: string, subs: bool}
     */
    public static function options(array $get): array
    {
        $missing = (int) ($get['missing'] ?? 3);
        $min = (int) ($get['min'] ?? 30);
        $sort = (string) ($get['sort'] ?? 'match');
        return [
            'missing' => in_array($missing, self::MISSING, true) ? $missing : 3,
            'any' => ($get['color'] ?? '') === 'any',
            'owned' => ($get['owned'] ?? '') === '1',
            'min' => in_array($min, self::MIN, true) ? $min : 30,
            'all' => ($get['all'] ?? '') === '1',
            'sort' => in_array($sort, Buildable::SORTS, true) ? $sort : 'match',
            'tag' => is_string($get['tag'] ?? null) ? mb_substr($get['tag'], 0, 200) : '',
            'subs' => ($get['subs'] ?? '') === '1',
        ];
    }

    /** @return list<string> the catalog numbers of the sets owned and not sold, from their parts lists */
    public static function ownedSets(Library $library): array
    {
        return array_keys(self::ownedStatus($library));
    }

    /**
     * The owned sets (not sold) by catalog number, and whether one copy of it has no missing parts recorded (#178).
     *
     * @return array<string, bool> catalog number => complete
     */
    public static function ownedStatus(Library $library): array
    {
        $out = [];
        foreach ($library->list() as $set) {
            $id = SetId::parse($set['id']);
            $dir = $id === null || $set['sold'] ? null : $library->dirOf($id);
            $num = $dir === null ? '' : (PartsInventory::read("$dir/parts.tsv")['meta']['set'] ?? '');
            if ($num !== '') {
                $out[$num] = ($out[$num] ?? false) || MissingParts::count((string) $dir) === 0;
            }
        }
        return $out;
    }

    /**
     * The wanted list of one catalog set (set=) or imported MOC (moc=) for parts-export.php:
     * what it misses from the parts library; null when there is no such set or MOC.
     *
     * @param array<string, mixed> $get set or moc, color=any, tag, subs=1 (#104)
     * @return ?list<array{part: string, color: string, quantity: int}>
     */
    public static function wanted(array $get, PartsLibrary $parts, Library $library, Catalog $catalog): ?array
    {
        $owned = Buildable::owned($parts->totals($parts->tags()->filter($get['tag'] ?? ''))['rows']);
        $any = ($get['color'] ?? '') === 'any';
        $subs = ($get['subs'] ?? '') === '1';
        $buildable = new Buildable($library->dataDir, $catalog);
        if (isset($get['moc'])) {
            $moc = (new Mocs($library->dataDir))->all()[(string) $get['moc']] ?? null;
            return $moc === null ? null : $buildable->missingOf($moc['rows'], $owned, $any, PHP_INT_MAX, $subs);
        }
        return $buildable->missingFor((string) ($get['set'] ?? ''), $owned, $any, '', $subs);
    }

    /**
     * @param array<string, string> $cookie
     * @param array<string, mixed> $get
     * @param ?RebrickableMocs $rebrickable the MOCs from Rebrickable (#144); null or without a key: off
     * @param ?\Closure(): bool $wake starts the queue worker, which fetches the MOCs still missing
     */
    public static function render(PartsLibrary $parts, Library $library, Catalog $catalog, I18n $i18n, array $cookie, array $get, string $assetVersion, ?Mode $mode = null, ?RebrickableMocs $rebrickable = null, ?\Closure $wake = null): string
    {
        $options = self::options($get);
        $available = $catalog->available();
        $vars = ['available' => $available, 'options' => $options, 'search' => null, 'mocs' => [], 'names' => [], 'images' => [], 'setImages' => [], 'colors' => [], 'owners' => [], 'tagOptions' => [], 'rebrickable' => null, 'assetVersion' => $assetVersion, 'corrections' => SetPage::correctionStrings($i18n)];
        if ($available) {
            BuildIndex::ensure($catalog);
            // only the parts of the sets with a tag (#104); loose parts and figures carry no tags
            $options['tag'] = $parts->tags()->filter($options['tag']);
            $vars['options'] = $options;
            $vars['tagOptions'] = $parts->tagOptions();
            $totals = $parts->totals($options['tag']);
            $owned = Buildable::owned($totals['rows']);
            $buildable = new Buildable($library->dataDir, $catalog);
            $vars['search'] = $buildable->find($owned, [
                'missing' => $options['missing'],
                'any' => $options['any'],
                'exclude' => $options['owned'] ? [] : self::ownedSets($library),
                'min' => $options['min'],
                'all' => $options['all'],
                'sort' => $options['sort'],
                'subs' => $options['subs'],
                'sources' => Buildable::owners($totals['rows']),
            ]);
            $vars['owners'] = $totals['sets'];
            if ($rebrickable !== null && $rebrickable->enabled()) {
                $vars['rebrickable'] = self::rebrickable($rebrickable, $catalog, self::ownedStatus($library), $options, $wake);
            }
            foreach ((new Mocs($library->dataDir))->all() as $moc) {
                $moc['missing'] = $buildable->missingOf($moc['rows'], $owned, $options['any'], PHP_INT_MAX, $options['subs']) ?? [];
                $vars['mocs'][] = $moc;
            }
            $rows = array_merge([], ...array_column($vars['search']['results'], 'rows'), ...array_column($vars['mocs'], 'missing'));
            $vars['names'] = array_map(fn (array $p): string => $p['name'], $catalog->parts(array_column($rows, 'part')));
            $vars['images'] = $catalog->partImages(array_map(fn (array $r): array => [$r['part'], $r['color']], $rows));
            foreach ($vars['search']['results'] as $r) {
                $vars['setImages'][$r['set_num']] = ($catalog->set($r['set_num'])['img_url'] ?? '') !== '';
            }
            $vars['colors'] = $catalog->colors();
        }
        return Page::render('build', $vars, $i18n, $cookie, $assetVersion, 'parts', ['js/parts.js', 'js/corrections.js'], $i18n->t('build.title'), $mode);
    }

    /**
     * The alternate builds of the owned sets from Rebrickable (#178): each is built from the parts of
     * one or more owned sets and buildable when one of them is complete. No parts comparison.
     * Starts the worker when lists are missing.
     *
     * @param array<string, bool> $status owned catalog number => complete
     * @param array{missing: int, any: bool, owned: bool, min: int, all: bool, sort: string, tag: string, subs: bool} $options
     * @return array{mocs: list<array<string, mixed>>, todo: array{sets: list<string>, known: int}, state: array<string, string>}
     */
    private static function rebrickable(RebrickableMocs $mocs, Catalog $catalog, array $status, array $options, ?\Closure $wake): array
    {
        $sets = array_keys($status);
        if ($wake !== null && $mocs->pending($sets)) {
            $wake();
        }
        $list = [];
        foreach ($mocs->builds($sets) as $moc) {
            if ($moc['pieces'] < $options['min']) {
                continue;
            }
            $moc['from'] = array_map(fn (string $num): array => ['num' => $num, 'name' => (string) ($catalog->set($num)['name'] ?? ''), 'complete' => $status[$num] ?? false], $moc['sets']);
            $moc['complete'] = in_array(true, array_column($moc['from'], 'complete'), true);
            $list[] = $moc;
        }
        // buildable first, then the larger designs (the sort choices are for the set search)
        usort($list, fn (array $a, array $b): int => [$b['complete'], $b['pieces'], $a['name']] <=> [$a['complete'], $a['pieces'], $b['name']]);
        return ['mocs' => $list, 'todo' => $mocs->todo($sets), 'state' => $mocs->state()];
    }
}
