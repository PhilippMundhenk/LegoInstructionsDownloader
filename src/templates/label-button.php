<?php
/**
 * The label button of a bin or set (#35), only when labels are switched on and in advanced mode.
 * Included with $labelKind ('bin' or 'set') and $labelValue (the slug or the set id); the dialog
 * and the script come with templates/label-dialog.php.
 *
 * @var ?\Studstash\Labels $labels
 * @var bool $advanced
 * @var string $labelKind
 * @var string $labelValue
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
if ($labels === null || !$labels->enabled || !$advanced) {
    return;
}
?><button class="btn btn-small" type="button" data-label-kind="<?= $e($labelKind) ?>" data-label-value="<?= $e($labelValue) ?>"><?= $t('labels.button') ?></button>
