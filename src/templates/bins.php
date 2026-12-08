<?php
/**
 * Storage bins (#45) inside the layout: find a part, the suggested sorting scheme and the user's
 * bins. Variables come from BinsPage::render(); every value is escaped with $e or $t.
 *
 * @var bool $available
 * @var ?\Studstash\Labels $labels labels (#35), null or off: no label UI
 * @var list<array<string, mixed>> $rows the parts library, each with its bin
 * @var array<string, array<string, mixed>> $bins Bins::all()
 * @var array<string, int> $pieces pieces per bin today
 * @var ?array{scheme: string, pieces: int, parts: int, bins: list<array<string, mixed>>} $suggestion
 * @var \Closure(array): string $describe a rule in words
 * @var \Closure(array): bool $repeats the bin's rule only says its own name (#129)
 * @var array<string, array{name: string, rgb: string}> $colors
 * @var array<string, string> $colorOptions
 * @var array<string, string> $categoryOptions
 * @var array<string, string> $corrections strings of corrections.js
 * @var bool $advanced bins are made and changed in advanced mode only (#14)
 * @var array<string, string> $tagOptions tags for the filter (#100)
 * @var string $tag
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
$maxPieces = max([1, ...array_column($suggestion['bins'] ?? [], 'pieces')]);
?><link rel="stylesheet" href="css/parts.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/corrections.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/loose.css?v=<?= $e($assetVersion) ?>">
<link rel="stylesheet" href="css/bins.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page parts-page bins-page">
    <h2 class="page-title"><?= $t('parts.title') ?></h2>
    <?php $tab = 'bins'; include __DIR__ . '/parts-tabs.php'; ?>
    <p class="page-intro"><?= $t('bins.intro') ?></p>
    <?php if ($tagOptions !== []): ?><div class="parts-toolbar page-bar"><?php include __DIR__ . '/parts-tag-filter.php'; ?></div><?php endif; ?>
<?php if (!$available): ?>
    <p class="empty"><?= $t('parts.no_catalog') ?> <a href="catalog.php"><?= $t('parts.go_catalog') ?></a></p>
<?php else: ?>
    <div id="bins-region" data-refresh>
    <p id="corrections-status" class="form-status" role="status" aria-live="polite"></p>
    <section class="bins-find" aria-labelledby="find-title">
        <h3 id="find-title"><?= $t('bins.find') ?></h3>
        <label class="parts-field">
            <span class="section-title"><?= $t('parts.search_label') ?></span>
            <input id="bins-find" type="search" placeholder="<?= $t('bins.find_placeholder') ?>" autocomplete="off">
        </label>
        <p class="empty" id="bins-find-none" hidden><?= $t('parts.filtered_empty') ?></p>
        <ul class="parts-list" id="bins-find-list" data-list-reveal>
        <?php foreach ($rows as $row): $color = $colors[$row['color']] ?? null; ?>
            <li class="part-row" hidden data-search="<?= $e(mb_strtolower($row['part'] . ' ' . $row['name'] . ' ' . ($color['name'] ?? ''))) ?>">
                <?php if ($row['image']): ?>
                    <img class="part-img" loading="lazy" src="part-image.php?part=<?= $e(rawurlencode($row['part'])) ?>&amp;color=<?= $e(rawurlencode($row['color'])) ?>" alt="" width="64" height="64">
                <?php else: ?>
                    <span class="part-img part-img--none" aria-hidden="true"></span>
                <?php endif; ?>
                <div class="part-info">
                    <div><span class="part-num"><?= $e($row['part']) ?></span> <span class="part-name"><?= $e($row['name']) ?></span></div>
                    <div class="part-color"><span class="swatch" data-rgb="<?= $e($color['rgb'] ?? '') ?>"></span><?= $e($color['name'] ?? $row['color']) ?></div>
                    <div class="part-bin"><?= $row['bin'] !== null ? $t('bins.in_bin', [$bins[$row['bin']]['name'] . ($bins[$row['bin']]['location'] !== '' ? ' · ' . $bins[$row['bin']]['location'] : '')]) : $t('bins.no_bin') ?></div>
                </div>
                <div class="part-qty"><strong class="qty"><?= (int) $row['quantity'] ?></strong></div>
            </li>
        <?php endforeach; ?>
        </ul>
    </section>

    <?php if ($suggestion !== null): ?>
    <section class="bins-suggestion" aria-labelledby="suggest-title">
        <h3 id="suggest-title"><?= $t('bins.suggestion') ?></h3>
        <p><?= $t('bins.scheme_' . $suggestion['scheme'], [$suggestion['pieces'], $suggestion['parts'], count($suggestion['bins'])]) ?></p>
        <ol class="bins-suggested">
        <?php foreach ($suggestion['bins'] as $bin): ?>
            <li>
                <span class="bin-name"><?= $e($bin['name']) ?></span>
                <span class="bin-rules"><?= $repeats($bin) ? '' : $e(implode('; ', array_map($describe, $bin['rules']))) ?></span>
                <meter class="bin-fill" min="0" max="<?= (int) $maxPieces ?>" value="<?= (int) $bin['pieces'] ?>" aria-label="<?= $t('bins.pieces', [$bin['pieces']]) ?>"></meter>
                <span class="bin-pieces"><?= $t('bins.pieces', [$bin['pieces']]) ?></span>
            </li>
        <?php endforeach; ?>
        </ol>
        <?php if ($advanced): ?>
        <form class="corrections-form" data-action="bins_apply">
            <input type="hidden" name="other_name" value="<?= $t('bins.other') ?>">
            <button class="btn btn-primary" type="submit"><?= $t($bins === [] ? 'bins.apply' : 'bins.apply_more') ?></button>
            <p class="form-status" role="status" aria-live="polite"></p>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="bins-mine" aria-labelledby="mine-title">
        <h3 id="mine-title"><?= $t('bins.mine') ?></h3>
        <?php if ($bins !== [] && $labels !== null && $labels->enabled && $advanced): /* labels (#35) */ ?>
            <p><a class="btn" href="label-api.php?action=sheet&amp;bins=all"><?= $t('labels.all_bins') ?></a></p>
        <?php endif; ?>
        <?php if ($bins === []): ?>
            <p class="empty"><?= $t('bins.none') ?></p>
        <?php endif; ?>
        <?php foreach ($bins as $bin): ?>
        <article class="loose-card bin-card" data-bin="<?= $e($bin['slug']) ?>">
            <header class="loose-card-head">
                <h4><?= $e($bin['name']) ?></h4>
                <span class="loose-meta"><?= $e(implode(' · ', array_filter([$bin['location'], $bin['note'], $t('bins.pieces', [$pieces[$bin['slug']]])]))) ?></span>
                <?php if ($advanced): ?>
                <?php $labelKind = 'bin'; $labelValue = $bin['slug']; include __DIR__ . '/label-button.php'; /* labels (#35) */ ?>
                <button class="btn btn-small btn-danger" type="button" data-action="bin_delete" data-bin="<?= $e($bin['slug']) ?>" data-confirm="<?= $t('bins.confirm_delete', [$bin['name']]) ?>"><?= $t('loose.delete') ?></button>
                <?php endif; ?>
            </header>
            <?php if ($advanced || !$repeats($bin)): /* the rule is a control in advanced mode; in simple mode it would only repeat the name (#129) */ ?>
            <ul class="corrections-list">
            <?php foreach ($bin['rules'] as $rule): ?>
                <li class="correction"><span><?= $e($describe($rule)) ?></span>
                <?php if ($advanced): ?>
                    <button class="btn btn-small" type="button" data-action="bin_rule_remove" data-bin="<?= $e($bin['slug']) ?>" data-type="<?= $e($rule['type']) ?>" data-value="<?= $e($rule['value']) ?>"><?= $t('corrections.remove') ?></button>
                <?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php if ($advanced): ?>
            <form class="corrections-form" data-action="bin_rule_add">
                <input type="hidden" name="bin" value="<?= $e($bin['slug']) ?>">
                <label class="field"><span class="section-title"><?= $t('parts.category_label') ?></span>
                    <select name="category"><option value=""></option>
                    <?php foreach ($categoryOptions as $id => $name): ?><option value="<?= $e((string) $id) ?>"><?= $e($name) ?></option><?php endforeach; ?>
                    </select></label>
                <label class="field"><span class="section-title"><?= $t('parts.color_label') ?></span>
                    <select name="color"><option value=""></option>
                    <?php foreach ($colorOptions as $id => $name): ?><option value="<?= $e((string) $id) ?>"><?= $e($name) ?></option><?php endforeach; ?>
                    </select></label>
                <label class="field"><span class="section-title"><?= $t('corrections.part') ?></span><input name="part" autocomplete="off" placeholder="3001"></label>
                <label class="field field--check"><input type="checkbox" name="other" value="1"> <?= $t('bins.rule_other') ?></label>
                <button class="btn btn-primary" type="submit"><?= $t('corrections.add') ?></button>
                <p class="form-status" role="status" aria-live="polite"></p>
            </form>
            <form class="corrections-form" data-action="bin_update">
                <input type="hidden" name="bin" value="<?= $e($bin['slug']) ?>">
                <label class="field"><span class="section-title"><?= $t('bins.name') ?></span><input name="name" required maxlength="100" value="<?= $e($bin['name']) ?>"></label>
                <label class="field"><span class="section-title"><?= $t('bins.location') ?></span><input name="location" maxlength="100" value="<?= $e($bin['location']) ?>"></label>
                <label class="field"><span class="section-title"><?= $t('corrections.note') ?></span><input name="note" maxlength="200" value="<?= $e($bin['note']) ?>"></label>
                <button class="btn" type="submit"><?= $t('setpage.save') ?></button>
                <p class="form-status" role="status" aria-live="polite"></p>
            </form>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($advanced): ?>
        <form class="corrections-form loose-card" data-action="bin_create">
            <label class="field"><span class="section-title"><?= $t('bins.name') ?></span><input name="name" required maxlength="100"></label>
            <div class="field"><label class="section-title" for="bin-location"><?= $t('bins.location') ?></label><input id="bin-location" name="location" maxlength="100" aria-describedby="bin-location-help"><span id="bin-location-help" class="hint"><?= $t('loose.example', [$i18n->t('bins.location_example')]) ?></span></div>
            <button class="btn btn-primary" type="submit"><?= $t('bins.create') ?></button>
            <p class="form-status" role="status" aria-live="polite"></p>
        </form>
        <?php endif; ?>
    </section>
    </div>
<?php endif; ?>
</main>
<?php include __DIR__ . '/label-dialog.php'; ?>
<script id="corrections-i18n" type="application/json"><?= json_encode($corrections, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
