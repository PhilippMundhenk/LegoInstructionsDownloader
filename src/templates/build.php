<?php
/**
 * What can be built from the parts in the house (#22) inside the layout. Variables come from
 * BuildPage::render(); every value is escaped with $e or $t.
 *
 * @var bool $available
 * @var array{missing: int, any: bool, owned: bool, min: int, all: bool, sort: string, tag: string, subs: bool} $options
 * @var array<string, string> $tagOptions "group=value" => label, for "only the parts of the sets with a tag" (#104)
 * @var ?array{results: list<array<string, mixed>>, checked: int, skipped: int, seconds: float, cached: bool, index: bool} $search
 * @var ?array{search: array<string, mixed>, info: array<string, array{designer: string, url: string}>, todo: array{sets: list<string>, mocs: list<string>, known: int}, state: array<string, string>} $rebrickable
 *   the MOCs from Rebrickable (#144), null without an API key
 * @var array<string, string> $owners set id (or loose lot, figure) => title, for the sets that supply the parts
 * @var list<array<string, mixed>> $mocs with their missing rows
 * @var array<string, string> $names
 * @var array<string, string> $images "part<TAB>color" => URL (only whether one exists matters here)
 * @var array<string, bool> $setImages
 * @var array<string, array{name: string, rgb: string}> $colors
 * @var array<string, string> $corrections
 * @var bool $advanced importing and deleting MOCs is advanced mode only (#14)
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
$query = static fn (array $extra): string => http_build_query($extra + ['format' => 'bricklink', 'list' => 'build'] + ($options['any'] ? ['color' => 'any'] : []) + ($options['tag'] !== '' ? ['tag' => $options['tag']] : []) + ($options['subs'] ? ['subs' => '1'] : []), '', '&amp;');
$missingList = function (array $rows, array $target) use ($e, $t, $names, $images, $colors, $query): string {
    $out = '<details class="build-missing"><summary>' . $t('build.show_missing') . '</summary><ul class="parts-list">';
    foreach ($rows as $row) {
        $color = $colors[$row['color']] ?? null;
        $img = isset($images[$row['part'] . "\t" . $row['color']])
            ? '<img class="part-img" loading="lazy" src="part-image.php?part=' . $e(rawurlencode($row['part'])) . '&amp;color=' . $e(rawurlencode($row['color'])) . '" alt="" width="64" height="64">'
            : '<span class="part-img part-img--none" aria-hidden="true"></span>';
        $out .= '<li class="part-row">' . $img . '<div class="part-info"><div><span class="part-num">' . $e($row['part']) . '</span> <span class="part-name">' . $e($names[$row['part']] ?? '') . '</span></div>'
            . '<div class="part-color"><span class="swatch" data-rgb="' . $e($color['rgb'] ?? '') . '"></span>' . $e($color['name'] ?? $row['color']) . '</div></div>'
            . '<div class="part-qty"><strong class="qty">' . (int) $row['quantity'] . '</strong></div></li>';
    }
    return $out . '</ul><p class="parts-export"><span class="section-title">' . $t('missing.export') . '</span>'
        . '<a class="btn btn-small" href="parts-export.php?' . $query($target + ['format' => 'bricklink']) . '" download>' . $t('parts.export_bricklink') . '</a>'
        . '<a class="btn btn-small" href="parts-export.php?' . $query($target + ['format' => 'rebrickable']) . '" download>' . $t('parts.export_rebrickable') . '</a></p></details>';
};
// a neutral picture for a set without one (#144): a brick outline, never an empty white box
$noPicture = '<span class="build-img build-img--none" aria-hidden="true"><svg viewBox="0 0 48 36" width="48" height="36" focusable="false"><rect x="4" y="12" width="40" height="20" rx="2"/><rect x="9" y="6" width="10" height="6" rx="1"/><rect x="29" y="6" width="10" height="6" rx="1"/></svg></span>';
?><link rel="stylesheet" href="css/parts.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/corrections.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/loose.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/build.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page parts-page build-page">
    <h2 class="parts-heading"><?= $t('parts.title') ?></h2>
    <?php $tab = 'build'; include __DIR__ . '/parts-tabs.php'; ?>
    <p class="parts-intro"><?= $t('build.intro') ?></p>
<?php if (!$available): ?>
    <p class="empty"><?= $t('parts.no_catalog') ?> <a href="catalog.php"><?= $t('parts.go_catalog') ?></a></p>
<?php else: ?>
    <form class="parts-toolbar build-options" method="get" action="build.php">
        <label class="parts-field">
            <span class="section-title"><?= $t('build.missing_label') ?></span>
            <select name="missing">
            <?php foreach (\Studstash\BuildPage::MISSING as $n): ?>
                <option value="<?= $n ?>"<?= $n === $options['missing'] ? ' selected' : '' ?>><?= $n === 0 ? $t('build.complete_only') : $t('build.up_to', [$n]) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <label class="parts-field">
            <span class="section-title"><?= $t('build.min_label') ?></span>
            <select name="min">
            <?php foreach (\Studstash\BuildPage::MIN as $n): ?>
                <option value="<?= $n ?>"<?= $n === $options['min'] ? ' selected' : '' ?>><?= $n === 0 ? $t('build.any_size') : $t('build.at_least', [$n]) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <label class="parts-field">
            <span class="section-title"><?= $t('build.sort_label') ?></span>
            <select name="sort">
            <?php foreach (\Studstash\Buildable::SORTS as $sort): ?>
                <option value="<?= $e($sort) ?>"<?= $sort === $options['sort'] ? ' selected' : '' ?>><?= $t('build.sort_' . $sort) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <?php if ($tagOptions !== []): /* only the parts of the sets with a tag (#104); parts.js submits on change */ ?>
        <label class="parts-field">
            <span class="section-title"><?= $t('tags.filter') ?></span>
            <select id="tag-filter" name="tag">
                <option value=""><?= $t('tags.filter_all') ?></option>
            <?php foreach ($tagOptions as $key => $label): ?>
                <option value="<?= $e($key) ?>"<?= $key === $options['tag'] ? ' selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <label class="field--check build-check"><input type="checkbox" name="color" value="any"<?= $options['any'] ? ' checked' : '' ?>> <?= $t('build.any_color') ?></label>
        <label class="field--check build-check"><input type="checkbox" name="owned" value="1"<?= $options['owned'] ? ' checked' : '' ?>> <?= $t('build.include_owned') ?></label>
        <label class="field--check build-check"><input type="checkbox" name="subs" value="1"<?= $options['subs'] ? ' checked' : '' ?>> <?= $t('build.subs') ?></label>
        <label class="field--check build-check"><input type="checkbox" name="all" value="1"<?= $options['all'] ? ' checked' : '' ?>> <?= $t('build.include_all') ?></label>
        <button class="btn btn-primary" type="submit"><?= $t('build.search') ?></button>
    </form>
    <?php if (!$search['index']): ?>
        <p class="empty"><?= $t('build.no_index') ?></p>
    <?php else: ?>
    <p class="count" id="build-summary"><?= $t('build.summary', [count($search['results']), $search['checked']]) ?> <?= $search['skipped'] > 0 ? $t('build.skipped', [$search['skipped']]) . ' ' : '' ?><?= $search['cached'] ? $t('build.cached') : $t('build.seconds', [number_format($search['seconds'], 1)]) ?></p>
    <?php if ($search['results'] === []): ?>
        <p class="empty"><?= $t('build.none') ?></p>
    <?php endif; ?>
    <ul class="build-list" data-list-reveal>
    <?php foreach ($search['results'] as $r): ?>
        <li class="build-card<?= $r['missing'] === 0 ? ' build-card--complete' : '' ?>">
            <?php if ($setImages[$r['set_num']] ?? false): ?>
                <img class="build-img" loading="lazy" src="part-image.php?set=<?= $e(rawurlencode($r['set_num'])) ?>" alt="" width="120" height="90">
            <?php else: ?>
                <?= $noPicture ?>
            <?php endif; ?>
            <div class="build-info">
                <h3 class="build-name"><span class="part-num"><?= $e($r['set_num']) ?></span> <?= $e($r['name']) ?></h3>
                <p class="build-facts"><?= $e(implode(' · ', array_filter([$r['year'], $t('bins.pieces', [$r['pieces']])]))) ?></p>
                <p class="build-badge"><?= $r['missing'] === 0 ? $t('build.complete') : $t('missing.n', [$r['missing']]) ?></p>
                <?php if (($r['sources'] ?? []) !== []): ?>
                <p class="build-sources"><?= $t('build.sources', [implode(', ', array_map(fn (array $s): string => ($owners[$s[0]] ?? $s[0]) . ' ×' . $s[1], $r['sources']))]) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($r['rows'] !== []): ?><?= $missingList($r['rows'], ['set' => $r['set_num']]) ?><?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if ($rebrickable !== null || $advanced): /* without a key, how to get one is for the adults (#130) */ ?>
    <section class="build-mocs" id="build-rebrickable" aria-labelledby="rebrickable-title">
        <h3 id="rebrickable-title"><?= $t('build.rb_title') ?></h3>
    <?php if ($rebrickable === null): ?>
        <p class="parts-intro"><?= $t('build.rb_no_key') ?> <a href="https://rebrickable.com/api/" rel="noopener noreferrer"><?= $t('build.rb_get_key') ?></a> · <a href="settings.php#section-rebrickable"><?= $t('build.rb_settings') ?></a></p>
    <?php else: $rb = $rebrickable['search']; $todo = $rebrickable['todo']; ?>
        <p class="parts-intro"><?= $t('build.rb_intro') ?></p>
        <?php if ($rebrickable['state']['error'] === 'unauthorized'): ?>
        <p class="form-status err" id="rebrickable-error"><?= $t('build.rb_refused') ?></p>
        <?php elseif ($rebrickable['state']['error'] !== ''): ?>
        <p class="form-status err" id="rebrickable-error"><?= $t('build.rb_failed', [$rebrickable['state']['message']]) ?></p>
        <?php endif; ?>
        <?php if ($todo['sets'] !== [] || $todo['mocs'] !== []): ?>
        <p class="count" id="rebrickable-progress"><?= $t('build.rb_fetching', [count($todo['sets']), count($todo['mocs'])]) ?></p>
        <?php endif; ?>
        <p class="count" id="rebrickable-summary"><?= $t('build.rb_summary', [count($rb['results']), $rb['checked']]) ?></p>
        <ul class="build-list" data-list-reveal>
        <?php foreach ($rb['results'] as $r): $info = $rebrickable['info'][$r['set_num']] ?? ['designer' => '', 'url' => '']; ?>
            <li class="build-card build-card--moc<?= $r['missing'] === 0 ? ' build-card--complete' : '' ?>">
                <?= $noPicture ?>
                <div class="build-info">
                    <h3 class="build-name"><?= $e($r['name']) ?> <span class="part-num"><?= $e($r['set_num']) ?></span></h3>
                    <p class="build-facts"><?= $e(implode(' · ', array_filter([$info['designer'] !== '' ? $i18n->t('build.rb_by', [$info['designer']]) : '', $r['year'], $i18n->t('bins.pieces', [$r['pieces']])]))) ?></p>
                    <p class="build-badge"><?= $r['missing'] === 0 ? $t('build.complete') : $t('missing.n', [$r['missing']]) ?></p>
                    <?php if (($r['sources'] ?? []) !== []): ?>
                    <p class="build-sources"><?= $t('build.sources', [implode(', ', array_map(fn (array $s): string => ($owners[$s[0]] ?? $s[0]) . ' ×' . $s[1], $r['sources']))]) ?></p>
                    <?php endif; ?>
                    <?php if (preg_match('#^https://#', $info['url'])): ?>
                    <p class="build-link"><a href="<?= $e($info['url']) ?>" rel="noopener noreferrer"><?= $t('build.rb_open') ?></a></p>
                    <?php endif; ?>
                </div>
                <?php if ($r['rows'] !== []): ?><?= $missingList($r['rows'], ['rb' => $r['set_num']]) ?><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
        <p class="catalog-credit"><?= $t('build.rb_credit') ?> <a href="https://rebrickable.com/" rel="noopener noreferrer">Rebrickable</a></p>
    <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="build-mocs" id="build-mocs" data-refresh aria-labelledby="mocs-title">
        <h3 id="mocs-title"><?= $t('build.mocs') ?></h3>
        <p class="parts-intro"><?= $t('build.mocs_intro') ?></p>
        <p id="corrections-status" class="form-status" role="status" aria-live="polite"></p>
        <?php if ($advanced): ?>
        <form class="corrections-form loose-card" data-action="moc_import">
            <label class="field"><span class="section-title"><?= $t('loose.file') ?></span><input name="file" type="file" accept=".xml,.csv,text/xml,text/csv" required></label>
            <label class="field"><span class="section-title"><?= $t('loose.name') ?></span><input name="name" maxlength="100"></label>
            <label class="field"><span class="section-title"><?= $t('loose.source') ?></span><input name="source" maxlength="100" placeholder="<?= $t('build.source_example') ?>"></label>
            <button class="btn btn-primary" type="submit"><?= $t('loose.import_button') ?></button>
            <p class="form-status" role="status" aria-live="polite"></p>
        </form>
        <?php endif; ?>
        <?php if ($mocs === []): ?>
            <p class="empty"><?= $t('build.no_mocs') ?></p>
        <?php endif; ?>
        <?php foreach ($mocs as $moc): $short = array_sum(array_column($moc['missing'], 'quantity')); ?>
        <article class="loose-card build-moc<?= $short === 0 ? ' build-card--complete' : '' ?>">
            <header class="loose-card-head">
                <h4><?= $e($moc['name']) ?></h4>
                <span class="loose-meta"><?= $e(implode(' · ', array_filter([$moc['source'], $t('bins.pieces', [array_sum(array_column($moc['rows'], 'quantity'))])]))) ?></span>
                <span class="build-badge"><?= $short === 0 ? $t('build.complete') : $t('missing.n', [$short]) ?></span>
                <?php if ($advanced): ?>
                <button class="btn btn-small btn-danger" type="button" data-action="moc_delete" data-moc="<?= $e($moc['slug']) ?>" data-confirm="<?= $t('loose.confirm_delete', [$moc['name']]) ?>"><?= $t('loose.delete') ?></button>
                <?php endif; ?>
            </header>
            <?php if ($moc['missing'] !== []): ?><?= $missingList($moc['missing'], ['moc' => $moc['slug']]) ?><?php endif; ?>
        </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</main>
<template id="build-no-picture"><?= $noPicture ?></template>
<script id="corrections-i18n" type="application/json"><?= json_encode($corrections, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
