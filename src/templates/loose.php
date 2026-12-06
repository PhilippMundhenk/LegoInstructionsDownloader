<?php
/**
 * Loose parts and minifigures inside the layout (#47). Variables come from LoosePage::render();
 * every value is escaped with $e or $t.
 *
 * @var array<string, array<string, mixed>> $lots
 * @var array<string, array<string, mixed>> $figs
 * @var array<string, array{name: string}> $colors
 * @var array<string, string> $names
 * @var string $photoBase
 * @var array<string, string> $corrections
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 * @var bool $advanced forms and remove buttons only in advanced mode (#14, #81)
 */
$lines = function (array $rows, string $action, string $key, string $slug) use ($e, $t, $names, $colors, $advanced): string {
    $out = '<ul class="corrections-list">';
    foreach ($rows as $i => $row) {
        $out .= '<li class="correction"><span class="correction-qty">' . (int) $row['quantity'] . '</span>'
            . '<span class="part-num">' . $e($row['part']) . '</span><span>' . $e($names[$row['part']] ?? '') . '</span>'
            . '<span class="part-color">' . $e($colors[$row['color']]['name'] ?? $row['color']) . '</span>'
            . '<span class="correction-note">' . $e($row['note']) . '</span>'
            // changing loose parts is an advanced-mode change (#14, #81)
            . ($advanced ? '<button class="btn btn-small" type="button" data-action="' . $e($action) . '" data-' . $e($key) . '="' . $e($slug) . '" data-index="' . (int) $i . '">' . $t('corrections.remove') . '</button>' : '') . '</li>';
    }
    return $out . '</ul>';
};
?><link rel="stylesheet" href="css/loose.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/corrections.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page loose-page" data-refresh>
    <h2 class="loose-heading"><?= $t('loose.title') ?></h2>
    <p class="loose-intro"><?= $t('loose.intro') ?></p>
    <p id="corrections-status" class="form-status" role="status" aria-live="polite"></p>

    <section aria-labelledby="lots-title">
        <h3 id="lots-title"><?= $t('loose.lots') ?></h3>
        <div class="loose-forms">
            <?php if ($advanced): ?>
            <form class="corrections-form loose-card" data-action="lot_create">
                <h4><?= $t('loose.new_lot') ?></h4>
                <label class="field"><span class="section-title"><?= $t('loose.name') ?></span><input name="name" required maxlength="100" placeholder="<?= $t('loose.name_example') ?>"></label>
                <label class="field"><span class="section-title"><?= $t('loose.source') ?></span><input name="source" maxlength="100"></label>
                <label class="field field--small"><span class="section-title"><?= $t('loose.date') ?></span><input name="date" type="date"></label>
                <button class="btn btn-primary" type="submit"><?= $t('loose.create') ?></button>
                <p class="form-status" role="status" aria-live="polite"></p>
            </form>
            <?php endif; ?>
            <?php if ($advanced): ?>
            <form class="corrections-form loose-card" data-action="lot_import">
                <h4><?= $t('loose.import') ?></h4>
                <label class="field"><span class="section-title"><?= $t('loose.file') ?></span><input name="file" type="file" accept=".xml,.csv,text/xml,text/csv" required></label>
                <label class="field"><span class="section-title"><?= $t('loose.name') ?></span><input name="name" maxlength="100"></label>
                <label class="field"><span class="section-title"><?= $t('loose.source') ?></span><input name="source" maxlength="100"></label>
                <button class="btn btn-primary" type="submit"><?= $t('loose.import_button') ?></button>
                <p class="form-status" role="status" aria-live="polite"></p>
            </form>
            <?php endif; ?>
        </div>
    <?php if ($lots === []): ?>
        <p class="empty"><?= $t('loose.no_lots') ?></p>
    <?php endif; ?>
    <?php foreach ($lots as $lot): ?>
        <article class="loose-card loose-lot" data-lot="<?= $e($lot['slug']) ?>">
            <header class="loose-card-head">
                <h4><?= $e($lot['name']) ?></h4>
                <span class="loose-meta"><?= $e(implode(' · ', array_filter([$lot['source'], $lot['date'], $t('loose.pieces', [array_sum(array_column($lot['rows'], 'quantity'))])]))) ?></span>
                <?php if ($advanced): ?><button class="btn btn-small btn-danger" type="button" data-action="lot_delete" data-lot="<?= $e($lot['slug']) ?>" data-confirm="<?= $t('loose.confirm_delete', [$lot['name']]) ?>"><?= $t('loose.delete') ?></button><?php endif; ?>
            </header>
            <?= $lines($lot['rows'], 'lot_remove', 'lot', $lot['slug']) ?>
            <?php if ($advanced): ?>
            <form class="corrections-form" data-action="lot_add">
                <input type="hidden" name="lot" value="<?= $e($lot['slug']) ?>">
                <?php $signed = false; $prefix = 'lot'; include __DIR__ . '/part-fields.php'; ?>
                <button class="btn btn-primary" type="submit"><?= $t('corrections.add') ?></button>
                <p class="form-status" role="status" aria-live="polite"></p>
            </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </section>

    <section aria-labelledby="figs-title">
        <h3 id="figs-title"><?= $t('loose.figs') ?></h3>
        <?php if ($advanced): ?>
        <form class="corrections-form loose-card" data-action="fig_add">
            <h4><?= $t('loose.new_fig') ?></h4>
            <p class="loose-meta"><?= $t('loose.fig_hint') ?></p>
            <label class="field"><span class="section-title"><?= $t('loose.catalog_number') ?></span><input name="catalog" pattern="fig-[0-9]{6}" placeholder="fig-000001" autocomplete="off"></label>
            <label class="field"><span class="section-title"><?= $t('loose.name') ?></span><input name="name" maxlength="100"></label>
            <label class="field field--small"><span class="section-title"><?= $t('corrections.quantity') ?></span><input name="quantity" type="number" min="1" max="99" value="1" required></label>
            <label class="field"><span class="section-title"><?= $t('loose.source') ?></span><input name="source" maxlength="100" placeholder="<?= $t('loose.source_example') ?>"></label>
            <label class="field field--small"><span class="section-title"><?= $t('loose.date') ?></span><input name="date" type="date"></label>
            <label class="field"><span class="section-title"><?= $t('corrections.note') ?></span><input name="note" maxlength="200"></label>
            <label class="field"><span class="section-title"><?= $t('loose.photo') ?></span><input name="photo" type="file" accept="image/jpeg,image/png"></label>
            <button class="btn btn-primary" type="submit"><?= $t('loose.add_fig') ?></button>
            <p class="form-status" role="status" aria-live="polite"></p>
        </form>
        <?php endif; ?>
    <?php if ($figs === []): ?>
        <p class="empty"><?= $t('loose.no_figs') ?></p>
    <?php endif; ?>
    <?php foreach ($figs as $fig): ?>
        <article class="loose-card loose-fig" data-fig="<?= $e($fig['slug']) ?>">
            <header class="loose-card-head">
                <?php if ($fig['photo'] !== null): ?>
                    <img class="loose-photo" src="<?= $e($photoBase . rawurlencode($fig['slug']) . '/' . rawurlencode($fig['photo'])) ?>" alt="">
                <?php endif; ?>
                <h4><?= $e($fig['name']) ?> <span class="loose-badge"><?= $fig['catalog'] !== '' ? $e($fig['catalog']) : $t('loose.custom') ?></span></h4>
                <span class="loose-meta"><?= $e(implode(' · ', array_filter(['×' . $fig['quantity'], $fig['source'], $fig['date'], $fig['note']]))) ?></span>
                <?php if ($advanced): ?><button class="btn btn-small btn-danger" type="button" data-action="fig_delete" data-fig="<?= $e($fig['slug']) ?>" data-confirm="<?= $t('loose.confirm_delete', [$fig['name']]) ?>"><?= $t('loose.delete') ?></button><?php endif; ?>
            </header>
            <?php if ($fig['rows'] === [] && $fig['catalog'] !== ''): ?>
                <p class="loose-meta"><?= $t('loose.catalog_parts') ?></p>
            <?php endif; ?>
            <?= $lines($fig['rows'], 'fig_part_remove', 'fig', $fig['slug']) ?>
            <?php if ($advanced): ?>
            <form class="corrections-form" data-action="fig_part_add">
                <input type="hidden" name="fig" value="<?= $e($fig['slug']) ?>">
                <?php $signed = false; $prefix = 'fig'; include __DIR__ . '/part-fields.php'; ?>
                <button class="btn btn-primary" type="submit"><?= $t('corrections.add') ?></button>
                <p class="form-status" role="status" aria-live="polite"></p>
            </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </section>
    <datalist id="part-suggestions"></datalist>
</main>
<script id="corrections-i18n" type="application/json"><?= json_encode($corrections, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
