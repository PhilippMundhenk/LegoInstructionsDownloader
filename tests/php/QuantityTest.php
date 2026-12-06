<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Api;
use Studstash\Catalog;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Mode;
use Studstash\Library;
use Studstash\Meta;
use Studstash\PartsInventory;
use Studstash\PartsLibrary;

final class QuantityTest extends TestCase
{
    /** changes need advanced mode (#14) */
    private const ADVANCED = [Mode::COOKIE => 'advanced'];
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];

    public function testSetQuantity(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Castle\nquantity: 3\n");
        $this->file('30640/name.txt', "Cute Pug\n");
        $lib = new Library($this->dir);
        $this->assertSame(['ok' => true, 'error' => null, 'quantity' => 2], $lib->setQuantity('6080', ' 2 '));
        $this->assertSame('2', Meta::read("{$this->dir}/sets/lego/6080/set.txt")->get('quantity'));
        $this->assertSame(1, $lib->setQuantity('6080', '1')['quantity']);
        $this->assertFalse(Meta::read("{$this->dir}/sets/lego/6080/set.txt")->has('quantity'), '1 is what a missing key means');
        $this->assertSame(999, $lib->setQuantity('30640', '999')['quantity'], 'an old folder gets a set.txt');
        $this->assertSame('999', Meta::read("{$this->dir}/30640/set.txt")->get('quantity'));
        $this->assertSame('Cute Pug', Meta::read("{$this->dir}/30640/set.txt")->get('name'));
        foreach (['0', '-1', '1000', '2.5', 'two', ''] as $bad) {
            $this->assertFalse($lib->setQuantity('6080', $bad)['ok'], $bad);
        }
        $this->assertSame('Set not found', $lib->setQuantity('9999', '2')['error']);
        $this->assertSame('Invalid set id: ../x', $lib->setQuantity('../x', '2')['error']);
    }

    public function testApi(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $api = Api::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LOG_FILE' => "{$this->dir}/log"]), new I18n('en'));
        $this->assertSame(['ok' => true, 'quantity' => 4], $api->handle('POST', 'quantity', ['set_id' => 'lego/6080', 'quantity' => '4'], self::OK, [], self::ADVANCED)->data());
        $this->assertStringContainsString('set lego/6080: 4 copies', (string) file_get_contents("{$this->dir}/log"));
        $bad = $api->handle('POST', 'quantity', ['set_id' => 'lego/6080', 'quantity' => '0'], self::OK, [], self::ADVANCED);
        $this->assertSame([400, 'Quantity must be a whole number from 1 to 999'], [$bad->status, $bad->data()['error']]);
        $this->assertSame(405, $api->handle('GET', 'quantity', ['set_id' => 'lego/6080', 'quantity' => '2'], self::OK)->status);
        $this->assertSame(403, $api->handle('POST', 'quantity', ['set_id' => 'lego/6080', 'quantity' => '2'], ['HTTP_HOST' => 'x'])->status);
    }

    public function testTheLibraryCountsEveryCopy(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/10002/set.txt', "name: Car\n");
        $inv = PartsInventory::fromCatalog(new Catalog($this->dir), '10002-1');
        PartsInventory::write("{$this->dir}/sets/lego/10002/parts.tsv", $inv['meta'], $inv['rows']);
        $count = fn (): int => array_sum(array_column((new PartsLibrary(new Library($this->dir), new Catalog($this->dir)))->totals()['rows'], 'quantity'));
        $this->assertSame(7, $count());
        (new Library($this->dir))->setQuantity('10002', '3');
        $this->assertSame(21, $count());
    }
}
