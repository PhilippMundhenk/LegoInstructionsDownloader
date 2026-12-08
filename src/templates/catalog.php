<?php
/**
 * The catalog page inside the layout. Variables come from CatalogPage::render(); every value is
 * escaped with $e or $t.
 *
 * @var array<string, mixed> $status CatalogUpdater::status()
 * @var int $days catalog.refresh_days
 * @var array<string, string> $strings
 * @var string $assetVersion
 * @var \Studstash\I18n $i18n
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 * @var \Closure(int): string $n
 */
?><link rel="stylesheet" href="css/catalog.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page page--text catalog-page">
    <h2 class="page-title"><?= $t('catalog.title') ?></h2>
    <p class="page-intro"><?= $t('catalog.intro') ?></p>
    <dl class="catalog-facts" id="catalog-facts">
        <dt><?= $t('catalog.downloaded') ?></dt>
        <dd data-field="downloaded"><?= $status['downloaded'] === null ? $t('catalog.never') : $e(\Studstash\Page::when((string) $status['downloaded'])) ?></dd>
        <dt><?= $t('catalog.sets') ?></dt>
        <dd data-field="sets"><?= $n($status['rows']['sets']) ?></dd>
        <dt><?= $t('catalog.parts') ?></dt>
        <dd data-field="parts"><?= $n($status['rows']['parts']) ?></dd>
        <dt><?= $t('catalog.minifigs') ?></dt>
        <dd data-field="minifigs"><?= $n($status['rows']['minifigs']) ?></dd>
        <dt><?= $t('catalog.inventory_lines') ?></dt>
        <dd data-field="inventory_parts"><?= $n($status['rows']['inventory_parts']) ?></dd>
        <dt><?= $t('catalog.schedule') ?></dt>
        <dd><?= $days > 0 ? $t('catalog.schedule_days', [$days]) : $t('catalog.schedule_off') ?></dd>
    </dl>
    <?php if ($advanced): /* simple mode shows the date and what the catalog is for, no admin button (#130) */ ?>
    <p class="catalog-actions">
        <?php /* updating the catalog is an advanced-mode change (#14); the server refuses it too */ ?>
        <button id="catalog-refresh" class="btn btn-primary" type="button"<?= $status['running'] ? ' disabled' : '' ?>><?= $t($status['available'] ? 'catalog.update' : 'catalog.download') ?></button>
        <span class="catalog-hint"><?= $t('catalog.size') ?></span>
    </p>
    <?php endif; ?>
    <p id="catalog-status" class="catalog-status<?= $status['last_error'] !== null ? ' err' : '' ?>" role="status" aria-live="polite"><?php
        if ($status['running']) {
            echo $t('catalog.running', [$i18n->t('catalog.step.' . $status['step'])]);
        } elseif ($status['last_error'] !== null) {
            echo $t('catalog.failed', [$status['last_error']]);
        }
    ?></p>
    <p class="catalog-credit"><?= $t('catalog.credit_text') ?> <a href="https://rebrickable.com/downloads/" rel="noopener noreferrer">Rebrickable</a></p>
</main>
<script id="catalog-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
