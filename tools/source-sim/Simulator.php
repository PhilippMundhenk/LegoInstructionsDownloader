<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * Imitates lego.com's building instructions pages and asset CDN for the tests: the page carries the
 * name in the embedded JSON (after badge names) and in og:title, the instruction PDFs with their
 * thumbnails, and the pictures inside a srcset. Sets come from sets.json; per set an index status,
 * an og:title-only page and missing files can be simulated. Unknown sets get a 404.
 */
final class Simulator
{
    /** A 1x1 PNG, served for every picture and thumbnail (browsers sniff the type). */
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @var array<string, array<string, mixed>> */
    private array $sets;

    public function __construct(string $setsFile)
    {
        $this->sets = (array) json_decode((string) file_get_contents($setsFile), true);
    }

    /** @return array{0: int, 1: string, 2: string} status, content type and body */
    public function handle(string $method, string $uri, string $base): array
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        if ($method !== 'GET' && $method !== 'HEAD') {
            return [405, 'text/plain', 'method not allowed'];
        }
        if (preg_match('#^/[a-z]{2}-[a-z]{2}/service/building-instructions/([0-9]+)$#', $path, $m)) {
            return $this->page($m[1], $base);
        }
        if (preg_match('#^/cdn/product-assets/product\.(?:bi\.core\.\w{3}|img\.pri)/([\w.-]+)$#', $path, $m)) {
            return $this->asset($m[1]);
        }
        return [404, 'text/plain', 'not found'];
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function page(string $number, string $base): array
    {
        $set = $this->sets[$number] ?? null;
        if (!is_array($set)) {
            return [404, 'text/html', '<html><body>Page not found</body></html>'];
        }
        if (isset($set['index_status'])) {
            return [(int) $set['index_status'], 'text/html', 'simulated failure'];
        }
        $name = (string) $set['name'];
        $props = [['name' => 'Neu', '__typename' => 'Badge'], ['name' => 'SMART Play', '__typename' => 'Category']];
        if (empty($set['og_only'])) {
            $props[] = ['name' => $name, 'setNumber' => $number, '__typename' => 'Product'];
        }
        $json = json_encode(['props' => $props]);
        $html = '<!doctype html><html><head><meta property="og:title" content="' . htmlspecialchars($name) . '">'
            . "<title>LEGO $number</title></head><body>\n<script type=\"application/json\">$json</script>\n";
        foreach ($set['instructions'] as $bi) {
            $html .= "<a href=\"$base/cdn/product-assets/product.bi.core.pdf/$bi.pdf\">PDF</a>\n"
                . "<img src=\"$base/cdn/product-assets/product.bi.core.png/$bi.png\">\n";
        }
        foreach ($set['images'] as $img) {
            $url = "$base/cdn/product-assets/product.img.pri/$img";
            $html .= "<img srcset=\"$url?q=80 1x, $url?q=80&amp;w=800 2x\" src=\"$url?q=90&w=400\">\n";
        }
        return [200, 'text/html; charset=utf-8', $html . '</body></html>'];
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function asset(string $file): array
    {
        foreach ($this->sets as $set) {
            if (is_array($set) && in_array($file, $set['missing'] ?? [], true)) {
                return [404, 'text/plain', 'not found'];
            }
        }
        if (str_ends_with($file, '.pdf')) {
            return [200, 'application/pdf', "%PDF-1.4\n% simulated instructions $file\n%%EOF\n"];
        }
        return [200, str_ends_with($file, '.png') ? 'image/png' : 'image/jpeg', (string) base64_decode(self::PNG)];
    }
}
