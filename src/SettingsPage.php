<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the settings page (src/templates/settings.php): every key of config.json with its value (#90). */
final class SettingsPage
{
    /** Keys public/js/settings.js uses; they go into the page's own JSON (#settings-i18n). */
    public const JS_KEYS = ['settings.saved', 'pin.wrong', 'settings.pin_format', 'status.network_error'];

    /** @param array<string, string> $cookie */
    public static function render(Config $config, I18n $i18n, array $cookie, string $assetVersion, Mode $mode): string
    {
        $rows = [];
        foreach (Config::DEFAULTS as $section => $keys) {
            foreach ($keys as $key => $default) {
                if ("$section.$key" === 'admin.pin') {
                    continue;
                }
                $rows[$section][$key] = [
                    'value' => $config->get($section, $key),
                    'type' => get_debug_type($default),
                    'environment' => $config->overridden($section, $key),
                    'locked' => in_array("$section.$key", SettingsApi::LOCKED, true),
                ];
            }
        }
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            $strings[$key] = $i18n->t($key);
        }
        return Page::render('settings', [
            'rows' => $rows,
            'hasPin' => $mode->hasPin(),
            'pinFromEnv' => $config->overridden('admin', 'pin'),
            'strings' => $strings,
        ], $i18n, $cookie, $assetVersion, 'settings', ['js/settings.js'], $i18n->t('settings.title'), $mode);
    }
}
