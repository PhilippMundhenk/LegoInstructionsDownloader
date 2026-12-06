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

    private function get(string $uri): array
    {
        return $this->sim->handle('GET', $uri, 'http://sim');
    }

    public function testArchiveSearchMetadataAndDownload(): void
    {
        [$status, $type, $body] = $this->get('/advancedsearch.php?q=' . rawurlencode('title:(6081) AND title:lego') . '&output=json');
        $this->assertSame([200, 'application/json'], [$status, $type]);
        $this->assertSame([['identifier' => 'lego-6081-old-harbor', 'title' => 'LEGO 6081 Old Harbor']], json_decode($body, true)['response']['docs']);
        $this->assertSame([], json_decode($this->get('/advancedsearch.php?q=nothing')[2], true)['response']['docs']);
        $this->assertSame(500, $this->get('/advancedsearch.php?q=' . rawurlencode('title:(6084)'))[0]);

        $files = json_decode($this->get('/metadata/lego-6081-old-harbor')[2], true)['files'];
        $this->assertSame('Old Harbor 6081.pdf', $files[0]['name']);
        $this->assertSame(404, $this->get('/metadata/unknown')[0]);
        $this->assertSame(404, $this->get('/metadata/lego-6087-bridge')[0], 'simulated status');
        $this->assertSame('text/html', $this->get('/metadata/lego-6091-maintenance')[1]);

        [$status, $type, $body] = $this->get('/download/lego-6081-old-harbor/Old%20Harbor%206081.pdf');
        $this->assertSame([200, 'application/pdf'], [$status, $type]);
        $this->assertStringContainsString('simulated archive item lego-6081-old-harbor', $body);
        $this->assertSame('image/jpeg', $this->get('/download/lego-6081-old-harbor/cover.jpg')[1]);
        $this->assertSame(404, $this->get('/download/lego-6081-old-harbor/other.pdf')[0], 'not in the item');
        $this->assertSame(404, $this->get('/download/lego-6088-gone/gone.pdf')[0], 'listed but missing');
        $this->assertSame(404, $this->get('/download/nope/x.pdf')[0]);
    }

    public function testScanPagesAndScans(): void
    {
        [$status, , $body] = $this->get('/lego_instructions/set/6082');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>LEGO Instructions for set 6082 Old Windmill, Castle - Sub Theme</title>', $body);
        $this->assertStringContainsString('href="http://sim/instructions/06000/6082/003.jpg"', $body);
        $this->assertSame(404, $this->get('/lego_instructions/set/99999')[0]);
        $this->assertSame(503, $this->get('/lego_instructions/set/6091')[0]);

        [$status, $type, $jpeg] = $this->get('/instructions/06000/6082/001.jpg');
        $this->assertSame([200, 'image/jpeg'], [$status, $type]);
        $this->assertStringStartsWith("\xFF\xD8", $jpeg);
        $this->assertStringStartsWith("\x89PNG", $this->get('/instructions/06000/6090/001.jpg')[2], 'not a JPEG on purpose');
        $this->assertSame(404, $this->get('/instructions/06000/6089/002.jpg')[0], 'a missing page');
        $this->assertSame(404, $this->get('/instructions/06000/6082/004.jpg')[0]);
        $this->assertSame(404, $this->get('/instructions/06000/99999/001.jpg')[0]);
    }

    public function testSetsWithoutALegoPage(): void
    {
        $this->assertSame(404, $this->get('/de-de/service/building-instructions/6081')[0]);
    }

    public function testPicturesAreSyntheticPngsByFileName(): void
    {
        [, , $product] = $this->sim->handle('GET', '/cdn/product-assets/product.img.pri/10001_Prod.jpg', 'x');
        [, , $thumb] = $this->sim->handle('GET', '/cdn/product-assets/product.bi.core.png/6000001.png', 'x');
        $this->assertSame([320, 240, 'image/png'], [...array_slice((array) getimagesizefromstring($product), 0, 2), getimagesizefromstring($product)['mime']]);
        $this->assertSame([96, 128], array_slice((array) getimagesizefromstring($thumb), 0, 2));
        $this->assertSame($product, Simulator::picture('10001_Prod.jpg', false), 'the same file gives the same picture');
        $this->assertNotSame($product, Simulator::picture('10002_Prod.png', false));
    }
}
