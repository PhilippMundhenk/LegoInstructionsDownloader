<?php
/**
 * The fields of a loose minifigure (#131), for the add form and for editing: catalog number (empty
 * for a figure of your own), name, quantity, source, date, note and photo. $fig holds the values.
 *
 * @var array<string, mixed> $fig
 * @var bool $withPhoto
 * @var string $helpId unique id of the help text
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?>
<label class="field"><span class="section-title"><?= $t('loose.catalog_number') ?></span><input name="catalog" pattern="fig-[0-9]{6}" autocomplete="off" aria-describedby="<?= $e($helpId) ?>" value="<?= $e((string) $fig['catalog']) ?>"></label>
<label class="field"><span class="section-title"><?= $t('loose.name') ?></span><input name="name" maxlength="100" value="<?= $e((string) $fig['name']) ?>"></label>
<label class="field field--small"><span class="section-title"><?= $t('corrections.quantity') ?></span><input name="quantity" type="number" min="1" max="99" value="<?= (int) $fig['quantity'] ?>" required></label>
<label class="field"><span class="section-title"><?= $t('loose.source') ?></span><input name="source" maxlength="100" value="<?= $e((string) $fig['source']) ?>"></label>
<label class="field field--small"><span class="section-title"><?= $t('loose.date') ?></span><input name="date" type="date" value="<?= $e((string) $fig['date']) ?>"></label>
<label class="field"><span class="section-title"><?= $t('corrections.note') ?></span><input name="note" maxlength="200" value="<?= $e((string) $fig['note']) ?>"></label>
<?php if ($withPhoto): ?><label class="field"><span class="section-title"><?= $t('minifigs.new_photo') ?></span><input name="photo" type="file" accept="image/jpeg,image/png"></label><?php endif; ?>
<p class="loose-meta field-help" id="<?= $e($helpId) ?>"><?= $t('minifigs.catalog_help') ?></p>
