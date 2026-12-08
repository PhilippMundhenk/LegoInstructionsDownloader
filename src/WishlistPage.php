<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the wishlist (src/templates/wishlist.php) and its read-only share page (templates/wishlist-share.php) (#27). */
final class WishlistPage
{
    /** Keys public/js/wishlist.js uses; they go into the page's own JSON (#wishlist-i18n). */
    public const JS_KEYS = [
        'wishlist.no_number', 'wishlist.no_name', 'wishlist.rename_prompt', 'wishlist.confirm_delete_list', 'wishlist.adding', 'wishlist.failed', 'wishlist.confirm_remove', 'wishlist.working', 'status.network_error',
    ];

    /** @param array<string, string> $cookie */
    public static function render(Wishlist $wishlist, Library $library, VariantCatalog $catalog, Queue $queue, I18n $i18n, array $cookie, string $assetVersion, Mode $mode): string
    {
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        $items = $wishlist->items($library, $catalog, $queue);
        $lists = self::lists($wishlist, $i18n);
        return Page::render('wishlist', [
            'items' => $items,
            'lists' => $lists,
            'current' => $wishlist->list,
            'label' => $lists[array_search($wishlist->list, array_column($lists, 'slug'), true)]['label'],
            'busy' => in_array('downloading', array_column($items, 'state'), true),
            'strings' => $strings,
            'assetVersion' => $assetVersion,
        ], $i18n, $cookie, $assetVersion, 'wishlist', ['js/wishlist.js'], $i18n->t('wishlist.title'), $mode);
    }

    /**
     * The lists with the name to show: the first list has no name of its own until somebody gives it one.
     *
     * @return list<array{slug: string, name: string, created: string, count: int, label: string}>
     */
    private static function lists(Wishlist $wishlist, I18n $i18n): array
    {
        return array_map(fn (array $l): array => $l + ['label' => $l['name'] !== '' ? $l['name'] : $i18n->t('wishlist.default_name')], $wishlist->lists());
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
        $label = self::lists($wishlist, $i18n);
        $label = $label[array_search($wishlist->list, array_column($label, 'slug'), true)]['label'];
        return Page::render('wishlist-share', ['items' => $items, 'label' => $label, 'assetVersion' => $assetVersion, 'date' => gmdate('Y-m-d')], $i18n, $cookie, $assetVersion, 'sets', [], $label, null, true);
    }
}
