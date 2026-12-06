<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\LooseParts;

final class LoosePartsTest extends TestCase
{
    public function testEveryFieldOfALotCanBeEdited(): void
    {
        $lots = new LooseParts($this->dir);
        $slug = (string) $lots->create('Old name', 'store', '2026-11-20')['slug'];
        $lots->addPart($slug, ['part' => '3001', 'color' => '4', 'quantity' => '2']);
        $this->assertSame(['ok' => true, 'error' => null], $lots->update($slug, 'New name', 'online', '2026-12-01', 'gift'));
        $lot = $lots->all()[$slug];
        $this->assertSame(['New name', 'online', '2026-12-01', 'gift', 1], [$lot['name'], $lot['source'], $lot['date'], $lot['note'], count($lot['rows'])]);
        $this->assertStringStartsWith("# name: New name\n# source: online\n# date: 2026-12-01\n# note: gift\npart\t", (string) file_get_contents("{$this->dir}/loose-parts/$slug.tsv"));
        $this->assertSame('The lot needs a name', $lots->update($slug, ' ', '', '2026-12-01', '')['error']);
        $this->assertSame('Date must look like 2026-12-31', $lots->update($slug, 'x', '', 'soon', '')['error']);
        $this->assertSame('No such lot', $lots->update('nope', 'x', '', '', '')['error']);
    }

    public function testLots(): void
    {
        $lots = new LooseParts($this->dir);
        $this->assertSame([], $lots->all());
        $a = $lots->create('Pick a Brick!', 'store', '2026-11-20');
        $this->assertSame(['ok' => true, 'error' => null, 'slug' => '2026-11-pick-a-brick'], $a);
        $this->assertSame('2026-11-pick-a-brick-2', $lots->create('Pick a Brick', '', '2026-11-21')['slug']);
        $this->assertSame(gmdate('Y-m') . '-bulk', $lots->create(' Bulk ', '', '')['slug']);
        $this->assertTrue($lots->addPart('2026-11-pick-a-brick', ['part' => '3001', 'color' => '4', 'quantity' => '12', 'note' => 'cup'])['ok']);
        $this->assertTrue($lots->addPart('2026-11-pick-a-brick', ['part' => '3003', 'color' => '1', 'quantity' => '3'])['ok']);
        $all = $lots->all();
        $this->assertSame([gmdate('Y-m') . '-bulk', '2026-11-pick-a-brick-2', '2026-11-pick-a-brick'], array_keys($all), 'newest first');
        $lot = $all['2026-11-pick-a-brick'];
        $this->assertSame(['Pick a Brick!', 'store', '2026-11-20', 2], [$lot['name'], $lot['source'], $lot['date'], count($lot['rows'])]);
        $this->assertStringStartsWith("# name: Pick a Brick!\n# source: store\n# date: 2026-11-20\npart\t", (string) file_get_contents("{$this->dir}/loose-parts/2026-11-pick-a-brick.tsv"));
        $this->assertTrue($lots->removePart('2026-11-pick-a-brick', '0')['ok']);
        $this->assertSame(['3003'], array_column($lots->all()['2026-11-pick-a-brick']['rows'], 'part'));
        $this->assertSame('No such line', $lots->removePart('2026-11-pick-a-brick', '7')['error']);
        $this->assertTrue($lots->delete('2026-11-pick-a-brick')['ok']);
        $this->assertCount(2, $lots->all());
    }

    public function testRefusals(): void
    {
        $lots = new LooseParts($this->dir);
        $this->assertSame('The lot needs a name', $lots->create(' ', '', '')['error']);
        $this->assertSame('Date must look like 2026-12-31', $lots->create('x', '', 'yesterday')['error']);
        $this->assertSame('No such lot', $lots->delete('../config')['error']);
        $this->assertSame('No such lot', $lots->delete('nope')['error']);
        $this->assertSame('No such lot', $lots->addPart('../x', ['part' => '3001', 'color' => '4', 'quantity' => '1'])['error']);
        $slug = (string) $lots->create('x', '', '2026-01-01')['slug'];
        $this->assertSame('Quantity must be a whole number above 0', $lots->addPart($slug, ['part' => '3001', 'color' => '4', 'quantity' => '-1'])['error']);
        // a file a person made by hand, without a name line
        $this->file('loose-parts/by-hand.tsv', "part\tcolor\tquantity\n3001\t4\t2\n");
        $this->file('loose-parts/.hidden.tsv', "part\tcolor\tquantity\n");
        $this->assertSame('by-hand', $lots->all()['by-hand']['name']);
        $this->assertArrayNotHasKey('.hidden', $lots->all());
        if (!self::isRoot()) {
            chmod("{$this->dir}/loose-parts", 0555);
            $this->assertSame('Could not write the lot', $lots->create('y', '', '2026-01-01')['error']);
            $this->assertSame('Could not write the lot', $lots->addPart($slug, ['part' => '3001', 'color' => '4', 'quantity' => '1'])['error']);
            $this->assertSame('Could not delete the lot', $lots->delete($slug)['error']);
            chmod($this->dir, 0555);
            $this->assertSame('Could not create loose-parts/', (new LooseParts("{$this->dir}/sub"))->create('z', '', '')['error']);
        }
    }
}
