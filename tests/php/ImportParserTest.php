<?php

declare(strict_types=1);

namespace Studstash\Tests;

use PHPUnit\Framework\TestCase;
use Studstash\ImportParser;

final class ImportParserTest extends TestCase
{
    /** @return list<array{string, int}> number and quantity */
    private static function numbers(array $parsed): array
    {
        return array_map(fn (array $i): array => [$i['number'], $i['quantity']], $parsed['items']);
    }

    public function testRebrickableCsv(): void
    {
        $csv = "\xEF\xBB\xBFSet Number,Quantity,Includes Spares,Inventory Ver\r\n6080-1,2,True,1\r\n\"10001-1\",1,False,1\r\n\r\nfig-000001,1,False,1\r\n6080-1,1,False,1\r\n";
        $p = ImportParser::parse($csv);
        $this->assertSame('rebrickable', $p['format']);
        $this->assertSame([['6080-1', 3], ['10001-1', 1]], self::numbers($p));
        $this->assertSame(['fig-000001'], $p['bad']);
        $this->assertNull($p['error']);
    }

    public function testRebrickableCatalogDumpColumns(): void
    {
        $p = ImportParser::parse("set_num,name,year,theme_id,num_parts,img_url\n10002-1,Tiny Car,2020,1,40,\n");
        $this->assertSame([['10002-1', 1]], self::numbers($p));
        $this->assertSame('Tiny Car', $p['items'][0]['name']);
    }

    public function testBricksetCsvKeepsOwnedAndMarksWanted(): void
    {
        $csv = "Number,NumberVariant,SetName,Year,Theme,Owned,Wanted,QtyOwned\n"
            . "6080,1,Old Castle,1984,Castle,1,0,2\n"
            . "10001,1,Sample Plane,2019,Town,0,1,0\n"
            . "10002,1,Tiny Car,2020,Town,0,0,0\n"
            . "375,2,\"Castle, Yellow\",1978,Castle,1,0,1\n"
            . "7696,,No Variant,1985,Train,1,0,1\n";
        $p = ImportParser::parse($csv);
        $this->assertSame('brickset', $p['format']);
        $this->assertSame([['6080-1', 2], ['10001-1', 1], ['375-2', 1], ['7696', 1]], self::numbers($p));
        $this->assertSame([false, true, false, false], array_column($p['items'], 'wanted'));
        $this->assertSame('Castle, Yellow', $p['items'][2]['name']);
        $this->assertSame(1, $p['skipped']);
    }

    public function testSemicolonAndTabSeparatedFiles(): void
    {
        $this->assertSame([['6080-1', 4]], self::numbers(ImportParser::parse("Set Number;Quantity\n6080-1;4\n")));
        $this->assertSame([['6080-1', 4]], self::numbers(ImportParser::parse("Set Number\tQuantity\n6080-1\t4\n")));
    }

    public function testCsvWithoutTheRightColumn(): void
    {
        $this->assertStringContainsString('Set Number', (string) ImportParser::parse("Name,Year\nx,1\n", 'rebrickable')['error']);
        $this->assertStringContainsString('"Number"', (string) ImportParser::parse("Name,Year\nx,1\n", 'brickset')['error']);
    }

    public function testBricklinkXml(): void
    {
        $xml = "<?xml version=\"1.0\"?>\n<INVENTORY>\n<ITEM><ITEMTYPE>S</ITEMTYPE><ITEMID>6080-1</ITEMID><MINQTY>2</MINQTY></ITEM>\n"
            . "<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3001</ITEMID><MINQTY>5</MINQTY></ITEM>\n"
            . "<ITEM><ITEMTYPE>S</ITEMTYPE><ITEMID>10001-1</ITEMID><QTY>3</QTY><CONDITION>N</CONDITION></ITEM>\n"
            . "<ITEM><ITEMID>10002-1</ITEMID></ITEM>\n<ITEM><ITEMTYPE>S</ITEMTYPE><ITEMID>&lt;b&gt;</ITEMID></ITEM>\n</INVENTORY>\n";
        $p = ImportParser::parse($xml);
        $this->assertSame('bricklink', $p['format']);
        $this->assertSame([['6080-1', 2], ['10001-1', 3], ['10002-1', 1]], self::numbers($p));
        $this->assertSame(1, $p['skipped']);
        $this->assertSame(['<b>'], $p['bad']);
    }

    public function testXmlWithADoctypeOrWithoutItemsIsRefused(): void
    {
        $evil = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><INVENTORY><ITEM><ITEMID>&a;</ITEMID></ITEM></INVENTORY>';
        $p = ImportParser::parse($evil);
        $this->assertStringContainsString('DOCTYPE', (string) $p['error']);
        $this->assertSame([], $p['items']);
        $this->assertStringContainsString('BrickLink', (string) ImportParser::parse('<html></html>')['error']);
    }

    public function testPlainList(): void
    {
        $p = ImportParser::parse("10001\n6080-1, 2\n 10002 x3\n10003 10004;10005\nhello, 99999999999\n");
        $this->assertSame('list', $p['format']);
        $this->assertSame([['10001', 1], ['6080-1', 2], ['10002', 3], ['10003', 1], ['10004', 1], ['10005', 1]], self::numbers($p));
        $this->assertSame(['hello', '99999999999'], $p['bad']);
        $this->assertSame([['10001', 1]], self::numbers(ImportParser::parse("10001\n", 'list')));
    }

    public function testListQuantityForms(): void
    {
        $this->assertSame([['10001', 2], ['10002', 5], ['10003', 4]], self::numbers(ImportParser::parse("10001 ; 2\n10002 x 5\n10003 × 4\n")));
    }

    public function testQuantitiesAreCapped(): void
    {
        $this->assertSame([['10001', 999]], self::numbers(ImportParser::parse("10001, 999\n10001, 999\n")));
    }

    public function testDetect(): void
    {
        $this->assertSame('bricklink', ImportParser::detect("  <INVENTORY>"));
        $this->assertSame('brickset', ImportParser::detect("Number,SetName\n"));
        $this->assertSame('rebrickable', ImportParser::detect("Set Number,Quantity\n"));
        $this->assertSame('list', ImportParser::detect("10001\n10002\n"));
    }

    public function testTooManySets(): void
    {
        $text = implode("\n", range(10000, 10000 + ImportParser::MAX_ITEMS));
        $p = ImportParser::parse($text);
        $this->assertStringContainsString('Too many sets', (string) $p['error']);
        $this->assertSame([], $p['items']);
    }
}
