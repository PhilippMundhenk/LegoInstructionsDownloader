<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\HttpClient;
use Studstash\Log;
use Studstash\PartImages;

final class PartImagesTest extends TestCase
{
    use CatalogFixture;

    private function images(): PartImages
    {
        return new PartImages($this->dir, new Catalog($this->dir), new HttpClient(5, 0), new Log("{$this->dir}/test.log"));
    }

    public function testFetchesOnceAndServesFromTheCache(): void
    {
        $this->installCatalog(base: SimServer::url());
        $r = $this->images()->respond(['part' => '3001', 'color' => '4']);
        $this->assertSame([200, 'image/png'], [$r->status, $r->contentType]);
        $cached = glob("{$this->dir}/cache/part-images/*.img") ?: [];
        $this->assertCount(1, $cached);
        // the catalog is gone, the cache still answers
        \Studstash\Files::removeTree("{$this->dir}/catalog");
        $this->assertSame(200, $this->images()->respond(['part' => '3001', 'color' => '4'])->status);
    }

    /** #118: at most SLOTS fetches at once; a request that finds no free slot answers 503 at once */
    public function testBusySlotsAnswer503(): void
    {
        $this->installCatalog(base: SimServer::url());
        $held = [];
        for ($i = 0; $i < PartImages::SLOTS; $i++) {
            $held[] = \Studstash\Lock::acquire($this->dir, "part-image-$i", false);
        }
        $images = new PartImages($this->dir, new Catalog($this->dir), new HttpClient(5, 0), new Log("{$this->dir}/test.log"), 200);
        $start = microtime(true);
        $r = $images->respond(['part' => '3001', 'color' => '4']);
        $this->assertSame([503, ['Retry-After: 5']], [$r->status, $r->headers]);
        $this->assertLessThan(2.0, microtime(true) - $start);
        $held[0]?->release();
        $this->assertSame(200, $images->respond(['part' => '3001', 'color' => '4'])->status, 'a free slot');
        foreach ($held as $lock) {
            $lock?->release();
        }
        // a cached picture needs no slot
        $held = [];
        for ($i = 0; $i < PartImages::SLOTS; $i++) {
            $held[] = \Studstash\Lock::acquire($this->dir, "part-image-$i", false);
        }
        $this->assertSame(200, $images->respond(['part' => '3001', 'color' => '4'])->status);
        foreach ($held as $lock) {
            $lock?->release();
        }
    }

    /** #118: a slow CDN is given up after maxSeconds, and the miss is remembered */
    public function testSlowCdnIsGivenUp(): void
    {
        $this->installCatalog(base: SimServer::url() . '/slow');
        $start = microtime(true);
        $images = new PartImages($this->dir, new Catalog($this->dir), new HttpClient(1, 0, maxSeconds: 1), new Log("{$this->dir}/test.log"));
        $this->assertSame(404, $images->respond(['part' => '3001', 'color' => '4'])->status);
        // three URLs (picture, thumbnail, render), each given up after a second; the simulator takes 1.5 s
        $this->assertLessThan(3.8, microtime(true) - $start);
        $this->assertCount(1, glob("{$this->dir}/cache/part-images/*.none") ?: []);
    }

    public function testNoPictureIsRememberedForAWeek(): void
    {
        $this->installCatalog(base: SimServer::url());
        $this->assertSame(404, $this->images()->respond(['part' => '3062b', 'color' => '47'])->status);
        $marker = glob("{$this->dir}/cache/part-images/*.none") ?: [];
        $this->assertCount(1, $marker);
        $this->assertSame(404, $this->images()->respond(['part' => '3062b', 'color' => '47'])->status);
        touch($marker[0], time() - 8 * 86400);
        $this->assertSame(404, $this->images()->respond(['part' => '3062b', 'color' => '47'])->status);
    }

    public function testAPictureThatFailsIsLogged(): void
    {
        $this->installCatalog(base: SimServer::url() . '/nowhere');
        $this->assertSame(404, $this->images()->respond(['part' => '3001', 'color' => '4'])->status);
        $sim = SimServer::url();
        $this->assertStringContainsString("no picture for 3001 Brick 2 x 4 in Red (4): HTTP 404 from $sim/nowhere/media/parts/elements/3001-4.jpg; HTTP 404 from $sim/nowhere/media/thumbs/parts/elements/3001-4.jpg/250x250p.jpg; HTTP 404 from $sim/nowhere/media/parts/ldraw/4/3001.png", (string) file_get_contents("{$this->dir}/test.log"));
        $this->assertSame('missing', file_get_contents((glob("{$this->dir}/cache/part-images/*.none") ?: [''])[0]));
    }

    /** #119: a gone element picture is found as the thumbnail, or as the LDraw render */
    public function testThumbnailAndLdrawRenderAreTried(): void
    {
        $this->installCatalog(base: SimServer::url());
        $this->assertSame(200, $this->images()->respond(['part' => '4073', 'color' => '14'])->status, 'the thumbnail');
        $this->assertSame(200, $this->images()->respond(['part' => '3024', 'color' => '0'])->status, 'the LDraw render');
        // no catalog URL at all: the LDraw render on the configured CDN
        $images = new PartImages($this->dir, new Catalog($this->dir), new HttpClient(5, 0), new Log("{$this->dir}/test.log"), 200, SimServer::url());
        $this->assertSame(404, $images->respond(['part' => '3062b', 'color' => '47'])->status);
        $this->assertStringContainsString('no picture for 3062b', (string) file_get_contents("{$this->dir}/test.log"));
    }

    /** #119: a CDN that is down or refuses (429) is asked again after an hour, not a week */
    public function testPassingFailuresAreRetriedSooner(): void
    {
        $this->installCatalog(base: 'http://127.0.0.1:9');
        $this->assertSame(404, $this->images()->respond(['part' => '3001', 'color' => '4'])->status);
        $marker = (glob("{$this->dir}/cache/part-images/*.none") ?: [''])[0];
        $this->assertSame('transient', file_get_contents($marker));
        $this->assertStringContainsString('(tried again in an hour)', (string) file_get_contents("{$this->dir}/test.log"));
        touch($marker, time() - 2 * 3600);
        $this->installCatalog(base: SimServer::url());
        $this->assertSame(200, $this->images()->respond(['part' => '3001', 'color' => '4'])->status);
        $this->assertFileDoesNotExist($marker);
    }

    public function testCandidates(): void
    {
        $this->assertSame([
            'https://cdn.example/media/parts/elements/4183167.jpg',
            'https://cdn.example/media/thumbs/parts/elements/4183167.jpg/250x250p.jpg',
            'https://cdn.example/media/parts/ldraw/27/43722.png',
        ], PartImages::candidates('https://cdn.example/media/parts/elements/4183167.jpg', '43722', '27', 'https://other.example'));
        $this->assertSame(['https://other.example/media/parts/ldraw/-1/x%20y.png'], PartImages::candidates(null, 'x y', '-1', 'https://other.example/'));
        $this->assertSame(['https://img.example/a.webp'], PartImages::candidates('https://img.example/a.webp', '1', 'fig', ''));
        $this->assertSame([], PartImages::candidates('ftp://x/y.jpg', '1', '2', ''));
    }

    public function testInvalidInput(): void
    {
        foreach ([['part' => '../x', 'color' => '4'], ['part' => '3001', 'color' => 'red'], ['part' => '', 'color' => '1'], []] as $get) {
            $this->assertSame(400, $this->images()->respond($get)->status);
        }
        $this->assertDirectoryDoesNotExist("{$this->dir}/cache");
    }

    public function testType(): void
    {
        $this->assertSame('image/png', PartImages::type("\x89PNG\r\n"));
        $this->assertSame('image/jpeg', PartImages::type("\xFF\xD8\xFF\xE0"));
        $this->assertSame('image/gif', PartImages::type('GIF89a'));
        $this->assertSame('image/webp', PartImages::type('RIFF1234WEBPVP8'));
        $this->assertNull(PartImages::type('<html>'));
    }
}
