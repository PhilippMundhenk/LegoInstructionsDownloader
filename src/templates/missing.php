<?php
/**
 * Missing and lost parts of all sets (#26) inside the layout. Variables come from
 * MissingPage::render(); every value is escaped with $e or $t.
 *
 * @var list<array{id: string, number: string, title: string, rows: list<array<string, mixed>>}> $sets
 * @var int $pieces
 * @var array<string, array{name: string, rgb: string}> $colors
 * @var array<string, string> $names
 * @var array<string, string> $images "part<TAB>color" => URL (only whether one exists matters here)
 * @var array<string, string> $tagOptions tags for the filter (#100)
 * @var string $tag
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/parts.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page parts-page missing-page">
    <h2 class="page-title"><?= $t('parts.title') ?></h2>
    <?php $tab = 'missing'; include __DIR__ . '/parts-tabs.php'; ?>
    <p class="page-intro"><?= $t('missing.intro') ?></p>
    <?php if ($tagOptions !== []): ?><div class="parts-toolbar page-bar"><?php include __DIR__ . '/parts-tag-filter.php'; ?></div><?php endif; ?>
<?php if ($sets === []): ?>
    <p class="empty"><?= $t('missing.empty') ?></p>
<?php else: ?>
    <div class="parts-summary-row">
        <span class="count"><?= $t('missing.summary', [count($sets), $pieces]) ?></span>
        <span class="parts-export">
            <span class="section-title"><?= $t('missing.export') ?></span>
            <a class="btn" href="parts-export.php?format=rebrickable&amp;list=missing<?= $tag !== '' ? '&amp;tag=' . $e(rawurlencode($tag)) : '' ?>" download><?= $t('parts.export_rebrickable') ?></a>
            <a class="btn" href="parts-export.php?format=bricklink&amp;list=missing<?= $tag !== '' ? '&amp;tag=' . $e(rawurlencode($tag)) : '' ?>" download><?= $t('parts.export_bricklink') ?></a>
        </span>
    </div>
    <?php foreach ($sets as $set): ?>
    <section class="missing-set" aria-labelledby="missing-<?= $e(md5($set['id'])) ?>">
        <h3 id="missing-<?= $e(md5($set['id'])) ?>" class="missing-set-title">
            <a href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $e($set['number']) ?> <?= $e($set['title']) ?></a>
            <span class="missing-set-count"><?= $t('missing.n', [array_sum(array_column($set['rows'], 'quantity'))]) ?></span>
        </h3>
        <ul class="parts-list" data-list-reveal>
        <?php foreach ($set['rows'] as $row): $color = $colors[$row['color']] ?? null; ?>
            <li class="part-row">
                <?php if (isset($images[$row['part'] . "\t" . $row['color']])): ?>
                    <img class="part-img" loading="lazy" src="part-image.php?part=<?= $e(rawurlencode($row['part'])) ?>&amp;color=<?= $e(rawurlencode($row['color'])) ?>" alt="" width="64" height="64">
                <?php else: ?>
                    <span class="part-img part-img--none" aria-hidden="true"></span>
                <?php endif; ?>
                <div class="part-info">
                    <div><span class="part-num"><?= $e($row['part']) ?></span> <span class="part-name"><?= $e($names[$row['part']] ?? '') ?></span></div>
                    <?php if ($row['kind'] === 'minifig'): ?>
                        <div class="part-color"><?= $t('setpage.minifig') ?></div>
                    <?php else: ?>
                        <div class="part-color"><span class="swatch" data-rgb="<?= $e($color['rgb'] ?? '') ?>"></span><?= $e($color['name'] ?? $row['color']) ?><?= $row['spare'] ? ' · ' . $t('setpage.spare') : '' ?></div>
                    <?php endif; ?>
                </div>
                <div class="part-qty"><strong class="qty"><?= (int) $row['quantity'] ?></strong></div>
            </li>
        <?php endforeach; ?>
        </ul>
    </section>
    <?php endforeach; ?>
<?php endif; ?>
</main>
