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
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><main id="main" class="page">
<div class="toolbar">
    <form id="download-form" class="download-form" autocomplete="off">
        <label class="visually-hidden" for="set_id"><?= $t('form.set_id_label') ?></label>
        <input id="set_id" name="set_id" type="text" inputmode="numeric" placeholder="<?= $t('form.set_id_placeholder') ?>" required>
        <button id="download-btn" class="btn btn-primary" type="submit">
            <span class="btn-label"><?= $t('form.download') ?></span>
            <span class="btn-label-busy"><?= $t('form.downloading') ?></span>
            <span class="spinner" aria-hidden="true"></span>
        </button>
    </form>
    <div class="search-row">
        <label class="visually-hidden" for="search"><?= $t('search.label') ?></label>
        <input id="search" type="search" placeholder="<?= $t('search.placeholder') ?>" autocomplete="off">
        <label class="filter-sold" for="show-sold">
            <input id="show-sold" type="checkbox"<?= $showSold ? ' checked' : '' ?>>
            <span><?= $t('filter.show_sold') ?></span>
            <span id="sold-count" class="filter-sold-count"><?= $t('filter.sold_count', [$nSold]) ?></span>
        </label>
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
        <li class="card<?= $set['sold'] ? ' is-sold' : '' ?>" data-id="<?= $e($set['id']) ?>" data-number="<?= $e($set['number']) ?>" data-title="<?= $e(mb_strtolower($set['title'])) ?>">
            <div class="card-image">
                <?php if ($set['image'] !== null): ?>
                    <img loading="lazy" src="<?= $e($set['image']) ?>" alt="">
                <?php else: ?>
                    <div class="no-image"><?= $t('card.no_image') ?></div>
                <?php endif; ?>
                <span class="brand-badge"><?= $e(\Studstash\Page::brandLabel($set['brand'])) ?></span>
                <?php if ($set['sold']): ?>
                    <span class="sold-badge"><?= $t('card.sold_badge') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="card-header">
                    <div class="card-meta">
                        <div class="card-id">#<?= $e($set['number']) ?><?php if ($set['sold'] && $set['sold_on'] !== null): ?><span class="card-sold-on"> &middot; <?= $t('card.sold_on', [$set['sold_on']]) ?></span><?php endif; ?></div>
                        <h2 class="card-title"><?= $e($set['title']) ?></h2>
                    </div>
                    <div class="card-menu">
                        <button class="card-menu-btn icon-btn" type="button" aria-haspopup="true" aria-expanded="false" aria-label="<?= $t('card.menu_for', [$set['number']]) ?>" title="<?= $t('card.more_actions') ?>">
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
                    <?php foreach ($set['instructions'] as $i => $instr): ?>
                        <a class="instruction" href="<?= $e($instr['pdf']) ?>" target="_blank" rel="noopener">
                            <?php if ($instr['thumb'] !== null): ?>
                                <img loading="lazy" src="<?= $e($instr['thumb']) ?>" alt="">
                            <?php else: ?>
                                <span class="pdf-badge">PDF</span>
                            <?php endif; ?>
                            <span class="visually-hidden"><?= $t('card.instruction_n', [$i + 1, $set['number']]) ?></span>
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
