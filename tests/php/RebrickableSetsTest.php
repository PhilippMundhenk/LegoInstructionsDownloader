<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\RebrickableSets;
use Studstash\SetId;

final class RebrickableSetsTest extends TestCase
{
    /** Synthetic rows in the layout of Rebrickable's sets.csv (made-up names and numbers). */
    public const CSV = "set_num,name,year,theme_id,num_parts,img_url\r\n"
        . "375-10,Sample Tenth,2001,1,10,https://img.example/375-10.jpg\r\n"
        . "375-2,\"Sample Castle, Large\",1978,1,200,https://img.example/375-2.jpg\r\n"
        . "375-1,Sample Basic Set,1966,1,,\r\n"
        . "\"375-3\",Sample Truck,not-a-year,1,12,javascript:alert(1)\r\n"
        . "375-4,,1970,1,5,\r\n"
        . "375-x,Broken Number,1970,1,5,\r\n"
        . "3750-1,Other Number,1980,1,5,\r\n"
        . "9902-1,Only One,1999,2,77,https://img.example/9902-1.png\r\n"
        . "fig-001234,A Minifigure,2020,3,4,\r\n";

    private function catalog(): RebrickableSets
    {
        return new RebrickableSets($this->file('catalog/rebrickable/sets.csv', self::CSV));
    }

    public function testVariantsInVariantOrder(): void
    {
        $found = $this->catalog()->variants('375');
        $this->assertSame(['375-1', '375-2', '375-3', '375-10'], array_map(fn ($c): string => $c->id->number, $found));
        $this->assertSame(['id' => 'lego/375-1', 'number' => '375-1', 'name' => 'Sample Basic Set', 'year' => 1966, 'pieces' => null, 'image' => null], $found[0]->toArray());
        $this->assertSame(['id' => 'lego/375-2', 'number' => '375-2', 'name' => 'Sample Castle, Large', 'year' => 1978, 'pieces' => 200, 'image' => 'https://img.example/375-2.jpg'], $found[1]->toArray());
        $this->assertNull($found[2]->year, 'a year that is not a number');
        $this->assertNull($found[2]->image, 'only http and https pictures');
    }

    public function testOtherNumbersAndUnknownOnes(): void
    {
        $catalog = $this->catalog();
        $this->assertCount(1, $catalog->variants('9902'));
        $this->assertSame([], $catalog->variants('3'));
        $this->assertSame([], $catalog->variants('1234'));
        $this->assertSame([], $catalog->variants('abc'));
        $this->assertSame([], $catalog->variants('../375'));
    }

    public function testFind(): void
    {
        $catalog = $this->catalog();
        $this->assertSame('Sample Castle, Large', $catalog->find(SetId::parse('375-2'))?->name);
        $this->assertNull($catalog->find(SetId::parse('375-7')));
        $this->assertNull($catalog->find(SetId::parse('375')), 'several variants: not guessed');
        $this->assertSame('Only One', $catalog->find(SetId::parse('9902'))?->name);
        $this->assertSame('9902-1', $catalog->find(SetId::parse('9902'))?->id->number);
        $this->assertNull($catalog->find(SetId::parse('1')));
    }

    public function testWithoutTheFileTheCatalogKnowsNothing(): void
    {
        $catalog = new RebrickableSets("{$this->dir}/catalog/rebrickable/sets.csv");
        $this->assertSame([], $catalog->variants('375'));
        $this->assertNull($catalog->find(SetId::parse('375-1')));
    }

    public function testAFileWithoutTheColumnsGivesNothing(): void
    {
        $catalog = new RebrickableSets($this->file('odd.csv', "\xEF\xBB\xBFfoo,bar\n375-1,x\n"));
        $this->assertSame([], $catalog->variants('375'));
    }
}
