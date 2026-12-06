<?php
/**
 * The label dialog (#35): a preview of the label, the copies, *Print* (with a Labeler) and the PDF
 * sheet. Only when labels are switched on and in advanced mode; public/js/labels.js runs it.
 *
 * @var ?\Studstash\Labels $labels
 * @var bool $advanced
 * @var \Studstash\I18n $i18n
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
if ($labels === null || !$labels->enabled || !$advanced) {
    return;
}
$strings = [];
foreach (['labels.loading', 'labels.printed', 'labels.failed', 'labels.not_ready', 'labels.no_printer', 'status.network_error'] as $key) {
    $strings[$key] = $i18n->t($key);
}
?>
<link rel="stylesheet" href="css/labels.css">
<dialog id="label-dialog" class="label-dialog" aria-labelledby="label-dialog-title">
    <h3 id="label-dialog-title"><?= $t('labels.title') ?></h3>
    <div class="label-preview"><img id="label-preview" alt="<?= $t('labels.preview') ?>" hidden></div>
    <p id="label-status" class="form-status" role="status" aria-live="polite"></p>
    <div class="label-actions">
        <label class="field field--small" id="label-copies-field" hidden><span class="section-title"><?= $t('labels.copies') ?></span>
            <input id="label-copies" type="number" min="1" max="<?= \Studstash\LabelApi::MAX_COPIES ?>" value="1"></label>
        <button id="label-print" class="btn btn-primary" type="button" hidden><?= $t('labels.print') ?></button>
        <a id="label-pdf" class="btn" href="label-api.php?action=sheet"><?= $t('labels.pdf') ?></a>
        <button id="label-close" class="btn" type="button"><?= $t('labels.close') ?></button>
    </div>
</dialog>
<script id="labels-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
