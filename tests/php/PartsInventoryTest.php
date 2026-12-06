<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\PartsInventory;

final class PartsInventoryTest extends TestCase
{
    use CatalogFixture;

    public function testReadAndWrite(): void
    {
        $this->assertNull(PartsInventory::read("{$this->dir}/none.tsv"));
        $file = "{$this->dir}/parts.tsv";
        $rows = [
            ['part' => '3001', 'color' => '4', 'quantity' => 2, 'spare' => false, 'kind' => 'part', 'note' => "extra\tbricks", 'date' => '2026-12-06'],
            ['part' => 'fig-000001', 'color' => '-', 'quantity' => 1, 'spare' => false, 'kind' => 'minifig', 'note' => '', 'date' => ''],
            ['part' => '3024', 'color' => '15', 'quantity' => -1, 'spare' => true, 'kind' => 'part', 'note' => 'given away', 'date' => ''],
        ];
        $this->assertTrue(PartsInventory::write($file, ['source' => "rebrickable\nx", 'set' => '6080-1'], $rows, true));
        $text = (string) file_get_contents($file);
        $this->assertStringStartsWith("# source: rebrickable x\n# set: 6080-1\npart\tcolor\tquantity\tspare\tkind\tnote\tdate\n3001\t4\t2\t0\tpart\textra bricks\t2026-12-06\n", $text);
        $read = PartsInventory::read($file);
        $this->assertSame(['source' => 'rebrickable x', 'set' => '6080-1'], $read['meta']);
        $rows[0]['note'] = 'extra bricks';
        $this->assertSame($rows, $read['rows']);
        PartsInventory::write($file, [], $rows);
        $this->assertStringStartsWith("part\tcolor\tquantity\tspare\tkind\n3001\t4\t2\t0\tpart\n", (string) file_get_contents($file));
    }

    public function testReadIsTolerant(): void
    {
        // columns in another order, a comment, blank and broken lines, a missing colour and kind
        $file = $this->file('p.tsv', "\u{FEFF}# set: 1-1\r\nquantity\tpart\tspare\n\n# a comment line\n3\t3001\ttrue\nx\t3002\t0\n4\t\t0\n5\t3003\n");
        $read = PartsInventory::read($file);
        $this->assertSame([
            ['part' => '3001', 'color' => '-', 'quantity' => 3, 'spare' => true, 'kind' => 'part', 'note' => '', 'date' => ''],
            ['part' => '3003', 'color' => '-', 'quantity' => 5, 'spare' => false, 'kind' => 'part', 'note' => '', 'date' => ''],
        ], $read['rows']);
    }

    public function testFromCatalog(): void
    {
        $this->installCatalog();
        $catalog = new Catalog($this->dir);
        $castle = PartsInventory::fromCatalog($catalog, '6080-1');
        $this->assertSame(['source' => 'rebrickable', 'set' => '6080-1', 'version' => '1', 'versions' => '1', 'catalog' => self::CATALOG_DATE], $castle['meta']);
        $this->assertContains(['part' => '4073', 'color' => '14', 'quantity' => 3, 'spare' => false, 'kind' => 'part'], $castle['rows']);
        $this->assertContains(['part' => '4073', 'color' => '14', 'quantity' => 1, 'spare' => true, 'kind' => 'part'], $castle['rows']);
        $this->assertContains(['part' => 'fig-000001', 'color' => '-', 'quantity' => 2, 'spare' => false, 'kind' => 'minifig'], $castle['rows']);
        $this->assertCount(7, $castle['rows']);

        $this->assertCount(3, PartsInventory::fromCatalog($catalog, '31099-1')['rows'], 'latest version');
        $v1 = PartsInventory::fromCatalog($catalog, '31099-1', 1);
        $this->assertSame(['1', '1 2'], [$v1['meta']['version'], $v1['meta']['versions']]);
        $this->assertCount(2, $v1['rows']);
        $this->assertNull(PartsInventory::fromCatalog($catalog, '31099-1', 5));
        $this->assertNull(PartsInventory::fromCatalog($catalog, '99999-1'));

        // a multipack holds 2 x 10002-1 and 1 x 30640-1
        $pack = PartsInventory::fromCatalog($catalog, '66001-1')['rows'];
        $this->assertSame([
            ['part' => '3003', 'color' => '4', 'quantity' => 4, 'spare' => false, 'kind' => 'part'],
            ['part' => '3024', 'color' => '0', 'quantity' => 8, 'spare' => false, 'kind' => 'part'],
            ['part' => '3024', 'color' => '0', 'quantity' => 2, 'spare' => true, 'kind' => 'part'],
            ['part' => '3003', 'color' => '15', 'quantity' => 3, 'spare' => false, 'kind' => 'part'],
        ], $pack);
    }

    public function testMultipacksInsideMultipacksStop(): void
    {
        $dir = $this->installCatalog();
        // 66001-1 contains itself: expanding stops at the depth limit instead of looping
        file_put_contents("$dir/inventory_sets.csv", "inventory_id,set_num,quantity\n13,66001-1,1\n13,10002-1,1\n");
        \Studstash\CatalogIndex::build($dir);
        $rows = PartsInventory::fromCatalog(new Catalog($this->dir), '66001-1')['rows'];
        $this->assertSame(6, array_sum(array_column(array_filter($rows, fn ($r) => $r['part'] === '3003'), 'quantity')), '10002-1 at three levels');
    }
}
