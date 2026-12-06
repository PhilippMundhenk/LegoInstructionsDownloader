<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\I18n;
use Studstash\LooseMinifigs;
use Studstash\LooseParts;
use Studstash\LoosePage;
use Studstash\Mode;
use Studstash\SourceSim\Simulator;

final class LoosePageTest extends TestCase
{
    use CatalogFixture;

    private function render(string $locale = 'en'): string
    {
        // advanced mode (#14) unless a test says otherwise
        return LoosePage::render($this->dir, '/downloads', new Catalog($this->dir), new I18n($locale), [Mode::COOKIE => 'advanced'], '3');
    }

    public function testSimpleModeShowsNoForms(): void
    {
        $html = LoosePage::render($this->dir, '/downloads', new Catalog($this->dir), new I18n('en'), [], '3');
        $this->assertStringContainsString('data-mode="simple"', $html);
        $this->assertStringNotContainsString('<form class="corrections-form', $html);
        $this->assertStringNotContainsString('data-action="lot_delete"', $html);
    }

    public function testEmpty(): void
    {
        $html = $this->render();
        $this->assertStringContainsString('<title>Loose parts and minifigures · Studstash</title>', $html);
        $this->assertStringContainsString('<a class="nav-link" href="loose.php" aria-current="page">Loose parts</a>', $html);
        $this->assertStringContainsString('No lots yet.', $html);
        $this->assertStringContainsString('No loose minifigures yet.', $html);
        $this->assertStringContainsString('data-action="lot_import"', $html);
        $this->assertStringContainsString('<script src="js/corrections.js?v=3"></script>', $html);
    }

    public function testLotsAndFigures(): void
    {
        $this->installCatalog();
        $lots = new LooseParts($this->dir);
        $slug = (string) $lots->create('<Pick> a Brick', 'store', '2026-11-20')['slug'];
        $lots->addPart($slug, ['part' => '3001', 'color' => '4', 'quantity' => '12', 'note' => 'cup']);
        $figs = new LooseMinifigs($this->dir, new Catalog($this->dir));
        $photo = $this->file('p.png', (string) base64_decode(Simulator::PNG));
        $figs->add(['name' => 'Factory', 'source' => 'LEGOLAND', 'date' => '2026-08-14'], ['path' => $photo, 'name' => 'p.png']);
        $figs->add(['catalog' => 'fig-000001', 'quantity' => '2']);
        $html = $this->render();
        $this->assertStringContainsString('<h4>&lt;Pick&gt; a Brick</h4>', $html);
        $this->assertStringContainsString('store · 2026-11-20 · 12 pieces', $html);
        $this->assertStringContainsString('<span class="part-line-name">Brick 2 x 4</span>', $html);
        $this->assertStringContainsString('Red</span>', $html);
        $this->assertStringContainsString('<span class="correction-note">cup</span>', $html);
        $this->assertStringContainsString('data-picker', $html, 'the part picker');
        $this->assertStringContainsString('data-action="lot_remove" data-lot="2026-11-pick-a-brick" data-index="0"', $html);
        $this->assertStringContainsString('data-confirm="Delete &lt;Pick&gt; a Brick? This cannot be undone."', $html);
        $this->assertStringContainsString('<option value="71">Light Bluish Gray</option>', $html);
        $this->assertStringContainsString('<option value="-">No colour</option>', $html);
        $this->assertStringContainsString('src="/downloads/loose-minifigs/factory/photo.png"', $html);
        $this->assertStringContainsString('Factory <span class="loose-badge">custom</span>', $html);
        $this->assertStringContainsString('Sample Knight <span class="loose-badge">fig-000001</span>', $html);
        $this->assertStringContainsString('Counts with the catalog&#039;s parts', $html);
        $this->assertStringContainsString('Neuer Posten', $this->render('de'));
    }
}
