<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * Imitates LDraw for the 3D models (#42), with tiny synthetic parts (boxes, not real LDraw parts):
 *  - the OMR list /omr/sets?page=N (two pages of table rows, then an empty one), the set pages
 *    /omr/sets/<id> that name their model (`downloadModel`), and /webgl/omr/<model> with the packed
 *    model and a colour table as data: URLs. 10001-1 and 6080-1 have models; 10002-1's page names
 *    none; 10014-1's model fails with HTTP 500; 10013-1 is listed with no model.
 *  - the parts library /library/updates/complete.zip (a zip made here, stored entries), and below
 *    /broken/ a file that is not a zip.
 */
final class LdrawSim
{
    /** OMR set id => [number, name, model id (null: the page names none), models count]; by list page. */
    public const PAGES = [
        1 => [501 => ['10001-1', 'Sample Propeller Plane', 901, 1], 502 => ['6080-1', 'Old Castle', 902, 1], 503 => ['10002-1', 'Tiny Car', null, 1]],
        2 => [504 => ['10013-1', 'Moon Rover', null, 0], 505 => ['10014-1', 'Forest Cabin', 905, 1]],
    ];

    public const COLOURS = "0 LDraw colour table (synthetic, for tests)\n"
        . "0 !COLOUR Black CODE 0 VALUE #1B2A34 EDGE #808080\n"
        . "0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333\n"
        . "0 !COLOUR Red CODE 4 VALUE #B40000 EDGE #333333\n"
        . "0 !COLOUR Yellow CODE 14 VALUE #FAC80A EDGE #333333\n"
        . "0 !COLOUR Main_Colour CODE 16 VALUE #FFFF80 EDGE #333333\n"
        . "0 !COLOUR Edge_Colour CODE 24 VALUE #7F7F7F EDGE #333333\n";

    /** @return array{0: int, 1: string, 2: string, 3?: array<string, string>}|null null: not an LDraw path */
    public function handle(string $path, string $uri, string $base): ?array
    {
        if ($path === '/omr/sets') {
            parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
            return [200, 'text/html; charset=utf-8', $this->listPage((int) ($query['page'] ?? 1), $base)];
        }
        if (preg_match('#^/omr/sets/([0-9]+)$#', $path, $m)) {
            return $this->setPage((int) $m[1]);
        }
        if (preg_match('#^/webgl/omr/([0-9]+)$#', $path, $m)) {
            return $this->webgl((int) $m[1]);
        }
        if ($path === '/library/updates/complete.zip') {
            return [200, 'application/zip', self::zip(self::library())];
        }
        if ($path === '/broken/library/updates/complete.zip') {
            return [200, 'application/zip', 'this is not a zip file'];
        }
        return null;
    }

    /** The synthetic parts library: name in the zip => content. @return array<string, string> */
    public static function library(): array
    {
        $part = static fn (string $title, string $body): string => "0 $title (synthetic)\n0 Name: x.dat\n0 !LDRAW_ORG Part\n0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt\n$body";
        $studs = static function (array $xs, array $zs): string {
            $out = '';
            foreach ($xs as $x) {
                foreach ($zs as $z) {
                    $out .= "1 16 $x 0 $z 1 0 0 0 1 0 0 0 1 stud.dat\n";
                }
            }
            return $out;
        };
        return [
            'ldraw/LDConfig.ldr' => self::COLOURS,
            'ldraw/CAreadme.txt' => "Synthetic test library\n",
            // a unit box from -1 to 1 on every axis
            'ldraw/p/sbox.dat' => "0 Box (synthetic)\n0 !LDRAW_ORG Primitive\n"
                . "4 16 -1 -1 -1 1 -1 -1 1 -1 1 -1 -1 1\n4 16 -1 1 1 1 1 1 1 1 -1 -1 1 -1\n"
                . "4 16 -1 -1 1 1 -1 1 1 1 1 -1 1 1\n4 16 -1 1 -1 1 1 -1 1 -1 -1 -1 -1 -1\n"
                . "4 16 1 -1 -1 1 1 -1 1 1 1 1 -1 1\n4 16 -1 -1 1 -1 1 1 -1 1 -1 -1 -1 -1\n"
                . "2 24 -1 -1 -1 1 -1 -1\n2 24 -1 -1 1 1 -1 1\n2 24 -1 1 -1 1 1 -1\n2 24 -1 1 1 1 1 1\n",
            'ldraw/p/stud.dat' => "0 Stud (synthetic)\n0 !LDRAW_ORG Primitive\n1 16 0 -2 0 6 0 0 0 2 0 0 0 6 sbox.dat\n",
            'ldraw/parts/s/3001s01.dat' => "0 ~Brick 2 x 4 body (synthetic)\n0 !LDRAW_ORG Subpart\n1 16 0 12 0 40 0 0 0 12 0 0 0 20 sbox.dat\n",
            'ldraw/parts/3001.dat' => $part('Brick 2 x 4', "1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\3001s01.dat\n" . $studs([-30, -10, 10, 30], [-10, 10])),
            'ldraw/parts/3003.dat' => $part('Brick 2 x 2', "1 16 0 12 0 20 0 0 0 12 0 0 0 20 sbox.dat\n" . $studs([-10, 10], [-10, 10])),
        ];
    }

    /** A model as OMR's 3D view gets it: the model files, then every part it uses. */
    public static function packedModel(string $number, int $bricks): string
    {
        $main = "0 FILE $number - main.ldr\n0 $number (synthetic)\n0 Name: $number - main.ldr\n0 Author: Sample Author\n0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt\n";
        for ($i = 0; $i < $bricks; $i++) {
            $main .= ($i > 0 ? "0 STEP\n" : '') . sprintf("1 %d 0 %d 0 1 0 0 0 1 0 0 0 1 %s\n", [4, 1, 14][$i % 3], -24 * $i, $i % 2 === 0 ? '3001.dat' : '3003.dat');
        }
        $out = $main;
        foreach (self::library() as $name => $text) {
            if (str_ends_with($name, '.dat')) {
                $out .= '0 FILE ' . str_replace('/', '\\', (string) preg_replace('#^ldraw/(parts|p)/#', '', $name)) . "\n" . $text;
            }
        }
        return $out;
    }

    /** A zip with stored (uncompressed) entries. @param array<string, string> $files */
    public static function zip(array $files): string
    {
        $data = '';
        $directory = '';
        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $size = strlen($content);
            $header = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0);
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0100644 << 16, strlen($data)) . $name;
            $data .= $header . $name . $content;
        }
        return $data . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($directory), strlen($data), 0);
    }

    private function listPage(int $page, string $base): string
    {
        $html = '<html><body><table><thead><tr><th>Number</th></tr></thead><tbody>';
        foreach (self::PAGES[$page] ?? [] as $id => [$number, $name, , $models]) {
            $cell = static fn (string $column, string $value): string => "<td wire:key=\"t.table.record.$id.column.$column\" class=\"fi-ta-cell\"><a href=\"$base/omr/sets/$id\" class=\"fi-ta-col\"><div class=\"fi-ta-text\">" . htmlspecialchars($value) . '</div></a></td>';
            $html .= "<tr wire:key=\"t.table.records.$id\">" . $cell('number', $number) . $cell('name', $name) . $cell('year', '1999') . $cell('models_count', (string) $models) . '</tr>';
        }
        return $html . '</tbody></table></body></html>';
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function setPage(int $id): array
    {
        foreach (self::PAGES as $rows) {
            if (isset($rows[$id])) {
                $model = $rows[$id][2];
                $button = $model === null ? '' : "<button wire:click=\"mountAction('downloadModel', JSON.parse('{\\u0022model\\u0022:$model}'), JSON.parse('{\\u0022recordKey\\u0022:\\u0022$model\\u0022}'))\">Download</button>";
                return [200, 'text/html; charset=utf-8', "<html><body><h1>{$rows[$id][0]} - {$rows[$id][1]}</h1>$button</body></html>"];
            }
        }
        return [404, 'text/html', 'not found'];
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function webgl(int $model): array
    {
        $url = static fn (string $text): string => 'data:text/plain;base64,' . base64_encode($text);
        return match ($model) {
            901 => [200, 'application/json', (string) json_encode(['10001-1.mpd' => $url(self::packedModel('10001', 2)), 'ldconfig.ldr' => $url(self::COLOURS)])],
            902 => [200, 'application/json', (string) json_encode(['6080-1.mpd' => $url(self::packedModel('6080', 4)), 'ldconfig.ldr' => $url(self::COLOURS)])],
            905 => [500, 'text/plain', 'simulated failure'],
            default => [404, 'text/plain', 'not found'],
        };
    }
}
