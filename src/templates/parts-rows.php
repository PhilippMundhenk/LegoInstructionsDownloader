<?php
/**
 * Rows of the parts library (#121): used by templates/parts.php for the first page and by
 * PartsPage::fragment() for the next ones and for new filters. Every value is escaped with $e or $t.
 *
 * @var list<array<string, mixed>> $rows each with `shown`, the quantity shown (all, or the chosen set's)
 * @var array<string, array{id: string, name: string, rgb: string, is_trans: bool}> $colors
 * @var array{rows: list<array<string, mixed>>, sets: array<string, string>, missing: list<string>} $totals
 * @var array{q: string, color: string, cat: string, set: string} $filters
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?>
    <?php foreach ($rows as $row): $color = $colors[$row['color']] ?? null; ?>
        <li class="part-row" data-search="<?= $e(mb_strtolower($row['part'] . ' ' . $row['name'])) ?>" data-color="<?= $e($row['color']) ?>" data-cat="<?= $e($row['cat_id']) ?>" data-quantity="<?= (int) $row['shown'] ?>">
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
                <strong class="qty"><?= (int) $row['shown'] ?></strong>
                <?php if ($row['spare'] > 0 && $filters['set'] === ''): ?><span class="spare"><?= $t('parts.spare', [$row['spare']]) ?></span><?php endif; ?>
                <?php if ($row['corrected'] ?? false): ?><span class="corrected"><?= $t('parts.corrected') ?></span><?php endif; ?>
                <?php if (($row['missing'] ?? 0) > 0): ?><span class="lost"><?= $t('parts.lost', [$row['missing']]) ?></span><?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
