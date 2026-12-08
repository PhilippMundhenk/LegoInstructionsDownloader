<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\Library;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsApi;
use Studstash\Response;
use Studstash\SourceSim\Simulator;

final class PartsApiTest extends TestCase
{
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];

    private function api(): PartsApi
    {
        return new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), fn (string $path): bool => str_starts_with($path, $this->dir));
    }

    private function post(string $action, array $post, array $files = []): Response
    {
        return $this->api()->handle('POST', $action, [], $post, self::OK, $files);
    }

    public function testSimpleModeRefusesEveryCorrection(): void
    {
        $server = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
        $api = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), null, new Mode(''));
        $r = $api->handle('POST', 'lot_create', [], ['name' => 'Bulk lot'], $server);
        $this->assertSame([403, 'simple_mode'], [$r->status, $r->data()['kind']]);
        $this->assertDirectoryDoesNotExist("{$this->dir}/loose-parts");
        $this->assertSame(200, $api->handle('POST', 'lot_create', [], ['name' => 'Bulk lot'], $server, [], [Mode::COOKIE => 'advanced'])->status);
        $this->assertSame(200, $api->handle('GET', 'search', ['q' => 'brick'], [], [])->status, 'searching stays open');
    }

    /** @return array{0: PartsApi, 1: array<string, string>} */
    private function studbench(string $token = 'secret-tok'): array
    {
        file_put_contents("{$this->dir}/config.json", json_encode(['integrations' => ['studbench_origins' => ['http://192.168.1.20:8080'], 'studbench_token' => $token]]));
        $config = \Studstash\Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $api = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), fn (string $path): bool => str_starts_with($path, $this->dir), new Mode(''), null, null, null, \Studstash\Integration::fromConfig($config));
        return [$api, ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.lan', 'HTTP_ORIGIN' => 'http://192.168.1.20:8080', 'HTTP_X_STUDSTASH_TOKEN' => 'secret-tok']];
    }

    private function csvUpload(string $csv = "Part,Color,Quantity\n3001,4,2\n"): array
    {
        $this->file('upload.csv', $csv);
        return ['file' => ['tmp_name' => "{$this->dir}/upload.csv", 'name' => 'tower.csv', 'error' => UPLOAD_ERR_OK]];
    }

    public function testStudbenchImportWithTokenInSimpleMode(): void
    {
        $this->installCatalog();
        [$api, $server] = $this->studbench();
        $r = $api->handle('POST', 'moc_import', [], ['name' => 'Tower'], $server, $this->csvUpload());
        $this->assertSame([200, true, 'tower'], [$r->status, $r->data()['ok'], $r->data()['slug']]);
        $this->assertContains('Access-Control-Allow-Origin: http://192.168.1.20:8080', $r->headers);
        $this->assertFileExists("{$this->dir}/mocs/tower.tsv");
        $log = (string) file_get_contents("{$this->dir}/log");
        $this->assertStringContainsString('moc_import tower from Studbench', $log);
        $this->assertStringNotContainsString('secret-tok', $log);
    }

    public function testStudbenchImportRefusals(): void
    {
        [$api, $server] = $this->studbench();
        $files = $this->csvUpload();
        $r = $api->handle('POST', 'moc_import', [], ['name' => 'Tower'], array_diff_key($server, ['HTTP_X_STUDSTASH_TOKEN' => 1]), $files);
        $this->assertSame([403, 'simple_mode'], [$r->status, $r->data()['kind']]);
        $this->assertContains('Access-Control-Allow-Origin: http://192.168.1.20:8080', $r->headers, 'the page can read why');
        $wrong = $api->handle('POST', 'moc_import', [], ['name' => 'Tower'], ['HTTP_X_STUDSTASH_TOKEN' => 'nope'] + $server, $files);
        $this->assertSame([403, 'simple_mode'], [$wrong->status, $wrong->data()['kind']]);
        $other = $api->handle('POST', 'moc_import', [], ['name' => 'Tower'], ['HTTP_ORIGIN' => 'http://evil.lan'] + $server, $files);
        $this->assertSame([403, 'origin_denied', []], [$other->status, $other->data()['kind'], $other->headers]);
        $this->assertSame('cross_site', $api->handle('POST', 'moc_import', [], [], array_diff_key($server, ['HTTP_X_STUDSTASH' => 1]), $files)->data()['kind']);
        $this->assertSame(405, $api->handle('GET', 'moc_import', [], [], $server)->status);
        $bad = $api->handle('POST', 'moc_import', [], ['name' => 'Tower'], $server, $this->csvUpload('nonsense'));
        $this->assertSame([400, 'invalid'], [$bad->status, $bad->data()['kind']]);
        $this->assertDirectoryDoesNotExist("{$this->dir}/mocs");
        // no token set at all: nothing can be sent
        [$noToken, $server] = $this->studbench('');
        $this->assertSame('simple_mode', $noToken->handle('POST', 'moc_import', [], ['name' => 'T'], ['HTTP_X_STUDSTASH_TOKEN' => ''] + $server, $files)->data()['kind']);
        // the other actions never get CORS: a cross-origin change is refused as before
        $lot = $api->handle('POST', 'lot_create', [], ['name' => 'x'], $server);
        $this->assertSame([403, []], [$lot->status, $lot->headers]);
        $this->assertDirectoryDoesNotExist("{$this->dir}/loose-parts");
    }

    public function testStudbenchPreflight(): void
    {
        [$api, $server] = $this->studbench();
        $ok = $api->handle('OPTIONS', 'moc_import', [], [], $server);
        $this->assertSame(204, $ok->status);
        $this->assertContains('Access-Control-Allow-Headers: Content-Type, X-Studstash, X-Studstash-Token', $ok->headers);
        $this->assertSame(403, $api->handle('OPTIONS', 'moc_import', [], [], ['HTTP_ORIGIN' => 'http://evil.lan'] + $server)->status);
        $this->assertSame(403, $api->handle('OPTIONS', 'moc_import', [], [], ['HTTP_HOST' => 'studstash.lan'])->status);
        $this->assertSame(405, $api->handle('OPTIONS', 'lot_create', [], [], $server)->status, 'no preflight for other actions');
        $off = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), null, null, null, null, null, new \Studstash\Integration([], ''));
        $this->assertSame(403, $off->handle('POST', 'moc_import', [], [], $server)->status);
    }

    public function testRefusals(): void
    {
        $this->assertSame(404, $this->api()->handle('GET', 'nope', [], [], [])->status);
        $this->assertSame(405, $this->api()->handle('GET', 'lot_create', [], ['name' => 'x'], self::OK)->status);
        $this->assertSame(403, $this->api()->handle('POST', 'lot_create', [], ['name' => 'x'], ['HTTP_HOST' => 'x'])->status);
        $this->assertSame(403, $this->api()->handle('POST', 'lot_create', [], ['name' => 'x'], self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])->status);
        $this->assertDirectoryDoesNotExist("{$this->dir}/loose-parts");
        $this->assertSame('count must be 0 or 1', $this->post('spares', ['set_id' => '6080', 'count' => 'x'])->data()['error']);
    }

    public function testSearchAndSetCorrections(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $search = $this->api()->handle('GET', 'search', ['q' => 'plate 1 x'], [], []);
        $this->assertSame(['3023', '3024', '4073'], array_column($search->data()['parts'], 'part_num'));
        $this->assertSame(['ok' => true], $this->post('spares', ['set_id' => '6080', 'count' => '0'])->data());
        $this->assertSame(['ok' => true], $this->post('adjust_add', ['set_id' => '6080', 'part' => '3001', 'color' => '4', 'quantity' => '-2', 'note' => 'lost'])->data());
        $this->assertSame(['ok' => true], $this->post('adjust_remove', ['set_id' => '6080', 'index' => '0'])->data());
        $bad = $this->post('adjust_add', ['set_id' => '6080', 'part' => '3001', 'color' => '4', 'quantity' => '0']);
        $this->assertSame(400, $bad->status);
        $log = (string) file_get_contents("{$this->dir}/log");
        $this->assertStringContainsString('[parts] adjust_add 6080', $log);
        $this->assertStringContainsString('[parts] adjust_add 6080 refused: Quantity must be a whole number other than 0', $log);
    }

    public function testPickerEndpointsAndElementIds(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $get = fn (string $action, array $query): array => $this->api()->handle('GET', $action, $query, [], [])->data();
        $this->assertSame(['3001'], array_column($get('search', ['q' => '300121'])['parts'], 'part_num'));
        $this->assertSame(['Black', 'Blue', 'Light Bluish Gray', 'Red', 'Yellow'], array_column($get('colors', ['part' => '3001'])['colors'], 'name'));
        $this->assertSame(['59', '60', '61'], array_column($get('categories', [])['categories'], 'id'));
        $this->assertSame(['3626c'], array_column($get('browse', ['cat' => '59'])['parts'], 'part_num'));
        $this->assertSame([], $get('colors', ['part' => 'nope'])['colors']);
        // an element ID in the part field becomes part and colour
        $this->assertSame(['ok' => true], $this->post('adjust_add', ['set_id' => '6080', 'part' => '300121', 'color' => '1', 'quantity' => '2'])->data());
        $this->assertStringContainsString("3001\t4\t2\t0\tpart\telement 300121\t", (string) file_get_contents("{$this->dir}/sets/lego/6080/parts-adjust.tsv"));
        $this->assertTrue($this->post('lot_create', ['name' => 'Lot', 'date' => '2026-11-20'])->data()['ok']);
        $this->assertTrue($this->post('lot_add', ['lot' => '2026-11-lot', 'part' => '302301', 'color' => '-', 'quantity' => '1'])->data()['ok']);
        $this->assertStringContainsString("3023\t1\t1", (string) file_get_contents("{$this->dir}/loose-parts/2026-11-lot.tsv"));
    }

    public function testEditingFiguresAndLots(): void
    {
        $this->installCatalog();
        $this->assertTrue($this->post('fig_add', ['name' => 'Astronaut'])->data()['ok']);
        $this->assertTrue($this->post('lot_create', ['name' => 'Lot', 'date' => '2026-11-20'])->data()['ok']);
        $ok = $this->post('fig_update', ['fig' => 'astronaut', 'name' => 'Cosmonaut', 'quantity' => '2', 'source' => 'Gift', 'note' => 'n']);
        $this->assertSame(['ok' => true], $ok->data());
        $this->assertStringContainsString("name: Cosmonaut\n", (string) file_get_contents("{$this->dir}/loose-minifigs/astronaut/minifig.txt"));
        $png = $this->file('up.tmp', (string) base64_decode(Simulator::PNG));
        $withPhoto = $this->post('fig_update', ['fig' => 'astronaut', 'name' => 'Cosmonaut', 'quantity' => '2'], ['photo' => ['name' => 'a.png', 'tmp_name' => $png, 'error' => 0]]);
        $this->assertSame(['ok' => true], $withPhoto->data());
        $this->assertFileExists("{$this->dir}/loose-minifigs/astronaut/photo.png");
        $this->assertSame(['ok' => true], $this->post('fig_update', ['fig' => 'astronaut', 'name' => 'Cosmonaut', 'quantity' => '2', 'remove_photo' => '1'])->data());
        $this->assertFileDoesNotExist("{$this->dir}/loose-minifigs/astronaut/photo.png");
        $bad = $this->post('fig_update', ['fig' => 'astronaut', 'name' => 'x'], ['photo' => ['name' => 'a.png', 'tmp_name' => '/etc/passwd', 'error' => 0]]);
        $this->assertSame(400, $bad->status);
        $this->assertSame(400, $this->post('fig_update', ['fig' => 'nope', 'name' => 'x'])->status);
        $this->assertSame(['ok' => true], $this->post('lot_update', ['lot' => '2026-11-lot', 'name' => 'Renamed', 'source' => 's', 'date' => '2026-12-01', 'note' => 'n'])->data());
        $this->assertStringContainsString("# name: Renamed\n# source: s\n# date: 2026-12-01\n# note: n\n", (string) file_get_contents("{$this->dir}/loose-parts/2026-11-lot.tsv"));
        $this->assertSame(400, $this->post('lot_update', ['lot' => '2026-11-lot', 'name' => ''])->status);
        // simple mode refuses both
        $api = new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), null, new Mode(''));
        foreach (['fig_update' => ['fig' => 'astronaut', 'name' => 'Hacked'], 'lot_update' => ['lot' => '2026-11-lot', 'name' => 'Hacked']] as $action => $form) {
            $this->assertSame(403, $api->handle('POST', $action, [], $form, self::OK)->status);
        }
        $this->assertStringNotContainsString('Hacked', (string) file_get_contents("{$this->dir}/loose-minifigs/astronaut/minifig.txt"));
    }

    public function testMissingParts(): void
    {
        $this->installCatalog();
        $this->file('sets/lego/6080/set.txt', "name: Castle\n");
        $this->file('sets/lego/6080/parts.tsv', "part\tcolor\tquantity\tspare\tkind\n3001\t4\t2\t0\tpart\n");
        $this->assertSame(['ok' => true], $this->post('missing', ['set_id' => 'lego/6080', 'part' => '3001', 'color' => '4', 'spare' => '0', 'kind' => 'part', 'quantity' => '1'])->data());
        $this->assertStringContainsString("3001\t4\t1\t0\tpart", (string) file_get_contents("{$this->dir}/sets/lego/6080/missing.tsv"));
        $bad = $this->post('missing', ['set_id' => 'lego/6080', 'part' => '3001', 'color' => '4', 'spare' => '0', 'kind' => 'part', 'quantity' => '3']);
        $this->assertSame([400, 'At most 2 can be missing'], [$bad->status, $bad->data()['error']]);
        $this->assertStringContainsString('[parts] missing lego/6080 refused: At most 2 can be missing', (string) file_get_contents("{$this->dir}/log"));
    }

    public function testLotsAndImports(): void
    {
        $this->installCatalog();
        $r = $this->post('lot_create', ['name' => 'Order 1', 'date' => '2026-11-02']);
        $this->assertSame(['ok' => true, 'slug' => '2026-11-order-1'], $r->data());
        $this->assertTrue($this->post('lot_add', ['lot' => '2026-11-order-1', 'part' => '3001', 'color' => '4', 'quantity' => '5'])->data()['ok']);
        $this->assertTrue($this->post('lot_remove', ['lot' => '2026-11-order-1', 'index' => '0'])->data()['ok']);
        $this->assertTrue($this->post('lot_delete', ['lot' => '2026-11-order-1'])->data()['ok']);

        $csv = $this->file('upload-1', "Part,Color,Quantity\n3001,4,3\n");
        $import = $this->post('lot_import', ['source' => 'Rebrickable'], ['file' => ['tmp_name' => $csv, 'name' => 'my parts.csv', 'error' => UPLOAD_ERR_OK]]);
        $this->assertSame(gmdate('Y-m') . '-my-parts', $import->data()['slug']);
        $xml = $this->file('upload-2', '<INVENTORY><ITEM><ITEMTYPE>P</ITEMTYPE><ITEMID>3001</ITEMID><COLOR>5</COLOR><MINQTY>2</MINQTY></ITEM></INVENTORY>');
        $this->assertTrue($this->post('lot_import', ['name' => 'BL'], ['file' => ['tmp_name' => $xml, 'name' => 'a.xml', 'error' => UPLOAD_ERR_OK]])->data()['ok']);
        $this->assertStringContainsString("3001\t4\t2\t", (string) file_get_contents("{$this->dir}/loose-parts/" . gmdate('Y-m') . '-bl.tsv'));

        $broken = $this->file('upload-3', "nothing\n");
        $this->assertStringStartsWith('b.csv: Not a Rebrickable CSV', $this->post('lot_import', [], ['file' => ['tmp_name' => $broken, 'name' => 'b.csv', 'error' => UPLOAD_ERR_OK]])->data()['error']);
        $this->assertSame('No file given', $this->post('lot_import', [])->data()['error']);
        $this->assertSame('No file given', $this->post('lot_import', [], ['file' => ['tmp_name' => '', 'name' => '', 'error' => UPLOAD_ERR_NO_FILE]])->data()['error']);
        $this->assertSame('c.csv was not uploaded completely', $this->post('lot_import', [], ['file' => ['tmp_name' => '', 'name' => 'c.csv', 'error' => UPLOAD_ERR_PARTIAL]])->data()['error']);
        $this->assertSame('d.csv is not an uploaded file', $this->post('lot_import', [], ['file' => ['tmp_name' => '/etc/passwd', 'name' => 'd.csv', 'error' => UPLOAD_ERR_OK]])->data()['error']);
    }

    public function testMinifigures(): void
    {
        $this->installCatalog();
        $photo = $this->file('upload-photo', (string) base64_decode(Simulator::PNG));
        $r = $this->post('fig_add', ['name' => 'Factory Figure', 'source' => 'LEGOLAND'], ['photo' => ['tmp_name' => $photo, 'name' => 'me.png', 'error' => UPLOAD_ERR_OK]]);
        $this->assertSame(['ok' => true, 'slug' => 'factory-figure'], $r->data());
        $this->assertTrue($this->post('fig_part_add', ['fig' => 'factory-figure', 'part' => '3626c', 'color' => '14', 'quantity' => '1'])->data()['ok']);
        $this->assertTrue($this->post('fig_part_remove', ['fig' => 'factory-figure', 'index' => '0'])->data()['ok']);
        $this->assertTrue($this->post('fig_add', ['catalog' => 'fig-000002'])->data()['ok']);
        $this->assertSame('e.png is not an uploaded file', $this->post('fig_add', ['name' => 'x'], ['photo' => ['tmp_name' => '/tmp/x', 'name' => 'e.png', 'error' => UPLOAD_ERR_OK]])->data()['error']);
        $this->assertTrue($this->post('fig_delete', ['fig' => 'factory-figure'])->data()['ok']);
    }
}
