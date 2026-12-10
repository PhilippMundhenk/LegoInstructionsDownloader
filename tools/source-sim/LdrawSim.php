<?php

declare(strict_types=1);

namespace Studstash\SourceSim;

/**
 * Imitates LDraw's parts library for the 3D models (#42), with tiny synthetic parts (boxes, not real
 * LDraw parts): /library/updates/complete.zip (a zip made here, stored entries), and below /broken/
 * a file that is not a zip. The LDraw OMR is not imitated: Studstash never fetches from it (#203);
 * its models are imported by hand, and the tests use hand-written files (tests/fixtures/omr/).
 */
final class LdrawSim
{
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
}
