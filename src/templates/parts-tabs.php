<?php
/**
 * The views of the parts area, as tabs below the heading of each of its pages.
 *
 * @var string $tab the active one
 * @var \Closure(string, array): string $t
 */
$tabs = ['library' => 'parts.php', 'minifigs' => 'minifigs.php', 'missing' => 'missing.php', 'bins' => 'bins.php', 'build' => 'build.php'];
?><nav class="parts-tabs" aria-label="<?= $t('parttabs.label') ?>">
<?php foreach ($tabs as $id => $href): ?>
    <a href="<?= $href ?>"<?= $id === $tab ? ' aria-current="page"' : '' ?>><?= $t("parttabs.$id") ?></a>
<?php endforeach; ?>
</nav>
