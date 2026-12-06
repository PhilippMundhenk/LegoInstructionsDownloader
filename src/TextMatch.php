<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The one text matcher of every search box (#134): a text matches when it contains every word of
 * the query, in any order, ignoring case and accents ("legs black" finds "Black Legs", "hufte"
 * finds "Hüfte"). Words may be partial ("tors" finds "torso"). public/js/match.js does the same in
 * the browser; tests/php/TextMatchTest.php and tests/e2e/search.spec.js keep them in line.
 */
final class TextMatch
{
    /** Letters that do not decompose into a base letter and a mark. */
    private const FOLD = [
        'ß' => 'ss', 'ø' => 'o', 'æ' => 'ae', 'œ' => 'oe', 'ł' => 'l', 'đ' => 'd', 'ð' => 'd', 'þ' => 'th', 'ı' => 'i',
    ];

    /** Lower case, accents removed, white space collapsed. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, self::FOLD);
        // precomposed letters by table (no ext-intl needed), then loose combining marks of decomposed input
        $text = preg_replace('/\p{Mn}+/u', '', strtr($text, self::LATIN)) ?? $text;
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** @return list<string> the normalised words of a query */
    public static function words(string $query): array
    {
        $query = self::normalize($query);
        return $query === '' ? [] : explode(' ', $query);
    }

    /** True when $text holds every word of $query; an empty query matches everything. */
    public static function matches(string $text, string $query): bool
    {
        return self::matchesWords(self::normalize($text), self::words($query));
    }

    /**
     * @param string $normalized text already passed through normalize()
     * @param list<string> $words from words()
     */
    public static function matchesWords(string $normalized, array $words): bool
    {
        foreach ($words as $word) {
            if (!str_contains($normalized, $word)) {
                return false;
            }
        }
        return true;
    }

    /** The accented letters of the European languages (the browser side folds with Unicode NFD). */
    private const LATIN = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e',
        'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ö' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'š' => 's', 'ž' => 'z', 'č' => 'c', 'ě' => 'e', 'ř' => 'r', 'ő' => 'o', 'ű' => 'u', 'ą' => 'a', 'ę' => 'e', 'ś' => 's',
        'ź' => 'z', 'ż' => 'z', 'ń' => 'n', 'ć' => 'c', 'ğ' => 'g', 'ş' => 's', 'ā' => 'a', 'ē' => 'e', 'ī' => 'i', 'ō' => 'o', 'ū' => 'u',
    ];
}
