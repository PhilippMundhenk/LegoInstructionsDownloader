<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\I18n;
use Studstash\Library;
use Studstash\Mode;
use Studstash\Page;
use Studstash\SetOrder;

/** The order of the collection (#151): natural by set number, whatever the brand; more orders in advanced mode. */
final class SetOrderTest extends TestCase
{
    private function set(string $id, string $name, string $extra = ''): void
    {
        $this->file("sets/$id/set.txt", "id: $id\nname: $name\n$extra");
    }

    /** @return list<string> */
    private function ids(array $sets): array
    {
        return array_column($sets, 'id');
    }

    public function testNumbersAreNaturalAndIgnoreTheBrand(): void
    {
        $this->set('lego/60370', 'C');
        $this->set('lego/6080', 'A');
        $this->set('lego/10871', 'B');
        $this->set('lego/375-2', 'V2');
        $this->set('lego/375', 'V0');
        $this->set('lego/375-1', 'V1');
        $this->set('blocki/KB0401', 'K');
        $this->set('nanoblock/NBH-123', 'N');
        $this->set('cobi/2530', 'Cobi');
        $this->set('custom/MOC-12', 'M');
        $this->assertSame(
            ['lego/375', 'lego/375-1', 'lego/375-2', 'cobi/2530', 'lego/6080', 'lego/10871', 'lego/60370', 'blocki/KB0401', 'custom/MOC-12', 'nanoblock/NBH-123'],
            $this->ids((new Library($this->dir))->list()),
        );
    }

    public function testCompareNumbers(): void
    {
        $this->assertLessThan(0, SetOrder::compareNumbers('6080', '10871'));
        $this->assertLessThan(0, SetOrder::compareNumbers('6080', '6080-1'));
        $this->assertLessThan(0, SetOrder::compareNumbers('10871', 'A1'));
        $this->assertGreaterThan(0, SetOrder::compareNumbers('A1', '999'));
        $this->assertLessThan(0, SetOrder::compareNumbers('KB2', 'KB10'));
        $this->assertSame(0, SetOrder::compareNumbers('6080', '6080'));
    }

    public function testOtherOrders(): void
    {
        $this->set('lego/100', 'Banana', "year: 1999\npieces: 50\ntheme: Town\nadded: 2026-01-02\n");
        $this->set('lego/200', 'apple', "year: 2010\npieces: 900\ntheme: Castle\nadded: 2026-03-04\n");
        $this->set('blocki/300', 'Cherry', "added: 2026-02-03\n");
        $sets = (new Library($this->dir))->list();
        $this->assertSame(['lego/200', 'lego/100', 'blocki/300'], $this->ids(SetOrder::sort($sets, 'name')));
        $this->assertSame(['blocki/300', 'lego/100', 'lego/200'], $this->ids(SetOrder::sort($sets, 'brand')));
        $this->assertSame(['lego/200', 'lego/100', 'blocki/300'], $this->ids(SetOrder::sort($sets, 'year')));
        $this->assertSame(['lego/200', 'lego/100', 'blocki/300'], $this->ids(SetOrder::sort($sets, 'theme')));
        $this->assertSame(['lego/200', 'lego/100', 'blocki/300'], $this->ids(SetOrder::sort($sets, 'pieces')));
        $this->assertSame(['lego/200', 'blocki/300', 'lego/100'], $this->ids(SetOrder::sort($sets, 'added')));
        $this->assertSame(['lego/100', 'lego/200', 'blocki/300'], $this->ids(SetOrder::sort($sets, 'number')));
    }

    public function testThePageUsesTheChoiceOnlyInAdvancedMode(): void
    {
        $this->set('lego/100', 'Banana');
        $this->set('lego/200', 'Apple');
        $lib = new Library($this->dir);
        $mode = new Mode('');
        $names = fn (array $cookie, array $query = []): array => preg_match_all('#data-id="([^"]+)"#', Page::setCards($lib, new I18n('en'), $cookie, $mode, $query)['html'], $m) ? $m[1] : [];
        $advanced = [Mode::COOKIE => 'advanced'];
        $this->assertSame(['lego/100', 'lego/200'], $names($advanced));
        $this->assertSame(['lego/200', 'lego/100'], $names($advanced + ['sets_sort' => 'name']));
        $this->assertSame(['lego/100', 'lego/200'], $names($advanced + ['sets_sort' => 'name'], ['sort' => 'number']));
        $this->assertSame(['lego/100', 'lego/200'], $names($advanced + ['sets_sort' => 'bogus']));
        // simple mode keeps the number order and shows no choice
        $this->assertSame(['lego/100', 'lego/200'], $names(['sets_sort' => 'name']));
        $this->assertStringNotContainsString('id="sort-order"', Page::index($lib, new I18n('en'), [], '1'));
        $html = Page::index($lib, new I18n('en'), $advanced + ['sets_sort' => 'name'], '1');
        $this->assertStringContainsString('<option value="name" selected>Name</option>', $html);
        $this->assertStringContainsString('<option value="number">Set number</option>', $html);
    }
}
