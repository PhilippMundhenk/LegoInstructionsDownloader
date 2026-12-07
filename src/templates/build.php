<?php
/**
 * What can be built from the parts in the house (#22) inside the layout. Variables come from
 * BuildPage::render(); every value is escaped with $e or $t.
 *
 * @var bool $available
 * @var array{missing: int, any: bool, owned: bool} $options
 * @var ?array{results: list<array<string, mixed>>, checked: int, seconds: float, cached: bool, index: bool} $search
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
$query = static fn (array $extra): string => http_build_query($extra + ['format' => 'bricklink', 'list' => 'build'] + ($options['any'] ? ['color' => 'any'] : []), '', '&amp;');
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
        <label class="field--check build-check"><input type="checkbox" name="color" value="any"<?= $options['any'] ? ' checked' : '' ?>> <?= $t('build.any_color') ?></label>
        <label class="field--check build-check"><input type="checkbox" name="owned" value="1"<?= $options['owned'] ? ' checked' : '' ?>> <?= $t('build.include_owned') ?></label>
        <button class="btn btn-primary" type="submit"><?= $t('build.search') ?></button>
    </form>
    <?php if (!$search['index']): ?>
        <p class="empty"><?= $t('build.no_index') ?></p>
    <?php else: ?>
    <p class="count" id="build-summary"><?= $t('build.summary', [count($search['results']), $search['checked']]) ?> <?= $search['cached'] ? $t('build.cached') : $t('build.seconds', [number_format($search['seconds'], 1)]) ?></p>
    <?php if ($search['results'] === []): ?>
        <p class="empty"><?= $t('build.none') ?></p>
    <?php endif; ?>
    <ul class="build-list" data-list-reveal>
    <?php foreach ($search['results'] as $r): ?>
        <li class="build-card<?= $r['missing'] === 0 ? ' build-card--complete' : '' ?>">
            <?php if ($setImages[$r['set_num']] ?? false): ?>
                <img class="build-img" loading="lazy" src="part-image.php?set=<?= $e(rawurlencode($r['set_num'])) ?>" alt="" width="120" height="90">
            <?php else: ?>
                <span class="build-img part-img--none" aria-hidden="true"></span>
            <?php endif; ?>
            <div class="build-info">
                <h3 class="build-name"><span class="part-num"><?= $e($r['set_num']) ?></span> <?= $e($r['name']) ?></h3>
                <p class="build-facts"><?= $e(implode(' · ', array_filter([$r['year'], $t('bins.pieces', [$r['pieces']])]))) ?></p>
                <p class="build-badge"><?= $r['missing'] === 0 ? $t('build.complete') : $t('missing.n', [$r['missing']]) ?></p>
            </div>
            <?php if ($r['rows'] !== []): ?><?= $missingList($r['rows'], ['set' => $r['set_num']]) ?><?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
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
<script id="corrections-i18n" type="application/json"><?= json_encode($corrections, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
