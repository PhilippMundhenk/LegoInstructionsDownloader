<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Catalog;
use Studstash\CatalogUpdater;
use Studstash\Config;
use Studstash\Files;
use Studstash\HttpClient;
use Studstash\Library;
use Studstash\Lock;
use Studstash\Log;
use Studstash\Meta;
use Studstash\SourceSim\Simulator;

final class CatalogUpdaterTest extends TestCase
{
    use CatalogFixture;

    private function updater(string $path = '/media/downloads', ?string $base = null): CatalogUpdater
    {
        return new CatalogUpdater($this->dir, new HttpClient(5, 0), $base ?? SimServer::url() . $path, new Log("{$this->dir}/test.log"));
    }

    private function log(): string
    {
        return (string) @file_get_contents("{$this->dir}/test.log");
    }

    public function testFirstRefreshDownloadsUnpacksAndIndexes(): void
    {
        $updater = $this->updater();
        $this->assertFalse($updater->status()['available']);
        $this->assertSame(['ok' => true, 'result' => 'updated', 'error' => null], $updater->refresh());
        $dir = "{$this->dir}/" . Catalog::DIR;
        $this->assertFileExists("$dir/inventory_parts.csv");
        $this->assertFileDoesNotExist("$dir/inventory_parts.csv.gz");
        $this->assertStringContainsString(SimServer::url() . '/media/sets/6080-1.jpg', (string) file_get_contents("$dir/sets.csv"));
        $meta = Meta::read("$dir/meta.txt");
        $this->assertSame(Simulator::DUMP_DATE, $meta->get('modified_sets'));
        $this->assertSame('32', $meta->get('rows_inventory_parts'));
        $this->assertStringContainsString('Rebrickable', (string) $meta->get('credit'));
        $status = $updater->status();
        $this->assertTrue($status['available']);
        $this->assertSame(11, $status['rows']['sets']);
        $this->assertFalse($status['running']);
        $this->assertNull($status['last_error']);
        $this->assertSame('Old Castle', $updater->catalog->set('6080-1')['name']);
        $this->assertSame([], glob("{$this->dir}/catalog/.*-rebrickable-*") ?: [], 'no temporary folders left');
        $this->assertStringContainsString('[catalog] indexed 11 sets, 11 parts, 32 inventory lines', $this->log());
    }

    public function testUnchangedDumpsAreNotDownloadedAgainUnlessForced(): void
    {
        $updater = $this->updater();
        $updater->refresh();
        $dir = "{$this->dir}/" . Catalog::DIR;
        unlink("$dir/parts.csv");
        $this->assertSame('current', $updater->refresh()['result']);
        $this->assertFileDoesNotExist("$dir/parts.csv");
        $this->assertStringContainsString('nothing to do', $this->log());
        $this->assertSame('updated', $updater->refresh(true)['result']);
        $this->assertFileExists("$dir/parts.csv");
    }

    public function testFailedRefreshKeepsTheOldCatalog(): void
    {
        $this->installCatalog();
        foreach ([
            ['/broken/media/downloads', 'inventory_parts.csv.gz failed: HTTP 500'],
            ['/corrupt/media/downloads', 'sets.csv.gz: not a gzip file'],
            ['/wrongcols/media/downloads', "sets.csv: column 'set_num' missing"],
            ['/nowhere', 'cannot reach'],
        ] as [$path, $error]) {
            $r = $this->updater($path)->refresh(true);
            $this->assertSame('failed', $r['result'], $path);
            $this->assertStringContainsString($error, (string) $r['error']);
            $status = $this->updater($path)->status();
            $this->assertSame($r['error'], $status['last_error']);
            $this->assertSame('Old Castle', (new Catalog($this->dir))->set('6080-1')['name'], 'old catalog kept');
            $this->assertSame(self::CATALOG_DATE, $status['downloaded']);
        }
        $this->assertSame([], glob("{$this->dir}/catalog/.*-rebrickable-*") ?: []);
        $this->assertStringContainsString('[catalog] ERROR: ', $this->log());
    }

    public function testNoServer(): void
    {
        $r = $this->updater('', 'http://127.0.0.1:9')->refresh();
        $this->assertSame('failed', $r['result']);
        $this->assertStringStartsWith('cannot reach http://127.0.0.1:9/themes.csv.gz (', (string) $r['error']);
    }

    public function testBusyWhileAnotherRefreshRuns(): void
    {
        @mkdir("{$this->dir}/catalog");
        $lock = Lock::acquire($this->dir, 'catalog');
        file_put_contents("{$this->dir}/catalog/progress.txt", "state: running\nstep: downloading\n");
        $updater = $this->updater();
        $this->assertSame(['ok' => false, 'result' => 'busy', 'error' => 'A catalog refresh is already running'], $updater->refresh());
        $status = $updater->status();
        $this->assertTrue($status['running']);
        $this->assertSame('downloading', $status['step']);
        $lock->release();
        $this->assertFalse($updater->status()['running'], 'a crashed run leaves "running" behind; the lock says otherwise');
    }

    public function testDataFolderProblems(): void
    {
        $missing = new CatalogUpdater("{$this->dir}/nope", new HttpClient(1, 0), 'http://x', new Log("{$this->dir}/test.log"));
        $this->assertSame('failed', $missing->refresh()['result']);
        if (self::isRoot()) {
            return;
        }
        chmod($this->dir, 0555);
        $r = $this->updater()->refresh();
        $this->assertStringStartsWith('cannot create', (string) $r['error']);
    }

    public function testMoveFailures(): void
    {
        if (self::isRoot()) {
            $this->markTestSkipped('root ignores permissions');
        }
        $this->installCatalog();
        // no temporary folder can be made while the catalog's parent is read-only
        chmod("{$this->dir}/catalog", 0555);
        $r = $this->updater()->refresh(true);
        $this->assertStringStartsWith('cannot create', (string) $r['error']);
        chmod("{$this->dir}/catalog", 0777);
        // a file where the catalog folder belongs cannot be replaced by a folder
        Files::removeTree("{$this->dir}/" . Catalog::DIR);
        file_put_contents("{$this->dir}/" . Catalog::DIR, 'not a folder');
        $r = $this->updater()->refresh(true);
        $this->assertStringStartsWith('cannot move the new catalog to', (string) $r['error']);
        $this->assertSame([], glob("{$this->dir}/catalog/.*-rebrickable-*") ?: []);
    }

    public function testDownloadsAtMostOnceEvery24HoursOnASimulatedClock(): void
    {
        $now = (int) strtotime('2026-12-08T10:00:00Z');
        $clock = static function () use (&$now): int {
            return $now;
        };
        $updater = new CatalogUpdater($this->dir, new HttpClient(5, 0), SimServer::url() . '/media/downloads', new Log("{$this->dir}/test.log"), $clock, true);
        $this->assertSame(0, $updater->waitSeconds(), 'no download yet');
        $this->assertSame('updated', $updater->refresh()['result']);
        $this->assertSame('2026-12-08T10:00:00Z', Meta::read("{$this->dir}/" . Catalog::DIR . '/meta.txt')->get('downloaded'));
        $now += 3600;
        $this->assertSame(23 * 3600, $updater->waitSeconds());
        $this->assertSame('current', $updater->refresh()['result'], 'unchanged dumps: no download needed anyway');
        $r = $updater->refresh(true);
        $this->assertSame('wait', $r['result'], 'force inside the window does not download');
        $this->assertFalse($r['ok']);
        $this->assertSame('2026-12-09T10:00:00Z', $r['next']);
        $this->assertStringContainsString('2026-12-09 10:00 UTC', $r['error']);
        $this->assertTrue($updater->catalog->available());
        $now += 23 * 3600 - 1;
        $this->assertSame('wait', $updater->refresh(true)['result']);
        $now += 1;
        $this->assertSame(0, $updater->waitSeconds());
        $this->assertSame('updated', $updater->refresh(true)['result']);
        $this->assertStringContainsString('download skipped', $this->log());
    }

    public function testAFailedDownloadAlsoCountsAndTheScheduleHonoursTheLimit(): void
    {
        $now = (int) strtotime('2026-12-08T10:00:00Z');
        $clock = static function () use (&$now): int {
            return $now;
        };
        $bad = new CatalogUpdater($this->dir, new HttpClient(5, 0), SimServer::url() . '/corrupt/media/downloads', new Log("{$this->dir}/test.log"), $clock, true);
        $this->assertSame('failed', $bad->refresh()['result']);
        $now += 600;
        $this->assertSame('wait', $bad->refresh()['result'], 'retrying a failure is a download attempt too');
        $env = ['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_CATALOG_REFRESH_DAYS' => '1'];
        $config = Config::load($env);
        $this->file('sets/lego/6080/set.txt', "name: Set 6080\n");
        $r = $bad->scheduled($config, new Library($this->dir));
        $this->assertSame('wait', $r['refresh']['result']);
        $now += 86400;
        $this->assertSame(0, $bad->waitSeconds());
    }

    public function testTheLimitIsOnlyForRebrickableHosts(): void
    {
        $default = new CatalogUpdater($this->dir, new HttpClient(5, 0), 'https://cdn.rebrickable.com/media/downloads', new Log("{$this->dir}/test.log"), static fn (): int => 1000);
        $this->installCatalog(gmdate('Y-m-d\TH:i:s\Z', 900));
        $this->assertGreaterThan(0, $default->waitSeconds());
        $mirror = new CatalogUpdater($this->dir, new HttpClient(5, 0), 'http://mirror.example/dumps', new Log("{$this->dir}/test.log"), static fn (): int => 1000);
        $this->assertSame(0, $mirror->waitSeconds());
    }

    public function testDue(): void
    {
        $updater = $this->updater();
        $this->assertFalse($updater->due(0));
        $this->assertTrue($updater->due(7), 'no catalog yet');
        $this->installCatalog();
        $at = (int) strtotime(self::CATALOG_DATE);
        $this->assertFalse($updater->due(7, $at + 6 * 86400));
        $this->assertTrue($updater->due(7, $at + 7 * 86400));
    }

    public function testScheduledRefreshesWhenDueAndFillsSets(): void
    {
        $this->file('sets/lego/6080/set.txt', "name: Set 6080\n");
        $env = ['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_CATALOG_BASE_URL' => SimServer::url() . '/media/downloads'];
        $library = new Library($this->dir);
        $off = Config::load($env);
        $this->assertSame(['refresh' => null, 'backfill' => ['checked' => 0, 'filled' => 0, 'current' => 0, 'ambiguous' => 0, 'unknown' => 0, 'error' => 0]], $this->updater()->scheduled($off, $library));
        $on = Config::load($env + ['STUDSTASH_CATALOG_REFRESH_DAYS' => '7']);
        $r = CatalogUpdater::fromConfig($on, new Log("{$this->dir}/test.log"))->scheduled($on, $library);
        $this->assertSame('updated', $r['refresh']['result']);
        $this->assertSame(1, $r['backfill']['filled']);
        $this->assertStringContainsString('name: Old Castle', (string) file_get_contents("{$this->dir}/sets/lego/6080/set.txt"));
        $noBackfill = Config::load($env + ['STUDSTASH_CATALOG_BACKFILL' => 'no']);
        $this->assertNull($this->updater()->scheduled($noBackfill, $library)['backfill']);
    }

    public function testBaseUrlFromConfig(): void
    {
        $this->assertSame('https://cdn.rebrickable.com/media/downloads', CatalogUpdater::baseUrl(Config::load(['STUDSTASH_DATA_DIR' => $this->dir])));
        $this->assertSame('http://sim/x', CatalogUpdater::baseUrl(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_CATALOG_BASE_URL' => 'http://sim/x/'])));
        $this->assertSame('https://cdn.rebrickable.com/media/downloads', CatalogUpdater::baseUrl(Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_CATALOG_BASE_URL' => 'file:///etc'])));
    }

    public function testGunzip(): void
    {
        $this->assertSame('cannot read the download', CatalogUpdater::gunzip("{$this->dir}/none.gz", "{$this->dir}/none"));
        $gz = $this->file('a.gz', (string) gzencode("a,b\n1,2\n"));
        $this->assertNull(CatalogUpdater::gunzip($gz, "{$this->dir}/a.csv"));
        $this->assertSame("a,b\n1,2\n", file_get_contents("{$this->dir}/a.csv"));
        $this->assertFileDoesNotExist($gz);
        $gz = $this->file('b.gz', (string) gzencode('x'));
        $this->assertSame('cannot unpack', CatalogUpdater::gunzip($gz, "{$this->dir}/no/such/dir/b.csv"));
    }
}
