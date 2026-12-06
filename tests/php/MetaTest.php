<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Meta;

final class MetaTest extends TestCase
{
    public function testParseKeepsOrderListsCommentsAndUnknownLines(): void
    {
        $meta = Meta::parse("\xEF\xBB\xBF# comment\r\nname: Plane \ninstruction: a.pdf\ninstruction: b.pdf\nNot a key line\n\nempty:\n");
        $this->assertSame('Plane', $meta->get('name'));
        $this->assertSame(['a.pdf', 'b.pdf'], $meta->all('instruction'));
        $this->assertSame('', $meta->get('empty'));
        $this->assertNull($meta->get('missing'));
        $this->assertTrue($meta->has('name'));
        $this->assertFalse($meta->has('sold'));
        $this->assertSame("# comment\nname: Plane\ninstruction: a.pdf\ninstruction: b.pdf\nNot a key line\nempty: \n", $meta->toString());
    }

    public function testSetReplacesInPlaceAndAppendsNewKeys(): void
    {
        $meta = Meta::parse("a: 1\nb: 2\nb: 3\nc: 4\n");
        $meta->set('b', "x\ny");
        $meta->set('d', '5');
        $this->assertSame("a: 1\nb: x y\nc: 4\nd: 5\n", $meta->toString());
        $meta->set('a', null);
        $meta->setAll('c', ['6', '7']);
        $this->assertSame("b: x y\nc: 6\nc: 7\nd: 5\n", $meta->toString());
    }

    public function testInvalidKeyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Meta::parse('')->set('Bad Key', 'x');
    }

    public function testCleanCollapsesWhitespaceAndControlCharacters(): void
    {
        $this->assertSame('a b c', Meta::clean(" a\t\nb \x01\x7fc "));
    }

    public function testRead(): void
    {
        $this->assertNull(Meta::read("{$this->dir}/none.txt"));
        $this->assertSame('x', Meta::read($this->file('set.txt', "name: x\n"))->get('name'));
    }
}
