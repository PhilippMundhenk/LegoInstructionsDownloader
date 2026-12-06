<?php
/**
 * The collection page inside the layout. Variables come from Page::index(); every value is
 * escaped with $e or $t.
 *
 * @var list<array<string, mixed>> $sets
 * @var ?array{kind: string, detail: string} $diag
 * @var bool $showSold
 * @var int $nSold
 * @var int $nVisible
 * @var list<string> $sources the enabled sources, offered in advanced mode (#52)
 * @var array<string, string> $brands slug => name, every brand (adding by hand, #61)
 * @var array<string, string> $setBrands slug => name, the brands of the sets (the filter, #61)
 * @var array<string, array{name: string, mandatory: bool, values: list<string>}> $tagGroups (#20)
 * @var bool $advanced advanced mode (#14): card menus and the sold filter
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><main id="main" class="page">
<div class="toolbar">
    <div class="search-row">
        <label class="visually-hidden" for="search"><?= $t('search.label') ?></label>
        <input id="search" type="search" placeholder="<?= $t('search.placeholder') ?>" autocomplete="off">
        <?php if (count($setBrands) > 1): ?>
        <label class="visually-hidden" for="brand-filter"><?= $t('brands.label') ?></label>
        <select id="brand-filter">
            <option value=""><?= $t('brands.all') ?></option>
            <?php foreach ($setBrands as $slug => $name): ?>
            <option value="<?= $e($slug) ?>"><?= $e($name) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <?php if ($advanced): ?>
        <label class="filter-sold" for="show-sold">
            <input id="show-sold" type="checkbox"<?= $showSold ? ' checked' : '' ?>>
            <span><?= $t('filter.show_sold') ?></span>
            <span id="sold-count" class="filter-sold-count"><?= $t('filter.sold_count', [$nSold]) ?></span>
        </label>
        <?php endif; ?>
        <?php
        // the tags the sets use, for the filter (#20)
        $usedTags = [];
        foreach ($sets as $s) {
            foreach ($s['tags'] as $g => $v) {
                if (isset($tagGroups[$g])) {
                    $usedTags["$g=$v"] = $tagGroups[$g]['name'] . ': ' . $v;
                }
            }
        }
        ksort($usedTags);
        ?>
        <?php if ($usedTags !== []): ?>
        <label class="visually-hidden" for="tag-filter"><?= $t('tags.filter') ?></label>
        <select id="tag-filter">
            <option value=""><?= $t('tags.filter_all') ?></option>
            <?php foreach ($usedTags as $key => $label): ?>
            <option value="<?= $e($key) ?>"><?= $e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <?php if ($advanced && $tagGroups !== [] && $sets !== []): ?>
        <button id="select-start" class="btn" type="button"><?= $t('tags.select') ?></button>
        <?php endif; ?>
        <span id="count" class="count"><?= $t($nVisible === 1 ? 'count.set' : 'count.sets', [$nVisible]) ?></span>
    </div>
</div>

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
        <li class="card<?= $set['sold'] ? ' is-sold' : '' ?>" data-id="<?= $e($set['id']) ?>" data-number="<?= $e($set['number']) ?>" data-brand="<?= $e($set['brand']) ?>" data-tags="<?= $e(implode('|', array_map(fn ($g, $v) => "$g=$v", array_keys($set['tags']), $set['tags']))) ?>" data-title="<?= $e(mb_strtolower($set['title'])) ?>">
            <div class="card-image">
                <?php /* the picture opens the set page; the title is the same link for keyboards and screen readers (#127) */ ?>
                <a class="card-image-link" href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>" tabindex="-1" aria-hidden="true">
                <?php if ($set['image'] !== null): ?>
                    <img loading="lazy" src="<?= $e($set['image']) ?>" alt="">
                <?php else: ?>
                    <span class="no-image"><?= $t('card.no_image') ?></span>
                <?php endif; ?>
                </a>
                <?php if ($set['instructions'] !== []): ?>
                    <?php /* the booklets as a strip over the bottom of the picture (#127): at most four, then +N */ ?>
                    <div class="instructions">
                    <?php foreach (array_slice($set['instructions'], 0, count($set['instructions']) > 4 ? 3 : 4) as $i => $instr): ?>
                        <a class="instruction" href="viewer.php?id=<?= $e(rawurlencode($set['id'])) ?>&amp;doc=<?= $i + 1 ?>">
                            <?php if ($instr['thumb'] !== null): ?>
                                <img loading="lazy" src="<?= $e($instr['thumb']) ?>" alt="">
                            <?php else: ?>
                                <span class="pdf-badge">PDF</span>
                            <?php endif; ?>
                            <span class="visually-hidden"><?= $t('card.instruction_n', [$i + 1, $set['number']]) ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (count($set['instructions']) > 4): ?>
                        <a class="booklet-more" href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><span aria-hidden="true">+<?= count($set['instructions']) - 3 ?></span><span class="visually-hidden"><?= $t('card.more_booklets', [count($set['instructions']) - 3]) ?></span></a>
                    <?php endif; ?>
                    </div>
                <?php endif; ?>
                <span class="brand-badge"><?= $e($set['brand_name'] !== $set['brand'] ? $set['brand_name'] : \Studstash\Page::brandLabel($set['brand'])) ?></span>
                <?php if ($set['quantity'] > 1): ?>
                    <span class="copies-badge"><span aria-hidden="true">&times;<?= (int) $set['quantity'] ?></span><span class="visually-hidden"><?= $t('card.copies', [$set['quantity']]) ?></span></span>
                <?php endif; ?>
                <?php if ($set['missing'] > 0): ?>
                    <a class="incomplete-badge" href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $t('card.incomplete', [$set['missing']]) ?></a>
                <?php endif; ?>
                <?php if ($set['sold']): ?>
                    <span class="sold-badge"><?= $t('card.sold_badge') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="card-header">
                    <div class="card-meta">
                        <div class="card-id">#<?= $e($set['number']) ?><?php if ($set['sold'] && $set['sold_on'] !== null): ?><span class="card-sold-on"> &middot; <?= $t('card.sold_on', [$set['sold_on']]) ?></span><?php endif; ?></div>
                        <h2 class="card-title"><a class="card-link" href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $e($set['title']) ?></a></h2>
                    </div>
                    <?php if ($advanced): ?>
                    <div class="card-menu">
                        <button class="card-menu-btn icon-btn" type="button" aria-haspopup="true" aria-expanded="false" aria-label="<?= $t('card.menu_for', [$set['number']]) ?>" title="<?= $t('card.more_actions') ?>">
                            <span class="dots" aria-hidden="true">&#8942;</span>
                        </button>
                        <div class="card-menu-popover" role="menu" hidden>
                            <?php if ($tagGroups !== []): ?>
                            <button class="card-menu-item card-tags-edit" role="menuitem" type="button"><?= $t('tags.edit') ?></button>
                            <?php endif; ?>
                            <a class="card-menu-item card-set-page" role="menuitem" href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $t('menu.set_page') ?></a>
                            <button class="card-menu-item card-rename" role="menuitem" type="button"><?= $t('menu.rename') ?></button>
                            <?php foreach ($set['instructions'] as $i => $instr): ?>
                                <a class="card-menu-item" role="menuitem" href="<?= $e($instr['pdf']) ?>" download><?= count($set['instructions']) === 1 ? $t('card.download_pdf') : $t('card.download_pdf_n', [$i + 1]) ?></a>
                            <?php endforeach; ?>
                            <?php foreach ($set['links'] as $link): ?>
                                <a class="card-menu-item" role="menuitem" href="<?= $e($link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($link['label']) ?></a>
                            <?php endforeach; ?>
                            <button class="card-menu-item card-sold" role="menuitem" type="button"><?= $t($set['sold'] ? 'menu.mark_unsold' : 'menu.mark_sold') ?></button>
                            <button class="card-menu-item card-menu-item--danger card-delete" role="menuitem" type="button"><?= $t('menu.delete') ?></button>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php $chips = array_filter($set['tags'], fn ($g) => isset($tagGroups[$g]), ARRAY_FILTER_USE_KEY); ?>
                <?php if ($chips !== []): ?>
                <ul class="card-tags">
                    <?php foreach ($chips as $g => $v): ?>
                    <li class="tag-chip"><span class="tag-chip-group"><?= $e($tagGroups[$g]['name']) ?></span> <?= $e($v) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <?php if ($set['instructions'] === []): ?>
                    <div class="instructions-empty">
                        <?php if ($set['no_instructions']): ?>
                            <span class="missing-badge"><?= $t('card.no_instructions_found') ?></span>
                            <?php if ($advanced && $set['where_to_look'] !== []): ?>
                            <span class="where-to-look"><?= $t('card.where_to_look') ?>
                                <?php foreach ($set['where_to_look'] as $i => $link): ?><?= $i > 0 ? ' · ' : ' ' ?><a href="<?= $e($link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($link['label']) ?></a><?php endforeach; ?>
                            </span>
                            <?php endif; ?>
                        <?php else: ?>
                            <?= $t('card.no_instructions') ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
    </ul>
<?php endif; ?>

<button id="add-open" class="fab" type="button" aria-haspopup="dialog" aria-controls="add-dialog" title="<?= $t('add.open') ?>">
    <svg viewBox="0 0 24 24" width="32" height="32" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" fill="none"/></svg>
    <span class="visually-hidden"><?= $t('add.open') ?></span>
</button>

<dialog id="add-dialog" class="dialog" aria-labelledby="add-title" aria-busy="false">
    <form id="add-form" class="add-form" method="dialog" autocomplete="off" novalidate>
        <h2 id="add-title" class="dialog-title"><?= $t('add.title') ?></h2>
        <label class="field-label" for="add-number"><?= $t('add.label') ?></label>
        <input id="add-number" class="big-input" name="set_id" type="text" inputmode="numeric" enterkeyhint="go" spellcheck="false" aria-describedby="add-hint add-error">
        <p id="add-hint" class="hint"><?= $t('add.hint') ?></p>
        <?php if ($advanced): ?>
        <button id="manual-open" class="btn btn-link" type="button"><?= $t('manual.open') ?></button>
        <?php endif; ?>
        <?php if ($advanced && count($sources) > 1): ?>
        <label class="field-label add-source-label" for="add-source"><?= $t('add.source') ?></label>
        <select id="add-source" name="source">
            <option value=""><?= $t('add.source_auto') ?></option>
            <?php foreach ($sources as $source): ?>
            <option value="<?= $e($source) ?>"><?= $e($source) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <div id="add-progress" class="add-progress" role="status" aria-live="polite" hidden>
            <span class="spinner" aria-hidden="true"></span>
            <span id="add-progress-text"></span>
        </div>
        <div id="add-error" class="add-error" role="alert"></div>
        <div id="add-choices" class="add-choices" role="group" aria-label="<?= $t('add.choose_label') ?>" hidden></div>
        <div id="add-copies" class="add-choices" hidden></div>
        <div id="add-tags" class="add-tags" hidden></div>
        <div class="dialog-actions">
            <button id="add-cancel" class="btn btn-big" type="button"><?= $t('add.cancel') ?></button>
            <button id="add-submit" class="btn btn-primary btn-big" type="submit"><?= $t('add.submit') ?></button>
        </div>
    </form>
    <?php if ($advanced): ?>
    <form id="manual-form" class="add-form" autocomplete="off" novalidate hidden>
        <h2 class="dialog-title"><?= $t('manual.title') ?></h2>
        <fieldset id="manual-fields" class="manual-fields">
            <label class="field-label" for="manual-brand"><?= $t('manual.brand') ?></label>
            <select id="manual-brand" name="brand">
            <?php foreach ($brands as $slug => $name): ?>
                <option value="<?= $e($slug) ?>"<?= $slug === 'custom' ? ' selected' : '' ?>><?= $e($name) ?></option>
            <?php endforeach; ?>
                <option value="__new"><?= $t('manual.new_brand') ?></option>
            </select>
            <div id="manual-new-brand" hidden>
                <label class="field-label" for="manual-brand-name"><?= $t('manual.brand_name') ?></label>
                <input id="manual-brand-name" type="text" maxlength="60">
            </div>
            <label class="field-label" for="manual-name"><?= $t('manual.name') ?></label>
            <input id="manual-name" name="name" type="text" maxlength="200">
            <label class="field-label" for="manual-number"><?= $t('manual.number') ?></label>
            <input id="manual-number" name="number" type="text" maxlength="64" spellcheck="false" aria-describedby="manual-number-hint">
            <p id="manual-number-hint" class="hint"><?= $t('manual.number_hint') ?></p>
            <label class="field-label" for="manual-files"><?= $t('manual.files') ?></label>
            <input id="manual-files" name="instructions[]" type="file" multiple accept=".pdf,application/pdf,.jpg,.jpeg,image/jpeg" aria-describedby="manual-files-hint">
            <p id="manual-files-hint" class="hint"><?= $t('manual.files_hint') ?></p>
            <label class="field-label" for="manual-cover"><?= $t('manual.cover') ?></label>
            <input id="manual-cover" name="cover" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
        </fieldset>
        <div id="manual-progress" class="add-progress" role="status" aria-live="polite" hidden>
            <span class="spinner" aria-hidden="true"></span>
            <span id="manual-progress-text"></span>
        </div>
        <div id="manual-error" class="add-error" role="alert"></div>
        <div class="dialog-actions">
            <button id="manual-back" class="btn btn-big" type="button"><?= $t('manual.back') ?></button>
            <button id="manual-submit" class="btn btn-primary btn-big" type="submit"><?= $t('manual.submit') ?></button>
        </div>
    </form>
    <?php endif; ?>
</dialog>
<div id="select-bar" class="select-bar" hidden>
    <span id="select-count" role="status" aria-live="polite"></span>
    <button id="select-tag" class="btn btn-primary" type="button" disabled><?= $t('tags.tag_selected') ?></button>
    <button id="select-cancel" class="btn" type="button"><?= $t('tags.select_done') ?></button>
</div>

<dialog id="tag-dialog" class="dialog" aria-labelledby="tag-title">
    <form id="tag-form" method="dialog" novalidate>
        <h2 id="tag-title" class="dialog-title"><?= $t('tags.edit_title') ?></h2>
        <p id="tag-for" class="hint"></p>
        <?php foreach ($tagGroups as $slug => $group): ?>
        <label class="field-label" for="tag-<?= $e($slug) ?>"><?= $e($group['name']) ?></label>
        <select id="tag-<?= $e($slug) ?>" class="tag-select" data-group="<?= $e($slug) ?>">
            <option value="__keep"><?= $t('tags.keep') ?></option>
            <option value=""><?= $t('tags.no_tag') ?></option>
            <?php foreach ($group['values'] as $value): ?>
            <option value="<?= $e($value) ?>"><?= $e($value) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endforeach; ?>
        <div id="tag-error" class="add-error" role="alert"></div>
        <div class="dialog-actions">
            <button id="tag-cancel" class="btn btn-big" type="button"><?= $t('add.cancel') ?></button>
            <button id="tag-save" class="btn btn-primary btn-big" type="submit"><?= $t('tags.save') ?></button>
        </div>
    </form>
</dialog>
<script id="tag-groups" type="application/json"><?= json_encode($tagGroups, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</main>
