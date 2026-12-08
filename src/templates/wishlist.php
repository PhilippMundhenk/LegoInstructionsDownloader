<?php
/**
 * The wishlist inside the layout (#27). Variables come from WishlistPage::render(); every value is
 * escaped with $e or $t. Adding is allowed in simple mode, "got it" and "remove" are advanced mode.
 *
 * @var list<array{id: string, number: string, name: string, note: string, added: string, year: ?int, pieces: ?int, state: string, error: string}> $items
 * @var list<array{slug: string, name: string, created: string, count: int, label: string}> $lists
 * @var string $current slug of the list shown
 * @var string $label its name
 * @var bool $busy a download of a wanted set is running
 * @var array<string, string> $strings
 * @var string $assetVersion
 * @var bool $advanced
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/wishlist.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page page--text wish-page" data-list="<?= $e($current) ?>" data-label="<?= $e($label) ?>"<?= $busy ? ' data-busy="1"' : '' ?>>
    <h2 class="page-title"><?= $t('wishlist.title') ?></h2>
    <p class="page-intro"><?= $t('wishlist.intro') ?></p>

    <nav class="wish-lists page-bar" id="wish-lists" aria-label="<?= $t('wishlist.lists_label') ?>">
<?php foreach ($lists as $l): ?>
        <a class="wish-list-tab" href="wishlist.php?list=<?= $e(rawurlencode($l['slug'])) ?>" data-list="<?= $e($l['slug']) ?>"<?= $l['slug'] === $current ? ' aria-current="page"' : '' ?>><?= $e($l['label']) ?> <span class="wish-count"><?= (int) $l['count'] ?></span></a>
<?php endforeach; ?>
    </nav>

<?php if ($items === []): ?>
    <p class="empty" id="wish-empty"><?= $t('wishlist.empty') ?></p>
<?php else: ?>
    <ul class="wish-list" id="wish-list" data-list-reveal>
<?php foreach ($items as $item): ?>
        <li class="wish-item" data-id="<?= $e($item['id']) ?>" data-state="<?= $e($item['state']) ?>">
            <div class="wish-main">
                <strong class="wish-number"><?= $e($item['number']) ?></strong>
                <span class="wish-name"><?= $e($item['name']) ?></span>
<?php if ($item['year'] !== null || $item['pieces'] !== null): ?>
                <span class="wish-facts"><?= $e(implode(' · ', array_filter([$item['year'] !== null ? (string) $item['year'] : '', $item['pieces'] !== null ? $i18n->t('wishlist.pieces', [$item['pieces']]) : '']))) ?></span>
<?php endif; ?>
<?php if ($item['note'] !== ''): ?>
                <span class="wish-note"><?= $e($item['note']) ?></span>
<?php endif; ?>
                <span class="wish-state wish-state-<?= $e($item['state']) ?>"><?= $t('wishlist.state.' . $item['state']) ?><?= $item['state'] === 'failed' && $item['error'] !== '' ? ': ' . $e($item['error']) : '' ?></span>
            </div>
<?php if ($advanced): ?>
            <div class="wish-buttons">
<?php if ($item['state'] !== 'downloading'): ?>
                <button class="btn btn-primary wish-got" type="button" data-id="<?= $e($item['id']) ?>"><?= $t('wishlist.got') ?></button>
<?php endif; ?>
                <button class="btn wish-remove" type="button" data-id="<?= $e($item['id']) ?>"><?= $t('wishlist.remove') ?></button>
            </div>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
    <p class="wish-sharebar">
        <a class="btn btn-big" id="wish-share-link" href="wishlist-share.php?list=<?= $e(rawurlencode($current)) ?>"><?= $t('wishlist.share') ?></a>
        <button class="btn btn-big" id="wish-print" type="button"><?= $t('wishlist.print') ?></button>
    </p>
<?php endif; ?>

    <form id="wish-form" class="wish-form" novalidate>
        <label class="field-label" for="wish-number"><?= $t('wishlist.number_label') ?></label>
        <input id="wish-number" class="big-input" type="text" inputmode="text" autocomplete="off" maxlength="20" aria-describedby="wish-message">
        <label class="field-label" for="wish-name"><?= $t('wishlist.name_label') ?></label>
        <input id="wish-name" class="big-input" type="text" autocomplete="off" maxlength="200">
        <label class="field-label" for="wish-note"><?= $t('wishlist.note_label') ?></label>
        <input id="wish-note" class="big-input" type="text" autocomplete="off" maxlength="300">
        <div class="wish-actions"><button id="wish-add" class="btn btn-primary btn-big" type="submit"><?= $t('wishlist.add') ?></button></div>
        <p id="wish-message" class="wish-message" role="status" aria-live="polite"></p>
    </form>

    <section class="wish-manage" aria-labelledby="wish-manage-title">
        <h3 id="wish-manage-title" class="section-title"><?= $t('wishlist.lists_label') ?></h3>
        <form id="wish-list-form" class="wish-form wish-new-list" novalidate>
            <label class="field-label" for="wish-list-name"><?= $t('wishlist.new_list_label') ?></label>
            <input id="wish-list-name" class="big-input" type="text" autocomplete="off" maxlength="60" aria-describedby="wish-list-help">
            <p id="wish-list-help" class="wish-hint"><?= $t('wishlist.new_list_help') ?></p>
            <div class="wish-actions"><button id="wish-list-create" class="btn btn-big" type="submit"><?= $t('wishlist.create') ?></button></div>
        </form>
    <?php if ($advanced): ?>
        <p class="wish-actions wish-listbar">
            <button class="btn" id="wish-list-rename" type="button"><?= $t('wishlist.rename') ?></button>
    <?php if ($current !== 'default'): ?>
            <button class="btn" id="wish-list-delete" type="button" data-count="<?= count($items) ?>"><?= $t('wishlist.delete_list') ?></button>
    <?php endif; ?>
        </p>
    <?php endif; ?>
    </section>
</main>
<script id="wishlist-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
