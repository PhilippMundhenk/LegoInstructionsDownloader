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
        $this->assertStringContainsString('data-sets="{&quot;lego\/6080&quot;:4}" data-quantity="4"', $html);
        $this->assertStringContainsString('<span class="swatch" data-rgb="C91A09"></span>Red', $html);
        $this->assertStringContainsString('<span class="spare">incl. 1 spare</span>', $html);
        $this->assertStringContainsString('1 sets have no parts list yet', $html);
        $this->assertStringContainsString('href="parts-export.php?format=bricklink" download', $html);
        $this->assertStringContainsString('"parts.summary":"%d different parts, %d pieces"', $html);
        $this->assertStringNotContainsString('value="lego/6080" selected', $this->render('lego/9999'), 'an unknown set is not preselected');
        $this->assertStringContainsString('8 verschiedene Teile', $this->render('', 'de'));
    }
}
