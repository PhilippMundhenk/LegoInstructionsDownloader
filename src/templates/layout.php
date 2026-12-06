<?php
/**
 * The chrome every page shares: head, brand bar with navigation and the menu (theme, language),
 * toasts and the footer with the independence disclaimer. Variables come from Page::render();
 * $content is the page template's HTML, already escaped there.
 *
 * @var string $content
 * @var \Studstash\I18n $i18n
 * @var string $theme system, light or dark (the theme cookie), rendered as data-theme so the page
 *      never flashes the wrong colours
 * @var string $active id of the page in Page::NAV
 * @var list<array{id: string, href: string, label: string}> $nav
 * @var list<string> $scripts
 * @var string $assetVersion
 * @var ?string $title page title before the product name, null for the product name alone
 * @var bool $bare no brand bar, menu and footer: the page fills the screen (the viewer)
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
// --primary in light, the dark bar colour in dark (docs/BRANDING.md, "Colours")
$themeColors = ['light' => '#2A6FDB', 'dark' => '#1E1E1E'];
?><!doctype html>
<html lang="<?= $e($i18n->locale) ?>" data-theme="<?= $e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="<?= $theme === 'system' ? 'light dark' : $e($theme) ?>">
<?php if ($theme === 'system'): ?>
<meta name="theme-color" content="<?= $themeColors['light'] ?>" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="<?= $themeColors['dark'] ?>" media="(prefers-color-scheme: dark)">
<?php else: ?>
<meta name="theme-color" content="<?= $themeColors[$theme] ?>">
<?php endif; ?>
<link rel="stylesheet" href="css/main.css?v=<?= $e($assetVersion) ?>">
<link rel="icon" type="image/svg+xml" href="icons/icon.svg">
<link rel="apple-touch-icon" href="icons/apple-touch-icon.png">
<link rel="manifest" href="manifest.webmanifest">
<title><?= $title === null ? $t('app.title') : $e($title) . ' · ' . $t('app.title') ?></title>
</head>
<body>
<?php if (!$bare): ?>
<a class="skip-link" href="#main"><?= $t('nav.skip') ?></a>
<header class="topbar">
    <a class="brand" href="./">
        <img class="brand-mark" src="icons/icon.svg" alt="" width="32" height="32">
        <h1 class="brand-name"><?= $t('app.title') ?></h1>
    </a>
    <nav class="nav" aria-label="<?= $t('nav.label') ?>">
        <ul>
        <?php foreach ($nav as $item): ?>
            <li><a class="nav-link" href="<?= $e($item['href']) ?>"<?= $item['id'] === $active ? ' aria-current="page"' : '' ?>><?= $t($item['label']) ?></a></li>
        <?php endforeach; ?>
        </ul>
    </nav>
    <details class="app-menu" id="app-menu">
        <summary class="icon-btn" aria-label="<?= $t('menu.label') ?>" title="<?= $t('menu.label') ?>">
            <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
        </summary>
        <div class="app-menu-panel">
            <fieldset class="theme-switch">
                <legend class="section-title"><?= $t('theme.label') ?></legend>
                <div class="segmented">
                <?php foreach (\Studstash\Page::THEMES as $choice): ?>
                    <label class="segment">
                        <input type="radio" name="theme" value="<?= $e($choice) ?>"<?= $choice === $theme ? ' checked' : '' ?>>
                        <span><?= $t("theme.$choice") ?></span>
                    </label>
                <?php endforeach; ?>
                </div>
            </fieldset>
            <form class="lang-switch" method="get" action="">
                <label class="section-title" for="lang"><?= $t('lang.label') ?></label>
                <select id="lang" name="lang">
                <?php foreach (\Studstash\I18n::LOCALES as $code => $label): ?>
                    <option value="<?= $e($code) ?>"<?= $code === $i18n->locale ? ' selected' : '' ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn"><?= $t('lang.apply') ?></button></noscript>
            </form>
        </div>
    </details>
</header>
<?php endif; ?>

<?= $content ?>

<div id="status" class="toast" role="status" aria-live="polite"></div>

<?php if (!$bare): ?>
<footer class="footer">
    <p class="footer-links">
        <a href="api.php?action=log"><?= $t('footer.view_log') ?></a>
        <span aria-hidden="true">·</span>
        <a href="<?= $e(\Studstash\Config::PROJECT_URL) ?>" rel="noopener noreferrer"><?= $t('footer.source') ?></a>
    </p>
    <p class="credit"><?= $t('footer.credit') ?> <a href="https://rebrickable.com/" rel="noopener noreferrer">Rebrickable</a></p>
    <p class="disclaimer"><?= $t('footer.disclaimer') ?></p>
</footer>
<?php endif; ?>

<script id="i18n" type="application/json"><?= json_encode($i18n->jsStrings(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php foreach ($scripts as $script): ?>
<script src="<?= $e($script) ?>?v=<?= $e($assetVersion) ?>"></script>
<?php endforeach; ?>
</body>
</html>
