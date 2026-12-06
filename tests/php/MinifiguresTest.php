<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\HttpClient;
use Studstash\I18n;
use Studstash\Library;
use Studstash\Log;
use Studstash\LooseMinifigs;
use Studstash\MinifigsPage;
use Studstash\Mode;
use Studstash\Minifigures;
use Studstash\PartImages;
use Studstash\PartsApi;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;
use Studstash\SourceSim\Simulator;

final class MinifiguresTest extends TestCase
{
    use CatalogFixture;

    private function owned(string $set, string $extra = ''): void
    {
        $this->file("sets/lego/$set/set.txt", "name: Set $set\n$extra");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), "$set-1");
        PartsInventory::write("{$this->dir}/sets/lego/$set/parts.tsv", $inv['meta'], $inv['rows']);
    }

    private function collection(): void
    {
        $this->installCatalog();
        $this->owned('6080', "quantity: 2\n");
        $this->owned('10001');
        $this->owned('375', "sold: 2026-01-01\n");
        $this->file('sets/lego/6080/missing.tsv', "part\tcolor\tquantity\tspare\tkind\nfig-000001\t-\t1\t0\tminifig\n");
        $this->file('loose-minifigs/pilot/minifig.txt', "name: Sample Pilot, Blue\ncatalog: fig-000002\nquantity: 2\nlost: 1\nsource: Gift\ndate: 2026-08-14\n");
        $this->file('loose-minifigs/astronaut/minifig.txt', "name: Astronaut\nquantity: 1\nphoto: photo.png\nsource: LEGOLAND\n");
        $this->file('loose-minifigs/astronaut/photo.png', (string) base64_decode(Simulator::PNG));
        $this->file('loose-minifigs/astronaut/parts.tsv', "part\tcolor\tquantity\tspare\tkind\n3626c\t14\t1\t0\tpart\n");
    }

    public function testAllFiguresFromSetsAndLoose(): void
    {
        $this->collection();
        $all = (new Minifigures(new Library($this->dir), new Catalog($this->dir)))->all();
        $this->assertSame(['Astronaut', 'Sample Knight', 'Sample Pilot, Blue', 'Sample Pilot, Blue'], array_column($all, 'name'), 'the sold set is left out');
        [$astronaut, $knights, $pilotLoose, $pilotSet] = $all;
        $this->assertSame(['', 1, 0, true, 'photo.png', 'LEGOLAND', false], [$astronaut['fig'], $astronaut['quantity'], $astronaut['lost'], $astronaut['loose'], $astronaut['photo'], $astronaut['origin'], $astronaut['image']]);
        $this->assertSame(['fig-000001', 4, 1, false, 'lego/6080', '6080', 'Set 6080', true], [$knights['fig'], $knights['quantity'], $knights['lost'], $knights['loose'], $knights['set_id'], $knights['set_number'], $knights['set_title'], $knights['image']]);
        $this->assertSame(['pilot', 2, 1, 'Gift · 2026-08-14'], [$pilotLoose['slug'], $pilotLoose['quantity'], $pilotLoose['lost'], $pilotLoose['origin']]);
        $this->assertSame(['lego/10001', 1, 0], [$pilotSet['set_id'], $pilotSet['quantity'], $pilotSet['lost']]);
    }

    /** #143: a figure added by hand shows up, and is found by its own name, number, source and note */
    public function testLooseFiguresAreListedAndSearchable(): void
    {
        $this->installCatalog();
        $figs = new LooseMinifigs($this->dir, new Catalog($this->dir));
        $figs->add(['name' => 'Pirate Captain', 'source' => 'Convention', 'date' => '2026-09', 'note' => 'signed']);
        $figs->add(['catalog' => 'fig-000002', 'note' => 'from grandma']);
        $all = (new Minifigures(new Library($this->dir), new Catalog($this->dir)))->all();
        $this->assertSame(['Pirate Captain', 'Sample Pilot, Blue'], array_column($all, 'name'));
        $html = MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '5', '/downloads');
        $this->assertStringContainsString('data-source="loose"', $html);
        foreach (['data-search="pirate captain  ', 'convention', 'signed', 'sample pilot, blue fig-000002', 'from grandma'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString('2 minifigures, 0 lost', $html);
        // the forms to add and edit are on this page, and not for children
        $this->assertStringContainsString('data-action="fig_add"', $html);
        $this->assertStringContainsString('data-action="fig_update"', $html);
        $this->assertStringContainsString('found automatically', $html);
        $this->assertStringNotContainsString('value="fig-000001"', $html, 'the example number is never a value');
        $simple = MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [], '5', '/downloads');
        $this->assertStringNotContainsString('data-action="fig_add"', $simple);
        $this->assertStringNotContainsString('data-action="fig_update"', $simple);
        $this->assertStringContainsString('Pirate Captain', $simple);
    }

    public function testLostLooseFiguresAndTheLibrary(): void
    {
        $this->collection();
        $figs = new LooseMinifigs($this->dir, new Catalog($this->dir));
        $this->assertSame('At most 2 can be lost', $figs->setLost('pilot', '3')['error']);
        $this->assertSame('Lost must be a whole number, 0 or more', $figs->setLost('pilot', '-1')['error']);
        $this->assertSame('No such minifigure', $figs->setLost('../pilot', '1')['error']);
        $this->assertSame(['ok' => true, 'error' => null], $figs->setLost('pilot', '0'));
        $this->assertStringNotContainsString('lost:', (string) file_get_contents("{$this->dir}/loose-minifigs/pilot/minifig.txt"));
        $this->assertTrue($figs->setLost('pilot', '2')['ok']);
        $this->assertStringContainsString("lost: 2\n", (string) file_get_contents("{$this->dir}/loose-minifigs/pilot/minifig.txt"));
        // a lost: a person wrote by hand never goes beyond the quantity
        file_put_contents("{$this->dir}/loose-minifigs/astronaut/minifig.txt", "name: Astronaut\nlost: 7\n");
        $this->assertSame(1, $figs->all()['astronaut']['lost']);

        $rows = [];
        foreach ((new PartsLibrary(new Library($this->dir), new Catalog($this->dir)))->totals()['rows'] as $r) {
            $rows["{$r['part']}\t{$r['color']}"] = $r;
        }
        // heads: 4 knights in 6080 minus 1 lost, 1 pilot in 10001, no loose pilot, no astronaut
        $this->assertSame(['lego/6080' => 3, 'lego/10001' => 1], $rows["3626c\t14"]['sets']);
        if (!self::isRoot()) {
            chmod("{$this->dir}/loose-minifigs/pilot", 0555);
            $this->assertSame('Could not write minifig.txt', $figs->setLost('pilot', '1')['error']);
            chmod("{$this->dir}/loose-minifigs/pilot", 0777);
        }
    }

    public function testApi(): void
    {
        $this->collection();
        $api = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"));
        $ok = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
        $this->assertSame(['ok' => true], $api->handle('POST', 'fig_lost', [], ['fig' => 'pilot', 'quantity' => '2'], $ok)->data());
        $this->assertSame(400, $api->handle('POST', 'fig_lost', [], ['fig' => 'pilot', 'quantity' => '9'], $ok)->status);
        $this->assertSame(403, $api->handle('POST', 'fig_lost', [], ['fig' => 'pilot', 'quantity' => '1'], ['HTTP_HOST' => 'x'])->status);
        // simple mode is refused on the server
        $simple = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), null, new Mode(''));
        $refused = $simple->handle('POST', 'fig_lost', [], ['fig' => 'pilot', 'quantity' => '0'], $ok);
        $this->assertSame([403, 'simple_mode'], [$refused->status, $refused->data()['kind']]);
        $this->assertStringContainsString("lost: 2\n", (string) file_get_contents("{$this->dir}/loose-minifigs/pilot/minifig.txt"));
    }

    public function testPictures(): void
    {
        $this->installCatalog(base: SimServer::url());
        $images = new PartImages($this->dir, new Catalog($this->dir), new HttpClient(5, 0), new Log("{$this->dir}/log"));
        $r = $images->respond(['fig' => 'fig-000001']);
        $this->assertSame([200, 'image/png', Simulator::minifigPicture()], [$r->status, $r->contentType, $r->body]);
        $this->assertSame(404, $images->respond(['fig' => 'fig-999999'])->status);
        $this->assertSame(400, $images->respond(['fig' => '../x', 'part' => '3001', 'color' => '4'])->status);
    }

    public function testPage(): void
    {
        $this->installCatalog();
        $html = MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '5', '/downloads');
        $this->assertStringContainsString('No minifigures yet.', $html);
        $this->assertStringContainsString('<a href="minifigs.php" aria-current="page">Minifigures</a>', $html);

        $this->collection();
        $html = MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('de'), [Mode::COOKIE => 'advanced'], '5', '/downloads');
        $this->assertStringContainsString('8 Minifiguren, 2 verloren', $html);
        $this->assertStringContainsString('src="/downloads/loose-minifigs/astronaut/photo.png"', $html);
        $this->assertStringContainsString('src="part-image.php?fig=fig-000001"', $html);
        $this->assertStringContainsString('data-action="missing" data-set-id="lego/6080" data-part="fig-000001" data-color="-" data-spare="0" data-kind="minifig"', $html);
        $this->assertStringContainsString('aria-pressed="true" data-action="fig_lost" data-fig="pilot">Verloren</button>', $html);
        $this->assertStringContainsString('max="4" step="1" value="1" data-action="missing"', $html);
        $this->assertStringContainsString('Aus Set <a href="set.php?id=lego%2F6080">6080 Set 6080</a>', $html);
        $this->assertStringContainsString('<a class="fig-badge" href="#fig-sample-knight">Einzeln</a> Gift · 2026-08-14', $html);
        $this->assertStringContainsString('data-search="sample knight fig-000001 6080 set 6080  "', $html);
        $this->assertStringContainsString('data-source="loose" data-lost="1"', $html);
        $this->assertStringContainsString('<script src="js/minifigs.js?v=5"></script>', $html);
        $this->assertStringContainsString('"missing.failed":', $html);
        // one lost of one: no number to choose
        (new LooseMinifigs($this->dir, new Catalog($this->dir)))->setLost('astronaut', '1');
        $html = MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [Mode::COOKIE => 'advanced'], '5', '/downloads');
        $this->assertStringContainsString('<span class="missing-count">1 lost</span>', $html);
        // simple mode (#14) shows what is lost but cannot change it
        $html = MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [], '5', '/downloads', new Mode(''));
        $this->assertStringNotContainsString('missing-toggle', $html);
        $this->assertStringNotContainsString('type="number"', $html);
        $this->assertStringContainsString('<span class="missing-count">1 lost</span>', $html);
    }

    public function testScriptKeysAreInThePage(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/minifigs.js');
        preg_match_all("/tr\\('([a-z_.]+)'/", $script, $m);
        foreach (array_unique($m[1]) as $key) {
            $this->assertContains($key, MinifigsPage::JS_KEYS, "$key used in minifigs.js");
        }
    }
}
