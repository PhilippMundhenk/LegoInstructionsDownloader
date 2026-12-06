<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * Imitates COBI's manuals (#62) with synthetic sets: the catalog /manuals-catalog and
 * /manuals-catalog/page,2 with theme links, the theme pages with links to the manuals (absolute on
 * the simulator, relative, and one on another host that must be ignored), and each manual's PDF and
 * cover below /instructions/<theme>/<manual>/files/assets/. Set 9001 has two versions, 9002 a second
 * edition (9002-s2), 9003's PDF is missing (404). /broken/manuals-catalog answers 500.
 */
final class CobiSim
{
    /** theme path => [manual folder => link text] */
    public const THEMES = [
        'tanks,1' => ['9001-v1-cobi' => '9001 Sample Tank (v.1)', '9001-v2-cobi' => '9001 Sample Tank (v.2)', '9003-cobi' => '9003 Missing Manual'],
        'planes,2' => ['9002-cobi' => '9002 -&nbsp;Sample Plane', '9002-s2-cobi' => '9002/s2 - Sample Plane Gold'],
        'boats,3' => ['9004-cobi' => '9004 Sample Boat'],
    ];

    /** @return array{0: int, 1: string, 2: string}|null null: not a COBI path */
    public function handle(string $path, string $base): ?array
    {
        if ($path === '/broken/manuals-catalog') {
            return [500, 'text/plain', 'simulated failure'];
        }
        if (preg_match('#^/manuals-catalog(?:/page,([0-9]+))?$#', $path, $m)) {
            $page = (int) ($m[1] ?? 1);
            $themes = match ($page) {
                1 => ['tanks,1', 'planes,2'],
                2 => ['planes,2', 'boats,3'],
                default => ['tanks,1'],
            };
            $html = '<ul>' . implode('', array_map(fn (string $t): string => "<li><a href=\"/manuals-catalog/$t\">$t</a></li>", $themes)) . '</ul><a href="/manuals-catalog/page,2">2</a>';
            return [200, 'text/html; charset=utf-8', "<html><body>$html</body></html>"];
        }
        if (preg_match('#^/manuals-catalog/([a-z0-9-]+,[0-9]+)$#', $path, $m) && isset(self::THEMES[$m[1]])) {
            $theme = explode(',', $m[1])[0];
            $html = '<ul>';
            $n = 0;
            foreach (self::THEMES[$m[1]] as $folder => $text) {
                // the first link of a theme is relative, as some on the real pages are
                $href = ($n++ === 0 ? '' : $base) . "/instructions/$theme/$folder/";
                $html .= "<li><a title=\"x\" href=\"$href\" target=\"_blank\">$text</a></li>";
            }
            $html .= '<li><a href="https://elsewhere.example/instructions/x/9001-cobi/">9001 Elsewhere</a></li><li><a href="' . $base . '/instructions/x/no-number/">Catalogue</a></li></ul>';
            return [200, 'text/html; charset=utf-8', "<html><body>$html</body></html>"];
        }
        if (preg_match('#^/instructions/([a-z0-9-]+)/([a-z0-9-]+)/files/assets/(common/downloads/publication\.pdf|cover300\.jpg)$#', $path, $m)) {
            if ($m[2] === '9003-cobi' || !$this->exists($m[1], $m[2])) {
                return [404, 'text/plain', 'not found'];
            }
            return str_ends_with($m[3], '.pdf')
                ? [200, 'application/pdf', Simulator::pdf("COBI {$m[2]}", 2)]
                : [200, 'image/jpeg', Simulator::picture("{$m[2]}.jpg", true)];
        }
        return null;
    }

    private function exists(string $theme, string $folder): bool
    {
        foreach (self::THEMES as $path => $manuals) {
            if (explode(',', $path)[0] === $theme && isset($manuals[$folder])) {
                return true;
            }
        }
        return false;
    }
}
