<?php

declare(strict_types=1);

namespace Studstash;

/** Renders the settings page (src/templates/settings.php): every key of config.json with its value (#90). */
final class SettingsPage
{
    /** Keys public/js/settings.js uses; they go into the page's own JSON (#settings-i18n). */
    public const JS_KEYS = ['settings.saved', 'pin.wrong', 'settings.pin_format', 'status.network_error', 'settings.key_saved', 'settings.key_none'];

    /**
     * Keys whose value is a secret (#144): the page never shows it again, only its last four
     * characters; the field starts empty and a new value replaces the old one.
     */
    public const SECRETS = Secrets::KEYS;

    /** The last four characters of a secret, or '' when none is set. */
    public static function tail(string $secret): string
    {
        return Secrets::tail($secret);
    }

    /** @param array<string, string> $cookie */
    public static function render(Config $config, I18n $i18n, array $cookie, string $assetVersion, Mode $mode): string
    {
        $rows = [];
        foreach (Config::DEFAULTS as $section => $keys) {
            foreach ($keys as $key => $default) {
                if ("$section.$key" === 'admin.pin') {
                    continue;
                }
                $secret = Secrets::isSecret($section, $key);
                $value = $config->get($section, $key);
                $rows[$section][$key] = [
                    'value' => $secret ? self::tail((string) $value) : (is_array($value) ? implode(', ', $value) : $value),
                    'secret' => $secret,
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
