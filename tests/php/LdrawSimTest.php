<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\SourceSim\LdrawSim;
use Studstash\SourceSim\Simulator;
use Studstash\ZipReader;

final class LdrawSimTest extends TestCase
{
    private function get(string $uri): array
    {
        return (new Simulator(dirname(__DIR__, 2) . '/tools/source-sim/sets.json'))->handle('GET', $uri, 'http://sim');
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
        // the OMR is not imitated: Studstash never fetches from it (#203)
        $this->assertSame(404, $this->get('/omr/sets')[0]);
        $this->assertSame(404, $this->get('/webgl/omr/902')[0]);
    }
}
