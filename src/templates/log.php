<?php
/**
 * The log in the shared layout (#157): title, intro, the last part of the log file, newest at the
 * bottom, and a link to the plain text. Technical details (ids, paths) belong here (docs/UX.md, rule 6).
 *
 * @var ?string $text the end of the log file, null when there is none
 * @var string $assetVersion
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
?><link rel="stylesheet" href="css/health.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page log-page">
    <h2 class="page-title"><?= $t('logpage.title') ?></h2>
    <p class="page-intro"><?= $t('logpage.intro') ?></p>
    <p class="page-bar"><a class="btn" id="log-download" href="api.php?action=log" download="studstash.log"><?= $t('logpage.download') ?></a></p>
<?php if ($text === null || trim($text) === ''): ?>
    <p class="empty" id="log-empty"><?= $t('logpage.empty') ?></p>
<?php else: ?>
    <pre class="health-log log-text" id="log-text" tabindex="0"><?= $e($text) ?></pre>
<?php endif; ?>
</main>
