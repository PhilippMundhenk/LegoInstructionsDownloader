<?php
/**
 * The tag filter of the parts area (#100): a GET form with the select of the collection page
 * (#tag-filter, values "group=value"); public/js/parts.js submits it on change. Shown when sets
 * carry tags.
 *
 * @var array<string, string> $tagOptions "group=value" => label
 * @var string $tag the chosen one or ''
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
if ($tagOptions === []) {
    return;
}
?>
    <form class="parts-toolbar parts-tag-form" method="get">
        <label class="parts-field">
            <span class="section-title"><?= $t('tags.filter') ?></span>
            <select id="tag-filter" name="tag">
                <option value=""><?= $t('tags.filter_all') ?></option>
            <?php foreach ($tagOptions as $key => $label): ?>
                <option value="<?= $e($key) ?>"<?= $key === $tag ? ' selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
    </form>
