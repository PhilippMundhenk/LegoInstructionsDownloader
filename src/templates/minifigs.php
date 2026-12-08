<?php
/**
 * Every minifigure in the house (#31) inside the layout. Variables come from MinifigsPage::render();
 * every value is escaped with $e or $t.
 *
 * @var list<array<string, mixed>> $figs Minifigures::all()
 * @var int $total
 * @var int $lost
 * @var string $photoBase
 * @var array<string, array<string, mixed>> $loose LooseMinifigs::all()
 * @var array<string, array{name: string, rgb: string}> $colors
 * @var array<string, string> $names
 * @var array<string, string> $images
 * @var bool $catalogReady
 * @var array<string, string> $corrections strings of corrections.js
 * @var array<string, string> $strings
 * @var array<string, string> $tagOptions tags for the filter (#100)
 * @var string $tag
 * @var string $assetVersion
 * @var bool $advanced simple mode shows the lost ones but cannot mark them (#14)
 * @var string $photoParts the host photo crops go to when part suggestions are on (#142), else empty
 * @var array<string, string> $photoStrings strings of photo-parts.js
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/parts.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/corrections.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/loose.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/picker.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page parts-page minifigs-page">
    <h2 class="page-title"><?= $t('parts.title') ?></h2>
    <?php $tab = 'minifigs'; include __DIR__ . '/parts-tabs.php'; ?>
    <p class="page-intro"><?= $t('minifigs.intro') ?></p>
<?php if ($figs === []): ?>
    <?php if ($tagOptions !== []): ?><div class="parts-toolbar page-bar"><?php include __DIR__ . '/parts-tag-filter.php'; ?></div><?php endif; ?>
    <p class="empty"><?= $t('minifigs.empty') ?></p>
<?php else: ?>
    <div class="parts-toolbar page-bar">
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.search_label') ?></span>
            <input id="minifigs-search" type="search" placeholder="<?= $t('minifigs.search_placeholder') ?>" autocomplete="off">
        </label>
        <?php include __DIR__ . '/parts-tag-filter.php'; ?>
        <label class="parts-field">
            <span class="section-title"><?= $t('minifigs.source_label') ?></span>
            <select id="minifigs-source">
                <?php foreach (['' => 'minifigs.source_all', 'set' => 'minifigs.source_set', 'loose' => 'minifigs.source_loose', 'lost' => 'minifigs.source_lost'] as $value => $key): ?>
                    <option value="<?= $e($value) ?>"><?= $t($key) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <p id="minifigs-status" class="form-status" role="status" aria-live="polite"></p>
    <div id="minifigs-region">
    <p class="count"><?= $t('minifigs.summary', [$total, $lost]) ?></p>
    <p class="empty" id="minifigs-none" hidden><?= $t('minifigs.none') ?></p>
    <ul class="parts-list" id="minifigs-list" data-list-reveal>
    <?php foreach ($figs as $fig):
        $data = $fig['loose']
            ? ' data-action="fig_lost" data-fig="' . $e($fig['slug']) . '"'
            : ' data-action="missing" data-set-id="' . $e($fig['set_id']) . '" data-part="' . $e($fig['fig']) . '" data-color="-" data-spare="' . ($fig['spare'] ? '1' : '0') . '" data-kind="minifig"';
        $search = mb_strtolower(implode(' ', [$fig['name'], $fig['fig'], $fig['set_number'], $fig['set_title'], $fig['origin'], $fig['note']])); ?>
        <li class="part-row fig-row<?= $fig['lost'] > 0 ? ' part-row--missing' : '' ?>" data-search="<?= $e($search) ?>" data-source="<?= $fig['loose'] ? 'loose' : 'set' ?>" data-lost="<?= $fig['lost'] > 0 ? '1' : '0' ?>">
            <?php if ($fig['photo'] !== null): ?>
                <img class="part-img" loading="lazy" src="<?= $e($photoBase . rawurlencode($fig['slug']) . '/' . rawurlencode($fig['photo'])) ?>" alt="" width="64" height="64">
            <?php elseif ($fig['image']): ?>
                <img class="part-img" loading="lazy" src="part-image.php?fig=<?= $e(rawurlencode($fig['fig'])) ?>" alt="" width="64" height="64">
            <?php else: ?>
                <span class="part-img part-img--none" aria-hidden="true"></span>
            <?php endif; ?>
            <div class="part-info">
                <?php /* the catalog number is a technical id (docs/UX.md, rule 6): a tooltip, and still found by the search */ ?>
                <div><span class="part-name fig-name"<?= $fig['fig'] !== '' ? ' title="' . $e($fig['fig']) . '"' : '' ?>><?= $e($fig['name']) ?></span></div>
                <?php if ($fig['loose']): ?>
                    <div class="part-sets"><a class="fig-badge" href="#fig-<?= $e($fig['slug']) ?>"><?= $t('minifigs.loose') ?></a><?= $fig['origin'] !== '' ? ' ' . $e($fig['origin']) : '' ?></div>
                <?php else: ?>
                    <div class="part-sets"><?= $t('minifigs.from_set') ?> <a href="set.php?id=<?= $e(rawurlencode($fig['set_id'])) ?>"><?= $e($fig['set_number'] . ' ' . $fig['set_title']) ?></a><?= $fig['spare'] ? ' · ' . $t('setpage.spare') : '' ?></div>
                <?php endif; ?>
            </div>
            <div class="part-qty"><strong class="qty"><?= (int) $fig['quantity'] ?></strong></div>
            <div class="part-missing">
                <?php if ($advanced): /* marking a figure as lost changes data (#14, #81) */ ?>
                <button class="btn btn-small missing-toggle" type="button" aria-pressed="<?= $fig['lost'] > 0 ? 'true' : 'false' ?>"<?= $data ?>><?= $t('minifigs.lost') ?></button>
                <?php endif; ?>
                <?php if ($fig['lost'] > 0 && $fig['quantity'] > 1 && $advanced): ?>
                    <label class="missing-count"><input type="number" min="0" max="<?= (int) $fig['quantity'] ?>" step="1" value="<?= (int) $fig['lost'] ?>"<?= $data ?>> <?= $t('minifigs.of', [$fig['quantity']]) ?></label>
                <?php elseif ($fig['lost'] > 0): ?>
                    <span class="missing-count"><?= $t('minifigs.lost_n', [$fig['lost']]) ?></span>
                <?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
    </ul>
    </div>
<?php endif; ?>
    <section class="minifigs-how" aria-labelledby="minifigs-how-title">
        <h3 id="minifigs-how-title"><?= $t('minifigs.how_title') ?></h3>
        <p><?= $t('minifigs.how_auto') ?></p>
        <?php if ($advanced): ?><p><?= $t('minifigs.how_add') ?></p><?php endif; ?>
    </section>
<?php if ($advanced || $loose !== []): ?>
    <section id="minifigs-manage" class="minifigs-manage" data-refresh="reload" aria-labelledby="minifigs-manage-title">
        <h3 id="minifigs-manage-title"><?= $t('minifigs.manage_title') ?></h3>
        <p id="corrections-status" class="form-status" role="status" aria-live="polite"></p>
    <?php foreach ($loose as $fig): ?>
        <article class="loose-card loose-fig" id="fig-<?= $e($fig['slug']) ?>" data-fig="<?= $e($fig['slug']) ?>">
            <header class="loose-card-head">
                <?php if ($fig['photo'] !== null): ?>
                    <img class="loose-photo" src="<?= $e($photoBase . rawurlencode($fig['slug']) . '/' . rawurlencode($fig['photo'])) ?>" alt="">
                <?php endif; ?>
                <h4<?= $fig['catalog'] !== '' ? ' title="' . $e($fig['catalog']) . '"' : '' ?>><?= $e($fig['name']) ?><?= $fig['catalog'] === '' ? ' <span class="loose-badge">' . $t('loose.custom') . '</span>' : '' ?></h4>
                <span class="loose-meta"><?= $e(implode(' · ', array_filter(['×' . $fig['quantity'], $fig['source'], $fig['date'], $fig['note']]))) ?></span>
                <?php if ($advanced): ?><button class="btn btn-small btn-danger" type="button" data-action="fig_delete" data-fig="<?= $e($fig['slug']) ?>" data-confirm="<?= $t('loose.confirm_delete', [$fig['name']]) ?>"><?= $t('loose.delete') ?></button><?php endif; ?>
            </header>
            <?php if ($advanced && $photoParts !== '' && $fig['photo'] !== null): /* opt-in, nothing is sent before "Send" (#142) */ ?>
            <details class="photo-parts" data-fig="<?= $e($fig['slug']) ?>" data-photo="<?= $e($photoBase . rawurlencode($fig['slug']) . '/' . rawurlencode($fig['photo'])) ?>">
                <summary class="btn btn-small"><?= $t('photoparts.open') ?></summary>
                <div class="photo-parts-panel">
                    <p class="hint photo-parts-note"><?= $t('photoparts.note', [$photoParts]) ?></p>
                    <div class="photo-parts-stage"></div>
                    <p class="hint"><?= $t('photoparts.boxes_help') ?></p>
                    <fieldset class="photo-parts-regions">
                        <legend class="section-title"><?= $t('photoparts.regions') ?></legend>
                        <?php foreach (\Studstash\PhotoParts::REGIONS as $region): ?>
                        <label class="field--check"><input type="checkbox" name="region" value="<?= $e($region) ?>"<?= $region !== 'accessory' ? ' checked' : '' ?>> <?= $t('photoparts.region.' . $region) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <div class="photo-parts-actions">
                        <button class="btn" type="button" data-photo-reset><?= $t('photoparts.reset') ?></button>
                        <button class="btn btn-primary" type="button" data-photo-send><?= $t('photoparts.send') ?></button>
                    </div>
                    <p class="form-status" role="status" aria-live="polite"></p>
                    <ul class="photo-parts-results"></ul>
                </div>
            </details>
            <?php endif; ?>
            <?php if ($advanced): ?>
            <details class="loose-edit">
                <summary class="btn btn-small"><?= $t('minifigs.edit') ?></summary>
                <form class="corrections-form" data-action="fig_update">
                    <input type="hidden" name="fig" value="<?= $e($fig['slug']) ?>">
                    <?php $withPhoto = true; $helpId = 'catalog-help-' . $fig['slug']; include __DIR__ . '/minifig-fields.php'; ?>
                    <?php if ($fig['photo'] !== null): ?><label class="field field--check"><input type="checkbox" name="remove_photo" value="1"> <?= $t('minifigs.remove_photo') ?></label><?php endif; ?>
                    <button class="btn btn-primary" type="submit"><?= $t('minifigs.save') ?></button>
                    <p class="form-status" role="status" aria-live="polite"></p>
                </form>
            </details>
            <?php endif; ?>
            <?php if ($fig['rows'] === [] && $fig['catalog'] !== ''): ?>
                <p class="loose-meta"><?= $t('loose.catalog_parts') ?></p>
            <?php endif; ?>
            <?php if ($fig['rows'] !== []): $rows = $fig['rows']; $action = 'fig_part_remove'; $key = 'fig'; $slug = $fig['slug']; $signed = false; include __DIR__ . '/part-lines.php'; endif; ?>
            <?php if ($advanced): ?>
            <form class="corrections-form" data-action="fig_part_add">
                <input type="hidden" name="fig" value="<?= $e($fig['slug']) ?>">
                <?php $signed = false; $prefix = 'fig-' . $fig['slug']; include __DIR__ . '/part-fields.php'; ?>
                <button class="btn btn-primary" type="submit"><?= $t('corrections.add') ?></button>
                <p class="form-status" role="status" aria-live="polite"></p>
            </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
        <?php if ($advanced): ?>
        <form class="corrections-form loose-card" data-action="fig_add">
            <h4><?= $t('loose.new_fig') ?></h4>
            <p class="loose-meta"><?= $t('loose.fig_hint') ?></p>
            <?php $fig = ['catalog' => '', 'name' => '', 'quantity' => 1, 'source' => '', 'date' => '', 'note' => '']; $withPhoto = true; $helpId = 'catalog-help-new'; include __DIR__ . '/minifig-fields.php'; ?>
            <button class="btn btn-primary" type="submit"><?= $t('loose.add_fig') ?></button>
            <p class="form-status" role="status" aria-live="polite"></p>
        </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
</main>
<script id="minifigs-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php if ($photoParts !== ''): ?><script id="photo-parts-i18n" type="application/json"><?= json_encode($photoStrings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script><?php endif; ?>
<script id="corrections-i18n" type="application/json"><?= json_encode($corrections, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
