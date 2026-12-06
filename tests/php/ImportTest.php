<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Import;
use Studstash\Library;
use Studstash\Queue;
use Studstash\RebrickableSets;

final class ImportTest extends TestCase
{
    use CatalogFixture;

    private Queue $queue;

    private function import(): Import
    {
        $this->installCatalog();
        $this->queue = new Queue($this->dir);
        return new Import(new Library($this->dir), new RebrickableSets("{$this->dir}/catalog/rebrickable/sets.csv"), $this->queue);
    }

    private static function item(string $number, int $quantity = 1, string $name = '', bool $wanted = false): array
    {
        return ['number' => $number, 'quantity' => $quantity, 'name' => $name, 'wanted' => $wanted];
    }

    public function testStatusOfEveryRow(): void
    {
        $this->file('sets/lego/10002/set.txt', "name: Tiny Car\n");
        $this->file('sets/lego/30640-1/set.txt', "name: Pug\n");
        $this->file('sets/lego/7696/set.txt', "name: Station\n");
        $rows = $this->import()->plan([
            self::item('6080-1', 2),            // one variant in the catalog: stored without the variant
            self::item('10002-1'),              // owned as "10002"
            self::item('30640'),                // owned as "30640-1"
            self::item('7696-1'),               // owned as "7696"
            self::item('375-1'),                // several variants: stays as written
            self::item('375'),                  // several variants and no choice made
            self::item('10001-1', 1, 'My name'),
            self::item('99999-1'),              // not in the catalog
            self::item('10003-1', 1, '', true), // wanted, not owned
        ]);
        $this->assertSame([
            ['lego/6080', 'new', 'Old Castle', 2],
            ['lego/10002', 'owned', 'Tiny Car', 1],
            ['lego/30640', 'owned', 'Pug', 1],
            ['lego/7696', 'owned', 'Train Station', 1],
            ['lego/375-1', 'new', 'Castle', 1],
            ['lego/375', 'choose', '', 1],
            ['lego/10001', 'new', 'My name', 1],
            ['lego/99999', 'new', '', 1],
            ['lego/10003', 'wanted', '', 1],
        ], array_map(fn (array $r): array => [$r['id'], $r['status'], $r['name'], $r['quantity']], $rows));
        $this->assertSame([], $this->import()->plan([self::item('not-a-set')]));
    }

    public function testApplyQueuesOnlyNewSets(): void
    {
        $this->file('sets/lego/10002/set.txt', "name: Tiny Car\n");
        $import = $this->import();
        $r = $import->apply(['lego/6080:2', 'lego/6080', 'lego/10002:1', 'lego/375:1', 'nanoblock/NBH-1', '../etc', 'lego/10001:x']);
        $this->assertSame(['queued' => 2, 'skipped' => 4, 'already_queued' => 1, 'error' => null], $r);
        $jobs = array_map(fn (array $j): array => [$j['set'], $j['origin'], $j['quantity']], $this->queue->all());
        sort($jobs);
        $this->assertSame([['lego/10001', 'import', 1], ['lego/6080', 'import', 2]], $jobs);
    }

    public function testApplyReportsAFolderThatCannotBeUsed(): void
    {
        $import = $this->import();
        $this->file('queue', 'a file in the way');
        $r = $import->apply(['lego/10001:1']);
        $this->assertStringContainsString('Cannot create the queue folder', (string) $r['error']);
        $this->assertSame(0, $r['queued']);
    }
}
