<?php
/**
 * The statistics page inside the layout (#30). Variables come from StatsPage::render(); every value
 * is escaped with $e or $t. The charts are tables with an inline SVG bar per row (no script, no CDN).
 *
 * @var array<string, mixed> $stats Stats::compute()
 * @var string $assetVersion
 * @var \Studstash\I18n $i18n
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 * @var \Closure(int): string $n
 */
use Studstash\StatsPage;

$title = fn (string $label, int $count): string => $i18n->t('stats.bar', [$label, $count]);
$chart = fn (array $rows, string $caption, string $blank = ''): string => StatsPage::chart($rows, $e, $n, $title, $blank, $caption);
$unknown = $stats['unknown'];
?><link rel="stylesheet" href="css/stats.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page page--text stats-page">
    <h2 class="page-title"><?= $t('stats.title') ?></h2>
    <p class="page-intro"><?= $t('stats.intro') ?><?= $stats['sold'] > 0 ? ' ' . $t('stats.sold_note', [$stats['sold']]) : '' ?></p>
<?php if ($stats['sets'] === 0): ?>
    <p class="empty" id="stats-empty"><?= $t('stats.empty') ?></p>
<?php else: ?>
    <dl class="stats-tiles" id="stats-tiles">
        <div class="stats-tile"><dt><?= $t('stats.sets') ?></dt><dd data-stat="sets"><?= $n($stats['sets']) ?></dd></div>
        <div class="stats-tile"><dt><?= $t('stats.copies') ?></dt><dd data-stat="copies"><?= $n($stats['copies']) ?></dd></div>
        <div class="stats-tile"><dt><?= $t('stats.pieces') ?></dt><dd data-stat="pieces"><?= $n($stats['pieces']) ?></dd></div>
        <div class="stats-tile"><dt><?= $t('stats.minifigs') ?></dt><dd data-stat="minifigs"><?= $n($stats['minifigs']) ?></dd></div>
    </dl>

    <section class="stats-section" aria-labelledby="stats-theme">
        <h3 id="stats-theme" class="section-title"><?= $t('stats.by_theme') ?></h3>
<?php if ($stats['by_theme'] === []): ?>
        <p class="stats-note"><?= $t('stats.none_known') ?></p>
<?php else: ?>
        <?= $chart($stats['by_theme'], $i18n->t('stats.by_theme'), $i18n->t('stats.other')) ?>
<?php endif; ?>
<?php if ($unknown['theme'] > 0): ?>
        <p class="stats-note"><?= $t('stats.unknown_n', [$unknown['theme']]) ?></p>
<?php endif; ?>
    </section>

    <section class="stats-section" aria-labelledby="stats-year">
        <h3 id="stats-year" class="section-title"><?= $t($stats['decades'] ? 'stats.by_decade' : 'stats.by_year') ?></h3>
<?php if ($stats['by_year'] === []): ?>
        <p class="stats-note"><?= $t('stats.none_known') ?></p>
<?php else: ?>
        <?= $chart($stats['by_year'], $i18n->t('stats.by_year')) ?>
<?php endif; ?>
<?php if ($unknown['year'] > 0): ?>
        <p class="stats-note"><?= $t('stats.unknown_year_n', [$unknown['year']]) ?></p>
<?php endif; ?>
    </section>

    <section class="stats-section" aria-labelledby="stats-brand">
        <h3 id="stats-brand" class="section-title"><?= $t('stats.by_brand') ?></h3>
        <?= $chart($stats['by_brand'], $i18n->t('stats.by_brand')) ?>
    </section>

<?php foreach ($stats['by_tag'] as $group): ?>
    <section class="stats-section stats-tag" data-group="<?= $e($group['slug']) ?>" aria-labelledby="stats-tag-<?= $e($group['slug']) ?>">
        <h3 id="stats-tag-<?= $e($group['slug']) ?>" class="section-title"><?= $t('stats.by_tag', [$group['name']]) ?></h3>
        <?= $chart($group['values'], $i18n->t('stats.by_tag', [$group['name']]), $i18n->t('stats.no_value')) ?>
    </section>

<?php endforeach; ?>
    <section class="stats-section stats-lists" aria-labelledby="stats-extremes">
        <h3 id="stats-extremes" class="section-title"><?= $t('stats.extremes') ?></h3>
        <div class="stats-columns">
            <div>
                <h4 class="stats-subtitle"><?= $t('stats.oldest') ?></h4>
                <ol id="stats-oldest">
<?php foreach ($stats['oldest'] as $set): ?>
                    <li><a href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $e($set['title']) ?></a> <span class="stats-muted"><?= $e((string) $set['value']) ?></span></li>
<?php endforeach; ?>
                </ol>
            </div>
            <div>
                <h4 class="stats-subtitle"><?= $t('stats.largest') ?></h4>
                <ol id="stats-largest">
<?php foreach ($stats['largest'] as $set): ?>
                    <li><a href="set.php?id=<?= $e(rawurlencode($set['id'])) ?>"><?= $e($set['title']) ?></a> <span class="stats-muted"><?= $t('stats.pieces_n', [$n($set['value'])]) ?></span></li>
<?php endforeach; ?>
                </ol>
            </div>
        </div>
<?php if ($unknown['pieces'] > 0): ?>
        <p class="stats-note"><?= $t('stats.pieces_unknown', [$unknown['pieces']]) ?></p>
<?php endif; ?>
    </section>
<?php endif; ?>
</main>
