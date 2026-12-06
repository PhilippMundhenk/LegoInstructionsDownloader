<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Api;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Response;

final class ApiTest extends TestCase
{
    private Api $api;
    private const OK = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local:8080'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = Api::fromConfig(Config::load([
            'STUDSTASH_DATA_DIR' => $this->dir,
            'STUDSTASH_LOG_FILE' => "{$this->dir}/studstash.log",
            'STUDSTASH_LEGO_BASE_URL' => SimServer::url(),
            'STUDSTASH_SOURCES_ARCHIVE_ORG_BASE_URL' => SimServer::url(),
            'STUDSTASH_SOURCES_BRICKINSTRUCTIONS_BASE_URL' => SimServer::url(),
            'STUDSTASH_HTTP_TIMEOUT' => '5',
            'STUDSTASH_HTTP_DELAY_MS' => '0',
        ]), new I18n('en'));
        $this->file('30640/name.txt', 'Cute Pug');
    }

    private function post(string $action, array $post, array $server = self::OK): Response
    {
        return $this->api->handle('POST', $action, $post, $server);
    }

    public function testHealthAndLog(): void
    {
        $this->assertSame(['ok' => true], $this->api->handle('GET', 'health', [], [])->data());
        $missing = $this->api->handle('GET', 'log', [], []);
        $this->assertSame('text/plain; charset=utf-8', $missing->contentType);
        $this->assertStringContainsString('Log file not found', $missing->body);
        $this->post('rename', ['set_id' => '30640', 'name' => 'Pug']);
        $this->assertStringContainsString("[api] renamed set 30640 to 'Pug'", $this->api->handle('GET', 'log', [], [])->body);
    }

    public function testRefusals(): void
    {
        $this->assertSame(404, $this->api->handle('GET', 'nope', [], [])->status);
        $this->assertSame(405, $this->api->handle('GET', 'delete', ['set_id' => '30640'], self::OK)->status);
        $this->assertSame(403, $this->post('delete', ['set_id' => '30640'], ['HTTP_HOST' => 'x'])->status, 'no X-Studstash header');
        $this->assertSame(403, $this->post('delete', ['set_id' => '30640'], self::OK + ['HTTP_ORIGIN' => 'https://evil.example'])->status);
        $this->assertSame(403, $this->post('delete', ['set_id' => '30640'], self::OK + ['HTTP_ORIGIN' => 'null'])->status);
        $this->assertSame(['ok' => false, 'error' => 'No set ID given'], $this->post('delete', ['set_id' => ' '])->data());
        $this->assertDirectoryExists("{$this->dir}/30640");
    }

    public function testSameOrigin(): void
    {
        $this->assertTrue(Api::sameOrigin(self::OK + ['HTTP_ORIGIN' => 'http://studstash.local:8080']));
        $this->assertTrue(Api::sameOrigin(['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'a', 'HTTP_ORIGIN' => 'https://A']));
        $this->assertFalse(Api::sameOrigin(self::OK + ['HTTP_ORIGIN' => 'http://studstash.local']));
    }

    public function testRenameAndSold(): void
    {
        $this->assertSame(['ok' => true, 'name' => 'Pug'], $this->post('rename', ['set_id' => 'lego/30640', 'name' => ' Pug '])->data());
        $this->assertSame(400, $this->post('rename', ['set_id' => '30640', 'name' => ''])->status);
        $sold = $this->post('sold', ['set_id' => '30640', 'sold' => '1']);
        $this->assertSame(['ok' => true, 'sold' => true, 'sold_on' => date('Y-m-d')], $sold->data());
        $this->assertSame(['ok' => true, 'sold' => false, 'sold_on' => null], $this->post('sold', ['set_id' => '30640', 'sold' => '0'])->data());
        $this->assertSame('sold must be 0 or 1', $this->post('sold', ['set_id' => '30640', 'sold' => 'maybe'])->data()['error']);
        $this->assertSame(400, $this->post('sold', ['set_id' => '../etc', 'sold' => '1'])->status);
    }

    public function testDelete(): void
    {
        $this->assertSame(400, $this->post('delete', ['set_id' => '../30640'])->status);
        $this->assertSame(['ok' => true], $this->post('delete', ['set_id' => '30640'])->data());
        $this->assertDirectoryDoesNotExist("{$this->dir}/30640");
    }

    public function testDownloadSeveralSets(): void
    {
        $r = $this->post('download', ['set_id' => '10002, 6080-1,10002']);
        $this->assertSame(['ok' => true, 'results' => ['lego/10002' => true, 'lego/6080-1' => true], 'sources' => ['lego/10002' => 'lego.com', 'lego/6080-1' => 'lego.com'], 'no_instructions' => []], $r->data());
        $this->assertDirectoryExists("{$this->dir}/sets/lego/6080-1");
    }

    public function testDownloadFailures(): void
    {
        $bad = $this->post('download', ['set_id' => '10002,abc']);
        $this->assertSame([400, 'Invalid set id: abc'], [$bad->status, $bad->data()['error']]);
        $this->assertDirectoryDoesNotExist("{$this->dir}/sets/lego/10002", 'nothing is downloaded when one id is invalid');
        $this->assertSame('No set ID given', $this->post('download', ['set_id' => ',,'])->data()['error']);
        $failed = $this->post('download', ['set_id' => '10002,99999']);
        $this->assertSame(500, $failed->status);
        $this->assertSame(['lego/10002' => true, 'lego/99999' => false], $failed->data()['results']);
        $this->assertStringStartsWith('Download failed. lego/99999: no source knows this set (lego.com: failed to fetch', $failed->data()['error']);
        $this->assertSame(['lego/10002' => 'lego.com'], $failed->data()['sources']);
        $this->assertSame(['lego/99999' => 'not_found'], $failed->data()['kinds']);
        $this->assertSame(['invalid', 'abc'], [$bad->data()['kind'], $bad->data()['invalid']]);
    }

    public function testErrorKinds(): void
    {
        $this->assertSame('not_found', Api::errorKind('no source knows this set (lego.com: HTTP 404)'));
        $this->assertSame('not_found', Api::errorKind('no asset URLs found: set may be retired'));
        $this->assertSame('partial', Api::errorKind('1 of 5 files failed'));
        $this->assertSame('failed', Api::errorKind('all downloads failed'));
        $this->assertSame('failed', Api::errorKind("data folder '/x' does not exist"));
    }

    private function catalog(): void
    {
        $this->file('catalog/rebrickable/sets.csv', "set_num,name,year,theme_id,num_parts,img_url\n"
            . "6080-1,Old Castle,1984,1,600,\n6080-2,Old Castle Reissue,1990,1,610,\n10002-1,Tiny Car,2005,1,50,\n");
    }

    public function testVariantsAreOfferedForTheNumber(): void
    {
        $this->assertSame(['ok' => true, 'id' => 'lego/6080', 'candidates' => [], 'ambiguous' => false], $this->api->handle('GET', 'variants', ['set_id' => '6080'], [])->data(), 'no catalog file');
        $this->catalog();
        $api = $this->api;
        $r = $api->handle('GET', 'variants', ['set_id' => '6080'], []);
        $this->assertSame(200, $r->status);
        $this->assertSame(['lego/6080-1', 'lego/6080-2'], array_column($r->data()['candidates'], 'id'));
        $this->assertTrue($r->data()['ambiguous']);
        $this->assertSame('Old Castle Reissue', $r->data()['candidates'][1]['name']);
        $this->assertFalse($api->handle('GET', 'variants', ['set_id' => '10002'], [])->data()['ambiguous']);
        $this->assertFalse($api->handle('GET', 'variants', ['set_id' => '6080-2'], [])->data()['ambiguous']);
        $this->assertSame([], $api->handle('GET', 'variants', ['set_id' => '99999'], [])->data()['candidates']);
        $this->assertSame(400, $api->handle('GET', 'variants', ['set_id' => '../x'], [])->status);
    }

    public function testAnAmbiguousNumberIsNotDownloadedUntilChosen(): void
    {
        $this->catalog();
        $api = $this->api;
        $r = $api->handle('POST', 'download', ['set_id' => '10002, 6080'], self::OK);
        $this->assertSame(409, $r->status);
        $this->assertTrue($r->data()['needs_choice']);
        $this->assertSame(['lego/6080'], array_keys($r->data()['choices']));
        $this->assertSame(['lego/6080-1', 'lego/6080-2'], array_column($r->data()['choices']['lego/6080'], 'id'));
        $this->assertStringContainsString('lego/6080', $r->data()['error']);
        $this->assertDirectoryDoesNotExist("{$this->dir}/sets/lego/10002", 'nothing is downloaded before the choice');

        $chosen = $api->handle('POST', 'download', ['set_id' => '10002,6080-2'], self::OK);
        $this->assertSame(200, $chosen->status);
        $this->assertDirectoryExists("{$this->dir}/sets/lego/6080-2");
        $this->assertStringContainsString("year: 1990\n", (string) file_get_contents("{$this->dir}/sets/lego/6080-2/set.txt"));
        $this->assertDirectoryDoesNotExist("{$this->dir}/sets/lego/6080");
    }

    public function testAFolderWithoutAVariantKeepsWorking(): void
    {
        $this->catalog();
        $api = $this->api;
        $this->file('sets/lego/6080/set.txt', "name: Mine\n");
        $this->assertSame(200, $api->handle('POST', 'download', ['set_id' => '6080'], self::OK)->status);
        $this->assertDirectoryDoesNotExist("{$this->dir}/sets/lego/6080-1");
    }

    public function testSourcesAreListed(): void
    {
        $r = $this->api->handle('GET', 'sources', [], []);
        $this->assertSame(['ok' => true, 'sources' => ['lego.com' => true, 'archive.org' => true, 'brickinstructions.com' => false]], $r->data());
    }

    public function testDownloadFallsBackAndNamesTheSource(): void
    {
        $r = $this->post('download', ['set_id' => '6081, 6083']);
        $this->assertSame(200, $r->status);
        $this->assertSame(['lego/6081' => 'archive.org', 'lego/6083' => 'lego.com'], $r->data()['sources']);
        $this->assertSame(['lego/6083'], $r->data()['no_instructions']);
    }

    public function testOneSourceCanBeChosen(): void
    {
        $this->assertSame(['lego/6081' => 'archive.org'], $this->post('download', ['set_id' => '6081', 'source' => 'archive.org'])->data()['sources']);
        $wrong = $this->post('download', ['set_id' => '10002', 'source' => 'archive.org']);
        $this->assertSame(500, $wrong->status);
        $this->assertStringContainsString('archive.org: no item with 10002', $wrong->data()['error']);
        $this->assertDirectoryDoesNotExist("{$this->dir}/sets/lego/10002");
        foreach (['brickinstructions.com', 'nope'] as $off) {
            $r = $this->post('download', ['set_id' => '6082', 'source' => $off]);
            $this->assertSame([400, "Unknown or disabled source: $off"], [$r->status, $r->data()['error']]);
        }
    }

    public function testBrokenConfigIsLogged(): void
    {
        $this->file('config.json', 'nope');
        Api::fromConfig(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LOG_FILE' => "{$this->dir}/studstash.log"]), new I18n('en'));
        $this->assertStringContainsString('[config] ERROR:', (string) file_get_contents("{$this->dir}/studstash.log"));
    }
}
