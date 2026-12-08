<?php
/**
 * The 3D view of a set's LDraw model (#42). Variables come from ModelPage::render(); every value is
 * escaped with $e or $t. public/js/model.js draws the model with the bundled three.js.
 *
 * @var ?array<string, mixed> $set Library::info(), null when the set does not exist
 * @var ?array<string, string> $model SetModel::find()
 * @var array<string, string> $strings
 * @var string $assetVersion
 * @var bool $advanced
 * @var \Studstash\I18n $i18n
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/model.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page model-page">
<?php if ($set === null || $model === null): ?>
    <p><a href="./"><?= $t('model.back_sets') ?></a></p>
    <h2 class="page-title"><?= $set === null ? $t('model.section') : $t('model.title', [$set['title']]) ?></h2>
    <p class="empty"><?= $t($set === null ? 'model.not_found' : 'model.none') ?></p>
<?php else: ?>
    <p><a href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $t('model.back') ?></a></p>
    <h2 class="page-title"><?= $t('model.title', [$set['title']]) ?></h2>
    <div id="model" class="model-stage" data-src="model-api.php?action=model&amp;id=<?= $e(rawurlencode($set['id'])) ?>" data-colours="model-api.php?action=colours" data-label="<?= $t('model.stage', [$set['title']]) ?>">
        <p id="model-message" class="model-message" role="status"><?= $t('model.loading') ?></p>
    </div>
    <div class="model-controls">
        <div id="model-steps" class="model-steps" hidden>
            <button id="model-prev" class="btn" type="button"><?= $t('model.prev') ?></button>
            <span id="model-step" class="model-step" aria-live="polite"></span>
            <button id="model-next" class="btn" type="button"><?= $t('model.next') ?></button>
            <button id="model-all" class="btn" type="button"><?= $t('model.all') ?></button>
        </div>
        <button id="model-reset" class="btn" type="button" disabled><?= $t('model.reset') ?></button>
    </div>
    <p class="model-hint"><?= $t('model.hint') ?></p>
    <p id="model-missing" class="model-missing" hidden></p>
    <p class="model-credit">
        <?= $t('model.credit_model', [$model['author'] !== '' ? $model['author'] : $i18n->t('model.unknown_author')]) ?>
        <?php if ($model['source'] === 'LDraw OMR' && preg_match('#^https?://#', $model['url'])): ?>
            · <a href="<?= $e($model['url']) ?>" rel="noopener"><?= $t('model.from_omr') ?></a>
        <?php elseif ($model['source'] === 'upload'): ?>
            · <?= $t('model.uploaded', [$model['name']]) ?>
        <?php endif; ?>
        <?php if ($model['license'] !== ''): ?> · <?= $e($model['license']) ?><?php endif; ?>
    </p>
    <p class="model-credit"><?= $t('model.credit_parts') ?> <a href="ldraw.php"><?= $t('model.library_link') ?></a></p>
    <?php if ($advanced): /* removing the model changes data (#14) */ ?>
    <p><button id="model-remove" class="btn" type="button" data-set-id="<?= $e($set['id']) ?>"><?= $t('model.remove') ?></button></p>
    <p id="model-status" class="form-status" role="status" aria-live="polite"></p>
    <?php endif; ?>
<?php endif; ?>
</main>
<script id="model-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
