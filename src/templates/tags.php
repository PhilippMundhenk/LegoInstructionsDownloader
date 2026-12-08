<?php
/**
 * The tags page (#20). Variables come from TagsPage::render(); every value is escaped.
 *
 * @var array<string, array{name: string, mandatory: bool, values: list<string>}> $groups
 * @var array<string, array<string, int>> $used group => value => number of sets
 * @var array<string, string> $strings strings of tags.js
 * @var bool $advanced editing only in advanced mode (#14)
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><main id="main" class="page tags-page">
<h2 class="page-title"><?= $t('tags.title') ?></h2>
<p class="page-intro"><?= $t('tags.intro') ?></p>
<p id="tags-status" class="form-status" role="status" aria-live="polite"></p>

<?php if ($groups === []): ?>
    <p class="empty"><?= $t($advanced ? 'tags.none' : 'tags.none_simple') ?></p>
<?php endif; ?>

<?php foreach ($groups as $slug => $group): ?>
<section class="tag-group card" aria-labelledby="group-<?= $e($slug) ?>">
    <div class="tag-group-head">
        <h3 id="group-<?= $e($slug) ?>" class="tag-group-name"><?= $e($group['name']) ?></h3>
        <?php if ($advanced): ?>
        <label class="tag-mandatory">
            <input type="checkbox" data-action="tag_group_mandatory" data-group="<?= $e($slug) ?>"<?= $group['mandatory'] ? ' checked' : '' ?>>
            <?= $t('tags.mandatory') ?>
        </label>
        <button class="btn btn-small btn-danger" type="button" data-action="tag_group_remove" data-group="<?= $e($slug) ?>" data-confirm="<?= $t('tags.confirm_group', [$group['name']]) ?>"><?= $t('tags.remove_group') ?></button>
        <?php elseif ($group['mandatory']): ?>
        <span class="tag-mandatory"><?= $t('tags.mandatory') ?></span>
        <?php endif; ?>
    </div>
    <ul class="tag-values">
    <?php foreach ($group['values'] as $value): ?>
        <li class="tag-chip">
            <span><?= $e($value) ?></span>
            <span class="tag-count"><?= $t('tags.used', [$used[$slug][$value] ?? 0]) ?></span>
            <?php if ($advanced): ?>
            <button class="btn btn-small" type="button" data-action="tag_value_rename" data-group="<?= $e($slug) ?>" data-value="<?= $e($value) ?>"><?= $t('tags.rename') ?></button>
            <button class="btn btn-small" type="button" data-action="tag_value_remove" data-group="<?= $e($slug) ?>" data-value="<?= $e($value) ?>" data-confirm="<?= $t('tags.confirm_value', [$value]) ?>"><?= $t('tags.remove') ?></button>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php if ($advanced): ?>
    <form class="tag-form" data-action="tag_value_add" data-group="<?= $e($slug) ?>">
        <label class="tag-field"><span class="field-label"><?= $t('tags.new_value_for', [$group['name']]) ?></span>
            <input id="value-<?= $e($slug) ?>" name="value" type="text" maxlength="60"></label>
        <button class="btn" type="submit"><?= $t('tags.add_value') ?></button>
    </form>
    <?php endif; ?>
</section>
<?php endforeach; ?>

<?php if ($advanced): ?>
<form class="tag-form tag-new-group card" data-action="tag_group_add">
    <h3 class="section-title"><?= $t('tags.new_group') ?></h3>
    <div class="tag-field"><label class="field-label" for="new-group"><?= $t('tags.group_label') ?></label>
        <input id="new-group" name="name" type="text" maxlength="60" aria-describedby="new-group-help">
        <span id="new-group-help" class="hint"><?= $t('tags.group_help') ?></span></div>
    <label class="tag-mandatory"><input name="mandatory" type="checkbox" value="1"> <?= $t('tags.mandatory_hint') ?></label>
    <button class="btn btn-primary" type="submit"><?= $t('tags.add_group') ?></button>
</form>
<?php endif; ?>
</main>
<script id="tags-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
