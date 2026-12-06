<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Corrections;
use Studstash\Library;
use Studstash\Meta;

final class CorrectionsTest extends TestCase
{
    public function testSparesAndAdjustments(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $c = new Corrections(new Library($this->dir));
        $this->assertSame(['ok' => true, 'error' => null], $c->setSpares('6080', false));
        $this->assertSame('no', Meta::read("{$this->dir}/sets/lego/6080/set.txt")->get('spares'));
        $c->setSpares('6080', true);
        $this->assertFalse(Meta::read("{$this->dir}/sets/lego/6080/set.txt")->has('spares'));

        $this->assertSame([], $c->list('6080'));
        $this->assertTrue($c->add('6080', ['part' => '3024', 'color' => '15', 'quantity' => '-1', 'spare' => '1', 'note' => "given\naway"])['ok']);
        $this->assertTrue($c->add('lego/6080', ['part' => '3001', 'color' => '4', 'quantity' => '+4'])['ok']);
        $list = $c->list('6080');
        $this->assertSame([-1, true, 'given away', gmdate('Y-m-d')], [$list[0]['quantity'], $list[0]['spare'], $list[0]['note'], $list[0]['date']]);
        $this->assertSame(4, $list[1]['quantity']);
        $this->assertStringStartsWith("part\tcolor\tquantity\tspare\tkind\tnote\tdate\n3024\t15\t-1\t1\tpart\tgiven away\t", (string) file_get_contents("{$this->dir}/sets/lego/6080/parts-adjust.tsv"));
        $this->assertTrue($c->remove('6080', '0')['ok']);
        $this->assertSame(['3001'], array_column($c->list('6080'), 'part'));
        $this->assertSame('No such line', $c->remove('6080', '5')['error']);
        $this->assertSame('Invalid line', $c->remove('6080', 'x')['error']);
    }

    public function testRefusals(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $c = new Corrections(new Library($this->dir));
        $this->assertSame('Invalid part number', $c->add('6080', ['part' => '../x', 'color' => '4', 'quantity' => '1'])['error']);
        $this->assertSame('Invalid colour', $c->add('6080', ['part' => '3001', 'color' => 'red', 'quantity' => '1'])['error']);
        $this->assertSame('Quantity must be a whole number other than 0', $c->add('6080', ['part' => '3001', 'color' => '4', 'quantity' => '0'])['error']);
        $this->assertSame('Set not found', $c->add('9999', ['part' => '3001', 'color' => '4', 'quantity' => '1'])['error']);
        $this->assertSame('Invalid set id: ../x', $c->add('../x', ['part' => '3001', 'color' => '4', 'quantity' => '1'])['error']);
        $this->assertSame([], $c->list('../x'));
        $this->assertSame('Quantity must be a whole number above 0', Corrections::row(['part' => '3001', 'color' => '-', 'quantity' => '-2'], false));
        if (!self::isRoot()) {
            chmod("{$this->dir}/sets/lego/6080", 0555);
            $this->assertSame('Could not write parts-adjust.tsv', $c->add('6080', ['part' => '3001', 'color' => '4', 'quantity' => '1'])['error']);
        }
    }
}
