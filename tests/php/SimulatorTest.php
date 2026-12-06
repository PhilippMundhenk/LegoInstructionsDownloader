<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\SourceSim\Simulator;

final class SimulatorTest extends TestCase
{
    private Simulator $sim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sim = new Simulator(dirname(__DIR__, 2) . '/tools/source-sim/sets.json');
    }

    public function testPageCarriesNameAssetsAndSrcset(): void
    {
        [$status, $type, $body] = $this->sim->handle('GET', '/de-de/service/building-instructions/10001?x=1', 'http://sim');
        $this->assertSame(200, $status);
        $this->assertStringStartsWith('text/html', $type);
        $this->assertStringContainsString('{"name":"Neu","__typename":"Badge"}', $body);
        $this->assertStringContainsString('"name":"Sample Propeller Plane","setNumber":"10001"', $body);
        $this->assertStringContainsString('http://sim/cdn/product-assets/product.bi.core.pdf/6000003.pdf', $body);
        $this->assertStringContainsString('srcset="http://sim/cdn/product-assets/product.img.pri/10001_Prod.jpg?q=80 1x', $body);
    }

    public function testOgTitleOnlyPage(): void
    {
        [, , $body] = $this->sim->handle('GET', '/en-us/service/building-instructions/10006', 'http://sim');
        $this->assertStringNotContainsString('setNumber', $body);
        $this->assertStringContainsString('og:title" content="Only In Og Title"', $body);
    }

    public function testFailuresAndUnknownPaths(): void
    {
        $this->assertSame(500, $this->sim->handle('GET', '/de-de/service/building-instructions/10005', 'http://sim')[0]);
        $this->assertSame(404, $this->sim->handle('GET', '/de-de/service/building-instructions/99999', 'http://sim')[0]);
        $this->assertSame(404, $this->sim->handle('GET', '/elsewhere', 'http://sim')[0]);
        $this->assertSame(405, $this->sim->handle('POST', '/elsewhere', 'http://sim')[0]);
        $this->assertSame(404, $this->sim->handle('GET', '/cdn/product-assets/product.bi.core.pdf/6000022.pdf', 'http://sim')[0]);
    }

    public function testAssets(): void
    {
        [$status, $type, $body] = $this->sim->handle('HEAD', '/cdn/product-assets/product.bi.core.pdf/6000001.pdf', 'http://sim');
        $this->assertSame([200, 'application/pdf'], [$status, $type]);
        $this->assertStringStartsWith('%PDF-1.4', $body);
        $this->assertSame('image/png', $this->sim->handle('GET', '/cdn/product-assets/product.bi.core.png/6000001.png', 'x')[1]);
        [, $type, $body] = $this->sim->handle('GET', '/cdn/product-assets/product.img.pri/10001_Prod.jpg', 'x');
        $this->assertSame('image/jpeg', $type);
        $this->assertStringStartsWith("\x89PNG", $body);
    }
}
