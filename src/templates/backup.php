<?php
/**
 * Backup and restore inside the layout (#34). Variables come from BackupPage::render(); every value
 * is escaped with $e or $t. Restoring changes data: the form exists in advanced mode only.
 *
 * @var array{files: int, bytes: int, media_files: int, media_bytes: int} $summary
 * @var array<string, string> $strings
 * @var bool $advanced
 * @var \Closure(string): string $e
 * @var \Closure(string, array): string $t
 */
use Studstash\BackupPage;

?><link rel="stylesheet" href="css/backup.css?v=<?= $e($assetVersion) ?>">
<main id="main" class="page page--text backup-page">
    <h2 class="page-title"><?= $t('backup.title') ?></h2>
    <p class="page-intro"><?= $t('backup.intro') ?></p>

    <section class="backup-section" aria-labelledby="export-title">
        <h3 id="export-title" class="section-title"><?= $t('backup.export_title') ?></h3>
        <p><?= $t('backup.export_intro') ?></p>
        <div class="backup-actions">
            <a class="btn btn-primary btn-big" id="export-meta" href="backup-download.php"><?= $t('backup.export_meta') ?></a>
            <a class="btn btn-big" id="export-media" href="backup-download.php?media=1"><?= $t('backup.export_media') ?></a>
        </div>
        <p class="backup-size"><?= $t('backup.export_size', [BackupPage::size($summary['bytes']), $summary['files'], BackupPage::size($summary['media_bytes']), $summary['media_files']]) ?></p>
        <p class="backup-note"><?= $t('backup.copy_note') ?></p>
    </section>

<?php if ($advanced): /* restoring changes data: no section and no hint in simple mode (#130) */ ?>
    <section class="backup-section" aria-labelledby="restore-title">
        <h3 id="restore-title" class="section-title"><?= $t('backup.restore_title') ?></h3>
        <p><?= $t('backup.restore_intro') ?></p>
        <form id="restore-form" class="backup-form" novalidate>
            <label class="field-label" for="backup-file"><?= $t('backup.file_label') ?></label>
            <input id="backup-file" class="backup-file" type="file" accept=".zip,application/zip">
            <div class="backup-actions">
                <button id="backup-check" class="btn btn-primary btn-big" type="submit"><?= $t('backup.check') ?></button>
            </div>
        </form>
        <div id="backup-result" class="backup-result" role="status" aria-live="polite"></div>
        <ul id="backup-changed" class="backup-changed" hidden></ul>
        <div class="backup-actions">
            <button id="backup-restore-new" class="btn btn-primary btn-big" type="button" hidden><?= $t('backup.restore_new') ?></button>
            <button id="backup-restore-all" class="btn btn-big" type="button" hidden></button>
        </div>
    </section>
<?php endif; ?>
</main>
<script id="backup-i18n" type="application/json"><?= json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
