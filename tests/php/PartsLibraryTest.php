<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\Library;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;

final class PartsLibraryTest extends TestCase
{
    use CatalogFixture;

    private function parts(string $set, int $quantity = 1, bool $sold = false): void
    {
        $this->file("sets/lego/$set/set.txt", "name: Set $set\n" . ($quantity > 1 ? "quantity: $quantity\n" : '') . ($sold ? "sold: 2026-01-01\n" : ''));
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), "$set-1");
        PartsInventory::write("{$this->dir}/sets/lego/$set/parts.tsv", $inv['meta'], $inv['rows']);
    }

    private function row(array $totals, string $part, string $color): ?array
    {
        foreach ($totals['rows'] as $r) {
            if ($r['part'] === $part && $r['color'] === $color) {
                return $r;
            }
        }
        return null;
    }

    public function testSumsOwnedSetsTimesQuantityWithMinifigParts(): void
    {
        $this->installCatalog();
        $this->parts('6080');
        $this->parts('10002', 2);
        $this->parts('30640', 1, true);
        $this->file('sets/lego/7696/set.txt', "name: No parts list\n");
        $totals = (new PartsLibrary(new Library($this->dir), new Catalog($this->dir)))->totals();

        $this->assertSame(['lego/6080' => 'Set 6080', 'lego/10002' => 'Set 10002'], $totals['sets']);
        $this->assertSame(['lego/7696'], $totals['missing']);
        $this->assertSame(
            ['part' => '3024', 'color' => '0', 'quantity' => 10, 'spare' => 2, 'sets' => ['lego/10002' => 10], 'name' => 'Plate 1 x 1', 'cat_id' => '14', 'image' => true],
            $this->row($totals, '3024', '0'),
        );
        $this->assertNull($this->row($totals, '3003', '15'), 'the sold set does not count');
        // two Sample Knights in 6080: their heads, torsos and legs
        $this->assertSame(2, $this->row($totals, '3626c', '14')['quantity']);
        $this->assertSame(['lego/6080' => 2], $this->row($totals, '970c00', '0')['sets']);
        $this->assertFalse($this->row($totals, '3062b', '47')['image']);
        $this->assertNull($this->row($totals, 'fig-000001', '-'), 'figures count as their parts');
        $this->assertSame(['970c00', '973c01', '3001', '3003', '3023', '3024', '3062b', '3626c', '4073'], array_values(array_unique(array_column($totals['rows'], 'part'))), 'natural order of the numbers');
    }

    public function testNegativeTotalsAndUnknownPartsAndFigures(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/1/set.txt', "name: Hand made\n");
        $this->file('sets/lego/1/parts.tsv', "part\tcolor\tquantity\tspare\tkind\n9999\t4\t3\t0\tpart\n3001\t4\t-2\t0\tpart\nfig-999\t-\t1\t0\tminifig\n");
        $totals = (new PartsLibrary(new Library($this->dir), new Catalog($this->dir)))->totals();
        $this->assertSame(['9999'], array_column($totals['rows'], 'part'));
        $this->assertSame(['', '', false], [$totals['rows'][0]['name'], $totals['rows'][0]['cat_id'], $totals['rows'][0]['image']]);
    }
}
