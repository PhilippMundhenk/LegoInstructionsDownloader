<?php
/**
 * The fields of one parts list line, shared by the correction forms (#47): part number with
 * suggestions, colour, quantity and note. Included by set.php and loose.php.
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
<label class="field"><span class="section-title"><?= $t('corrections.part') ?></span>
    <input name="part" list="part-suggestions" required autocomplete="off" placeholder="3001"></label>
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
