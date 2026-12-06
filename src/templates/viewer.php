<?php
/**
 * The instructions viewer inside the layout (#25). Variables come from ViewerPage::render(); every
 * value is escaped with $e or $t. public/js/viewer.js draws the pages into the canvas.
 *
 * @var ?array<string, mixed> $set Library::info(), null when the set does not exist
 * @var list<array{kind: string, url: string, file: string, pages: list<string>}> $docs
 * @var ?array{kind: string, url: string, file: string, pages: list<string>} $doc the one shown
 * @var int $number its position in $docs, from 1
 * @var array<string, string> $strings
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
$chevron = static fn (string $d): string => '<svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true" focusable="false"><path d="' . $d . '" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>';
?><link rel="stylesheet" href="css/viewer.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page viewer-page">
<?php if ($set === null): ?>
    <p><a class="btn" href="./"><?= $t('viewer.back') ?></a></p>
    <p class="empty"><?= $t('viewer.not_found') ?></p>
<?php elseif ($doc === null): ?>
    <p><a class="btn" href="./"><?= $t('viewer.back') ?></a></p>
    <p class="empty"><?= $t('viewer.no_doc') ?></p>
<?php else: ?>
    <div class="viewer-head">
        <a class="btn" href="./"><?= $t('viewer.back') ?></a>
        <h2 class="viewer-title"><span class="viewer-number">#<?= $e($set['number']) ?></span> <?= $e($set['title']) ?></h2>
        <?php if (count($docs) > 1): ?>
        <nav class="viewer-docs" aria-label="<?= $t('viewer.docs_label') ?>">
            <?php foreach ($docs as $i => $d): ?>
                <a class="btn" href="viewer.php?id=<?= $e(rawurlencode($set['id'])) ?>&amp;doc=<?= $i + 1 ?>"<?= $i + 1 === $number ? ' aria-current="page"' : '' ?>><?= $t('viewer.booklet_n', [$i + 1]) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>
        <?php if ($doc['kind'] === 'pdf'): ?>
            <a class="btn" href="<?= $e($doc['url']) ?>" download><?= $t('card.download_pdf') ?></a>
        <?php endif; ?>
    </div>

    <?php /* data-tag: the bookmark of a tag value (#20) goes here later; today the page is remembered per set and per browser */ ?>
    <div id="viewer" class="viewer" data-kind="<?= $e($doc['kind']) ?>" data-src="<?= $e($doc['url']) ?>" data-set="<?= $e($set['id']) ?>" data-doc="<?= $e($doc['file']) ?>" data-tag="" data-pages="<?= $e((string) json_encode($doc['pages'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
        <button id="viewer-prev" class="viewer-turn" type="button" disabled aria-label="<?= $t('viewer.prev') ?>"><?= $chevron('M15 4 7 12l8 8') ?></button>
        <div id="viewer-stage" class="viewer-stage" tabindex="0" role="group" aria-label="<?= $t('viewer.stage') ?>">
            <canvas id="viewer-canvas" role="img" aria-label="<?= $t('viewer.loading') ?>" hidden></canvas>
            <p id="viewer-message" class="viewer-message" role="status"><?= $t('viewer.loading') ?></p>
        </div>
        <button id="viewer-next" class="viewer-turn" type="button" disabled aria-label="<?= $t('viewer.next') ?>"><?= $chevron('m9 4 8 8-8 8') ?></button>
    </div>
    <noscript><p class="empty"><?= $t('viewer.no_script') ?></p></noscript>

    <p id="viewer-resume" class="viewer-resume" role="status" hidden>
        <span id="viewer-resume-text"></span>
        <button id="viewer-restart" class="btn" type="button"><?= $t('viewer.from_start') ?></button>
    </p>

    <div class="viewer-controls">
        <form id="viewer-jump" class="viewer-jump" novalidate>
            <label class="visually-hidden" for="viewer-page"><?= $t('viewer.page_label') ?></label>
            <input id="viewer-page" type="number" min="1" step="1" inputmode="numeric" disabled>
            <button class="btn" type="submit"><?= $t('viewer.go') ?></button>
        </form>
        <span id="viewer-status" class="viewer-status" role="status" aria-live="polite"></span>
        <div class="viewer-zoom" role="group" aria-label="<?= $t('viewer.zoom') ?>">
            <button id="viewer-zoom-out" class="btn" type="button" disabled aria-label="<?= $t('viewer.zoom_out') ?>">&minus;</button>
            <button id="viewer-zoom-fit" class="btn" type="button" disabled><?= $t('viewer.fit') ?></button>
            <button id="viewer-zoom-in" class="btn" type="button" disabled aria-label="<?= $t('viewer.zoom_in') ?>">+</button>
        </div>
    </div>
<?php endif; ?>
</main>
<script id="viewer-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
