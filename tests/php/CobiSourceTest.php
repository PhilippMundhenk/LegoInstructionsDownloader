<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\CobiSource;
use Studstash\HttpClient;
use Studstash\Log;
use Studstash\SetId;
use Studstash\SourceException;
use Studstash\SourceSim\CobiSim;
use Studstash\SourceSim\Simulator;

final class CobiSourceTest extends TestCase
{
    private function source(string $catalog = ''): CobiSource
    {
        return new CobiSource(new HttpClient(5, 0), $this->dir, SimServer::url() . $catalog, SimServer::url(), new Log("{$this->dir}/test.log"));
    }

    private static function id(string $raw): SetId
    {
        return SetId::parse($raw) ?? throw new \LogicException($raw);
    }

    public function testVersionsOfOneSetAreAllFetched(): void
    {
        $source = $this->source();
        $this->assertSame('cobi.eu', $source->name());
        $found = $source->lookup(self::id('cobi/9001'));
        $sim = SimServer::url();
        $this->assertSame('Sample Tank', $found->name);
        $this->assertSame('cobi.eu', $found->source);
        $this->assertSame("$sim/instructions/tanks/9001-v1-cobi/", $found->pageUrl, 'a relative link is rebuilt on the manuals host');
        $this->assertSame([
            "$sim/instructions/tanks/9001-v1-cobi/files/assets/common/downloads/publication.pdf",
            "$sim/instructions/tanks/9001-v2-cobi/files/assets/common/downloads/publication.pdf",
            "$sim/instructions/tanks/9001-v1-cobi/files/assets/cover300.jpg",
        ], $found->assets);
        $this->assertSame(["$sim/instructions/tanks/9001-v1-cobi/files/assets/cover300.jpg"], $found->pictures);
        $this->assertTrue($found->hasInstructions());
        // editions and the "-&nbsp;" of the real pages
        $this->assertSame('Sample Plane', $source->lookup(self::id('cobi/9002'))->name);
        $this->assertSame('Sample Plane Gold', $source->lookup(self::id('cobi/9002-s2'))->name);
        $this->assertSame('Sample Boat', $source->lookup(self::id('cobi/9004'))->name, 'a theme from the second catalog page');
        $this->assertStringContainsString('[cobi] manuals catalog: 6 manuals', (string) file_get_contents("{$this->dir}/test.log"));
        $this->assertSame(6, count(file("{$this->dir}/cache/cobi-manuals.tsv") ?: []));
    }

    public function testRefusals(): void
    {
        try {
            $this->source()->lookup(self::id('6080'));
            $this->fail('a LEGO set');
        } catch (SourceException $e) {
            $this->assertSame('cobi.eu only has COBI sets', $e->getMessage());
        }
        try {
            $this->source()->lookup(self::id('cobi/1234'));
            $this->fail('unknown set');
        } catch (SourceException $e) {
            $this->assertSame("COBI's manuals catalog has no set 1234", $e->getMessage());
        }
    }

    public function testTheListIsCachedAndAnOldOneKept(): void
    {
        $this->source()->manuals();
        // a catalog that fails: the recent list is used without asking
        $this->assertCount(6, $this->source('/broken')->manuals());
        // an old list: asked again, the failure keeps the old one
        touch("{$this->dir}/cache/cobi-manuals.tsv", time() - (CobiSource::LIST_DAYS + 1) * 86400);
        $this->assertCount(6, $this->source('/broken')->manuals());
        $this->assertStringContainsString('/broken/manuals-catalog answered HTTP 500', (string) file_get_contents("{$this->dir}/test.log"));
        // nothing at all
        unlink("{$this->dir}/cache/cobi-manuals.tsv");
        $this->expectException(SourceException::class);
        $this->source('/broken')->manuals();
    }

    public function testParsers(): void
    {
        $this->assertSame(['tanks,1', 'planes,2'], CobiSource::parseThemes('<a href="/manuals-catalog/tanks,1">x</a><a href="https://x/manuals-catalog/planes,2">y</a><a href="/manuals-catalog/tanks,1">z</a><a href="/manuals-catalog/page,2">2</a>'));
        $html = '<a href="https://cobi.eu/instructions/ww2/2149-v1-cobi/">2149 BMW R75 (v.1)</a>'
            . '<a title="t" href="/instructions/boeing/26609-cobi/" target="_blank">26609 -&nbsp;Boeing 747</a>'
            . '<a href="https://cobi.eu/instructions/boeing/26600-s3-cobi/">26600/s3 - Boeing 787</a>'
            . '<a href="https://evil.example/instructions/a/1234-cobi/">1234 Elsewhere</a>'
            . '<a href="https://cobi.eu/instructions/a/catalogue/">Catalogue 2026</a>';
        $this->assertSame([
            ['number' => '2149', 'name' => 'BMW R75 (v.1)', 'url' => 'https://mirror.example/instructions/ww2/2149-v1-cobi/'],
            ['number' => '26609', 'name' => 'Boeing 747', 'url' => 'https://mirror.example/instructions/boeing/26609-cobi/'],
            ['number' => '26600-s3', 'name' => 'Boeing 787', 'url' => 'https://mirror.example/instructions/boeing/26600-s3-cobi/'],
        ], CobiSource::parseManuals($html, 'https://mirror.example/'));
    }

    public function testSimulatorPages(): void
    {
        $sim = new Simulator(dirname(__DIR__, 2) . '/tools/source-sim/sets.json');
        $get = fn (string $path): array => $sim->handle('GET', $path, 'http://sim');
        $this->assertSame(['tanks,1', 'planes,2'], CobiSource::parseThemes($get('/manuals-catalog')[2]));
        $this->assertSame(['tanks,1'], CobiSource::parseThemes($get('/manuals-catalog/page,3')[2]));
        $this->assertSame(404, $get('/manuals-catalog/nope,9')[0]);
        $this->assertCount(3, CobiSource::parseManuals($get('/manuals-catalog/tanks,1')[2], 'http://sim'));
        $this->assertStringStartsWith('%PDF', $get('/instructions/tanks/9001-v2-cobi/files/assets/common/downloads/publication.pdf')[2]);
        $this->assertSame('image/jpeg', $get('/instructions/boats/9004-cobi/files/assets/cover300.jpg')[1]);
        $this->assertSame(404, $get('/instructions/tanks/9003-cobi/files/assets/common/downloads/publication.pdf')[0]);
        $this->assertSame(404, $get('/instructions/tanks/9999-cobi/files/assets/cover300.jpg')[0]);
        $this->assertSame(500, $get('/broken/manuals-catalog')[0]);
        $this->assertNull((new CobiSim())->handle('/other', 'http://sim'));
    }
}
