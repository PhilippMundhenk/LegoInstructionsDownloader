<?php
/**
 * The parts library inside the layout. Variables come from PartsPage::render(); every value is
 * escaped with $e or $t.
 *
 * @var bool $available
 * @var array{rows: list<array<string, mixed>>, sets: array<string, string>, missing: list<string>} $totals
 * @var array<string, array{id: string, name: string, rgb: string, is_trans: bool}> $colors
 * @var array<string, string> $colorOptions
 * @var array<string, string> $categoryOptions
 * @var int $pieces pieces of the matching rows
 * @var int $shown how many rows match the filters (#121)
 * @var list<array<string, mixed>> $rows the first page of them
 * @var ?int $next where the next page starts, null when there is none
 * @var array{q: string, color: string, cat: string, set: string} $filters
 * @var string $selected
 * @var array<string, string> $strings
 * @var array<string, string> $tagOptions tags for the filter (#100)
 * @var string $tag
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/parts.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page parts-page">
    <h2 class="page-title"><?= $t('parts.title') ?></h2>
    <?php $tab = 'library'; include __DIR__ . '/parts-tabs.php'; ?>
    <p class="page-intro"><?= $t('parts.intro') ?></p>
<?php if (!$available): ?>
    <p class="empty"><?= $t('parts.no_catalog') ?> <a href="catalog.php"><?= $t('parts.go_catalog') ?></a></p>
<?php elseif ($totals['rows'] === []): ?>
    <?php if ($tagOptions !== []): ?><div class="parts-toolbar page-bar"><?php include __DIR__ . '/parts-tag-filter.php'; ?></div><?php endif; ?>
    <p class="empty"><?= $t('parts.empty') ?></p>
<?php else: ?>
    <form id="parts-filter" class="parts-toolbar page-bar" method="get" action="parts.php">
        <?php if ($tag !== '' && $tagOptions === []): ?><input type="hidden" name="tag" value="<?= $e($tag) ?>"><?php endif; ?>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.search_label') ?></span>
            <input id="parts-search" name="q" type="search" value="<?= $e($filters['q']) ?>" placeholder="<?= $t('parts.search_placeholder') ?>" autocomplete="off">
        </label>
        <?php $inForm = true; include __DIR__ . '/parts-tag-filter.php'; ?>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.color_label') ?></span>
            <select id="parts-color" name="color">
                <option value=""><?= $t('parts.color_all') ?></option>
            <?php foreach ($colorOptions as $id => $name): ?>
                <option value="<?= $e((string) $id) ?>"<?= (string) $id === $filters['color'] ? ' selected' : '' ?>><?= $e($name) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.category_label') ?></span>
            <select id="parts-category" name="cat">
                <option value=""><?= $t('parts.category_all') ?></option>
            <?php foreach ($categoryOptions as $id => $name): ?>
                <option value="<?= $e((string) $id) ?>"<?= (string) $id === $filters['cat'] ? ' selected' : '' ?>><?= $e($name) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.set_label') ?></span>
            <select id="parts-set" name="set">
                <option value=""><?= $t('parts.set_all') ?></option>
            <?php foreach ($totals['sets'] as $id => $title): ?>
                <option value="<?= $e($id) ?>"<?= $id === $selected ? ' selected' : '' ?>><?= $id[0] === '@' ? $t(str_starts_with($id, '@lot/') ? 'parts.loose_lot' : 'parts.loose_fig', [$title]) : $e(explode('/', $id, 2)[1] . ' ' . $title) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <noscript><button class="btn" type="submit"><?= $t('partslist.apply') ?></button></noscript>
    </form>
    <div class="parts-summary-row">
        <span id="parts-summary" class="count" aria-live="polite"><?= $t('parts.summary', [$shown, $pieces]) ?></span>
        <span class="parts-export">
            <span class="section-title"><?= $t('parts.export') ?></span>
            <a class="btn" href="parts-export.php?format=rebrickable<?= $tag !== '' ? '&amp;tag=' . $e(rawurlencode($tag)) : '' ?>" download><?= $t('parts.export_rebrickable') ?></a>
            <a class="btn" href="parts-export.php?format=bricklink<?= $tag !== '' ? '&amp;tag=' . $e(rawurlencode($tag)) : '' ?>" download><?= $t('parts.export_bricklink') ?></a>
        </span>
    </div>
    <?php if ($totals['missing'] !== []): ?>
        <p class="parts-missing"><?= $t('parts.missing', [count($totals['missing'])]) ?></p>
    <?php endif; ?>
    <p class="empty" id="parts-none"<?= $shown > 0 ? ' hidden' : '' ?>><?= $t('parts.filtered_empty') ?></p>
    <ul class="parts-list" id="parts-list">
    <?php include __DIR__ . '/parts-rows.php'; ?>
    </ul>
    <p class="parts-more"<?= $next === null ? ' hidden' : '' ?>><a id="parts-more" class="btn" href="parts.php?<?= $e(http_build_query(array_filter($filters + ['tag' => $tag, 'offset' => (string) $next], fn ($v): bool => $v !== ''))) ?>" data-next="<?= (int) $next ?>"><?= $t('partslist.more') ?></a></p>
<?php endif; ?>
</main>
<script id="parts-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
