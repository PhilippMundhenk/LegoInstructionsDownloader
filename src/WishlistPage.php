<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the wishlist (src/templates/wishlist.php) and its read-only share page (templates/wishlist-share.php) (#27). */
final class WishlistPage
{
    /** Keys public/js/wishlist.js uses; they go into the page's own JSON (#wishlist-i18n). */
    public const JS_KEYS = [
        'wishlist.no_number', 'wishlist.adding', 'wishlist.failed', 'wishlist.confirm_remove', 'wishlist.working', 'status.network_error',
    ];

    /** @param array<string, string> $cookie */
    public static function render(Wishlist $wishlist, Library $library, VariantCatalog $catalog, Queue $queue, I18n $i18n, array $cookie, string $assetVersion, Mode $mode): string
    {
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        $items = $wishlist->items($library, $catalog, $queue);
        return Page::render('wishlist', [
            'items' => $items,
            'busy' => in_array('downloading', array_column($items, 'state'), true),
            'strings' => $strings,
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'wishlist', ['js/wishlist.js'], $i18n->t('wishlist.title'), $mode);
    }

    /**
     * The page to hand around or print: wanted sets only, no buttons, no navigation. Sets that arrived
     * already are not on it.
     *
     * @param array<string, string> $cookie
     */
    public static function renderShare(Wishlist $wishlist, Library $library, VariantCatalog $catalog, Queue $queue, I18n $i18n, array $cookie, string $assetVersion): string
    {
        $items = array_values(array_filter($wishlist->items($library, $catalog, $queue), fn (array $i): bool => $i['state'] !== 'owned'));
        return Page::render('wishlist-share', ['items' => $items, 'assetVersion' => $assetVersion, 'date' => gmdate('Y-m-d')], $i18n, $cookie, $assetVersion, 'sets', [], $i18n->t('wishlist.share_title'), null, true);
    }
}
