<?php

declare(strict_types=1);

namespace Studstash;

/**
 * Renders pages: a page template from src/templates/ inside the shared chrome of
 * src/templates/layout.php (head, brand bar with navigation and menu, footer, toasts).
 *
 * A new page is a public/<page>.php that calls Page::render() with its template, its entry in
 * NAV and its scripts; docs/DEVELOPMENT.md ("Adding a page") has the steps.
 */
final class Page
{
    /**
     * The navigation in the brand bar, in this order: id (the `active` argument of render()),
     * link and the i18n key of the label. Add an entry here for a new page.
     */
    public const NAV = [
        // group: the section in the drawer (#125); top: also in the bar on wide screens;
        // advanced: only in advanced mode (simple mode shows what children need)
        ['id' => 'sets', 'href' => './', 'label' => 'nav.sets', 'group' => 'collection', 'top' => true, 'advanced' => false],
        ['id' => 'tags', 'href' => 'tags.php', 'label' => 'nav.tags', 'group' => 'collection', 'top' => true, 'advanced' => false],
        ['id' => 'wishlist', 'href' => 'wishlist.php', 'label' => 'footer.wishlist', 'group' => 'collection', 'top' => true, 'advanced' => false],
        ['id' => 'stats', 'href' => 'stats.php', 'label' => 'footer.stats', 'group' => 'collection', 'top' => true, 'advanced' => false],
        ['id' => 'parts', 'href' => 'parts.php', 'label' => 'nav.parts', 'group' => 'parts', 'top' => true, 'advanced' => false],
        ['id' => 'loose', 'href' => 'loose.php', 'label' => 'nav.loose', 'group' => 'parts', 'top' => true, 'advanced' => true],
        ['id' => 'catalog', 'href' => 'catalog.php', 'label' => 'nav.catalog', 'group' => 'parts', 'top' => true, 'advanced' => true],
        ['id' => 'import', 'href' => 'import.php', 'label' => 'footer.import', 'group' => 'manage', 'top' => false, 'advanced' => true],
        ['id' => 'backup', 'href' => 'backup.php', 'label' => 'footer.backup', 'group' => 'manage', 'top' => false, 'advanced' => true],
        ['id' => 'status', 'href' => 'status.php', 'label' => 'footer.status', 'group' => 'manage', 'top' => false, 'advanced' => true],
        ['id' => 'settings', 'href' => 'settings.php', 'label' => 'settings.title', 'group' => 'manage', 'top' => false, 'advanced' => true],
    ];

    /** The sections of the drawer, in this order. */
    public const NAV_GROUPS = ['collection', 'parts', 'manage'];

    /**
     * The version of the app for the service worker (#33): the newest change time of the scripts,
     * styles and the worker itself. A new release changes it, which makes browsers install a new
     * worker and drop what the old one saved.
     */
    public static function appVersion(): string
    {
        static $version = null;
        if ($version === null) {
            $root = dirname(__DIR__) . '/public';
            $files = array_merge(glob("$root/js/*.js") ?: [], glob("$root/css/*.css") ?: [], ["$root/sw.js", "$root/manifest.webmanifest", "$root/offline.html"]);
            $version = (string) max(1, ...array_map(fn (string $f): int => (int) @filemtime($f), $files));
        }
        return $version;
    }

    /** Theme choices of the switch; "system" follows prefers-color-scheme. */
    public const THEMES = ['system', 'light', 'dark'];

    /** How brands are written on the card badge (docs/BRANDING.md: as their owners write them). */
    public const BRAND_LABELS = [
        'lego' => 'LEGO',
        'nanoblock' => 'Nanoblock',
        'blocki' => 'Blocki',
        'cobi' => 'COBI',
        'mouldking' => 'Mould King',
        'custom' => 'Custom',
    ];

    /** @param array<string, string> $cookie */
    /** @param array<string, bool> $sources source name => enabled (SourceChain::enabled), for the choice in advanced mode (#52) */
    public static function index(Library $library, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null, array $sources = []): string
    {
        $mode ??= new Mode('');
        $advanced = $mode->advanced($cookie);
        $sets = $library->list();
        // sold sets are hidden unless the show_sold cookie says otherwise (advanced mode only);
        // rendering that here avoids a flash of sold cards before the script runs
        $showSold = $advanced && ($cookie['show_sold'] ?? '') === '1';
        $nSold = count(array_filter($sets, fn (array $s): bool => $s['sold']));
        return self::render('index', [
            'sets' => $sets,
            'diag' => $sets === [] ? $library->diagnose() : null,
            'showSold' => $showSold,
            'nSold' => $nSold,
            'nVisible' => $showSold ? count($sets) : count($sets) - $nSold,
            'sources' => array_keys(array_filter($sources)),
            // every brand for adding by hand, and the brands of the sets for the filter (#61)
            'brands' => (new Brands($library->dataDir))->all(),
            'setBrands' => array_unique(array_column($sets, 'brand_name', 'brand')),
            'tagGroups' => (new Tags($library))->groups(),
        ], $i18n, $cookie, $assetVersion, 'sets', ['js/app.js'], null, $mode);
    }

    /**
     * A page: templates/<template>.php inside templates/layout.php.
     *
     * @param array<string, mixed> $vars variables for the page template
     * @param array<string, string> $cookie
     * @param list<string> $scripts page scripts after js/chrome.js, relative to public/
     * @param ?Mode $mode simple/advanced mode (#14); the page template gets $advanced
     * @param bool $bare a page without the brand bar, menu and footer (and without chrome.js), for the full-screen viewer
     */
    public static function render(string $template, array $vars, I18n $i18n, array $cookie, string $assetVersion, string $active, array $scripts = [], ?string $title = null, ?Mode $mode = null, bool $bare = false): string
    {
        $mode ??= new Mode('');
        $advanced = $mode->advanced($cookie);
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $t = static fn (string $key, array $args = []): string => $e($i18n->t($key, $args));
        $content = self::include(__DIR__ . "/templates/$template.php", $vars + ['i18n' => $i18n, 'e' => $e, 't' => $t, 'advanced' => $advanced]);
        return self::include(__DIR__ . '/templates/layout.php', [
            'content' => $content,
            'i18n' => $i18n,
            'e' => $e,
            't' => $t,
            'theme' => self::theme($cookie),
            'active' => $active,
            'nav' => self::NAV,
            'scripts' => array_merge(['js/pwa.js'], $bare ? [] : ['js/chrome.js', 'js/match.js'], $scripts),
            'bare' => $bare,
            'appVersion' => self::appVersion(),
            'assetVersion' => $assetVersion,
            'title' => $title,
            'advanced' => $advanced,
            'hasPin' => $mode->hasPin(),
        ]);
    }

    /** The theme from the cookie: system, light or dark. */
    public static function theme(array $cookie): string
    {
        $theme = $cookie['theme'] ?? '';
        return in_array($theme, self::THEMES, true) ? $theme : 'system';
    }

    public static function brandLabel(string $brand): string
    {
        return self::BRAND_LABELS[$brand] ?? ucfirst($brand);
    }

    /** @param array<string, mixed> $vars */
    private static function include(string $file, array $vars): string
    {
        extract($vars);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }
}
