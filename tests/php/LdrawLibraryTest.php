<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;
use Studstash\HttpClient;
use Studstash\LdrawLibrary;
use Studstash\LdrawPacker;
use Studstash\Lock;
use Studstash\Log;
use Studstash\Meta;
use Studstash\SourceSim\LdrawSim;

final class LdrawLibraryTest extends TestCase
{
    private function library(): LdrawLibrary
    {
        return new LdrawLibrary($this->dir, new Log("{$this->dir}/test.log"));
    }

    private function download(string $path = '/library/updates/complete.zip'): array
    {
        return $this->library()->download(new HttpClient(5, 0), SimServer::url() . $path);
    }

    public function testNothingBeforeTheDownload(): void
    {
        $library = $this->library();
        $this->assertFalse($library->available());
        $this->assertNull($library->colours());
        $this->assertNull(($library->resolver())('3001.dat'));
        $status = $library->status();
        $this->assertSame([false, null, 0, false, null, false], [$status['available'], $status['downloaded'], $status['files'], $status['running'], $status['last_error'], $status['colours']]);
    }

    public function testDownloadIndexesTheZipAndServesPartsFromIt(): void
    {
        $this->assertSame(['ok' => true, 'error' => null], $this->download());
        $library = $this->library();
        $this->assertTrue($library->available());
        $this->assertSame(LdrawSim::COLOURS, $library->colours());
        $status = $library->status();
        $this->assertTrue($status['available']);
        $this->assertSame(6, $status['files'], 'LDConfig.ldr and the five .dat files; the readme is not indexed');
        $this->assertSame(filesize("{$this->dir}/ldraw/complete.zip"), $status['bytes']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', (string) $status['downloaded']);
        $this->assertSame('CC BY 4.0, LDraw.org Parts Library', Meta::read("{$this->dir}/ldraw/library.txt")->get('license'));
        $this->assertSame([], glob("{$this->dir}/ldraw/.download-*") ?: []);
        $resolve = $library->resolver();
        // looked up as given, then below parts/, p/ and models/
        $this->assertStringContainsString('Brick 2 x 4', (string) $resolve('3001.dat'));
        $this->assertStringContainsString('Stud', (string) $resolve('stud.dat'));
        $this->assertStringContainsString('body', (string) $resolve('parts/s/3001s01.dat'));
        $this->assertNull($resolve('9999.dat'));
        $packed = LdrawPacker::pack("1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat\n", 'm.ldr', $resolve);
        $this->assertSame([], $packed['missing']);
        $this->assertSame(5, $packed['files']);
        $this->assertStringContainsString('[ldraw] parts library from', (string) file_get_contents("{$this->dir}/test.log"));
    }

    public function testADamagedLibraryFileIsReportedNotServed(): void
    {
        $this->download();
        // the zip changed under the index: the checksum no longer matches
        $zip = (string) file_get_contents("{$this->dir}/ldraw/complete.zip");
        file_put_contents("{$this->dir}/ldraw/complete.zip", str_replace('Brick 2 x 4', 'Brick 9 x 9', $zip));
        $this->assertNull(($this->library()->resolver())('3001.dat'));
        $this->assertStringContainsString('3001.dat: ', (string) file_get_contents("{$this->dir}/test.log"));
    }

    public function testFailedDownloadsKeepTheOldLibrary(): void
    {
        $r = $this->download('/broken/library/updates/complete.zip');
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('not a usable zip file', (string) $r['error']);
        $this->assertFalse($this->library()->available());
        $this->assertSame($r['error'], $this->library()->status()['last_error']);
        $this->download();
        $r = $this->download('/library/nothing-here.zip');
        $this->assertSame('HTTP 404', $r['error']);
        $this->assertTrue($this->library()->available(), 'the earlier library stays');
        $this->assertSame('HTTP 404', $this->library()->status()['last_error']);
    }

    public function testAZipWithoutLdrawFolder(): void
    {
        $library = $this->library();
        mkdir("{$this->dir}/ldraw");
        file_put_contents("{$this->dir}/z.zip", LdrawSim::zip(['readme.txt' => 'x', 'ldraw/../evil.dat' => 'x']));
        $index = new \ReflectionMethod($library, 'index');
        $this->assertSame('The zip file has no LDraw parts (no ldraw/ folder)', $index->invoke($library, "{$this->dir}/z.zip", "{$this->dir}/i.tsv"));
    }

    public function testBusyAndUnwritable(): void
    {
        mkdir("{$this->dir}/ldraw");
        $lock = Lock::acquire($this->dir, 'ldraw-library', false);
        file_put_contents("{$this->dir}/ldraw/progress.txt", "state: running\n");
        $this->assertTrue($this->library()->status()['running']);
        $this->assertSame('The parts library is already being downloaded', $this->download()['error']);
        $lock->release();
        // a download that died left "running" behind
        $this->assertFalse($this->library()->status()['running']);
        if (!self::isRoot()) {
            $ro = "{$this->dir}/ro";
            mkdir($ro, 0555);
            $r = (new LdrawLibrary($ro))->download(new HttpClient(5, 0), SimServer::url() . '/library/updates/complete.zip');
            $this->assertStringContainsString('Cannot create the ldraw folder', (string) $r['error']);
        }
    }

    public function testColoursFromAnOmrModelAreKeptOnce(): void
    {
        $library = $this->library();
        $library->keepColours('0 no colours here');
        $this->assertNull($library->colours());
        $library->keepColours("0 !COLOUR Red CODE 4 VALUE #B40000 EDGE #333333\n");
        $this->assertStringContainsString('Red', (string) $library->colours());
        $library->keepColours("0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333\n");
        $this->assertStringContainsString('Red', (string) $library->colours(), 'an existing table is not replaced');
    }

    public function testSpawnStartsTheBackgroundJob(): void
    {
        // the job runs against an address that answers nothing, and records that
        putenv('STUDSTASH_LDRAW_OMR_BASE_URL=http://127.0.0.1:9');
        putenv('STUDSTASH_LOG_FILE=' . $this->dir . '/spawn.log');
        try {
            $this->assertTrue(LdrawLibrary::spawn($this->dir, 'omr'));
            for ($i = 0; $i < 100 && !str_contains((string) @file_get_contents("{$this->dir}/ldraw/omr.txt"), 'failed'); $i++) {
                usleep(100000);
            }
        } finally {
            putenv('STUDSTASH_LDRAW_OMR_BASE_URL');
            putenv('STUDSTASH_LOG_FILE');
        }
        $this->assertStringContainsString('state: failed', (string) @file_get_contents("{$this->dir}/ldraw/omr.txt"));
    }

    public function testUrlFromTheConfiguration(): void
    {
        $this->assertSame(Config::DEFAULTS['ldraw']['library_url'], LdrawLibrary::url(Config::load(['STUDSTASH_DATA_DIR' => $this->dir])));
        $this->assertSame('http://mirror.example/ldraw/complete.zip', LdrawLibrary::url(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LDRAW_LIBRARY_URL' => 'http://mirror.example/ldraw/complete.zip'])));
        $this->assertSame(Config::DEFAULTS['ldraw']['library_url'], LdrawLibrary::url(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_LDRAW_LIBRARY_URL' => 'file:///etc/passwd'])));
    }
}
