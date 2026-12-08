<?php
/**
 * The import page inside the layout (#28). Variables come from ImportPage::render(); every value is
 * escaped with $e or $t. Importing adds sets to the download queue: advanced mode only.
 *
 * @var array<string, string> $strings
 * @var list<string> $formats
 * @var string $assetVersion
 * @var bool $advanced
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/import.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page page--text import-page">
    <h2 class="page-title"><?= $t('import.title') ?></h2>
    <p class="page-intro"><?= $t('import.intro') ?></p>
<?php if (!$advanced): ?>
    <p class="empty" id="import-simple"><?= $t('import.simple_only') ?></p>
<?php else: ?>
    <form id="import-form" class="import-form" novalidate>
        <label class="field-label" for="import-file"><?= $t('import.file_label') ?></label>
        <input id="import-file" class="import-file" type="file" accept=".csv,.xml,.txt,text/csv,text/xml,text/plain">
        <label class="field-label" for="import-text"><?= $t('import.text_label') ?></label>
        <textarea id="import-text" class="import-text" rows="5" spellcheck="false" aria-describedby="import-text-help"></textarea>
        <p id="import-text-help" class="hint"><?= $t('import.text_help') ?></p>
        <label class="field-label" for="import-format"><?= $t('import.format_label') ?></label>
        <select id="import-format" class="import-format">
            <option value="auto"><?= $t('import.format.auto') ?></option>
<?php foreach ($formats as $format): ?>
            <option value="<?= $e($format) ?>"><?= $t('import.format.' . $format) ?></option>
<?php endforeach; ?>
        </select>
        <div class="import-actions">
            <button id="import-preview" class="btn btn-primary btn-big" type="submit"><?= $t('import.preview') ?></button>
        </div>
    </form>
    <div id="import-result" class="import-result" role="status" aria-live="polite"></div>
    <div id="import-list" class="import-list" hidden>
        <table class="import-table">
            <thead><tr><th scope="col"><span class="visually-hidden"><?= $t('import.pick') ?></span></th><th scope="col"><?= $t('import.col_number') ?></th><th scope="col"><?= $t('import.col_name') ?></th><th scope="col"><?= $t('import.copies') ?></th><th scope="col"><?= $t('import.col_status') ?></th></tr></thead>
            <tbody id="import-rows" data-list-reveal></tbody>
        </table>
    </div>
    <div class="import-actions">
        <button id="import-apply" class="btn btn-primary btn-big" type="button" hidden></button>
        <a id="import-queue-link" class="btn btn-big" href="status.php" hidden><?= $t('import.see_queue') ?></a>
    </div>
<?php endif; ?>
</main>
<script id="import-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
