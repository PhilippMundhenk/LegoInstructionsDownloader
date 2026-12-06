<?php
/**
 * The 3D block of the set page (#42), included by templates/set.php. "View in 3D" when the set has
 * a model; in advanced mode the model can be fetched from the LDraw OMR or uploaded. Variables come
 * from ModelPage::block() through SetPage ($model3d); the script is js/ldraw.js.
 *
 * @var array{model: ?array<string, string>, omr: ?array{omr: string, name: string}, strings: array<string, string>} $model3d
 * @var array<string, mixed> $set
 * @var bool $advanced
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
if ($model3d['model'] === null && !$advanced) {
    return;
}
?><link rel="stylesheet" href="css/model.css?v=<?= $e($assetVersion) ?>">
<section id="set-model" class="set-model" aria-labelledby="set-model-title" data-set-id="<?= $e($set['id']) ?>">
    <h3 id="set-model-title" class="set-parts-title"><?= $t('model.section') ?></h3>
    <?php if ($model3d['model'] !== null): ?>
        <p><a id="model-open" class="btn btn-primary" href="model.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $t('model.view') ?></a></p>
    <?php else: ?>
        <p class="set-parts-note"><?= $t('model.none_yet') ?></p>
    <?php endif; ?>
    <?php if ($advanced): /* getting or replacing a model changes data (#14) */ ?>
        <?php if ($model3d['omr'] !== null): ?>
            <p><button class="btn" type="button" data-model="omr_fetch"><?= $t($model3d['model'] === null ? 'model.omr_get' : 'model.omr_again', [$model3d['omr']['name']]) ?></button></p>
        <?php endif; ?>
        <form id="model-upload" class="model-upload">
            <label class="field"><span><?= $t('model.upload_label') ?></span>
                <input type="file" name="model" accept=".ldr,.mpd" required></label>
            <button class="btn" type="submit"><?= $t('model.upload') ?></button>
        </form>
        <p class="set-parts-note"><a href="ldraw.php"><?= $t('model.library_link') ?></a></p>
        <p id="set-model-status" class="form-status" role="status" aria-live="polite"></p>
    <?php endif; ?>
</section>
<script id="model-i18n" type="application/json"><?= json_encode($model3d['strings'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
