<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * Imitates the sources of the tests, all on one host under different paths:
 *  - lego.com's building instructions pages and asset CDN: the page carries the name in the embedded
 *    JSON (after badge names) and in og:title, the instruction PDFs with their thumbnails, and the
 *    pictures inside a srcset;
 *  - archive.org's advanced search, metadata and download endpoints;
 *  - brickinstructions.com's set pages and page scans (JPEG).
 * Sets come from sets.json; per set an index status, an og:title-only page, missing files, an
 * archive item and scans can be simulated (see the keys there). Unknown sets get a 404.
 */
final class Simulator
{
    /** A 1x1 PNG, served for every picture and thumbnail (browsers sniff the type). */
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** A 1x1 JPEG for the page scans. */
    public const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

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
        if ($path === '/advancedsearch.php') {
            return $this->archiveSearch($uri);
        }
        if (preg_match('#^/metadata/([\w.-]+)$#', $path, $m)) {
            return $this->archiveMetadata($m[1]);
        }
        if (preg_match('#^/download/([\w.-]+)/(.+)$#', $path, $m)) {
            return $this->archiveDownload($m[1], rawurldecode($m[2]));
        }
        if (preg_match('#^/lego_instructions/set/([0-9]+)$#', $path, $m)) {
            return $this->scanPage($m[1], $base);
        }
        if (preg_match('#^/instructions/\d{5}/([0-9]+)/(\d{3})\.jpg$#', $path, $m)) {
            return $this->scan($m[1], (int) $m[2]);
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
        if (!is_array($set) || !empty($set['no_lego'])) {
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

    /** @return array{0: int, 1: string, 2: string} the items whose set lists the searched number */
    private function archiveSearch(string $uri): array
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $number = preg_match('/title:\((\d+)\)/', (string) ($query['q'] ?? ''), $m) ? $m[1] : '';
        $docs = [];
        foreach ($this->sets as $set) {
            $item = is_array($set) ? ($set['archive'] ?? null) : null;
            if (!is_array($item)) {
                continue;
            }
            if (!in_array($number, $item['matches'], true)) {
                continue;
            }
            if (isset($item['search_status'])) {
                return [(int) $item['search_status'], 'text/plain', 'simulated failure'];
            }
            $docs[] = ['identifier' => $item['identifier'], 'title' => $item['title']];
        }
        return [200, 'application/json', (string) json_encode(['response' => ['numFound' => count($docs), 'docs' => $docs]])];
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function archiveMetadata(string $identifier): array
    {
        $item = $this->archiveItem($identifier);
        if ($item === null) {
            return [404, 'application/json', '{}'];
        }
        if (isset($item['metadata_status'])) {
            return [(int) $item['metadata_status'], 'text/plain', 'simulated failure'];
        }
        if (!empty($item['not_json'])) {
            return [200, 'text/html', '<html>maintenance</html>'];
        }
        return [200, 'application/json', (string) json_encode(['metadata' => ['identifier' => $identifier, 'title' => $item['title']], 'files' => $item['files']])];
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function archiveDownload(string $identifier, string $file): array
    {
        $item = $this->archiveItem($identifier);
        $listed = $item !== null && in_array($file, array_column($item['files'], 'name'), true);
        if (!$listed || in_array($file, $item['missing'] ?? [], true)) {
            return [404, 'text/plain', 'not found'];
        }
        if (str_ends_with($file, '.pdf')) {
            return [200, 'application/pdf', "%PDF-1.4\n% simulated archive item $identifier\n%%EOF\n"];
        }
        return [200, 'image/jpeg', (string) base64_decode(self::JPEG)];
    }

    /** @return ?array<string, mixed> */
    private function archiveItem(string $identifier): ?array
    {
        foreach ($this->sets as $set) {
            if (is_array($set) && is_array($set['archive'] ?? null) && $set['archive']['identifier'] === $identifier) {
                return $set['archive'];
            }
        }
        return null;
    }

    /** @return array{0: int, 1: string, 2: string} a brickinstructions.com page that lists the scans */
    private function scanPage(string $number, string $base): array
    {
        $scans = $this->sets[$number]['scans'] ?? null;
        if (!is_array($scans)) {
            return [404, 'text/html', '<html><body>not found</body></html>'];
        }
        if (isset($scans['page_status'])) {
            return [(int) $scans['page_status'], 'text/html', 'simulated failure'];
        }
        $bucket = sprintf('%05d', intdiv((int) $number, 1000) * 1000);
        $title = "LEGO Instructions for set $number {$scans['title']}, {$scans['theme']} - Sub Theme";
        $html = "<html><head><title>" . htmlspecialchars($title) . "</title></head><body>\n";
        for ($page = 1; $page <= (int) $scans['pages']; $page++) {
            $html .= sprintf("<a href=\"%s/instructions/%s/%s/%03d.jpg\"><img src=\"/instructions/%s/%s/%03d.jpg\"></a>\n", $base, $bucket, $number, $page, $bucket, $number, $page);
        }
        return [200, 'text/html; charset=utf-8', $html . '</body></html>'];
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function scan(string $number, int $page): array
    {
        $scans = $this->sets[$number]['scans'] ?? null;
        if (!is_array($scans) || $page < 1 || $page > (int) $scans['pages'] || in_array($page, $scans['missing'] ?? [], true)) {
            return [404, 'text/plain', 'not found'];
        }
        if (!empty($scans['not_jpeg'])) {
            return [200, 'image/jpeg', (string) base64_decode(self::PNG)];
        }
        return [200, 'image/jpeg', (string) base64_decode(self::JPEG)];
    }
}
