<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Links;
use Studstash\SetId;

final class LinksTest extends TestCase
{
    public function testLegoCatalogLinks(): void
    {
        $links = Links::for(SetId::parse('31099'));
        $this->assertSame(['LEGO.com', 'Instructions', 'BrickLink', 'Brickset', 'Rebrickable'], array_column($links, 'label'));
        $this->assertSame('https://www.lego.com/en-us/product/31099', $links[0]['url']);
        $this->assertSame('https://www.lego.com/en-us/service/building-instructions/31099', $links[1]['url']);
        $this->assertSame('https://www.bricklink.com/v2/catalog/catalogitem.page?S=31099-1', $links[2]['url']);
        $this->assertSame('https://brickset.com/sets/31099-1', $links[3]['url']);
        $this->assertSame('https://rebrickable.com/sets/31099-1/', $links[4]['url']);
    }

    public function testVariantIsKept(): void
    {
        $links = Links::for(SetId::parse('6080-2'));
        $this->assertSame('https://www.lego.com/en-us/product/6080', $links[0]['url']);
        $this->assertSame('https://brickset.com/sets/6080-2', $links[3]['url']);
    }

    public function testOtherBrandsHaveNone(): void
    {
        $this->assertSame([], Links::for(SetId::parse('nanoblock/NBH-1')));
    }
}
