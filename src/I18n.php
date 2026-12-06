<?php

declare(strict_types=1);

namespace Studstash;

/** UI strings in six languages (src/i18n/<locale>.json); English is the source and fallback. */
final class I18n
{
    /** Shown in the switcher in this order. */
    public const LOCALES = [
        'en' => 'English',
        'de' => 'Deutsch',
        'es' => 'Español',
        'fr' => 'Français',
        'hi' => 'हिन्दी',
        'zh' => '中文',
    ];

    /** Keys the browser script uses. */
    public const JS_KEYS = [
        'rename.save', 'rename.cancel', 'rename.label', 'rename.failed', 'rename.success',
        'delete.confirm', 'delete.success', 'delete.failed',
        'menu.mark_sold', 'menu.mark_unsold', 'card.sold_badge', 'card.sold_on',
        'filter.sold_count', 'sold.success', 'unsold.success', 'sold.failed',
        'status.network_error',
        'add.cancel', 'add.close', 'add.looking_up', 'add.looking_up_n', 'add.done', 'add.added', 'add.no_instructions',
        'add.error.empty', 'add.error.invalid', 'add.error.not_found', 'add.error.partial', 'add.error.failed', 'add.error.network',
        'add.choose', 'add.pieces', 'add.owned', 'add.already',
        'pin.wrong', 'mode.failed',
        'add.error.source', 'add.another_copy', 'add.copy_added',
        'count.set', 'count.sets', 'pwa.offline', 'pwa.updated',
    ];

    /** @var array<string, array<string, string>> */
    private array $catalogs = [];

    public function __construct(public readonly string $locale, private readonly string $dir = __DIR__ . '/i18n')
    {
    }

    /**
     * The active locale: ?lang=, then the lang cookie, then Accept-Language, then English.
     *
     * @return array{0: string, 1: bool} locale and whether to store it in the cookie
     */
    public static function resolve(array $get, array $cookie, string $acceptLanguage): array
    {
        $lang = $get['lang'] ?? null;
        if (is_string($lang) && isset(self::LOCALES[$lang])) {
            return [$lang, true];
        }
        $lang = $cookie['lang'] ?? null;
        if (is_string($lang) && isset(self::LOCALES[$lang])) {
            return [$lang, false];
        }
        return [self::negotiate($acceptLanguage), false];
    }

    /** The supported locale with the highest q in an Accept-Language header, by primary subtag. */
    public static function negotiate(string $header): string
    {
        $best = 'en';
        $bestQ = -1.0;
        foreach (explode(',', $header) as $part) {
            $bits = explode(';', trim($part));
            $primary = strtolower(explode('-', trim($bits[0]))[0]);
            $q = 1.0;
            foreach (array_slice($bits, 1) as $param) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/', $param, $m)) {
                    $q = (float) $m[1];
                }
            }
            if (isset(self::LOCALES[$primary]) && $q > $bestQ) {
                $best = $primary;
                $bestQ = $q;
            }
        }
        return $best;
    }

    /** @return array<string, string> */
    public function catalog(string $locale): array
    {
        if (!isset($this->catalogs[$locale])) {
            $data = is_file("{$this->dir}/$locale.json") ? json_decode((string) file_get_contents("{$this->dir}/$locale.json"), true) : null;
            $this->catalogs[$locale] = is_array($data) ? $data : [];
        }
        return $this->catalogs[$locale];
    }

    /** Translates a key; %s and %d are filled from $args. Missing keys fall back to English, then the key. */
    public function t(string $key, array $args = []): string
    {
        $text = $this->catalog($this->locale)[$key] ?? $this->catalog('en')[$key] ?? $key;
        return $args === [] ? $text : vsprintf($text, $args);
    }

    /** @return array<string, string> */
    public function jsStrings(): array
    {
        $out = [];
        foreach (self::JS_KEYS as $key) {
            $out[$key] = $this->t($key);
        }
        return $out;
    }
}
