<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\PartsImport;

final class PartsImportTest extends TestCase
{
    private const COLORS = ['4' => ['name' => 'Red'], '71' => ['name' => 'Light Bluish Gray']];

    public function testRebrickableCsv(): void
    {
        $rows = PartsImport::parse("\u{FEFF}Part,Color,Quantity,Is Spare\r\n3001,4,10,False\n\n3024,71,2,True\n", self::COLORS);
        $this->assertSame([['3001', '4', 10, false], ['3024', '71', 2, true]], array_map(fn ($r) => [$r['part'], $r['color'], $r['quantity'], $r['spare']], $rows));
        $this->assertSame('Line 3: Invalid colour', PartsImport::parse("part,color,quantity\n3001,4,1\n3002,red,1\n", self::COLORS));
        $this->assertStringStartsWith('Not a Rebrickable CSV', (string) PartsImport::parse("a,b\n1,2\n", self::COLORS));
        $this->assertSame('No parts found in the file', PartsImport::parse("Part,Color,Quantity\n", self::COLORS));
        $this->assertSame('Too many lines (at most 10000)', PartsImport::parse("Part,Color,Quantity\n" . str_repeat("3001,4,1\n", 10001), self::COLORS));
    }

    public function testBricklinkXml(): void
    {
        $xml = '<?xml version="1.0"?><INVENTORY>'
            . '<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3001</ITEMID><COLOR>5</COLOR><MINQTY>12</MINQTY></ITEM>'
            . '<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3023</ITEMID><COLOR>86</COLOR><QTY>4</QTY></ITEM>'
            . '<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3062b</ITEMID><COLOR>999</COLOR><MINQTY>1</MINQTY></ITEM>'
            . '<ITEM><ITEMTYPE>M</ITEMTYPE><ITEMID>cas001</ITEMID><MINQTY>1</MINQTY></ITEM>'
            . '</INVENTORY>';
        $rows = PartsImport::parse($xml, self::COLORS);
        $this->assertSame([['3001', '4', 12, ''], ['3023', '71', 4, ''], ['3062b', '-', 1, 'BrickLink colour 999']], array_map(fn ($r) => [$r['part'], $r['color'], $r['quantity'], $r['note']], $rows));
        $this->assertSame('Item 1: Quantity must be a whole number above 0', PartsImport::parse('<INVENTORY><ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3001</ITEMID><MINQTY>0</MINQTY></ITEM></INVENTORY>', self::COLORS));
        $this->assertSame('The XML file cannot be read', PartsImport::parse('<INVENTORY><ITEM>', self::COLORS));
        $this->assertSame('XML with a DOCTYPE is not accepted', PartsImport::parse('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><INVENTORY>&e;</INVENTORY>', self::COLORS));
        $this->assertSame('No parts found in the file', PartsImport::parse('<INVENTORY></INVENTORY>', self::COLORS));
    }
}
