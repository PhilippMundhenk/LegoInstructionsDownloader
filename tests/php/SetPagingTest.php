<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\I18n;
use Studstash\Library;
use Studstash\Mode;
use Studstash\Page;

/** The collection page shows a page of cards; the next ones, the filters and "Show more" ask the server (#124). */
final class SetPagingTest extends TestCase
{
    private function sets(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $number = 10000 + $i;
            $this->file("sets/lego/$number/set.txt", "id: lego/$number\nname: " . ($i % 2 === 0 ? 'Red plane' : 'Blue boat') . " $i\n" . ($i === 3 ? "sold: 2026-01-01\n" : ''));
        }
    }

    public function testFirstPageAndTheLinkForTheNext(): void
    {
        $this->sets(60);
        $html = Page::index(new Library($this->dir), new I18n('en'), [], '1');
        $this->assertSame(Page::SETS_PAGE, substr_count($html, '<li class="card'));
        $this->assertStringContainsString('data-total="59"', $html);
        $this->assertStringContainsString('data-next="24"', $html);
        $this->assertStringContainsString('href="?show=48"', $html);
        $this->assertStringContainsString('59 sets', $html);
    }

    public function testShowMoreWithoutScript(): void
    {
        $this->sets(60);
        $html = Page::index(new Library($this->dir), new I18n('en'), [], '1', null, [], ['show' => '48', 'q' => 'plane']);
        $this->assertSame(30, substr_count($html, '<li class="card'));
        $this->assertStringNotContainsString('data-next=', $html);
        $this->assertStringContainsString('30 sets', $html);
    }

    public function testFragmentPagesAndFilters(): void
    {
        $this->sets(60);
        $lib = new Library($this->dir);
        $mode = new Mode('');
        $one = Page::setCards($lib, new I18n('en'), [], $mode, ['offset' => '0']);
        $this->assertSame(24, $one['next']);
        $this->assertSame(59, $one['count']);
        $this->assertSame(1, $one['sold']);
        $this->assertSame(24, substr_count($one['html'], '<li class="card'));
        $three = Page::setCards($lib, new I18n('en'), [], $mode, ['offset' => '48']);
        $this->assertNull($three['next']);
        $this->assertSame(11, substr_count($three['html'], '<li class="card'));
        $this->assertSame(30, Page::setCards($lib, new I18n('en'), [], $mode, ['q' => 'PLANE'])['count']);
        $this->assertSame(1, Page::setCards($lib, new I18n('en'), [], $mode, ['q' => '10007 blue'])['count']);
        $this->assertSame(0, Page::setCards($lib, new I18n('en'), [], $mode, ['brand' => 'cobi'])['count']);
        $this->assertSame(0, Page::setCards($lib, new I18n('en'), [], $mode, ['tag' => 'Shelf=A'])['count']);
        // sold sets only with the cookie, in advanced mode
        $advanced = [Mode::COOKIE => 'advanced', 'show_sold' => '1'];
        $this->assertSame(60, Page::setCards($lib, new I18n('en'), $advanced, $mode, [])['count']);
        $this->assertSame(59, Page::setCards($lib, new I18n('en'), ['show_sold' => '1'], $mode, [])['count']);
    }
}
