<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\OmrClient;
use Studstash\SourceSim\LdrawSim;
use Studstash\SourceSim\Simulator;
use Studstash\ZipReader;

final class LdrawSimTest extends TestCase
{
    private function get(string $uri): array
    {
        return (new Simulator(dirname(__DIR__, 2) . '/tools/source-sim/sets.json'))->handle('GET', $uri, 'http://sim');
    }

    public function testOmrListPages(): void
    {
        $this->assertSame(['10001-1', '6080-1', '10002-1'], array_keys(OmrClient::parseList($this->get('/omr/sets')[2])));
        $this->assertSame(['10014-1'], array_keys(OmrClient::parseList($this->get('/omr/sets?page=2')[2])));
        $this->assertStringContainsString('href="http://sim/omr/sets/504"', $this->get('/omr/sets?page=2')[2]);
        $this->assertSame([], OmrClient::parseList($this->get('/omr/sets?page=3')[2]));
    }

    public function testSetPagesAndModels(): void
    {
        $this->assertStringContainsString("downloadModel', JSON.parse('{\\u0022model\\u0022:901}')", $this->get('/omr/sets/501')[2]);
        $this->assertStringNotContainsString('downloadModel', $this->get('/omr/sets/503')[2]);
        $this->assertSame(404, $this->get('/omr/sets/999')[0]);
        [$status, $type, $body] = $this->get('/webgl/omr/902');
        $this->assertSame([200, 'application/json'], [$status, $type]);
        $files = json_decode($body, true);
        $this->assertSame(['6080-1.mpd', 'ldconfig.ldr'], array_keys($files));
        $model = (string) base64_decode(substr($files['6080-1.mpd'], strlen('data:text/plain;base64,')));
        $this->assertSame(3, substr_count($model, "0 STEP\n"), 'four bricks, four steps');
        $this->assertStringContainsString("0 FILE s\\3001s01.dat\n", $model);
        $this->assertSame(500, $this->get('/webgl/omr/905')[0]);
        $this->assertSame(404, $this->get('/webgl/omr/1')[0]);
    }

    public function testPartsLibraryZip(): void
    {
        [$status, , $zip] = $this->get('/library/updates/complete.zip');
        $this->assertSame(200, $status);
        file_put_contents("{$this->dir}/c.zip", $zip);
        $reader = new ZipReader("{$this->dir}/c.zip");
        $names = array_column($reader->entries(), 'name');
        $this->assertSame(array_keys(LdrawSim::library()), $names);
        $this->assertSame(LdrawSim::COLOURS, $reader->read($reader->entries()[0], 1 << 20));
        $this->assertSame('this is not a zip file', $this->get('/broken/library/updates/complete.zip')[2]);
        $this->assertSame(404, $this->get('/library/other.zip')[0]);
    }
}
