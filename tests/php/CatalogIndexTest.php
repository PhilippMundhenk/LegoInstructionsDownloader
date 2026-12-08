<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\CatalogIndex;

final class CatalogIndexTest extends TestCase
{
    use CatalogFixture;

    public function testBuildsEveryIndexFromTheDumps(): void
    {
        $dir = $this->installCatalog();
        $rows = CatalogIndex::build($dir);
        $this->assertSame([
            'themes' => 4, 'colors' => 8, 'part_categories' => 7, 'part_relationships' => 5, 'parts' => 11, 'sets' => 11, 'minifigs' => 2,
            'inventories' => 13, 'elements' => 4, 'inventory_parts' => 32, 'inventory_minifigs' => 3, 'inventory_sets' => 2,
        ], $rows);
        $this->assertStringContainsString("47\tTrans-Clear\tFCFCFC\t1\n", (string) file_get_contents("$dir/index/colors.tsv"));
        $this->assertStringContainsString("2\tSample Castle\t3\n", (string) file_get_contents("$dir/index/themes.tsv"));
        $sets = "$dir/index/sets/" . CatalogIndex::bucket('375', 64) . '.tsv';
        $this->assertStringContainsString("375-2\tCastle, Yellow\t1978\t2\t767\thttp://sim/media/sets/375-2.jpg\n", (string) file_get_contents($sets));
        $parts = (string) file_get_contents("$dir/index/parts/" . CatalogIndex::bucket('2780', 32) . '.tsv');
        $this->assertStringContainsString("2780\tTechnic Pin with Friction, \"Sample\"\t53\tPlastic\n", $parts);
        $contents = (string) file_get_contents("$dir/index/contents/" . CatalogIndex::bucket('1', 256) . '.tsv');
        $this->assertStringContainsString("1\tpart\t4073\t14\t1\t1\n", $contents);
        $this->assertStringContainsString("1\tminifig\tfig-000001\t-\t2\t0\n", $contents);
        $all = implode('', array_map('file_get_contents', glob("$dir/index/images/*.tsv") ?: []));
        $this->assertSame(1, substr_count($all, "3001\t14\t"), 'one picture per part and colour');
        $this->assertStringNotContainsString("3062b\t47", $all, 'rows without a picture add none');
        $this->assertStringContainsString('grep works', (string) file_get_contents("$dir/index/README.txt"));
    }

    public function testBucketAndBase(): void
    {
        $this->assertSame(sprintf('%02x', crc32('6080') % 64), CatalogIndex::bucket('6080', 64));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{2}$/', CatalogIndex::bucket('x', 256));
        $this->assertSame('6080', CatalogIndex::base('6080-1'));
        $this->assertSame('fig', CatalogIndex::base('fig-000001'), 'only set numbers are looked up by base');
        $this->assertSame('375', CatalogIndex::base('375'));
    }

    public function testRowsByHeaderNameSkippingBlankLines(): void
    {
        $file = $this->file('t.csv', "\u{FEFF}b,a,c\n2,1,x\n\n\"4\t\",\"3\nz\",y\n5\n");
        $rows = iterator_to_array(CatalogIndex::rows($file, ['a', 'b']), false);
        $this->assertSame([['a' => '1', 'b' => '2'], ['a' => '3 z', 'b' => '4'], ['a' => '', 'b' => '5']], $rows);
    }

    public function testMissingFileAndColumnsAreErrors(): void
    {
        $dir = $this->installCatalog();
        file_put_contents("$dir/sets.csv", "set_number,name\n1-1,x\n");
        try {
            CatalogIndex::build($dir);
            $this->fail('no exception');
        } catch (\RuntimeException $e) {
            $this->assertSame("sets.csv: column 'set_num' missing, the dump format changed", $e->getMessage());
        }
        unlink("$dir/themes.csv");
        $this->expectExceptionMessage('cannot read themes.csv');
        CatalogIndex::build($dir);
    }

    public function testUnwritableFolder(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root ignores permissions');
        }
        $dir = $this->installCatalog();
        chmod($dir, 0555);
        $this->expectExceptionMessage("cannot create $dir/index");
        CatalogIndex::build($dir);
    }
}
