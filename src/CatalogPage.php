<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the catalog page (src/templates/catalog.php) in the shared layout: the local catalog and its update. */
final class CatalogPage
{
    /** Keys public/js/catalog.js uses; they go into the page's own JSON (#catalog-i18n). */
    public const JS_KEYS = [
        'catalog.never', 'catalog.running', 'catalog.updated', 'catalog.current', 'catalog.busy',
        'catalog.failed', 'catalog.step.checking', 'catalog.step.downloading', 'catalog.step.unpacking',
        'catalog.step.indexing', 'status.network_error',
    ];

    /** @param array<string, string> $cookie */
    public static function render(CatalogUpdater $updater, Config $config, I18n $i18n, array $cookie, string $assetVersion): string
    {
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        return Page::render('catalog', [
            'status' => $updater->status(),
            'days' => (int) $config->get('catalog', 'refresh_days'),
            'strings' => $strings,
            'assetVersion' => $assetVersion,
            'n' => static fn (int $v): string => number_format($v, 0, '', "\u{202F}"),
        ], $i18n, $cookie, $assetVersion, 'catalog', ['js/catalog.js'], $i18n->t('catalog.title'), Mode::fromConfig($config));
    }
}
