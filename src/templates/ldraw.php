<?php
/**
 * The LDraw parts library and the list of OMR models (#42). Variables come from
 * ModelPage::library(); every value is escaped with $e or $t. Downloads start in advanced mode
 * only (js/ldraw.js, model-api.php).
 *
 * @var array<string, mixed> $library LdrawLibrary::status()
 * @var array<string, mixed> $omr OmrClient::status()
 * @var array<string, string> $strings
 * @var string $assetVersion
 * @var bool $advanced
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/model.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page ldraw-page">
    <h2><?= $t('model.library_title') ?></h2>
    <p><?= $t('model.library_intro') ?></p>

    <section class="card ldraw-block" aria-labelledby="ldraw-parts-title">
        <h3 id="ldraw-parts-title" class="section-title"><?= $t('model.parts_title') ?></h3>
        <p id="ldraw-library-state" data-running="<?= $library['running'] ? '1' : '0' ?>">
            <?php if ($library['running']): ?>
                <?= $t('model.downloading') ?>
            <?php elseif ($library['available']): ?>
                <?= $t('model.library_ready', [(string) $library['downloaded'], number_format((int) $library['files']), number_format($library['bytes'] / 1048576, 0)]) ?>
            <?php else: ?>
                <?= $t('model.library_missing') ?>
            <?php endif; ?>
        </p>
        <?php if ($library['last_error'] !== null): ?>
            <p class="ldraw-error"><?= $t('model.last_error', [(string) $library['last_error']]) ?></p>
        <?php endif; ?>
        <?php if ($advanced): ?>
            <button class="btn btn-primary" type="button" data-ldraw="library"<?= $library['running'] ? ' disabled' : '' ?>><?= $t($library['available'] ? 'model.library_update' : 'model.library_download') ?></button>
        <?php else: ?>
            <p class="ldraw-note"><?= $t('model.advanced_only') ?></p>
        <?php endif; ?>
        <p class="ldraw-credit"><?= $t('model.library_credit') ?> <a href="https://www.ldraw.org/docs-main/licenses/legal-info.html" rel="noopener">LDraw.org</a> · <a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener">CC BY 4.0</a></p>
    </section>

    <section class="card ldraw-block" aria-labelledby="ldraw-omr-title">
        <h3 id="ldraw-omr-title" class="section-title"><?= $t('model.omr_title') ?></h3>
        <p id="ldraw-omr-state" data-running="<?= $omr['running'] ? '1' : '0' ?>">
            <?php if ($omr['running']): ?>
                <?= $t('model.omr_fetching') ?>
            <?php elseif ($omr['available']): ?>
                <?= $t('model.omr_ready', [number_format((int) $omr['sets']), (string) $omr['fetched']]) ?>
            <?php else: ?>
                <?= $t('model.omr_missing') ?>
            <?php endif; ?>
        </p>
        <?php if ($omr['last_error'] !== null): ?>
            <p class="ldraw-error"><?= $t('model.last_error', [(string) $omr['last_error']]) ?></p>
        <?php endif; ?>
        <?php if ($advanced): ?>
            <button class="btn btn-primary" type="button" data-ldraw="omr_list"<?= $omr['running'] ? ' disabled' : '' ?>><?= $t('model.omr_update') ?></button>
        <?php endif; ?>
        <p class="ldraw-credit"><?= $t('model.omr_credit') ?> <a href="https://library.ldraw.org/omr" rel="noopener">LDraw OMR</a> · <a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener">CC BY 4.0</a></p>
    </section>
    <p id="ldraw-status" class="form-status" role="status" aria-live="polite"></p>
    <p class="ldraw-note"><?= $t('model.trademark') ?></p>
</main>
<script id="model-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
