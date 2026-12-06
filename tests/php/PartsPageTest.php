<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\I18n;
use Studstash\Library;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;
use Studstash\PartsPage;

final class PartsPageTest extends TestCase
{
    use CatalogFixture;

    private function render(string $set = '', string $locale = 'en'): string
    {
        $catalog = new Catalog($this->dir);
        return PartsPage::render(new PartsLibrary(new Library($this->dir), $catalog), $catalog, new I18n($locale), [], '9', $set);
    }

    public function testWithoutACatalog(): void
    {
        $html = $this->render();
        $this->assertStringContainsString('<title>Parts · Studstash</title>', $html);
        $this->assertStringContainsString('<a class="nav-link" href="parts.php" aria-current="page">Parts</a>', $html);
        $this->assertStringContainsString('Download it first. <a href="catalog.php">Open the catalog</a>', $html);
        $this->assertStringNotContainsString('id="parts-list"', $html);
    }

    public function testWithoutParts(): void
    {
        $this->installCatalog();
        $this->assertStringContainsString('No parts yet.', $this->render());
    }

    public function testTheLibrary(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/6080/set.txt', "name: <Castle>\n");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), '6080-1');
        PartsInventory::write("{$this->dir}/sets/lego/6080/parts.tsv", $inv['meta'], $inv['rows']);
        $this->file('sets/lego/7696/set.txt', "name: x\n");
        $html = $this->render('lego/6080');
        $this->assertStringContainsString('<link rel="stylesheet" href="css/parts.css?v=9">', $html);
        $this->assertStringContainsString('<script src="js/parts.js?v=9"></script>', $html);
        $this->assertStringContainsString('8 different parts, 32 pieces', $html);
        $this->assertStringContainsString('<option value="lego/6080" selected>6080 &lt;Castle&gt;</option>', $html);
        $this->assertStringContainsString('<option value="47">Trans-Clear</option>', $html);
        $this->assertStringContainsString('<option value="59">Minifig Heads</option>', $html);
        $this->assertStringContainsString('src="part-image.php?part=4073&amp;color=14"', $html);
        $this->assertStringContainsString('<span class="part-img part-img--none" aria-hidden="true"></span>', $html, '3062b has no picture');
        $this->assertStringContainsString('data-quantity="4"', $html);
        $this->assertStringContainsString('<span class="swatch" data-rgb="C91A09"></span>Red', $html);
        $this->assertStringNotContainsString('class="spare"', $html, 'a chosen set shows its own quantities, without the spare hint');
        $this->assertStringContainsString('<span class="spare">incl. 1 spare</span>', $this->render());
        $this->assertStringContainsString('1 sets have no parts list yet', $html);
        $this->assertStringContainsString('href="parts-export.php?format=bricklink" download', $html);
        $this->assertStringContainsString('"parts.summary":"%d different parts, %d pieces"', $html);
        $this->assertStringNotContainsString('value="lego/6080" selected', $this->render('lego/9999'), 'an unknown set is not preselected');
        $this->assertStringContainsString('8 verschiedene Teile', $this->render('', 'de'));
    }

    /** #121: the first PAGE rows that match, the rest page by page, filters on the server */
    public function testPagesAndFilters(): void
    {
        $this->installCatalog();
        $rows = '';
        for ($i = 0; $i < PartsPage::PAGE + 50; $i++) {
            $rows .= sprintf("p%04d\t%d\t2\t0\tpart\n", $i, $i % 2 === 0 ? 4 : 14);
        }
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $this->file('sets/lego/6080/parts.tsv', "part\tcolor\tquantity\tspare\tkind\n" . $rows . "3001\t4\t3\t0\tpart\n");
        $this->file('sets/lego/7696/set.txt', "name: Station\n");
        $this->file('sets/lego/7696/parts.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t5\t0\tpart\n");
        $catalog = new Catalog($this->dir);
        $library = new PartsLibrary(new Library($this->dir), $catalog);
        $html = PartsPage::render($library, $catalog, new I18n('en'), [], '9');
        $this->assertSame(PartsPage::PAGE, substr_count($html, '<li class="part-row"'));
        $this->assertStringContainsString('251 different parts, 508 pieces', $html);
        $this->assertStringContainsString('href="parts.php?offset=200" data-next="200">Show more</a>', $html);
        $next = PartsPage::fragment($library, $catalog, new I18n('en'), '', ['offset' => '200'])->data();
        $this->assertSame([51, 251, null], [substr_count($next['html'], '<li class="part-row"'), $next['shown'], $next['next']]);
        // the filters, as from the address (no script) and as the script asks
        $html = PartsPage::render($library, $catalog, new I18n('en'), [], '9', '', null, '', ['q' => 'P00', 'color' => '14', 'cat' => '']);
        $this->assertStringContainsString('50 different parts, 100 pieces', $html);
        $this->assertStringContainsString('<option value="14" selected>Yellow</option>', $html);
        $this->assertStringContainsString('<p class="parts-more" hidden>', $html);
        $set = PartsPage::fragment($library, $catalog, new I18n('en'), '', ['set' => 'lego/7696', 'q' => '3001'])->data();
        $this->assertSame([1, 5], [$set['shown'], $set['pieces']]);
        $this->assertStringContainsString('data-quantity="5"', $set['html']);
        $cat = PartsPage::fragment($library, $catalog, new I18n('en'), '', ['cat' => '11', 'set' => 'nope', 'color' => 'red'])->data();
        $this->assertSame(1, $cat['shown'], 'only 3001 is a brick; an unknown set and colour are ignored');
        $this->assertSame(['q' => '', 'color' => '', 'cat' => '', 'set' => ''], PartsPage::filters(['q' => ['x'], 'cat' => 'x'], []));
        $this->assertSame(0, PartsPage::fragment($library, new Catalog("{$this->dir}/none"), new I18n('en'), '', [])->data()['shown'], 'no catalog');
        // a row from a loose lot, corrected and with lost pieces
        $this->file('loose-parts/pick.tsv', "# name: Pick a Brick\npart\tcolor\tquantity\tspare\tkind\n3001\t4\t2\t0\tpart\n");
        $this->file('sets/lego/7696/parts-adjust.tsv', "part\tcolor\tquantity\tspare\tkind\tnote\tdate\n3001\t4\t1\t0\tpart\t\t2026-12-06\n");
        $this->file('sets/lego/7696/missing.tsv', "part\tcolor\tquantity\tspare\tkind\tnote\tdate\n3001\t4\t2\t0\tpart\t\t2026-12-06\n");
        $row = PartsPage::fragment(new PartsLibrary(new Library($this->dir), $catalog), $catalog, new I18n('en'), '', ['q' => '3001'])->data()['html'];
        $this->assertStringContainsString('<a href="loose.php">Pick a Brick</a> ×2', $row);
        $this->assertStringContainsString('<span class="corrected">corrected</span>', $row);
        $this->assertStringContainsString('<span class="lost">', $row);
    }

    /** #121: the totals are computed once and kept while nothing they depend on changes */
    public function testTheTotalsAreCached(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/7696/set.txt', "name: Station\n");
        $this->file('sets/lego/7696/parts.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t5\t0\tpart\n");
        // one PartsLibrary per request, as on the server
        $library = fn (): PartsLibrary => new PartsLibrary(new Library($this->dir), new Catalog($this->dir));
        $this->assertSame(5, $library()->totals()['rows'][0]['quantity']);
        $cache = "{$this->dir}/cache/parts-totals-" . md5('') . '.json';
        $this->assertFileExists($cache);
        // what is in the cache is what the page gets while nothing changed
        $data = json_decode((string) file_get_contents($cache), true);
        $data['totals']['rows'][0]['quantity'] = 99;
        file_put_contents($cache, json_encode($data));
        $this->assertSame(99, $library()->totals()['rows'][0]['quantity']);
        // a change of the set (the app writes a new file) is seen at once
        \Studstash\AtomicFile::write("{$this->dir}/sets/lego/7696/parts.tsv", "part\tcolor\tquantity\tspare\tkind\n3001\t4\t6\t0\tpart\n");
        $this->assertSame(6, $library()->totals()['rows'][0]['quantity']);
        // as are a new loose parts lot, a copy count, a tag filter of its own
        $fingerprint = $library()->fingerprint();
        $this->file('loose-parts/lot.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t1\t0\tpart\n");
        $this->assertNotSame($fingerprint, $library()->fingerprint());
        $this->assertNotSame($library()->fingerprint(), $library()->fingerprint('location=Attic'));
        // the tag filter's choices are kept the same way
        $this->file('tags/location.txt', "name: Location\nvalue: Attic\n");
        \Studstash\AtomicFile::write("{$this->dir}/sets/lego/7696/set.txt", "name: Station\ntag: location=Attic\n");
        $this->assertSame(['location=Attic' => 'Location: Attic'], $library()->tagOptions());
        $this->assertSame(['location=Attic' => 'Location: Attic'], $library()->tagOptions(), 'from the cache');
        // a broken cache file is computed again
        file_put_contents($cache, 'not json');
        $this->assertSame(7, $library()->totals()['rows'][0]['quantity']);
    }
}
