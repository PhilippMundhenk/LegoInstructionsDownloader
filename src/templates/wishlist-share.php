<?php
/**
 * The wishlist to hand around or print (#27): no buttons, no navigation, nothing that changes data.
 *
 * @var list<array{id: string, number: string, name: string, note: string, added: string, year: ?int, pieces: ?int, state: string, error: string}> $items
 * @var string $label name of the list
 * @var string $date
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/wishlist.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page page--text wish-share">
    <h1 class="page-title"><?= $e($label) ?></h1>
    <p class="page-intro"><?= $t('wishlist.share_hint', [$date]) ?></p>
<?php if ($items === []): ?>
    <p class="empty" id="wish-empty"><?= $t('wishlist.empty') ?></p>
<?php else: ?>
    <ol class="wish-share-list" id="wish-list">
<?php foreach ($items as $item): ?>
        <li><strong><?= $e($item['number']) ?></strong> <?= $e($item['name']) ?><?= $item['year'] !== null ? ' <span class="wish-facts">(' . $e((string) $item['year']) . ')</span>' : '' ?><?= $item['note'] !== '' ? '<br><span class="wish-note">' . $e($item['note']) . '</span>' : '' ?></li>
<?php endforeach; ?>
    </ol>
<?php endif; ?>
    <p class="disclaimer wish-disclaimer"><?= $t('footer.disclaimer') ?></p>
</main>
