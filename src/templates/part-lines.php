<?php
/**
 * One parts list as one grid (#134): picture, quantity, number, name, colour, note, actions. The
 * actions column is always at the right, the column widths are the same in every row and on every
 * page (loose lots, loose minifigures, set corrections). Included by loose.php and set.php.
 *
 * @var list<array<string, mixed>> $rows
 * @var string $action the remove action ('' for none), $key the data attribute that names the list, $slug its value
 * @var bool $signed show + before positive quantities, and the date of the change
 * @var array<string, string> $names part number => name
 * @var array<string, array{name: string, rgb: string}> $colors
 * @var array<string, string> $images "part<TAB>color" => URL (whether one exists matters here)
 * @var bool $catalogReady whether the catalog is installed (else no part can be called unknown)
 * @var bool $advanced
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?>
<ul class="corrections-list part-lines">
<?php foreach ($rows as $i => $row): $color = $colors[$row['color']] ?? null; $name = $names[$row['part']] ?? ''; ?>
    <li class="correction part-line">
        <?php if (isset($images[$row['part'] . "\t" . $row['color']])): ?>
            <img class="part-line-img" loading="lazy" src="part-image.php?part=<?= $e(rawurlencode($row['part'])) ?>&amp;color=<?= $e(rawurlencode($row['color'])) ?>" alt="" width="48" height="48">
        <?php else: ?>
            <span class="part-line-img part-line-img--none" aria-hidden="true"></span>
        <?php endif; ?>
        <span class="correction-qty<?= $signed ? '' : ' correction-qty--count' ?>"><?= $signed && $row['quantity'] > 0 ? '+' : '' ?><?= (int) $row['quantity'] ?></span>
        <span class="part-num"><?= $e($row['part']) ?></span>
        <span class="part-line-name"><?= $e($name) ?><?php if ($name === '' && $catalogReady): ?><span class="part-line-unknown"><?= $t('picker.unknown') ?></span><?php endif; ?></span>
        <span class="part-color"><?php if ($color !== null): ?><span class="swatch" data-rgb="<?= $e($color['rgb'] ?? '') ?>"></span><?php endif; ?><?= $e($color['name'] ?? ($row['color'] === '-' ? '' : $row['color'])) ?><?= ($row['spare'] ?? false) ? ' · ' . $t('setpage.spare') : '' ?></span>
        <span class="correction-note"><?= $e($row['note']) ?><?= $signed && ($row['date'] ?? '') !== '' ? ' · ' . $e($row['date']) : '' ?></span>
        <span class="part-line-actions"><?php if ($advanced && $action !== ''): ?><button class="btn btn-small" type="button" data-action="<?= $e($action) ?>" data-<?= $e($key) ?>="<?= $e($slug) ?>" data-index="<?= (int) $i ?>"><?= $t('corrections.remove') ?></button><?php endif; ?></span>
    </li>
<?php endforeach; ?>
</ul>
