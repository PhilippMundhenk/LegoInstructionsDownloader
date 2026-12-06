<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the backup and restore page (src/templates/backup.php) in the shared layout (#34). */
final class BackupPage
{
    /** Keys public/js/backup.js uses; they go into the page's own JSON (#backup-i18n). */
    public const JS_KEYS = [
        'backup.checking', 'backup.no_file', 'backup.failed', 'backup.summary', 'backup.nothing', 'backup.changed_list',
        'backup.more', 'backup.restore_all', 'backup.confirm_replace', 'backup.result', 'status.network_error',
    ];

    /** @param array<string, string> $cookie */
    public static function render(Backup $backup, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null): string
    {
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        return Page::render('backup', [
            'summary' => $backup->summary(),
            'strings' => $strings,
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'sets', ['js/backup.js'], $i18n->t('backup.title'), $mode);
    }

    /** A size for people: 12 KB, 3.4 MB. */
    public static function size(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        foreach (['KB', 'MB', 'GB'] as $i => $unit) {
            $value = $bytes / (1024 ** ($i + 1));
            if ($value < 1024 || $unit === 'GB') {
                return ($value < 10 ? number_format($value, 1, '.', '') : (string) round($value)) . ' ' . $unit;
            }
        }
        return $bytes . ' B';
    }
}
