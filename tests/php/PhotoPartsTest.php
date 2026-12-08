<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\CatalogIndex;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Library;
use Studstash\LooseMinifigs;
use Studstash\MinifigsPage;
use Studstash\Log;
use Studstash\Mode;
use Studstash\PartsApi;
use Studstash\PhotoParts;
use Studstash\RebrickableApi;
use Studstash\SourceSim\BrickognizeSim;
use Studstash\SourceSim\RebrickableApiSim;
use Studstash\SourceSim\Simulator;

/** Part suggestions from a minifigure photo (#142) against the fake Brickognize and Rebrickable. */
final class PhotoPartsTest extends TestCase
{
    use CatalogFixture;

    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];

    private string $png;

    protected function setUp(): void
    {
        parent::setUp();
        $dir = $this->installCatalog();
        // the legs exist in black and light bluish grey, so their colour is one of those two
        file_put_contents("$dir/inventory_parts.csv", "13,970c00,0,1,False,http://sim/l0.jpg\n13,970c00,71,1,False,http://sim/l71.jpg\n", FILE_APPEND);
        CatalogIndex::build($dir);
        $this->png = (string) base64_decode(Simulator::PNG);
    }

    private function photo(string $mode = '', ?RebrickableApi $rebrickable = null, int $timeout = 5, bool $enabled = true): PhotoParts
    {
        return new PhotoParts($this->dir, new Catalog($this->dir), $enabled, SimServer::url() . $mode, $timeout, 0, $rebrickable);
    }

    private function rebrickable(string $key = RebrickableApiSim::KEY): RebrickableApi
    {
        return new RebrickableApi(SimServer::url(), $key, 0, 5);
    }

    public function testEachRegionKeepsTheAnswerOfItsCategory(): void
    {
        $photo = $this->photo();
        $head = $photo->suggest('head', $this->png, 'f2cd37');
        $this->assertSame(['ok' => true, 'region' => 'head', 'poor' => false, 'suggestions' => [
            ['part' => '3626c', 'name' => 'Minifig Head', 'score' => 0.81, 'color' => '14', 'color_name' => 'Yellow'],
        ], 'names' => []], $head);
        // the colour comes from the ones the part exists in
        $this->assertSame('71', $photo->suggest('legs', $this->png, 'b0b0b0')['suggestions'][0]['color']);
        $this->assertSame('0', $photo->suggest('legs', $this->png, '101010')['suggestions'][0]['color']);
        $this->assertNull($photo->suggest('legs', $this->png, '')['suggestions'][0]['color'], 'no choice of colour without the crop colour');
        $this->assertSame('14', $photo->suggest('head', $this->png, '')['suggestions'][0]['color'], 'a part in one colour has that colour');
        // a printed torso needs Rebrickable's lookup: without a key, only the name and the fallback
        $torso = $photo->suggest('torso', $this->png, '');
        $this->assertSame([[], true], [$torso['suggestions'], $torso['poor']]);
        $this->assertSame('Torso Sample Knight Pattern / Red Arms / Yellow Hands', $torso['names'][0]['name']);
        // hair not in the catalog; a brick is no minifigure accessory
        $this->assertSame('Minifigure, Hair Mid-Length Tousled with Center Part', $photo->suggest('hair', $this->png, '')['names'][0]['name']);
        $accessory = $photo->suggest('accessory', $this->png, '');
        $this->assertSame([[], 'Brick 2 x 4'], [$accessory['suggestions'], $accessory['names'][0]['name']]);
        $this->assertTrue($this->photo('/poor')->suggest('head', $this->png, '')['poor'], 'a low score is poor');
    }

    public function testRebrickableMapsBrickLinkNumbersAndIsAskedOnce(): void
    {
        $torso = $this->photo('', $this->rebrickable())->suggest('torso', $this->png, 'c91a09');
        $this->assertSame(['973c01', '4', false], [$torso['suggestions'][0]['part'], $torso['suggestions'][0]['color'], $torso['poor']]);
        $this->assertSame("973pb0001c01\t973c01\n", file_get_contents("{$this->dir}/photo-parts/bricklink.tsv"));
        // from the cache: a refused key changes nothing
        $this->assertSame('973c01', $this->photo('', $this->rebrickable('wrong'))->suggest('torso', $this->png, '')['suggestions'][0]['part']);
        // an unknown number is remembered as none; a refused key is not remembered
        $this->photo('', $this->rebrickable())->suggest('hair', $this->png, '');
        $this->photo('', $this->rebrickable('wrong'))->suggest('accessory', $this->png, '');
        $this->assertSame("973pb0001c01\t973c01\n88283\t\n", file_get_contents("{$this->dir}/photo-parts/bricklink.tsv"));
        $api = $this->rebrickable();
        $this->assertSame(['status' => 'ok', 'parts' => ['973c01'], 'error' => ''], $api->byBrickLink('973pb0001c01'));
        $this->assertSame([], $api->byBrickLink('3001')['parts']);
        $this->assertSame('unauthorized', $this->rebrickable('wrong')->byBrickLink('3001')['status']);
    }

    public function testRefusalsAndFailures(): void
    {
        $photo = $this->photo();
        $this->assertSame('invalid', $photo->suggest('feet', $this->png, '')['kind']);
        $this->assertSame('invalid', $photo->suggest('head', 'not a picture', '')['kind']);
        $this->assertSame('invalid', $photo->suggest('head', '', '')['kind']);
        $this->assertSame(['ok' => false, 'error' => 'Brickognize answered HTTP 500', 'kind' => 'error'], $this->photo('/broken')->suggest('head', $this->png, ''));
        $this->assertSame('busy', $this->photo('/busy')->suggest('head', $this->png, '')['kind']);
        $this->assertSame('Brickognize sent an answer that is not understood', $this->photo('/junk')->suggest('head', $this->png, '')['error']);
        $gone = new PhotoParts($this->dir, new Catalog($this->dir), true, 'http://127.0.0.1:1', 2, 0);
        $this->assertSame('Brickognize could not be reached', $gone->suggest('head', $this->png, '')['error']);
        $this->assertSame(['ok' => false, 'error' => 'Brickognize did not answer within 1 s', 'kind' => 'timeout'], $this->photo('/slow', null, 1)->suggest('head', $this->png, ''));
    }

    public function testOneRequestPerDelay(): void
    {
        $waits = [];
        $photo = new PhotoParts($this->dir, new Catalog($this->dir), true, SimServer::url(), 5, 60000, null, function (float $s) use (&$waits): void {
            $waits[] = $s;
        });
        $photo->suggest('head', $this->png, '');
        $photo->suggest('legs', $this->png, '');
        $this->assertCount(1, $waits);
        $this->assertGreaterThan(50, $waits[0]);
    }

    public function testCategoriesAndConfig(): void
    {
        $this->assertTrue(PhotoParts::fitsBrickLink('hair', 'Minifigure, Headgear'));
        $this->assertFalse(PhotoParts::fitsBrickLink('head', 'Minifigure, Headgear'));
        $this->assertTrue(PhotoParts::fitsBrickLink('accessory', 'Minifigure, Utensil'));
        $this->assertFalse(PhotoParts::fitsBrickLink('accessory', 'Minifigure, Legs'));
        $this->assertFalse(PhotoParts::fitsBrickLink('feet', 'Minifigure, Legs'));
        $this->assertTrue(PhotoParts::fitsCategory('accessory', 'Minifig Shields, Weapons, & Tools'));
        $this->assertTrue(PhotoParts::fitsCategory('hair', 'Minifig Headwear'));
        $this->assertFalse(PhotoParts::fitsCategory('head', 'Minifig Headwear'));
        $off = PhotoParts::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir]), new Catalog($this->dir));
        $this->assertSame([false, 'api.brickognize.com'], [$off->enabled(), $off->host()]);
        $on = PhotoParts::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_PHOTO_PARTS_ENABLED' => 'true', 'STUDSTASH_PHOTO_PARTS_BASE_URL' => 'not an address', 'STUDSTASH_REBRICKABLE_API_KEY' => 'abc']), new Catalog($this->dir));
        $this->assertSame([true, 'api.brickognize.com'], [$on->enabled(), $on->host()]);
        $this->assertFalse(Config::DEFAULTS['photo_parts']['enabled'], 'off by default');
    }

    public function testTheEndpoint(): void
    {
        (new LooseMinifigs($this->dir, new Catalog($this->dir)))->add(['name' => 'Knight']);
        $crop = $this->file('upload-crop', $this->png);
        $files = ['crop' => ['name' => 'head.jpg', 'tmp_name' => $crop, 'error' => UPLOAD_ERR_OK]];
        $api = fn (?PhotoParts $photo, ?Mode $mode = null): PartsApi => new PartsApi(new Library($this->dir), new Catalog($this->dir), new Log("{$this->dir}/log"), fn (string $p): bool => str_starts_with($p, $this->dir), $mode, $photo);
        $call = fn (?PhotoParts $photo, array $post, array $files = [], array $cookie = [], ?Mode $mode = null) => $api($photo, $mode)->handle('POST', 'photo_suggest', [], $post, self::OK, $files, $cookie);
        $this->assertSame([403, 'photo_parts_off'], [($r = $call(null, ['fig' => 'knight', 'region' => 'head'], $files))->status, $r->data()['kind']]);
        $this->assertSame(403, $call($this->photo('', null, 5, false), ['fig' => 'knight', 'region' => 'head'], $files)->status);
        $this->assertSame('simple_mode', $call($this->photo(), ['fig' => 'knight', 'region' => 'head'], $files, [], new Mode(''))->data()['kind']);
        $this->assertSame('No such minifigure', $call($this->photo(), ['fig' => '../x', 'region' => 'head'], $files)->data()['error']);
        $this->assertSame('No picture given', $call($this->photo(), ['fig' => 'knight', 'region' => 'head'])->data()['error']);
        $ok = $call($this->photo(), ['fig' => 'knight', 'region' => 'head', 'rgb' => 'F2CD37'], $files);
        $this->assertSame([200, '3626c', '14'], [$ok->status, $ok->data()['suggestions'][0]['part'], $ok->data()['suggestions'][0]['color']]);
        $this->assertStringContainsString('photo_suggest knight head: a crop went to 127.0.0.1', (string) file_get_contents("{$this->dir}/log"));
        $this->assertSame(400, $call($this->photo(), ['fig' => 'knight', 'region' => 'feet'], $files)->status);
        $this->assertSame(502, $call($this->photo('/broken'), ['fig' => 'knight', 'region' => 'head'], $files)->status);
        $this->assertSame(503, $call($this->photo('/busy'), ['fig' => 'knight', 'region' => 'head'], $files)->status);
        $this->assertSame(504, $call($this->photo('/slow', null, 1), ['fig' => 'knight', 'region' => 'head'], $files)->status);
        $this->assertStringContainsString('photo_suggest knight head failed: Brickognize did not answer', (string) file_get_contents("{$this->dir}/log"));
    }

    public function testThePanelIsOptInAndForAdvancedModeOnly(): void
    {
        $figs = new LooseMinifigs($this->dir, new Catalog($this->dir));
        $photo = $this->file('upload-photo', $this->png);
        $figs->add(['name' => 'Knight'], ['path' => $photo, 'name' => 'k.png']);
        $figs->add(['name' => 'Wizard']);
        $render = fn (array $cookie, ?PhotoParts $photo): string => MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), $cookie, '5', '/downloads', null, '', $photo);
        $html = $render([Mode::COOKIE => 'advanced'], $this->photo());
        $this->assertSame(1, substr_count($html, 'class="photo-parts"'), 'only the figure with a photo');
        $this->assertStringContainsString('data-photo="/downloads/loose-minifigs/knight/photo.png"', $html);
        $this->assertStringContainsString('go to 127.0.0.1 (Brickognize)', $html);
        $this->assertStringContainsString('id="photo-parts-i18n"', $html);
        $this->assertStringContainsString('value="accessory">', $html, 'the accessory is not sent unless chosen');
        $this->assertStringNotContainsString('class="photo-parts"', $render([Mode::COOKIE => 'advanced'], $this->photo('', null, 5, false)));
        $this->assertStringNotContainsString('class="photo-parts"', $render([Mode::COOKIE => 'advanced'], null));
        $this->assertStringNotContainsString('class="photo-parts"', MinifigsPage::render(new Library($this->dir), new Catalog($this->dir), new I18n('en'), [], '5', '/downloads', new Mode(''), '', $this->photo()));
    }

    public function testTheScriptHasItsStrings(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/photo-parts.js');
        preg_match_all("/tr\\('([a-z_.]+)'[,)]/", $script, $m);
        foreach (array_unique($m[1]) as $key) {
            $this->assertContains($key, MinifigsPage::PHOTO_KEYS, "$key used in photo-parts.js");
        }
        foreach (PhotoParts::REGIONS as $region) {
            $this->assertContains("photoparts.region.$region", MinifigsPage::PHOTO_KEYS);
        }
    }

    public function testTheSimulator(): void
    {
        $sim = new BrickognizeSim();
        $this->assertNull($sim->handle('POST', '/predict/sets/', 'x'));
        $this->assertSame(405, $sim->handle('GET', '/predict/parts/', '')[0]);
        $this->assertSame(422, $sim->handle('POST', '/predict/parts/', '')[0]);
        $image = 'Content-Disposition: form-data; name="query_image"';
        $this->assertSame(0.84, json_decode($sim->handle('POST', '/predict/parts/', $image)[2], true)['items'][2]['score']);
        $this->assertSame(0.28, json_decode($sim->handle('POST', '/poor/predict/parts/', $image)[2], true)['items'][2]['score']);
        $this->assertSame([500, 429], [$sim->handle('POST', '/broken/predict/parts/', $image)[0], $sim->handle('POST', '/busy/predict/parts/', $image)[0]]);
        $this->assertSame('text/html', $sim->handle('POST', '/junk/predict/parts/', $image)[1]);
        $started = microtime(true);
        $this->assertSame(200, $sim->handle('POST', '/slow/predict/parts/', $image)[0]);
        $this->assertGreaterThanOrEqual(BrickognizeSim::SLOW_S, microtime(true) - $started + 0.01);
        $rebrickable = new RebrickableApiSim($this->dir);
        $auth = ['Authorization' => 'key ' . RebrickableApiSim::KEY];
        $this->assertSame('973c01', json_decode((string) $rebrickable->handle('/api/v3/lego/parts/?bricklink_id=973pb0001c01', 'http://sim', $auth)[2], true)['results'][0]['part_num']);
        $this->assertSame(0, json_decode((string) $rebrickable->handle('/api/v3/lego/parts/?bricklink_id=3001', 'http://sim', $auth)[2], true)['count']);
        $this->assertSame(200, (new Simulator(dirname(__DIR__, 2) . '/tools/source-sim/sets.json'))->handle('POST', '/predict/parts/', 'http://sim', 'name="query_image"')[0]);
    }
}
