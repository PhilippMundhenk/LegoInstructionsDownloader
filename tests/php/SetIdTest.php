<?php

declare(strict_types=1);

namespace Studstash\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Studstash\SetId;

final class SetIdTest extends TestCase
{
    public function testBareNumberIsLego(): void
    {
        $id = SetId::parse(' 31099 ');
        $this->assertSame('lego', $id->brand);
        $this->assertSame('lego/31099', $id->id());
        $this->assertSame('sets/lego/31099', $id->path());
        $this->assertSame('31099', $id->baseNumber());
        $this->assertNull($id->variant());
    }

    public function testVariants(): void
    {
        $id = SetId::parse('6080-2');
        $this->assertSame('lego/6080-2', $id->id());
        $this->assertSame('6080', $id->baseNumber());
        $this->assertSame('2', $id->variant());
    }

    public function testOtherBrands(): void
    {
        $this->assertSame('nanoblock/NBH-123', SetId::parse('nanoblock/NBH-123')->id());
        $this->assertNull(SetId::parse('nanoblock/NBH-123')->variant());
        $this->assertSame('custom/grandmas_castle', SetId::parse('custom/grandmas_castle')->id());
    }

    /** @return list<array{string}> */
    public static function invalid(): array
    {
        return [[''], ['abc'], ['123456789'], ['../etc'], ['31099/../../x'], ['lego/abc'], ['lego/1-1234'],
            ['Lego/1'], ['x/.hidden'], ['x/a.b'], ['x/a/b'], ['1; rm -rf /'], ['$(id)'], ["1\n2"]];
    }

    #[DataProvider('invalid')]
    public function testInvalid(string $raw): void
    {
        $this->assertNull(SetId::parse($raw));
    }
}
