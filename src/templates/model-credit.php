<?php
/**
 * The credit of one 3D model (#42, #203), included by templates/set-model.php and templates/model.php.
 * For a model of the LDraw OMR it is the attribution CC BY asks for (CAreadme.txt §2): the creators
 * (the `0 Author:` lines), the licence with the address of its text, that the file is not modified
 * (it is stored byte for byte), and the work's page in the OMR. Everything comes from the file's own
 * header (ModelLicense), never from a blanket claim. A model of the OMR whose file names no licence
 * (fetched by an earlier version) says "licence unknown".
 *
 * @var array{source: string, url: string, author: string, authors: list<string>, license: string, name: string} $credit SetModel::find()
 * @var \Studstash\I18n $i18n
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
$omr = $credit['source'] === 'LDraw OMR';
$links = [];
foreach (\Studstash\ModelLicense::links($credit['license']) as $name => $url) {
    $links[] = '<a href="' . $e($url) . '" rel="noopener">' . $e($name) . '</a>';
}
?><p class="model-credit">
    <?= $t('model.credit_model', [$credit['authors'] !== [] ? implode(', ', $credit['authors']) : $i18n->t('model.unknown_author')]) ?>
    <?php if ($links !== []): ?>
        · <span class="model-license"><?= implode(' and ', $links) ?></span>
    <?php elseif ($credit['license'] !== ''): ?>
        · <span class="model-license"><?= $e($credit['license']) ?></span>
    <?php elseif ($omr): ?>
        · <span class="model-license"><?= $t('model.license_unknown') ?></span>
    <?php endif; ?>
    <?php if ($omr): ?>
        · <?= $t('model.unmodified') ?>
        · <?php if (preg_match('#^https?://#', $credit['url'])): ?><a href="<?= $e($credit['url']) ?>" rel="noopener"><?= $t('model.from_omr') ?></a><?php else: ?><?= $t('model.from_omr') ?><?php endif; ?>
    <?php elseif ($credit['source'] === 'upload'): ?>
        · <?= $t('model.own') ?>
    <?php endif; ?>
</p>
