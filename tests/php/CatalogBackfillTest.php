<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\CatalogBackfill;
use Studstash\Catalog;
use Studstash\Library;
use Studstash\Log;
use Studstash\Meta;
use Studstash\PartsInventory;
use Studstash\SetId;

final class CatalogBackfillTest extends TestCase
{
    use CatalogFixture;

    private function backfill(): CatalogBackfill
    {
        return new CatalogBackfill(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/test.log"));
    }

    private function meta(string $relative): Meta
    {
        return Meta::read("{$this->dir}/$relative/set.txt") ?? Meta::parse('');
    }

    private function fixtures(): void
    {
        // an old v2 folder that was never migrated: its name came from name.txt
        $this->file('30640/name.txt', "Cute Pug\n");
        $this->file('30640/1.pdf');
        $this->file('sets/lego/6080/set.txt', "id: lego/6080\nname: Set 6080\n");
        $this->file('sets/lego/10001/set.txt', "name: My plane\nyear: 1999\ntag: location=Attic\n");
        $this->file('sets/lego/375/set.txt', "name: Castle\n");
        $this->file('sets/lego/99999/set.txt', "name: Unknown\n");
        $this->file('sets/nanoblock/NBH-1/set.txt', "name: Tower\n");
    }

    public function testNothingWithoutACatalog(): void
    {
        $this->fixtures();
        $this->assertSame(0, $this->backfill()->run()['checked']);
        $this->assertSame('error', $this->backfill()->one(SetId::parse('6080')));
        $this->assertFalse($this->meta('sets/lego/6080')->has('catalog_checked'));
    }

    public function testFillsOnlyWhatIsMissingAndKeepsNames(): void
    {
        $this->fixtures();
        $this->installCatalog();
        $counts = $this->backfill()->run();
        $this->assertSame(['checked' => 5, 'filled' => 3, 'current' => 0, 'ambiguous' => 1, 'unknown' => 1, 'error' => 0], $counts);

        $pug = $this->meta('30640');
        $this->assertSame(['Cute Pug', '2018', 'Sample Town', '40', '30640-1', self::CATALOG_DATE], [
            $pug->get('name'), $pug->get('year'), $pug->get('theme'), $pug->get('pieces'), $pug->get('catalog'), $pug->get('catalog_checked'),
        ]);
        $this->assertSame('http://sim/media/sets/30640-1.jpg', $pug->get('image_url'));

        $castle = $this->meta('sets/lego/6080');
        $this->assertSame(['Old Castle', 'Sample Classics > Sample Castle', '679'], [$castle->get('name'), $castle->get('theme'), $castle->get('pieces')]);

        $plane = $this->meta('sets/lego/10001');
        $this->assertSame(['My plane', '1999', 'Sample Town', 'location=Attic'], [$plane->get('name'), $plane->get('year'), $plane->get('theme'), $plane->get('tag')]);

        $this->assertSame('ambiguous 375-1 375-2', $this->meta('sets/lego/375')->get('catalog'));
        $this->assertNull($this->meta('sets/lego/375')->get('year'));
        $this->assertSame('none', $this->meta('sets/lego/99999')->get('catalog'));
        $this->assertFalse($this->meta('sets/nanoblock/NBH-1')->has('catalog'));

        $log = (string) file_get_contents("{$this->dir}/test.log");
        $this->assertStringContainsString('lego/375: several catalog variants (375-1, 375-2), choose one', $log);
        $this->assertStringContainsString('catalog: 5 sets checked, 3 filled, 1 ambiguous, 1 not in the catalog', $log);
    }

    public function testEverySetOncePerCatalog(): void
    {
        $this->fixtures();
        $this->installCatalog();
        $this->backfill()->run();
        $this->assertSame(0, $this->backfill()->run()['checked'], 'resumes with the sets not checked yet');
        $this->file('sets/lego/6080/set.txt', "name: Old Castle\ncatalog_checked: " . self::CATALOG_DATE . "\n");
        $again = $this->backfill()->run(true);
        $this->assertSame([5, 1], [$again['checked'], $again['filled']], 'only the set whose year went missing is filled');
        $this->assertSame('current', $this->backfill()->one(SetId::parse('10001')));
        $this->installCatalog('2026-12-12T07:12:00Z');
        $this->assertSame(5, $this->backfill()->run()['checked'], 'a new catalog checks every set again');
    }

    public function testUnwritableSetIsAnError(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root ignores permissions');
        }
        $this->file('sets/lego/6080/set.txt', "name: Set 6080\n");
        $this->installCatalog();
        chmod("{$this->dir}/sets/lego/6080", 0555);
        $this->assertSame(1, $this->backfill()->run()['error']);
        $this->assertStringContainsString('lego/6080: ERROR Could not write set.txt', (string) file_get_contents("{$this->dir}/test.log"));
    }

    public function testWritesPartsListsForSetsTheCatalogKnows(): void
    {
        $this->fixtures();
        $this->file('sets/lego/31099/set.txt', "name: Plane\ninventory_version: 1\n");
        $this->file('sets/lego/10002/set.txt', "name: Car\n");
        $this->file('sets/lego/10002/parts.tsv', "# source: bricklink\npart\tcolor\tquantity\tspare\tkind\n3001\t4\t1\t0\tpart\n");
        $this->installCatalog();
        $this->backfill()->run();
        $pug = PartsInventory::read("{$this->dir}/30640/parts.tsv");
        $this->assertSame(['rebrickable', '30640-1', '1'], [$pug['meta']['source'], $pug['meta']['set'], $pug['meta']['version']]);
        $this->assertSame([['part' => '3003', 'color' => '15', 'quantity' => 3, 'spare' => false, 'kind' => 'part', 'note' => '', 'date' => '']], $pug['rows']);
        $this->assertSame('1', PartsInventory::read("{$this->dir}/sets/lego/31099/parts.tsv")['meta']['version'], 'the chosen inventory version');
        $this->assertSame('bricklink', PartsInventory::read("{$this->dir}/sets/lego/10002/parts.tsv")['meta']['source'], 'another source is kept');
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/375/parts.tsv");
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/99999/parts.tsv");

        // a set checked before parts lists existed gets one on the next run
        unlink("{$this->dir}/sets/lego/6080/parts.tsv");
        $this->assertSame(['checked' => 1, 'filled' => 1], array_slice($this->backfill()->run(), 0, 2));
        // a version the catalog does not have falls back to the latest
        $this->file('sets/lego/31099/set.txt', "name: Plane\ninventory_version: 7\n");
        $this->backfill()->one(SetId::parse('31099'));
        $this->assertSame('2', PartsInventory::read("{$this->dir}/sets/lego/31099/parts.tsv")['meta']['version']);
    }

    public function testUnwritablePartsList(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root ignores permissions');
        }
        $this->file('sets/lego/6080/set.txt', "name: x\n");
        $this->file('sets/lego/6080/parts.tsv', "# source: rebrickable\npart\tcolor\tquantity\tspare\tkind\n");
        $this->installCatalog();
        chmod("{$this->dir}/sets/lego/6080/parts.tsv", 0444);
        chmod("{$this->dir}/sets/lego/6080", 0555);
        $this->backfill()->one(SetId::parse('6080'));
        $this->assertStringContainsString('6080-1: ERROR could not write', (string) file_get_contents("{$this->dir}/test.log"));
    }
}
