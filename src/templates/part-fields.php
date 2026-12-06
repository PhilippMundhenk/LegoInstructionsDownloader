<?php
/**
 * The fields of one parts list line, shared by the correction forms (#47): the part picker (#134:
 * one search box for a part number, an element ID, a BrickLink number or words, with the minifigure
 * categories), colour, quantity and note. Included by set.php and loose.php.
 *
 * @var array<string, array{name: string}> $colors
 * @var bool $signed whether the quantity may be negative
 * @var string $prefix unique prefix for the field ids
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
$sorted = array_map(fn (array $c): string => $c['name'], $colors);
natcasesort($sorted);
?>
<div class="field part-picker" data-picker>
    <label><span class="section-title"><?= $t('picker.label') ?></span>
        <input name="part" type="search" required autocomplete="off" maxlength="64" placeholder="<?= $t('picker.placeholder') ?>" aria-describedby="<?= $e($prefix) ?>-picker-help"></label>
    <p class="part-picker-help" id="<?= $e($prefix) ?>-picker-help"><?= $t('picker.help') ?></p>
    <ul class="part-picker-cats" hidden aria-label="<?= $t('picker.minifig_parts') ?>"></ul>
    <ul class="part-picker-results" hidden></ul>
</div>
<label class="field"><span class="section-title"><?= $t('corrections.color') ?></span>
    <select name="color" required>
    <?php foreach ($sorted as $id => $name): ?>
        <option value="<?= $e((string) $id) ?>"><?= $e($name) ?></option>
    <?php endforeach; ?>
        <option value="-"><?= $t('corrections.no_color') ?></option>
    </select></label>
<label class="field field--small"><span class="section-title"><?= $t('corrections.quantity') ?></span>
    <input name="quantity" type="number" step="1" required value="1"<?= $signed ? '' : ' min="1"' ?>></label>
<label class="field"><span class="section-title"><?= $t('corrections.note') ?></span>
    <input name="note" maxlength="200" autocomplete="off"></label>
