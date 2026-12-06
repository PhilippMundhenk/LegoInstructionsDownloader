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
 * @var int $pieces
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
    <h2 class="parts-heading"><?= $t('parts.title') ?></h2>
    <?php $tab = 'library'; include __DIR__ . '/parts-tabs.php'; ?>
    <?php include __DIR__ . '/parts-tag-filter.php'; ?>
<?php if (!$available): ?>
    <p class="empty"><?= $t('parts.no_catalog') ?> <a href="catalog.php"><?= $t('parts.go_catalog') ?></a></p>
<?php elseif ($totals['rows'] === []): ?>
    <p class="empty"><?= $t('parts.empty') ?></p>
<?php else: ?>
    <p class="parts-intro"><?= $t('parts.intro') ?></p>
    <div class="parts-toolbar">
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.search_label') ?></span>
            <input id="parts-search" type="search" placeholder="<?= $t('parts.search_placeholder') ?>" autocomplete="off">
        </label>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.color_label') ?></span>
            <select id="parts-color">
                <option value=""><?= $t('parts.color_all') ?></option>
            <?php foreach ($colorOptions as $id => $name): ?>
                <option value="<?= $e((string) $id) ?>"><?= $e($name) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.category_label') ?></span>
            <select id="parts-category">
                <option value=""><?= $t('parts.category_all') ?></option>
            <?php foreach ($categoryOptions as $id => $name): ?>
                <option value="<?= $e((string) $id) ?>"><?= $e($name) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.set_label') ?></span>
            <select id="parts-set">
                <option value=""><?= $t('parts.set_all') ?></option>
            <?php foreach ($totals['sets'] as $id => $title): ?>
                <option value="<?= $e($id) ?>"<?= $id === $selected ? ' selected' : '' ?>><?= $id[0] === '@' ? $t(str_starts_with($id, '@lot/') ? 'parts.loose_lot' : 'parts.loose_fig', [$title]) : $e(explode('/', $id, 2)[1] . ' ' . $title) ?></option>
            <?php endforeach; ?>
            </select>
        </label>
    </div>
    <div class="parts-summary-row">
        <span id="parts-summary" class="count"><?= $t('parts.summary', [count($totals['rows']), $pieces]) ?></span>
        <span class="parts-export">
            <span class="section-title"><?= $t('parts.export') ?></span>
            <a class="btn" href="parts-export.php?format=rebrickable<?= $tag !== '' ? '&amp;tag=' . $e(rawurlencode($tag)) : '' ?>" download><?= $t('parts.export_rebrickable') ?></a>
            <a class="btn" href="parts-export.php?format=bricklink<?= $tag !== '' ? '&amp;tag=' . $e(rawurlencode($tag)) : '' ?>" download><?= $t('parts.export_bricklink') ?></a>
        </span>
    </div>
    <?php if ($totals['missing'] !== []): ?>
        <p class="parts-missing"><?= $t('parts.missing', [count($totals['missing'])]) ?></p>
    <?php endif; ?>
    <p class="empty" id="parts-none" hidden><?= $t('parts.filtered_empty') ?></p>
    <ul class="parts-list" id="parts-list">
    <?php foreach ($totals['rows'] as $row): $color = $colors[$row['color']] ?? null; ?>
        <li class="part-row" data-search="<?= $e(mb_strtolower($row['part'] . ' ' . $row['name'])) ?>" data-color="<?= $e($row['color']) ?>" data-cat="<?= $e($row['cat_id']) ?>" data-sets="<?= $e((string) json_encode($row['sets'])) ?>" data-quantity="<?= (int) $row['quantity'] ?>">
            <?php if ($row['image']): ?>
                <img class="part-img" loading="lazy" src="part-image.php?part=<?= $e(rawurlencode($row['part'])) ?>&amp;color=<?= $e(rawurlencode($row['color'])) ?>" alt="" width="64" height="64">
            <?php else: ?>
                <span class="part-img part-img--none" aria-hidden="true"></span>
            <?php endif; ?>
            <div class="part-info">
                <div><span class="part-num"><?= $e($row['part']) ?></span> <span class="part-name"><?= $e($row['name']) ?></span></div>
                <div class="part-color"><span class="swatch" data-rgb="<?= $e($color['rgb'] ?? '') ?>"></span><?= $e($color['name'] ?? $row['color']) ?></div>
                <div class="part-sets"><span class="visually-hidden"><?= $t('parts.in_sets') ?></span><?= implode(', ', array_map(fn (string $id, int $q): string => ($id[0] === '@'
                    ? '<a href="loose.php">' . $e($totals['sets'][$id] ?? $id) . '</a>'
                    : '<a href="set.php?id=' . $e(rawurlencode($id)) . '">' . $e(explode('/', $id, 2)[1]) . '</a>') . ' ×' . $q, array_keys($row['sets']), $row['sets'])) ?></div>
            </div>
            <div class="part-qty">
                <strong class="qty"><?= (int) $row['quantity'] ?></strong>
                <?php if ($row['spare'] > 0): ?><span class="spare"><?= $t('parts.spare', [$row['spare']]) ?></span><?php endif; ?>
                <?php if ($row['corrected'] ?? false): ?><span class="corrected"><?= $t('parts.corrected') ?></span><?php endif; ?>
                <?php if (($row['missing'] ?? 0) > 0): ?><span class="lost"><?= $t('parts.lost', [$row['missing']]) ?></span><?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
    </ul>
<?php endif; ?>
</main>
<script id="parts-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
