<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartNumbers;
use Studstash\PartsApi;
use Studstash\PartsImport;
use Studstash\RebrickableApi;
use Studstash\SourceSim\RebrickableApiSim;

/** BrickLink numbers that differ from Rebrickable's (#162): the file, the imports, the API through the queue, the search. */
final class PartNumbersTest extends TestCase
{
    use CatalogFixture;

    private function api(string $key = RebrickableApiSim::KEY, string $base = ''): RebrickableApi
    {
        return new RebrickableApi($base !== '' ? $base : SimServer::url(), $key, 0, 5, static function (float $s): void {
        });
    }

    private function numbers(?RebrickableApi $api = null): PartNumbers
    {
        return new PartNumbers($this->dir, $api, new Log("{$this->dir}/log"));
    }

    public function testTheApiAndTheCacheFile(): void
    {
        $r = $this->api()->partsByBricklink('973px5');
        $this->assertSame(['status' => 'ok', 'parts' => ['973c01' => ['973px5']], 'error' => ''], $r);
        $this->assertSame(['3001' => ['3001old', '3001']], $this->api()->partsByBricklink('3001old')['parts']);
        $this->assertSame([], $this->api()->partsByBricklink('nobody1')['parts']);
        $this->assertSame('error', $this->api()->partsByBricklink('errbl1')['status']);
        $this->assertSame('unauthorized', $this->api('wrong')->partsByBricklink('973px5')['status']);
        $this->assertSame('error', $this->api(base: 'http://127.0.0.1:9')->partsByBricklink('973px5')['status']);

        $n = $this->numbers($this->api());
        $n->record('973PX5', '973c01', 'import', 1796000000);
        $n->record('973px5', '973c01', 'api', 1796000000);
        $n->record('bad number', '973c01', 'api');
        $this->assertSame(['973c01'], $n->lookup('973px5'));
        $this->assertCount(1, $n->rows());
        $n->record('nobody1', '-', 'api', 1796000000);
        $this->assertTrue($n->checkedNone('nobody1', 1796000000 + 86400));
        $this->assertFalse($n->checkedNone('nobody1', 1796000000 + 31 * 86400), 'asked again after 30 days');
        $this->assertFalse($n->checkedNone('other1'));
        $n->record('nobody1', '3001', 'api', 1796000000);
        $this->assertSame(['3001'], $n->lookup('nobody1'), 'a real part replaces none');
        $n->record('973px5', '-', 'api');
        $this->assertSame(['973c01'], $n->lookup('973px5'), 'none never replaces a part');
        $this->assertStringContainsString("973PX5\t973c01\timport\t2026-11-30", (string) file_get_contents("{$this->dir}/part-numbers.tsv"));
    }

    public function testSeveralPartsInOneRequest(): void
    {
        $r = $this->api()->partsByNumbers(['3001', '973c01', 'nobody1', 'no way']);
        $this->assertSame(['status' => 'ok', 'parts' => ['3001' => ['3001old', '3001'], '973c01' => ['973px5']], 'error' => ''], $r);
        $this->assertSame(['status' => 'ok', 'parts' => [], 'error' => ''], $this->api()->partsByNumbers(['no way']), 'nothing valid: no request');
        $this->assertSame('unauthorized', $this->api('wrong')->partsByNumbers(['3001'])['status']);
        $api = $this->api();
        $api->partsByNumbers(['3001', '3002']);
        $this->assertSame(1, $api->requests, 'one request for several numbers');
    }

    public function testTheSimulatorKnowsNoMocEndpointAndRefusesAKeyInTheUrl(): void
    {
        $sim = new RebrickableApiSim($this->dir);
        $auth = ['Authorization' => 'key ' . RebrickableApiSim::KEY];
        $this->assertSame(404, $sim->handle('/api/v3/lego/sets/31099-1/alternates/', 'http://sim', $auth)[0]);
        $this->assertSame(400, $sim->handle('/api/v3/lego/parts/?part_nums=3001&key=' . RebrickableApiSim::KEY, 'http://sim', $auth)[0]);
        $this->assertSame(401, $sim->handle('/api/v3/lego/parts/?part_nums=3001', 'http://sim', [])[0]);
        $this->assertNull($sim->handle('/media/x.jpg', 'http://sim', $auth));
    }

    public function testSyncAsksForSeveralNumbersInOneRequest(): void
    {
        $api = $this->api();
        $n = $this->numbers($api);
        $n->want('3001');
        $n->want('973c01');
        $this->assertSame(['fetched' => 2, 'error' => ''], $n->sync(5));
        $this->assertSame(1, $api->requests, 'not one request per number');
        $this->assertSame([], $n->wanted());
        $this->assertSame(['973c01'], $n->lookup('973px5'));
    }

    public function testRepeatedThrottlingStopsTheCallAndIsReported(): void
    {
        $slept = [];
        $api = new RebrickableApi(SimServer::url(), RebrickableApiSim::KEY, 0, 5, static function (float $s) use (&$slept): void {
            $slept[] = $s;
        });
        @unlink((new RebrickableApiSim())->marker());
        $this->assertSame('ok', $api->partsByNumbers(['429'])['status'] === 'ok' ? 'ok' : 'x', 'waits the 2 s named, then answers');
        $this->assertContains(2.0, $slept);
        @unlink((new RebrickableApiSim())->marker());
        $short = new RebrickableApi(SimServer::url(), RebrickableApiSim::KEY, 0, 5, static function (float $s): void {
        }, 1);
        $r = $short->partsByNumbers(['429']);
        $this->assertSame(['throttled', 'Rebrickable asks to wait 2 s'], [$r['status'], $r['error']]);
        $this->assertStringNotContainsString(RebrickableApiSim::KEY, $r['error']);
    }

    public function testSyncThroughTheWantedList(): void
    {
        $n = $this->numbers($this->api());
        $this->assertTrue($n->enabled());
        $this->assertFalse($n->pending());
        $n->want('3001old');
        $n->want('3001old');
        $n->want('nobody1');
        $n->want('no way');
        $this->assertSame(['3001old', 'nobody1'], $n->wanted());
        $this->assertTrue($n->pending());
        $this->assertSame(['fetched' => 1, 'error' => ''], $n->sync(1));
        $this->assertSame(['fetched' => 1, 'error' => ''], $n->sync(5));
        $this->assertFalse($n->pending());
        $this->assertSame(['3001'], $n->lookup('3001old'));
        $this->assertTrue($n->checkedNone('nobody1'));
        // every number of the answered part is kept: one request answers later searches too
        $this->assertSame(['3001'], $n->lookup('3001'));
        $this->assertSame(['fetched' => 0, 'error' => ''], $this->numbers()->sync());
        $this->assertFalse($this->numbers()->enabled());

        $n->want('errbl1');
        $this->assertSame(['fetched' => 0, 'error' => 'error'], $n->sync());
        $this->assertSame(['errbl1'], $n->wanted(), 'kept for the next run');
        $this->assertStringContainsString('HTTP 500', $n->failed());
        $this->assertSame('', $n->failed(time() + 7200));
        $bad = $this->numbers($this->api('wrong'));
        $bad->want('973px5');
        $this->assertSame('unauthorized', $bad->sync()['error']);
        $this->assertStringNotContainsString('wrong', (string) file_get_contents("{$this->dir}/part-numbers-error.txt"));
    }

    public function testImportLearnsPairs(): void
    {
        $this->installCatalog();
        $catalog = new Catalog($this->dir);
        $xml = "<INVENTORY>\n<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>973px5</ITEMID><COLOR>11</COLOR><MINQTY>2</MINQTY><REMARKS>Rebrickable part 973c01</REMARKS></ITEM>\n"
            . "<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3001</ITEMID><MINQTY>1</MINQTY><REMARKS>Rebrickable part 3001</REMARKS></ITEM>\n"
            . "<ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>zz1</ITEMID><MINQTY>1</MINQTY><REMARKS>Rebrickable part 000none</REMARKS></ITEM>\n"
            . "<ITEM><ITEMTYPE>S</ITEMTYPE><ITEMID>aa1</ITEMID><MINQTY>1</MINQTY><REMARKS>Rebrickable part 3001</REMARKS></ITEM></INVENTORY>";
        $n = $this->numbers();
        $this->assertSame(1, $n->learnFromXml($xml, $catalog));
        $this->assertSame(0, $n->learnFromXml($xml, $catalog), 'known pairs are not new');
        $this->assertSame(['973c01'], $n->lookup('973px5'));
        $this->assertSame(0, $n->learnFromXml("Part,Color,Quantity\n3001,4,1\n", $catalog));
        $this->assertSame(0, $n->learnFromXml('<!DOCTYPE x><INVENTORY/>', $catalog));
        $this->assertSame(0, $n->learnFromXml('<INVENTORY><ITEM>', $catalog));
        // the import itself uses the Rebrickable number of such an item
        $rows = PartsImport::parse($xml, $catalog->colors());
        $this->assertIsArray($rows);
        $this->assertSame('973c01', $rows[0]['part']);
    }

    public function testSearchSaysWhatBecameOfTheNumber(): void
    {
        $this->installCatalog();
        $catalog = new Catalog($this->dir);
        $found = fn (PartNumbers $n, string $q): array => $n->augment($catalog, $q, $catalog->searchParts($q));
        $none = $this->numbers();
        // words and plain part numbers are not looked up
        $this->assertNull($found($none, 'torso')['lookup']);
        $this->assertSame(['3001'], array_column($found($none, '3001')['parts'], 'part_num'));
        $this->assertSame('nokey', $found($none, '973px5')['lookup'], 'without a key');

        $n = $this->numbers($this->api());
        $this->assertSame('queued', $found($n, '973px5')['lookup']);
        $this->assertSame(['973px5'], $n->wanted());
        $n->sync();
        $hit = $found($n, '973px5');
        $this->assertNull($hit['lookup']);
        $this->assertSame(['973c01'], array_column($hit['parts'], 'part_num'));
        $this->assertSame('973px5', $hit['parts'][0]['bricklink']);
        $this->assertSame('Minifig Torso', $hit['parts'][0]['name']);
        // a part found by its BrickLink number is listed once, first
        $n->record('3001', '3001', 'api');
        $this->assertSame(['3001'], array_column($found($n, '3001')['parts'], 'part_num'));
        $n->want('nobody1');
        $n->sync();
        $this->assertSame('unknown', $found($n, 'nobody1')['lookup']);
        $this->assertSame('nokey', $found($this->numbers(), 'nobody1')['lookup'], 'no key: the plain explanation');
        $n->want('errbl1');
        $n->sync();
        $this->assertSame('failed', $found($n, 'errbl2')['lookup']);
    }

    public function testThePartsApiSearch(): void
    {
        $this->installCatalog();
        $woken = 0;
        $numbers = $this->numbers($this->api());
        $api = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), null, new Mode(''), numbers: $numbers, wake: function () use (&$woken): bool {
            $woken++;
            return true;
        });
        $search = fn (string $q): array => $api->handle('GET', 'search', ['q' => $q], [], [])->data();
        $this->assertSame('queued', $search('973px5')['lookup']);
        $this->assertSame(1, $woken, 'the queue worker is started');
        $this->assertSame('3001', $search('3001')['parts'][0]['part_num']);
        $this->assertArrayNotHasKey('lookup', (new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log")))->handle('GET', 'search', ['q' => '973px5'], [], [])->data());
        $numbers->sync();
        $this->assertSame(['973c01'], array_column($search('973px5')['parts'], 'part_num'));
        $this->assertSame(1, $woken);
    }

    public function testTheSimulatorsPartsRoute(): void
    {
        $sim = new RebrickableApiSim($this->dir);
        $auth = ['Authorization' => 'key ' . RebrickableApiSim::KEY];
        $answer = fn (string $bl): array => $sim->handle('/api/v3/lego/parts/?inc_part_details=1&bricklink_id=' . $bl, 'http://sim', $auth);
        $this->assertSame(500, $answer('errbl1')[0]);
        $this->assertSame([], json_decode($answer('nobody1')[2], true)['results']);
        $this->assertSame(['3001old', '3001'], json_decode($answer('3001old')[2], true)['results'][0]['external_ids']['BrickLink']);
    }

    public function testTheSimulatorsPartNumsRouteAndPhotoRoute(): void
    {
        $sim = new RebrickableApiSim($this->dir);
        $auth = ['Authorization' => 'key ' . RebrickableApiSim::KEY];
        @unlink($sim->marker());
        $uri = '/api/v3/lego/parts/?inc_part_details=1&part_nums=';
        $this->assertSame(429, $sim->handle($uri . '429', 'http://sim', $auth)[0]);
        $this->assertSame([], json_decode($sim->handle($uri . '429', 'http://sim', $auth)[2], true)['results'], 'the marker: answered after the 429');
        $two = json_decode($sim->handle($uri . '3001,973c01,nobody1,3001', 'http://sim', $auth)[2], true)['results'];
        $this->assertSame(['3001', '973c01'], array_column($two, 'part_num'));
        $torso = json_decode($sim->handle('/api/v3/lego/parts/?bricklink_id=973pb0001c01', 'http://sim', $auth)[2], true)['results'];
        $this->assertSame('973c01', $torso[0]['part_num']);
        $this->assertSame([], json_decode($sim->handle('/api/v3/lego/parts/?bricklink_id=zzz', 'http://sim', $auth)[2], true)['results']);
        @unlink($sim->marker());
    }
}
