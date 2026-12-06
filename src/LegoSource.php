<?php

declare(strict_types=1);

namespace Studstash;

/**
 * lego.com's building instructions page. The page embeds the asset URLs and the set's name; the
 * patterns below pin what the page looked like when each broke (see tests/php/LegoSourceTest.php).
 * The base URL points at tools/source-sim in tests.
 */
final class LegoSource implements Source
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl = 'https://www.lego.com',
        private readonly string $locale = 'de-de',
    ) {
    }

    public function name(): string
    {
        return 'lego.com';
    }

    public function lookup(SetId $id): SourceResult
    {
        if ($id->brand !== 'lego') {
            throw new SourceException('lego.com only has LEGO sets');
        }
        $url = "{$this->baseUrl}/{$this->locale}/service/building-instructions/" . rawurlencode($id->baseNumber());
        $response = $this->http->get($url);
        if ($response['status'] !== 200 || $response['body'] === '') {
            $why = $response['error'] !== '' ? $response['error'] : 'HTTP ' . $response['status'];
            throw new SourceException("failed to fetch instruction index $url ($why)");
        }
        $assets = self::parseAssets($response['body'], $this->baseUrl);
        return new SourceResult(
            self::parseName($response['body'], $id->baseNumber()),
            $url,
            $assets,
            $this->name(),
            array_values(array_filter($assets, fn (string $u): bool => str_contains($u, '/product.img.pri/'))),
        );
    }

    /** @return list<string> building instructions with thumbnails, then product pictures */
    public static function parseAssets(string $html, string $baseUrl): array
    {
        $base = preg_quote(rtrim($baseUrl, '/'), '#');
        // building instructions: a strict, long-stable pattern
        preg_match_all('#' . $base . '/cdn/product-assets/product\.bi\.core\.\w{3}/\d{7}\.\w{3}#', $html, $bi);
        // pictures sit in srcset="url1?q=… 1x, url2?q=… 2x", so stop at ? & space , or quote
        preg_match_all('#' . $base . '/cdn/product-assets/product\.img\.pri/[^"?\s,&]+#', $html, $img);
        $bi = array_values(array_unique($bi[0]));
        $img = array_values(array_unique($img[0]));
        sort($bi);
        sort($img);
        return array_merge($bi, $img);
    }

    /**
     * The set's name sits next to "setNumber":"<number>" in the embedded JSON; anchoring on it
     * skips badge and category names such as "Neu" or "SMART Play". og:title is the fallback.
     */
    public static function parseName(string $html, string $number): ?string
    {
        if (preg_match('/"name":"((?:[^"\\\\]|\\\\.)+)","setNumber":"' . preg_quote($number, '/') . '"/', $html, $m)) {
            $decoded = json_decode('"' . $m[1] . '"');
            $name = Meta::clean(is_string($decoded) ? $decoded : $m[1]);
            if ($name !== '') {
                return $name;
            }
        }
        if (preg_match('/<meta property="og:title" content="([^"]+)"/', $html, $m)) {
            $name = Meta::clean(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            return $name !== '' ? $name : null;
        }
        return null;
    }
}
