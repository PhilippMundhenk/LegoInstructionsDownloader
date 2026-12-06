<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the import page (src/templates/import.php) in the shared layout (#28); advanced mode only. */
final class ImportPage
{
    /** Keys public/js/import.js uses; they go into the page's own JSON (#import-i18n). */
    public const JS_KEYS = [
        'import.checking', 'import.no_input', 'import.failed', 'import.summary', 'import.nothing', 'import.skipped', 'import.bad',
        'import.status.new', 'import.status.owned', 'import.status.choose', 'import.status.wanted', 'import.copies',
        'import.apply', 'import.queued', 'import.queued_more', 'import.apply_failed', 'import.pick', 'status.network_error',
    ];

    /** @param array<string, string> $cookie */
    public static function render(I18n $i18n, array $cookie, string $assetVersion, Mode $mode): string
    {
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        return Page::render('import', ['strings' => $strings, 'assetVersion' => $assetVersion, 'formats' => ImportParser::FORMATS], $i18n, $cookie, $assetVersion, 'import', ['js/import.js'], $i18n->t('import.title'), $mode);
    }
}
