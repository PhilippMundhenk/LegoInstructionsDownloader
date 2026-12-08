<?php
/**
 * The settings page (#90). Variables come from SettingsPage::render(); every value is escaped.
 *
 * @var array<string, array<string, array{value: mixed, secret: bool, type: string, environment: bool, locked: bool}>> $rows
 *   a secret's value is only its last four characters (#144)
 * @var bool $hasPin
 * @var bool $pinFromEnv
 * @var array<string, string> $strings strings of settings.js
 * @var bool $advanced changes only in advanced mode (#14)
 * @var \Studstash\I18n $i18n
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><main id="main" class="page page--text settings-page">
<h2 class="page-title"><?= $t('settings.title') ?></h2>
<p class="page-intro"><?= $t($advanced ? 'settings.intro' : 'settings.intro_simple') ?></p>

<?php foreach ($rows as $section => $keys): ?>
<section class="settings-section card" aria-labelledby="section-<?= $e($section) ?>">
    <h3 id="section-<?= $e($section) ?>" class="section-title"><?= $t("settings.section.$section") ?></h3>
    <?php foreach ($keys as $key => $row): ?>
    <?php
        $id = "setting-$section-$key";
        $label = $i18n->t("settings.$section.$key");
        $readonly = !$advanced || $row['environment'] || $row['locked'];
        $help = "settings.$section.$key.help";
    ?>
    <div class="setting">
        <?php /* the key in config.json is a technical detail: a tooltip, not text (docs/UX.md, rule 6, #157) */ ?>
        <label for="<?= $e($id) ?>" class="setting-label" title="<?= $e("config.json: $section.$key") ?>">
            <?= $e($label === "settings.$section.$key" ? "$section.$key" : $label) ?>
            <?php if ($row['environment']): ?><span class="setting-badge"><?= $t('settings.environment') ?></span><?php endif; ?>
            <?php if ($row['locked'] && !$row['environment']): ?><span class="setting-badge"><?= $t('settings.container') ?></span><?php endif; ?>
        </label>
        <?php if ($row['secret']): /* a secret is never shown again: only whether one is set (#144) */ ?>
            <?php if ($advanced && !$readonly): ?>
            <input id="<?= $e($id) ?>" type="password" value="" autocomplete="off" spellcheck="false" data-section="<?= $e($section) ?>" data-key="<?= $e($key) ?>" data-secret aria-describedby="<?= $e($id) ?>-saved">
            <?php endif; ?>
            <p class="hint" id="<?= $e($id) ?>-saved"><?= $row['value'] !== '' ? $t('settings.key_saved', [$row['value']]) : $t('settings.key_none') ?></p>
        <?php elseif (!$advanced): /* simple mode: the value as text, no disabled inputs (#130) */ ?>
            <p class="setting-value" id="<?= $e($id) ?>"><?= $row['type'] === 'bool' ? $t($row['value'] ? 'settings.on' : 'settings.off') : $e((string) $row['value']) ?></p>
        <?php elseif ($row['type'] === 'bool'): ?>
            <input id="<?= $e($id) ?>" type="checkbox" data-section="<?= $e($section) ?>" data-key="<?= $e($key) ?>"<?= $row['value'] ? ' checked' : '' ?><?= $readonly ? ' disabled' : '' ?>>
        <?php else: ?>
            <input id="<?= $e($id) ?>" type="<?= $row['type'] === 'int' ? 'number' : 'text' ?>"<?= $row['type'] === 'int' ? ' min="0" step="1"' : '' ?> value="<?= $e((string) $row['value']) ?>" data-section="<?= $e($section) ?>" data-key="<?= $e($key) ?>"<?= $readonly ? ' readonly' : '' ?>>
        <?php endif; ?>
        <?php if ($i18n->t($help) !== $help): ?><p class="hint"><?= $t($help) ?></p><?php endif; ?>
        <p class="form-status" role="status" aria-live="polite"></p>
    </div>
    <?php endforeach; ?>
</section>
<?php endforeach; ?>

<?php if ($advanced): /* the admin PIN is for advanced mode; simple mode has no hint about it (#130) */ ?>
<section class="settings-section card" aria-labelledby="section-pin">
    <h3 id="section-pin" class="section-title"><?= $t('settings.section.admin') ?></h3>
    <p class="hint"><?= $t($pinFromEnv ? 'settings.pin_env' : ($hasPin ? 'settings.pin_set' : 'settings.pin_none')) ?></p>
    <?php if ($advanced && !$pinFromEnv): ?>
    <form id="pin-change" class="pin-change" autocomplete="off" novalidate>
        <?php if ($hasPin): ?>
        <label class="field-label" for="pin-current"><?= $t('settings.pin_current') ?></label>
        <input id="pin-current" name="current" type="password" inputmode="numeric">
        <?php endif; ?>
        <label class="field-label" for="pin-new"><?= $t('settings.pin_new') ?></label>
        <input id="pin-new" name="new" type="password" inputmode="numeric" aria-describedby="pin-new-hint">
        <p id="pin-new-hint" class="hint"><?= $t('settings.pin_hint') ?></p>
        <button class="btn btn-primary" type="submit"><?= $t('settings.pin_save') ?></button>
        <p id="pin-status" class="form-status" role="status" aria-live="polite"></p>
    </form>
    <?php endif; ?>
</section>
<?php endif; ?>
</main>
<script id="settings-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
