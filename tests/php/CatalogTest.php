<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\SetId;

final class CatalogTest extends TestCase
{
    use CatalogFixture;

    private Catalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = new Catalog($this->dir);
    }

    public function testNothingInstalled(): void
    {
        $this->assertFalse($this->catalog->available());
        $this->assertNull($this->catalog->meta());
        $this->assertNull($this->catalog->date());
        $this->assertNull($this->catalog->set('6080-1'));
        $this->assertSame([], $this->catalog->colors());
        $this->assertSame('none', $this->catalog->match(SetId::parse('6080'))['status']);
    }

    public function testIndexOfAnotherVersionIsNotAvailable(): void
    {
        $dir = $this->installCatalog();
        file_put_contents("$dir/meta.txt", "downloaded: x\nindex_version: 0\n");
        $this->assertFalse($this->catalog->available());
        $this->assertNull($this->catalog->date());
    }

    public function testSetsAndVariants(): void
    {
        $this->installCatalog();
        $this->assertTrue($this->catalog->available());
        $this->assertSame(self::CATALOG_DATE, $this->catalog->date());
        $this->assertSame(
            ['set_num' => '6080-1', 'name' => 'Old Castle', 'year' => '1984', 'theme_id' => '2', 'num_parts' => '679', 'img_url' => 'http://sim/media/sets/6080-1.jpg'],
            $this->catalog->set('6080-1'),
        );
        $this->assertSame('', $this->catalog->set('10006-1')['img_url']);
        $this->assertNull($this->catalog->set('6080-2'));
        $this->assertSame(['375-1', '375-2'], array_column($this->catalog->variants('375'), 'set_num'));
    }

    public function testMatch(): void
    {
        $this->installCatalog();
        $found = $this->catalog->match(SetId::parse('6080'));
        $this->assertSame(['found', '6080-1', ['6080-1']], [$found['status'], $found['set']['set_num'], $found['variants']]);
        $this->assertSame('found', $this->catalog->match(SetId::parse('lego/375-2'))['status']);
        $this->assertSame(['status' => 'ambiguous', 'set' => null, 'variants' => ['375-1', '375-2']], $this->catalog->match(SetId::parse('375')));
        $this->assertSame(['status' => 'none', 'set' => null, 'variants' => ['375-1', '375-2']], $this->catalog->match(SetId::parse('375-9')));
        $this->assertSame('none', $this->catalog->match(SetId::parse('99999'))['status']);
        $this->assertSame('none', $this->catalog->match(SetId::parse('nanoblock/6080'))['status']);
    }

    public function testThemesColoursAndCategories(): void
    {
        $this->installCatalog();
        $this->assertSame(['id' => '2', 'name' => 'Sample Castle', 'parent_id' => '3'], $this->catalog->theme('2'));
        $this->assertNull($this->catalog->theme('99'));
        $this->assertSame(['Sample Classics', 'Sample Castle'], $this->catalog->themePath('2'));
        $this->assertSame(['Sample Town'], $this->catalog->themePath('1'));
        $this->assertSame([], $this->catalog->themePath('99'));
        $colors = $this->catalog->colors();
        $this->assertSame(['id' => '47', 'name' => 'Trans-Clear', 'rgb' => 'FCFCFC', 'is_trans' => true], $colors['47']);
        $this->assertFalse($colors['4']['is_trans']);
        $this->assertSame('Plates', $this->catalog->categories()['14']);
    }

    public function testPartsMinifigsElementsAndPictures(): void
    {
        $this->installCatalog();
        $this->assertSame(['part_num' => '3001', 'name' => 'Brick 2 x 4', 'cat_id' => '11', 'material' => 'Plastic'], $this->catalog->part('3001'));
        $this->assertNull($this->catalog->part('300'));
        $this->assertSame('Sample Pilot, Blue', $this->catalog->minifig('fig-000002')['name']);
        $this->assertNull($this->catalog->minifig('fig-9'));
        $this->assertSame(['part_num' => '3001', 'color_id' => '14'], $this->catalog->element('300124'));
        $this->assertNull($this->catalog->element('1'));
        $this->assertSame('http://sim/media/parts/elements/3001-14.jpg', $this->catalog->partImage('3001', '14'));
        $this->assertStringStartsWith('http://sim/media/parts/elements/3001-', (string) $this->catalog->partImage('3001', '999'));
        $this->assertNull($this->catalog->partImage('3062b', '47'));
    }

    public function testInventories(): void
    {
        $this->installCatalog();
        $this->assertSame([['version' => 1, 'id' => '4'], ['version' => 2, 'id' => '5']], $this->catalog->inventories('31099-1'));
        $latest = $this->catalog->inventory('31099-1');
        $this->assertSame([2, [1, 2], 3], [$latest['version'], $latest['versions'], count($latest['rows'])]);
        $this->assertSame(2, count($this->catalog->inventory('31099-1', 1)['rows']));
        $this->assertNull($this->catalog->inventory('31099-1', 7));
        $this->assertNull($this->catalog->inventory('99999-1'));
        $castle = $this->catalog->inventory('6080-1')['rows'];
        $this->assertContains(['kind' => 'part', 'num' => '4073', 'color' => '14', 'quantity' => 1, 'spare' => true], $castle);
        $this->assertContains(['kind' => 'minifig', 'num' => 'fig-000001', 'color' => '-', 'quantity' => 2, 'spare' => false], $castle);
        $pack = $this->catalog->inventory('66001-1')['rows'];
        $this->assertSame(['set', 'set'], array_column($pack, 'kind'));
        $this->assertSame(3, count($this->catalog->inventory('fig-000001')['rows']));
    }

    public function testSearchParts(): void
    {
        $this->assertSame([], $this->catalog->searchParts('3001'));
        $this->installCatalog();
        $this->assertSame([], $this->catalog->searchParts('  '));
        $this->assertSame(['3001'], array_column($this->catalog->searchParts('3001'), 'part_num'));
        $this->assertSame(['3001', '3003'], array_column($this->catalog->searchParts('300'), 'part_num'));
        $this->assertSame(['3001', '3003', '3062b'], array_column($this->catalog->searchParts('BRICK'), 'part_num'));
        $this->assertCount(2, $this->catalog->searchParts('plate', 2));
        $this->assertSame('Minifig Head', $this->catalog->searchParts('3626c')[0]['name']);
    }

    public function testSearchPartsWordsElementsAndColours(): void
    {
        $this->installCatalog();
        $parts = fn (string $q): array => array_column($this->catalog->searchParts($q), 'part_num');
        $this->assertSame(['970c00'], $parts('legs minifig'));
        $this->assertSame(['970c00'], $parts('MINIFIG Légs'), 'any order, case and accents');
        $this->assertSame(['3001'], $parts('BRÏCK 2 x 4'));
        $this->assertSame([], $parts('zzz'));
        $this->assertSame([['3001', '14']], array_map(fn (array $p): array => [$p['part_num'], $p['color_id']], $this->catalog->searchParts('3001 yellow')), 'a colour word');
        $this->assertSame(['3001', '3003'], $parts('brick red'));
        $element = $this->catalog->searchParts('300121');
        $this->assertSame([['3001', '4', '300121']], array_map(fn (array $p): array => [$p['part_num'], $p['color_id'], $p['element']], $element), 'an element ID gives part and colour');
        $this->assertSame('Bricks', $element[0]['category']);
    }

    public function testPartColorsAndMinifigCategories(): void
    {
        $this->installCatalog();
        $colors = $this->catalog->partColors('3001');
        sort($colors, SORT_NUMERIC);
        $this->assertSame(['0', '1', '4', '14', '71'], $colors);
        $this->assertSame(['14'], $this->catalog->partColors('3626c'));
        $this->assertSame([], $this->catalog->partColors('nope'));
        $this->assertSame([['59', 'Minifig Heads', '3626c'], ['60', 'Minifig Upper Body', '973c01'], ['61', 'Minifig Lower Body', '970c00']], array_map(fn (array $c): array => [$c['id'], $c['name'], $c['sample']], $this->catalog->minifigCategories()));
        $this->assertSame(['3626c'], array_column($this->catalog->partsInCategory('59'), 'part_num'));
        $this->assertSame([], $this->catalog->partsInCategory('999'));
    }

    public function testSearchSets(): void
    {
        $this->assertSame([], $this->catalog->searchSets('castle'));
        $this->installCatalog();
        $this->assertSame([], $this->catalog->searchSets(' '));
        $this->assertSame(['6080-1', '375-1', '375-2'], array_column($this->catalog->searchSets('CASTLE'), 'set_num'), 'newest first');
        $this->assertSame(['375-2'], array_column($this->catalog->searchSets('castle yellow'), 'set_num'), 'every word');
        $this->assertSame(['375-1', '375-2'], array_column($this->catalog->searchSets('375'), 'set_num'), 'by number');
        $this->assertSame('6080-1', $this->catalog->searchSets('6080-1')[0]['set_num']);
        $this->assertSame(['6080-1', '375-1', '375-2'], array_column($this->catalog->searchSets('CÄSTLE'), 'set_num'), 'accents');
        $this->assertCount(1, $this->catalog->searchSets('castle', 1));
        $this->assertSame('http://sim/media/sets/6080-1.jpg', $this->catalog->searchSets('old castle')[0]['img_url']);
        $this->assertSame('', $this->catalog->searchSets('og title')[0]['img_url']);
    }
}
