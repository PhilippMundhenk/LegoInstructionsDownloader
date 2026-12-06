<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\BinsPage;
use Studstash\Catalog;
use Studstash\I18n;
use Studstash\Library;
use Studstash\MinifigsPage;
use Studstash\Minifigures;
use Studstash\Mode;
use Studstash\MissingPage;
use Studstash\MissingParts;
use Studstash\PartsExport;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;
use Studstash\PartsPage;
use Studstash\Tags;

/** The tag filter of the parts area (#100): counts only the sets that carry the tag. */
final class PartsTagFilterTest extends TestCase
{
    use CatalogFixture;

    private function owned(string $set, string $extra = ''): void
    {
        $this->file("sets/lego/$set/set.txt", "name: Set $set\n$extra");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), "$set-1");
        PartsInventory::write("{$this->dir}/sets/lego/$set/parts.tsv", $inv['meta'], $inv['rows']);
    }

    private function house(): void
    {
        $this->installCatalog();
        $this->file('tags/location.txt', "name: Location\nmandatory: no\nvalue: Kids room\nvalue: Basement\nvalue: Unused\n");
        $this->file('tags/old.txt', "name: Old\nmandatory: no\nvalue: x\n");
        $this->owned('6080', "tag: location=Kids room\n");
        $this->owned('10001', "tag: location=Basement\ntag: old=x\n");
        $this->owned('10002');
        $this->owned('375', "sold: 2026-01-01\ntag: location=Unused\n");
        $this->owned('7696', "tag: nogroup=1\n");
        $this->file('sets/lego/6080/missing.tsv', "part\tcolor\tquantity\tspare\tkind\nfig-000001\t-\t1\t0\tminifig\n");
        $this->file('sets/lego/10001/missing.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t1\t0\tpart\n");
        $this->file('loose-minifigs/pilot/minifig.txt', "name: Sample Pilot\ncatalog: fig-000002\nquantity: 1\n");
        $this->file('loose-parts/2026-11-lot.tsv', "# name: Lot\npart\tcolor\tquantity\tspare\tkind\n3001\t4\t5\t0\tpart\n");
    }

    private function parts(): PartsLibrary
    {
        return new PartsLibrary(new Library($this->dir), new Catalog($this->dir));
    }

    public function testOptionsFilterAndMatches(): void
    {
        $this->house();
        $tags = new Tags(new Library($this->dir));
        $this->assertSame(['location=Basement' => 'Location: Basement', 'location=Kids room' => 'Location: Kids room', 'old=x' => 'Old: x'], $tags->options(), 'sold sets and unknown groups do not count');
        $this->assertSame('location=Kids room', $tags->filter('location=Kids room'));
        $this->assertSame('', $tags->filter('location=Unused'), 'only tags of sets that are not sold');
        $this->assertSame('', $tags->filter('../x'));
        $this->assertSame('', $tags->filter(['location=Basement']));
        $this->assertTrue(Tags::matches(['tags' => []], ''));
        $this->assertTrue(Tags::matches(['tags' => ['location' => 'Basement']], 'location=Basement'));
        $this->assertFalse(Tags::matches(['tags' => ['location' => 'Basement']], 'location=Kids room'));
        $this->assertFalse(Tags::matches(['tags' => []], 'location=Basement'));
        $this->assertFalse(Tags::matches(['tags' => []], 'nonsense'));
    }

    public function testPartsLibraryCountsOnlyTaggedSets(): void
    {
        $this->house();
        $all = $this->parts()->totals();
        $kids = $this->parts()->totals('location=Kids room');
        $this->assertSame(['lego/6080' => 'Set 6080'], $kids['sets']);
        $this->assertSame([], $kids['missing']);
        $this->assertSame(['lego/6080'], array_values(array_unique(array_merge(...array_map('array_keys', array_column($kids['rows'], 'sets'))))));
        $this->assertLessThan(array_sum(array_column($all['rows'], 'quantity')), array_sum(array_column($kids['rows'], 'quantity')));
        $this->assertArrayHasKey('@lot/2026-11-lot', $all['sets']);
        $this->assertArrayNotHasKey('@lot/2026-11-lot', $kids['sets'], 'loose lots carry no tags');
        $this->assertArrayNotHasKey('@fig/pilot', $kids['sets']);
        $this->assertSame([], $this->parts()->totals('location=Nothing')['rows']);
    }

    public function testMissingMinifiguresAndExport(): void
    {
        $this->house();
        $missing = new MissingParts(new Library($this->dir));
        $ids = array_column($missing->incomplete(), 'id');
        sort($ids);
        $this->assertSame(['lego/10001', 'lego/6080'], $ids);
        $this->assertSame(['lego/10001'], array_column($missing->incomplete('location=Basement'), 'id'));
        $this->assertSame([['part' => '3001', 'color' => '4', 'quantity' => 1]], $missing->wanted(new Catalog($this->dir), 'location=Basement'));
        $this->assertSame([], $missing->incomplete('location=Nothing'));

        $figs = new Minifigures(new Library($this->dir), new Catalog($this->dir));
        $this->assertContains(true, array_column($figs->all(), 'loose'));
        $tagged = $figs->all('location=Kids room');
        $this->assertNotSame([], $tagged);
        $this->assertSame([false], array_values(array_unique(array_column($tagged, 'loose'))), 'loose figures carry no tags');
        $this->assertSame(['lego/6080'], array_values(array_unique(array_column($tagged, 'set_id'))));

        $catalog = new Catalog($this->dir);
        $csv = PartsExport::respond($this->parts(), $catalog, 'rebrickable', null, null, 'location=Basement')->body;
        $basement = $this->parts()->totals('location=Basement')['rows'];
        $this->assertCount(count($basement) + 1, explode("\n", trim($csv)), 'a header and the parts of the Basement sets only');
        $this->assertLessThan(count($this->parts()->totals()['rows']), count($basement));
        $this->assertStringContainsString('3001', PartsExport::respond($this->parts(), $catalog, 'rebrickable', $missing, null, 'location=Basement')->body);
    }

    public function testPagesShowTheFilter(): void
    {
        $this->house();
        $catalog = new Catalog($this->dir);
        $i18n = new I18n('en');
        $option = '<option value="location=Kids room" selected>Location: Kids room</option>';
        $pages = [
            'parts' => PartsPage::render($this->parts(), $catalog, $i18n, [], '9', '', null, 'location=Kids room'),
            'missing' => MissingPage::render(new Library($this->dir), $catalog, $i18n, [], '9', null, 'location=Kids room'),
            'minifigs' => MinifigsPage::render(new Library($this->dir), $catalog, $i18n, [], '9', '/downloads', null, 'location=Kids room'),
            'bins' => BinsPage::render($this->parts(), $catalog, $i18n, [], '9', $this->dir, new Mode(''), 'location=Kids room'),
        ];
        foreach ($pages as $name => $html) {
            $this->assertStringContainsString('<select id="tag-filter" name="tag">', $html, $name);
            $this->assertStringContainsString($option, $html, $name);
            $this->assertStringContainsString('<option value="location=Basement">Location: Basement</option>', $html, $name);
        }
        $this->assertStringContainsString('tag=location%3DKids%20room', $pages['parts']);
        $this->assertStringContainsString('list=missing&amp;tag=location%3DKids%20room', $pages['missing']);
        $this->assertStringNotContainsString('Set 10001', $pages['missing'], 'the Basement set is not listed');
        $this->assertStringContainsString('lego/6080', $pages['parts']);
        $this->assertStringNotContainsString('data-sets="{&quot;lego\/10001', $pages['parts']);

        // without tags in use the filter is not offered
        $plain = PartsPage::render(new PartsLibrary(new Library($this->dir . '/nowhere'), $catalog), $catalog, $i18n, [], '9');
        $this->assertStringNotContainsString('id="tag-filter"', $plain);
    }
}
