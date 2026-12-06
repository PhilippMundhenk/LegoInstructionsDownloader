<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\Elements;
use Studstash\Log;
use Studstash\LooseMinifigs;
use Studstash\LooseParts;
use Studstash\PartsInventory;

final class ElementsTest extends TestCase
{
    use CatalogFixture;

    public function testResolveInput(): void
    {
        $this->installCatalog();
        $catalog = new Catalog($this->dir);
        $this->assertSame(['part' => '3001', 'color' => '4', 'note' => 'element 300121 mine', 'quantity' => '2'], Elements::resolveInput($catalog, ['part' => '300121', 'color' => '1', 'quantity' => '2', 'note' => 'mine']));
        $same = ['part' => '3001', 'color' => '1'];
        $this->assertSame($same, Elements::resolveInput($catalog, $same), 'a part number stays');
        $unknown = ['part' => '9999999', 'color' => '1'];
        $this->assertSame($unknown, Elements::resolveInput($catalog, $unknown), 'an unknown element ID stays');
        $this->assertTrue(Elements::isElementId('4183167'));
        $this->assertFalse(Elements::isElementId('3626c'));
    }

    public function testRunConvertsEveryKindOfList(): void
    {
        $this->assertSame(['files' => 0, 'converted' => 0, 'unknown' => 0], Elements::run($this->dir, new Catalog($this->dir)), 'no catalog');
        $this->installCatalog();
        $header = "part\tcolor\tquantity\tspare\tkind\tnote\tdate\n";
        $this->file('sets/lego/6080/parts-adjust.tsv', $header . "300121\t1\t2\t0\tpart\tfound\t2026-12-01\n3023\t1\t1\t0\tpart\t\t\n");
        $this->file('loose-parts/2026-11-lot.tsv', "# name: Lot\n# source: \n# date: 2026-11-20\n" . $header . "302301\t-\t4\t0\tpart\t\t\n9999999\t-\t1\t0\tpart\t\t\n");
        $this->file('loose-minifigs/own/minifig.txt', "name: Own\n");
        $this->file('loose-minifigs/own/parts.tsv', $header . "4211000\t-\t1\t0\tpart\t\t\n");
        $log = new Log("{$this->dir}/log");
        $this->assertSame(['files' => 3, 'converted' => 3, 'unknown' => 1], Elements::run($this->dir, new Catalog($this->dir), $log));
        $adjust = PartsInventory::read("{$this->dir}/sets/lego/6080/parts-adjust.tsv")['rows'];
        $this->assertSame(['3001', '4', 'element 300121 found'], [$adjust[0]['part'], $adjust[0]['color'], $adjust[0]['note']]);
        $this->assertSame('3023', $adjust[1]['part'], 'part numbers are untouched');
        $lot = (new LooseParts($this->dir))->all()['2026-11-lot']['rows'];
        $this->assertSame(['3023', '1'], [$lot[0]['part'], $lot[0]['color']]);
        $this->assertSame('9999999', $lot[1]['part'], 'unresolved lines stay for the page to mark');
        $fig = (new LooseMinifigs($this->dir, new Catalog($this->dir)))->all()['own']['rows'];
        $this->assertSame(['3024', '0'], [$fig[0]['part'], $fig[0]['color']]);
        $this->assertSame(['files' => 0, 'converted' => 0, 'unknown' => 1], Elements::run($this->dir, new Catalog($this->dir)), 'a second run changes nothing');
        $this->assertStringContainsString('element IDs: 3 lines in 3 files converted', (string) file_get_contents("{$this->dir}/log"));
    }
}
