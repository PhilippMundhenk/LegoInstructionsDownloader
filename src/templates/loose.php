<?php
/**
 * Loose parts and minifigures inside the layout (#47). Variables come from LoosePage::render();
 * every value is escaped with $e or $t.
 *
 * @var array<string, array<string, mixed>> $lots
 * @var array<string, array{name: string}> $colors
 * @var array<string, string> $names
 * @var array<string, string> $images "part<TAB>color" => URL
 * @var bool $catalogReady
 * @var array<string, string> $corrections
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 * @var bool $advanced forms and remove buttons only in advanced mode (#14, #81)
 */
$lines = function (array $rows, string $action, string $key, string $slug) use ($e, $t, $names, $colors, $images, $catalogReady, $advanced): string {
    $signed = false;
    ob_start();
    include __DIR__ . '/part-lines.php';
    return (string) ob_get_clean();
};
?><link rel="stylesheet" href="css/loose.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/corrections.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/parts.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/picker.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page loose-page" data-refresh>
    <h2 class="page-title"><?= $t('loose.title') ?></h2>
    <p class="page-intro"><?= $t('loose.intro') ?></p>
    <p id="corrections-status" class="form-status" role="status" aria-live="polite"></p>

    <section aria-labelledby="lots-title">
        <h3 id="lots-title"><?= $t('loose.lots') ?></h3>
    <?php if ($lots === []): ?>
        <p class="empty"><?= $t('loose.no_lots') ?></p>
    <?php endif; ?>
    <?php foreach ($lots as $lot): ?>
        <article class="loose-card loose-lot" data-lot="<?= $e($lot['slug']) ?>">
            <header class="loose-card-head">
                <h4><?= $e($lot['name']) ?></h4>
                <span class="loose-meta"><?= $e(implode(' · ', array_filter([$lot['source'], $lot['date'], $t('loose.pieces', [array_sum(array_column($lot['rows'], 'quantity'))]), $lot['note']]))) ?></span>
                <?php if ($advanced): ?><button class="btn btn-small btn-danger" type="button" data-action="lot_delete" data-lot="<?= $e($lot['slug']) ?>" data-confirm="<?= $t('loose.confirm_delete', [$lot['name']]) ?>"><?= $t('loose.delete') ?></button><?php endif; ?>
            </header>
            <?php if ($advanced): ?>
            <details class="loose-edit">
                <summary class="btn btn-small"><?= $t('loose.edit') ?></summary>
                <form class="corrections-form" data-action="lot_update">
                    <input type="hidden" name="lot" value="<?= $e($lot['slug']) ?>">
                    <label class="field"><span class="section-title"><?= $t('loose.name') ?></span><input name="name" required maxlength="100" value="<?= $e($lot['name']) ?>"></label>
                    <label class="field"><span class="section-title"><?= $t('loose.source') ?></span><input name="source" maxlength="100" value="<?= $e($lot['source']) ?>"></label>
                    <label class="field field--small"><span class="section-title"><?= $t('loose.date') ?></span><input name="date" type="date" value="<?= $e($lot['date']) ?>"></label>
                    <label class="field"><span class="section-title"><?= $t('loose.note') ?></span><input name="note" maxlength="200" value="<?= $e($lot['note']) ?>"></label>
                    <button class="btn btn-primary" type="submit"><?= $t('loose.save') ?></button>
                    <p class="form-status" role="status" aria-live="polite"></p>
                </form>
            </details>
            <?php endif; ?>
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
        <div class="loose-forms">
            <?php if ($advanced): ?>
            <form class="corrections-form loose-card" data-action="lot_create">
                <h4><?= $t('loose.new_lot') ?></h4>
                <div class="field"><label class="section-title" for="lot-name"><?= $t('loose.name') ?></label><input id="lot-name" name="name" required maxlength="100" aria-describedby="lot-name-help"><span id="lot-name-help" class="hint"><?= $t('loose.example', [$i18n->t('loose.name_example')]) ?></span></div>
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
    </section>

</main>
<script id="corrections-i18n" type="application/json"><?= json_encode($corrections, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
