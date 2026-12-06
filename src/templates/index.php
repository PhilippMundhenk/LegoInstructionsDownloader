<?php
/**
 * The collection page. Variables come from Page::index(); every value is escaped with $e or $t.
 *
 * @var list<array<string, mixed>> $sets
 * @var ?array{kind: string, detail: string} $diag
 * @var bool $showSold
 * @var int $nSold
 * @var int $nVisible
 * @var \Studstash\I18n $i18n
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><!doctype html>
<html lang="<?= $e($i18n->locale) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="css/main.css?v=<?= $e($assetVersion) ?>">
<link rel="icon" type="image/svg+xml" href="icons/icon.svg">
<link rel="apple-touch-icon" href="icons/apple-touch-icon.png">
<link rel="manifest" href="manifest.webmanifest">
<title><?= $t('app.title') ?></title>
</head>
<body>
<header class="topbar">
    <div class="brand">
        <img class="brand-mark" src="icons/icon.svg" alt="">
        <h1><?= $t('app.title') ?></h1>
        <form class="lang-switch" method="get" action="">
            <label class="visually-hidden" for="lang"><?= $t('lang.label') ?></label>
            <select id="lang" name="lang">
            <?php foreach (\Studstash\I18n::LOCALES as $code => $label): ?>
                <option value="<?= $e($code) ?>"<?= $code === $i18n->locale ? ' selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
            </select>
        </form>
    </div>
    <form id="download-form" class="download-form" autocomplete="off">
        <label class="visually-hidden" for="set_id"><?= $t('form.set_id_label') ?></label>
        <input id="set_id" name="set_id" type="text" inputmode="numeric" placeholder="<?= $t('form.set_id_placeholder') ?>" required>
        <button id="download-btn" type="submit">
            <span class="btn-label"><?= $t('form.download') ?></span>
            <span class="btn-label-busy"><?= $t('form.downloading') ?></span>
            <span class="spinner" aria-hidden="true"></span>
        </button>
    </form>
    <div class="search-row">
        <input id="search" type="search" placeholder="<?= $t('search.placeholder') ?>" autocomplete="off">
        <label class="filter-sold" for="show-sold">
            <input id="show-sold" type="checkbox"<?= $showSold ? ' checked' : '' ?>>
            <span><?= $t('filter.show_sold') ?></span>
            <span id="sold-count" class="filter-sold-count"><?= $t('filter.sold_count', [$nSold]) ?></span>
        </label>
        <span id="count" class="count"><?= $t($nVisible === 1 ? 'count.set' : 'count.sets', [$nVisible]) ?></span>
    </div>
    <div id="status" class="status" role="status" aria-live="polite"></div>
</header>

<main>
<?php if ($sets === []): ?>
    <?php if ($diag['kind'] === 'no-sets'): ?>
        <p class="empty"><?= $t('empty.no_sets_diag', [$diag['detail']]) ?></p>
    <?php elseif ($diag['kind'] === 'unreadable'): ?>
        <p class="empty"><?= $e($diag['detail']) ?></p>
    <?php elseif ($diag['kind'] === 'missing'): ?>
        <p class="empty"><?= $e($diag['detail']) ?>. <?= $t('empty.check_mount') ?></p>
    <?php else: ?>
        <p class="empty"><?= $t('empty.no_sets') ?></p>
    <?php endif; ?>
<?php else: ?>
    <p class="empty" id="empty-filtered"<?= $nVisible > 0 ? ' hidden' : '' ?>><?= $t('empty.filtered') ?></p>
    <ul class="cards<?= $showSold ? ' show-sold' : '' ?>" id="cards">
    <?php foreach ($sets as $set): ?>
        <li class="card<?= $set['sold'] ? ' is-sold' : '' ?>" data-id="<?= $e($set['id']) ?>" data-number="<?= $e($set['number']) ?>" data-title="<?= $e(mb_strtolower($set['title'])) ?>">
            <div class="card-image">
                <?php if ($set['image'] !== null): ?>
                    <img loading="lazy" src="<?= $e($set['image']) ?>" alt="">
                <?php else: ?>
                    <div class="no-image"><?= $t('card.no_image') ?></div>
                <?php endif; ?>
                <?php if ($set['sold']): ?>
                    <span class="sold-badge"><?= $t('card.sold_badge') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="card-header">
                    <div class="card-meta">
                        <h2 class="card-title"><?= $e($set['title']) ?></h2>
                        <div class="card-id">#<?= $e($set['number']) ?><?php if ($set['sold'] && $set['sold_on'] !== null): ?><span class="card-sold-on"> &middot; <?= $t('card.sold_on', [$set['sold_on']]) ?></span><?php endif; ?></div>
                    </div>
                    <div class="card-menu">
                        <button class="card-menu-btn" type="button" aria-haspopup="true" aria-expanded="false" aria-label="<?= $t('card.menu_for', [$set['number']]) ?>" title="<?= $t('card.more_actions') ?>">
                            <span class="dots" aria-hidden="true">&#8942;</span>
                        </button>
                        <div class="card-menu-popover" role="menu" hidden>
                            <button class="card-menu-item card-rename" role="menuitem" type="button"><?= $t('menu.rename') ?></button>
                            <?php foreach ($set['links'] as $link): ?>
                                <a class="card-menu-item" role="menuitem" href="<?= $e($link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($link['label']) ?></a>
                            <?php endforeach; ?>
                            <button class="card-menu-item card-sold" role="menuitem" type="button"><?= $t($set['sold'] ? 'menu.mark_unsold' : 'menu.mark_sold') ?></button>
                            <button class="card-menu-item card-menu-item--danger card-delete" role="menuitem" type="button"><?= $t('menu.delete') ?></button>
                        </div>
                    </div>
                </div>
                <?php if ($set['instructions'] !== []): ?>
                    <div class="instructions">
                    <?php foreach ($set['instructions'] as $instr): ?>
                        <a class="instruction" href="<?= $e($instr['pdf']) ?>" target="_blank" rel="noopener">
                            <?php if ($instr['thumb'] !== null): ?>
                                <img loading="lazy" src="<?= $e($instr['thumb']) ?>" alt="">
                            <?php else: ?>
                                <span class="pdf-badge">PDF</span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="instructions-empty"><?= $t('card.no_instructions') ?></div>
                <?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
    </ul>
<?php endif; ?>
</main>

<footer class="footer">
    <a href="api.php?action=log"><?= $t('footer.view_log') ?></a>
    <p class="disclaimer"><?= $t('footer.disclaimer') ?></p>
</footer>

<script id="i18n" type="application/json"><?= json_encode($i18n->jsStrings(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="js/app.js?v=<?= $e($assetVersion) ?>"></script>
</body>
</html>
