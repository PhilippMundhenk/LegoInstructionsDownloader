<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\I18n;
use Studstash\Library;
use Studstash\PartsInventory;
use Studstash\SetPage;

final class SetPageTest extends TestCase
{
    use CatalogFixture;

    /** @return array{0: int, 1: string} */
    private function render(string $id, string $locale = 'en'): array
    {
        return SetPage::render(new Library($this->dir), new Catalog($this->dir), new I18n($locale), [], '5', $id);
    }

    public function testUnknownSet(): void
    {
        foreach (['9999', '../etc', ''] as $id) {
            [$status, $html] = $this->render($id);
            $this->assertSame(404, $status);
            $this->assertStringContainsString('This set does not exist.', $html);
            $this->assertStringNotContainsString('quantity-form', $html);
        }
    }

    public function testLinksToTheViewerOnlyWithInstructions(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $this->file('sets/lego/6080/a.pdf', '%PDF-1.4');
        $this->file('sets/lego/6080/b.pdf', '%PDF-1.4');
        $this->file('sets/lego/6081/set.txt', "name: Harbor\n");
        [, $html] = $this->render('lego/6080');
        $this->assertStringContainsString('href="viewer.php?id=lego%2F6080&amp;doc=2">Open instructions 2</a>', $html);
        [, $none] = $this->render('lego/6081');
        $this->assertStringNotContainsString('viewer.php', $none);
    }

    public function testSetWithItsPartsAndCopies(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/6080/set.txt', "name: <Old> Castle\nquantity: 2\nyear: 1984\ntheme: Sample Castle\npieces: 679\nimage: 6080_Prod.jpg\n");
        $this->file('sets/lego/6080/6080_Prod.jpg', 'x');
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), '6080-1');
        PartsInventory::write("{$this->dir}/sets/lego/6080/parts.tsv", $inv['meta'], $inv['rows']);
        [$status, $html] = $this->render('lego/6080');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>&lt;Old&gt; Castle · Studstash</title>', $html);
        $this->assertStringContainsString('<a class="nav-link" href="parts.php" aria-current="page">Parts</a>', $html);
        $this->assertStringContainsString('#6080 · 1984 · Sample Castle · 679 pieces', $html);
        $this->assertStringContainsString('src="/downloads/sets/lego/6080/6080_Prod.jpg"', $html);
        $this->assertStringContainsString('data-id="lego/6080"', $html);
        $this->assertStringContainsString('max="999" step="1" value="2"', $html);
        $this->assertStringContainsString('Per copy; the parts library counts them 2 times.', $html);
        $this->assertStringContainsString('Inventory version 1 of 1.', $html);
        $this->assertStringContainsString('href="parts.php?set=lego%2F6080"', $html);
        $this->assertStringContainsString('<span class="part-name">Sample Knight</span>', $html);
        $this->assertStringContainsString('<div class="part-color">Minifigure</div>', $html);
        $this->assertStringContainsString('<span class="part-name">Brick 2 x 4</span>', $html);
        $this->assertStringContainsString('<span class="swatch" data-rgb="C91A09"></span>Red', $html);
        $this->assertStringContainsString('<span class="spare">spare</span>', $html);
        $this->assertStringContainsString('src="part-image.php?part=3001&amp;color=4"', $html);
        $this->assertStringContainsString('<span class="part-img part-img--none" aria-hidden="true"></span>', $html);
        $this->assertStringContainsString('<script src="js/set.js?v=5"></script>', $html);
        $this->assertStringContainsString('"setpage.saved":"Saved: %d copies."', $html);
    }

    public function testSetWithoutPartsList(): void
    {
        $this->file('30640/name.txt', 'Cute Pug');
        [$status, $html] = $this->render('30640', 'de');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('Noch keine Teileliste.', $html);
        $this->assertStringContainsString('value="1"', $html);
        $this->assertStringNotContainsString('set-picture', $html);
    }

    public function testScriptKeysAreTranslated(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/set.js');
        preg_match_all("/tr\\('([a-z_.]+)'/", $script, $m);
        foreach (array_unique($m[1]) as $key) {
            $this->assertContains($key, SetPage::JS_KEYS, "$key used in set.js");
        }
    }
}
