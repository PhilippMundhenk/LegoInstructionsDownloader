<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\LdrawPacker;

final class LdrawPackerTest extends TestCase
{
    public function testKeysAsTheLoaderUsesThem(): void
    {
        $this->assertSame('3001.dat', LdrawPacker::key(' 3001.DAT '));
        $this->assertSame('parts/s/3001s01.dat', LdrawPacker::key('s\\3001s01.dat'));
        $this->assertSame('p/48/ring2.dat', LdrawPacker::key('48\\ring2.dat'));
        $this->assertSame('8/stud.dat', LdrawPacker::key('8\\stud.dat'));
        $this->assertSame('my model - part.ldr', LdrawPacker::key('My Model - Part.ldr'));
    }

    public function testReferencesKeepTheOrderAndSpacesInNames(): void
    {
        $text = "0 Comment 1 2 3\r\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n"
            . "  1 16 1.5 -2 3e1 1 0 0 0 1 0 0 0 1 Sub Model.ldr  \n"
            . "1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.DAT\n"
            . "1 4 0 0 0 1 0 0 0 1 too-short.dat\n"
            . "2 24 0 0 0 1 1 1\n";
        $this->assertSame(['3001.dat', 'sub model.ldr'], LdrawPacker::references($text));
    }

    public function testBlocksOfAnMpd(): void
    {
        $blocks = LdrawPacker::blocks("0 FILE Main.ldr\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 sub.ldr\n0 FILE Sub.ldr\n0 sub\n");
        $this->assertSame(['main.ldr', 'sub.ldr'], array_keys($blocks));
        $this->assertSame("0 sub\n\n", $blocks['sub.ldr']);
        // text before the first FILE line is the main model of an .ldr
        $this->assertSame([''], array_keys(LdrawPacker::blocks("1 4 0 0 0 1 0 0 0 1 0 0 0 1 a.dat\n")));
    }

    public function testPackAddsPartsOnceAndMarksMissingOnes(): void
    {
        $library = [
            '3001.dat' => "0 Brick\r\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\3001s01.dat\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 stud.dat\n",
            'parts/s/3001s01.dat' => "0 Body\n4 16 0 0 0 1 0 0 1 1 0 0 1 0\n",
            'stud.dat' => "0 Stud\n",
        ];
        $asked = [];
        $resolve = function (string $name) use ($library, &$asked): ?string {
            $asked[] = $name;
            return $library[$name] ?? null;
        };
        $model = "0 Plane\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n1 1 0 -24 0 1 0 0 0 1 0 0 0 1 3001.dat\n1 1 0 0 0 1 0 0 0 1 0 0 0 1 9999.dat\n";
        $r = LdrawPacker::pack($model, 'Model.LDR', $resolve);
        $this->assertSame(['9999.dat'], $r['missing']);
        $this->assertSame(5, $r['files']);
        $this->assertSame(['3001.dat', '9999.dat', 'parts/s/3001s01.dat', 'stud.dat'], $asked, 'every file is asked for once');
        $this->assertStringStartsWith("0 FILE model.ldr\n0 Plane\n", $r['text']);
        $this->assertStringContainsString("0 FILE 3001.dat\n0 Brick\n1 16", $r['text']);
        $this->assertStringContainsString("0 FILE parts/s/3001s01.dat\n", $r['text']);
        $this->assertStringContainsString("0 FILE 9999.dat\n0 Missing in the parts library\n", $r['text']);
        $this->assertStringNotContainsString("\r", $r['text']);
    }

    public function testAPackedModelNeedsNothing(): void
    {
        $model = "0 FILE main.ldr\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 s\\body.dat\n0 FILE s\\body.dat\n0 body\n";
        $r = LdrawPacker::pack($model, 'model.mpd', fn (string $n): ?string => throw new \LogicException("asked for $n"));
        $this->assertSame([], $r['missing']);
        $this->assertSame("0 FILE main.ldr\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 s\\body.dat\n0 FILE parts/s/body.dat\n0 body\n", $r['text']);
    }

    public function testEmbeddedPartsKeepTheirWholeHeader(): void
    {
        // a packed model holds the parts' source: a derivative work (CAreadme.txt §4), so every part
        // keeps its author, licence and history lines exactly as in the library (#203)
        $header = "0 Brick  2 x 4\n0 Name: 3001.dat\n0 Author: Part Author [part]\n0 !LDRAW_ORG Part UPDATE 2004-03\n"
            . "0 !LICENSE Licensed under CC BY 2.0 and CC BY 4.0 : see CAreadme.txt\n0 !HISTORY 2002-05-07 [unknown] BFC Certification\n";
        $part = $header . "1 16 0 0 0 1 0 0 0 1 0 0 0 1 stud.dat\n";
        $stud = "0 Stud\n0 Name: stud.dat\n0 Author: Another Author\n0 !LDRAW_ORG Primitive\n0 !LICENSE Redistributable under CCAL version 2.0 : see CAreadme.txt\n";
        $r = LdrawPacker::pack("0 FILE main.ldr\n0 !LICENSE Marked with CC0 1.0 : see CAreadme.txt\n1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n", 'model.mpd', fn (string $n): ?string => ['3001.dat' => $part, 'stud.dat' => $stud][$n] ?? null);
        $this->assertStringContainsString("0 FILE 3001.dat\n" . $part, $r['text']);
        $this->assertStringContainsString("0 FILE stud.dat\n" . $stud, $r['text']);
        $this->assertStringContainsString("0 FILE main.ldr\n0 !LICENSE Marked with CC0 1.0 : see CAreadme.txt\n", $r['text'], 'the model keeps its own licence line');
    }
}
