<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\Library;
use Studstash\PartsExport;
use Studstash\PartsLibrary;

final class PartsExportTest extends TestCase
{
    use CatalogFixture;

    private const ROWS = [
        ['part' => '3001', 'color' => '4', 'quantity' => 10],
        ['part' => 'x,"y"', 'color' => '47', 'quantity' => 1],
        ['part' => '3023', 'color' => '999', 'quantity' => 2],
        ['part' => '3062b', 'color' => '-1', 'quantity' => 3],
    ];

    public function testRebrickableCsv(): void
    {
        $this->assertSame("Part,Color,Quantity\n3001,4,10\n\"x,\"\"y\"\"\",47,1\n3023,999,2\n3062b,-1,3\n", PartsExport::rebrickableCsv(self::ROWS));
    }

    public function testBricklinkXmlMapsCommonColours(): void
    {
        $colors = ['4' => ['name' => 'Red'], '47' => ['name' => 'Trans-Clear'], '-1' => ['name' => '[Unknown]']];
        $xml = PartsExport::bricklinkXml(self::ROWS, $colors);
        $doc = simplexml_load_string($xml);
        $this->assertNotFalse($doc);
        $this->assertSame(4, count($doc->ITEM));
        $this->assertSame(['P', '3001', '5', '10'], [(string) $doc->ITEM[0]->ITEMTYPE, (string) $doc->ITEM[0]->ITEMID, (string) $doc->ITEM[0]->COLOR, (string) $doc->ITEM[0]->MINQTY]);
        $this->assertSame(['x,"y"', '12'], [(string) $doc->ITEM[1]->ITEMID, (string) $doc->ITEM[1]->COLOR]);
        $this->assertSame('Rebrickable colour 999', (string) $doc->ITEM[2]->REMARKS);
        $this->assertSame('Rebrickable colour -1 ([Unknown])', (string) $doc->ITEM[3]->REMARKS);
        $this->assertCount(0, $doc->ITEM[3]->COLOR);
    }

    public function testRespond(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/1/set.txt', "name: x\n");
        $this->file('sets/lego/1/parts.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t3\t0\tpart\n");
        $library = new PartsLibrary(new Library($this->dir), new Catalog($this->dir));
        $csv = PartsExport::respond($library, new Catalog($this->dir), 'rebrickable');
        $this->assertSame([200, 'text/csv; charset=utf-8', "Part,Color,Quantity\n3001,4,3\n"], [$csv->status, $csv->contentType, $csv->body]);
        $xml = PartsExport::respond($library, new Catalog($this->dir), 'bricklink');
        $this->assertStringContainsString('<COLOR>5</COLOR>', $xml->body);
        $json = PartsExport::respond($library, new Catalog($this->dir), 'json', null, null, '');
        $this->assertSame([200, 'application/json'], [$json->status, $json->contentType]);
        $this->assertSame(['ok' => true, 'tag' => '', 'parts' => [['part' => '3001', 'color' => '4', 'quantity' => 3, 'missing' => 0]]], $json->data());
        $this->assertSame(400, PartsExport::respond($library, new Catalog($this->dir), 'nope')->status);
    }
}
