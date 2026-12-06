<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\I18n;
use Studstash\Library;
use Studstash\MissingPage;
use Studstash\MissingParts;
use Studstash\PartsExport;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;

final class MissingPartsTest extends TestCase
{
    use CatalogFixture;

    private function owned(string $set, string $extra = ''): void
    {
        $this->file("sets/lego/$set/set.txt", "name: Set $set\n$extra");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), "$set-1");
        PartsInventory::write("{$this->dir}/sets/lego/$set/parts.tsv", $inv['meta'], $inv['rows']);
    }

    private function missing(): MissingParts
    {
        return new MissingParts(new Library($this->dir));
    }

    public function testRefusals(): void
    {
        $this->installCatalog();
        $this->owned('6080', "quantity: 2\n");
        $m = $this->missing();
        $line = ['part' => '3001', 'color' => '4', 'spare' => '0', 'kind' => 'part'];
        $this->assertSame('Invalid set id: ../x', $m->set('../x', $line + ['quantity' => '1'])['error']);
        $this->assertSame('Set not found', $m->set('lego/1234', $line + ['quantity' => '1'])['error']);
        $this->assertSame('Quantity must be a whole number, 0 or more', $m->set('lego/6080', $line + ['quantity' => '-1'])['error']);
        $this->assertSame('Quantity must be a whole number, 0 or more', $m->set('lego/6080', $line)['error']);
        $this->assertSame('This part is not in the parts list of the set', $m->set('lego/6080', ['color' => '1'] + $line + ['quantity' => '1'])['error']);
        $this->assertSame('This part is not in the parts list of the set', $m->set('lego/6080', ['spare' => '1'] + $line + ['quantity' => '1'])['error']);
        // 10 per copy, 2 copies
        $this->assertSame('At most 20 can be missing', $m->set('lego/6080', $line + ['quantity' => '21'])['error']);
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/6080/missing.tsv");
        $this->assertSame(['ok' => true, 'error' => null], $m->set('lego/6080', $line + ['quantity' => '0']), 'nothing to remove');
        $this->assertFileDoesNotExist("{$this->dir}/sets/lego/6080/missing.tsv", 'no empty file');
    }

    public function testMarkChangeAndClear(): void
    {
        $this->installCatalog();
        $this->owned('6080');
        $m = $this->missing();
        $this->assertTrue($m->set('lego/6080', ['part' => '3001', 'color' => '4', 'spare' => '0', 'kind' => 'part', 'quantity' => '1', 'note' => "lost\tunder the sofa"])['ok']);
        $this->assertTrue($m->set('6080', ['part' => '4073', 'color' => '14', 'spare' => '1', 'kind' => 'part', 'quantity' => '1'])['ok']);
        $this->assertTrue($m->set('lego/6080', ['part' => 'fig-000001', 'color' => '-', 'kind' => 'minifig', 'quantity' => '1'])['ok']);
        $this->assertTrue($m->set('lego/6080', ['part' => '3001', 'color' => '4', 'spare' => '0', 'kind' => 'part', 'quantity' => '3'])['ok']);
        $dir = "{$this->dir}/sets/lego/6080";
        $today = gmdate('Y-m-d');
        $this->assertSame(
            "part\tcolor\tquantity\tspare\tkind\tnote\tdate\n4073\t14\t1\t1\tpart\t\t$today\nfig-000001\t-\t1\t0\tminifig\t\t$today\n3001\t4\t3\t0\tpart\t\t$today\n",
            file_get_contents("$dir/missing.tsv"),
            'one line per inventory line, the latest count last',
        );
        $this->assertSame(5, MissingParts::count($dir));
        $this->assertTrue($m->set('lego/6080', ['part' => '4073', 'color' => '14', 'spare' => '1', 'kind' => 'part', 'quantity' => '0'])['ok']);
        $this->assertSame(['fig-000001', '3001'], array_column(MissingParts::read($dir), 'part'));
        // lines a person wrote by hand with 0 or less do not count
        file_put_contents("$dir/missing.tsv", "part\tcolor\tquantity\tspare\tkind\n3001\t4\t0\t0\tpart\n3023\t0\t-2\t0\tpart\n");
        $this->assertSame([], MissingParts::read($dir));
        $this->assertSame(0, MissingParts::count("{$this->dir}/sets/lego/none"));
    }

    public function testIncompleteSetsWantedListAndLibrary(): void
    {
        $this->installCatalog();
        $this->owned('6080', "quantity: 2\n");
        $this->owned('10002');
        $this->owned('30640', "sold: 2026-01-01\n");
        $this->file('sets/lego/6080/missing.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t3\t0\tpart\nfig-000001\t-\t1\t0\tminifig\n3024\t15\t1\t1\tpart\n");
        $this->file('sets/lego/10002/missing.tsv', "part\tcolor\tquantity\tspare\tkind\n3024\t0\t2\t0\tpart\n");
        $this->file('sets/lego/30640/missing.tsv', "part\tcolor\tquantity\tspare\tkind\n3003\t15\t1\t0\tpart\n");
        $m = $this->missing();
        $this->assertSame(['lego/6080', 'lego/10002'], array_column($m->incomplete(), 'id'), 'sold sets are not incomplete');
        $catalog = new Catalog($this->dir);
        $this->assertSame([
            ['part' => '970c00', 'color' => '0', 'quantity' => 1],
            ['part' => '973c01', 'color' => '1', 'quantity' => 1],
            ['part' => '3001', 'color' => '4', 'quantity' => 3],
            ['part' => '3024', 'color' => '0', 'quantity' => 2],
            ['part' => '3024', 'color' => '15', 'quantity' => 1],
            ['part' => '3626c', 'color' => '14', 'quantity' => 1],
        ], $m->wanted($catalog), 'a missing minifigure is wanted as its parts');

        $library = new PartsLibrary(new Library($this->dir), $catalog);
        $csv = PartsExport::respond($library, $catalog, 'rebrickable', $m);
        $this->assertStringStartsWith("Part,Color,Quantity\n970c00,0,1\n", $csv->body);
        $this->assertSame(400, PartsExport::respond($library, $catalog, 'zip', $m)->status);

        $rows = [];
        foreach ($library->totals()['rows'] as $r) {
            $rows["{$r['part']}\t{$r['color']}"] = $r;
        }
        $this->assertSame([17, 3, ['lego/6080' => 17]], [$rows["3001\t4"]['quantity'], $rows["3001\t4"]['missing'], $rows["3001\t4"]['sets']]);
        $this->assertSame([3, 1], [$rows["3626c\t14"]['quantity'], $rows["3626c\t14"]['missing']], '4 heads in 2 copies, one figure lost');
        $this->assertSame(3, $rows["3024\t15"]['quantity'], '2 spares per copy, one lost');
        $this->assertSame(['lego/10002' => 3], $rows["3024\t0"]['sets'], '5 with the spare, 2 lost');
    }

    public function testSparesOffSkipLostSpares(): void
    {
        $this->installCatalog();
        $this->owned('6080', "spares: no\n");
        $this->file('sets/lego/6080/missing.tsv', "part\tcolor\tquantity\tspare\tkind\n3024\t15\t1\t1\tpart\n");
        $totals = (new PartsLibrary(new Library($this->dir), new Catalog($this->dir)))->totals();
        $this->assertNotContains('3024', array_column($totals['rows'], 'part'), 'neither the spares nor their loss count');
    }

    public function testPage(): void
    {
        $this->installCatalog();
        $html = MissingPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [], '5');
        $this->assertStringContainsString('No set misses parts.', $html);
        $this->assertStringContainsString('<a href="missing.php" aria-current="page">Missing</a>', $html);
        $this->assertStringNotContainsString('list=missing', $html);

        $this->owned('6080');
        $this->file('sets/lego/6080/missing.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t3\t0\tpart\nfig-000001\t-\t1\t0\tminifig\n3062b\t47\t1\t0\tpart\n4073\t14\t1\t1\tpart\n");
        $html = MissingPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('de'), [], '5');
        $this->assertStringContainsString('1 unvollständige Sets, 6 Teile fehlen', $html);
        $this->assertStringContainsString('href="set.php?id=lego%2F6080">6080 Set 6080</a>', $html);
        $this->assertStringContainsString('href="parts-export.php?format=bricklink&amp;list=missing"', $html);
        $this->assertStringContainsString('<span class="part-num">fig-000001</span> <span class="part-name">Sample Knight</span>', $html);
        $this->assertStringContainsString('part-image.php?part=3001&amp;color=4', $html);
        $this->assertStringContainsString('<span class="part-img part-img--none" aria-hidden="true"></span>', $html, '3062b has no picture');
        $this->assertStringContainsString('Yellow · Ersatz', $html);
    }
}
