<?php
/**
 * The 3D block of the set page (#42, #203), included by templates/set.php: the set's models, each
 * with its credit, "View in 3D" and, only when Studbench is connected (integrations.studbench_origins),
 * "Open in Studbench". In advanced mode: the link to the set's page in the LDraw OMR (omr.enabled)
 * with why the import is a manual step, and the import of .mpd/.ldr files by choosing them or
 * dropping them on the block. Variables come from ModelPage::block() through SetPage ($model3d);
 * the script is js/ldraw.js.
 *
 * @var array{models: list<array<string, mixed>>, omr: ?string, studbench: string, strings: array<string, string>} $model3d
 * @var array<string, mixed> $set
 * @var bool $advanced
 * @var string $assetVersion
 * @var \Studstash\I18n $i18n
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
if ($model3d['models'] === [] && !$advanced) {
    return;
}
$setParam = rawurlencode($set['id']);
?><link rel="stylesheet" href="css/model.css?v=<?= $e($assetVersion) ?>">
<section id="set-model" class="set-model" aria-labelledby="set-model-title" data-set-id="<?= $e($set['id']) ?>">
    <h3 id="set-model-title" class="set-parts-title"><?= $t('model.section') ?></h3>
    <?php if ($model3d['models'] === []): ?>
        <p class="set-parts-note"><?= $t('model.none_yet') ?></p>
    <?php else: ?>
        <ul class="model-list">
        <?php foreach ($model3d['models'] as $i => $credit): ?>
            <li class="model-row">
                <div class="model-row-text">
                    <span class="model-row-name"><?= $credit['name'] !== '' ? $e($credit['name']) : $t('model.model_n', [$i + 1]) ?></span>
                    <?php include __DIR__ . '/model-credit.php'; ?>
                </div>
                <div class="model-row-actions">
                    <a class="btn btn-primary" href="model.php?id=<?= $e($setParam) ?>&amp;n=<?= (int) $credit['n'] ?>"><?= $t('model.view') ?></a>
                    <?php if ($model3d['studbench'] !== '' && ($credit['source'] !== 'LDraw OMR' || $credit['license'] !== '')): /* only with the Studbench connection, and not for a model whose licence is unknown (#203) */ ?>
                        <a class="btn" data-studbench="<?= $e($model3d['studbench']) ?>" data-file="model-api.php?action=file&amp;id=<?= $e($setParam) ?>&amp;n=<?= (int) $credit['n'] ?>" href="<?= $e($model3d['studbench']) ?>/" target="_blank" rel="noopener"><?= $t('model.studbench') ?></a>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($advanced): /* adding a model changes data (#14) */ ?>
        <?php if ($model3d['omr'] !== null): ?>
            <div class="model-omr">
                <p><a id="model-omr-link" class="btn" href="<?= $e($model3d['omr']) ?>" target="_blank" rel="noopener noreferrer"><?= $t('model.omr_find') ?></a></p>
                <p class="hint"><?= $t('model.omr_help') ?></p>
            </div>
        <?php endif; ?>
        <form id="model-upload" class="model-upload">
            <label class="field"><span><?= $t('model.upload_label') ?></span>
                <input type="file" name="model" accept=".ldr,.mpd" multiple required aria-describedby="model-upload-help"></label>
            <p id="model-upload-help" class="hint"><?= $t('model.upload_help') ?></p>
            <button class="btn btn-primary" type="submit"><?= $t('model.upload') ?></button>
        </form>
        <p class="set-parts-note"><a href="ldraw.php"><?= $t('model.library_link') ?></a></p>
        <p id="set-model-status" class="form-status" role="status" aria-live="polite"></p>
    <?php endif; ?>
</section>
<script id="model-i18n" type="application/json"><?= json_encode($model3d['strings'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
