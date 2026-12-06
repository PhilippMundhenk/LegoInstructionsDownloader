<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the tags page (src/templates/tags.php): tag groups, their values and how many sets use them (#20). */
final class TagsPage
{
    /** Keys public/js/tags.js uses; they go into the page's own JSON (#tags-i18n). */
    public const JS_KEYS = ['tags.confirm_group', 'tags.confirm_value', 'tags.rename_prompt', 'status.network_error'];

    /** @param array<string, string> $cookie */
    public static function render(Library $library, I18n $i18n, array $cookie, string $assetVersion, ?Mode $mode = null): string
    {
        $used = [];
        foreach ($library->list() as $set) {
            foreach ($set['tags'] as $group => $value) {
                $used[$group][$value] = ($used[$group][$value] ?? 0) + 1;
            }
        }
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        return Page::render('tags', [
            'groups' => (new Tags($library))->groups(),
            'used' => $used,
            'strings' => $strings,
        ], $i18n, $cookie, $assetVersion, 'tags', ['js/tags.js'], $i18n->t('tags.title'), $mode);
    }
}
